<?php
/**
 * Daily per-monitor statistics (uptime and latency), in the site's time zone.
 *
 * @package IranCheck
 */

namespace IranCheck\Data;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables, names are built from $wpdb->prefix.

final class Daily {

	/**
	 * Add one finished monitor check to its day.
	 *
	 * @param array<string, mixed> $analysis Analyzer output.
	 */
	public static function record( int $monitor_id, string $created_at_utc, array $analysis ): void {
		global $wpdb;
		$day   = self::local_day( $created_at_utc );
		$iran  = $analysis['iran_ok'] ?? null;
		$world = $analysis['world_ok'] ?? null;
		$i_ms  = $analysis['iran']['avg_ms'] ?? null;
		$w_ms  = $analysis['world']['avg_ms'] ?? null;

		$row = array(
			(int) ! empty( $analysis['ok'] ),
			null === $iran ? 0 : 1,
			$iran ? 1 : 0,
			null === $world ? 0 : 1,
			$world ? 1 : 0,
			null === $i_ms ? 0 : 1,
			(int) $i_ms,
			null === $w_ms ? 0 : 1,
			(int) $w_ms,
		);

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}irancheck_daily
				 (monitor_id, day, checks, ok_sum, iran_n, iran_ok_sum, world_n, world_ok_sum, iran_ms_n, iran_ms_sum, world_ms_n, world_ms_sum)
				 VALUES (%d, %s, 1, %d, %d, %d, %d, %d, %d, %d, %d, %d)
				 ON DUPLICATE KEY UPDATE checks = checks + 1, ok_sum = ok_sum + VALUES(ok_sum),
				   iran_n = iran_n + VALUES(iran_n), iran_ok_sum = iran_ok_sum + VALUES(iran_ok_sum),
				   world_n = world_n + VALUES(world_n), world_ok_sum = world_ok_sum + VALUES(world_ok_sum),
				   iran_ms_n = iran_ms_n + VALUES(iran_ms_n), iran_ms_sum = iran_ms_sum + VALUES(iran_ms_sum),
				   world_ms_n = world_ms_n + VALUES(world_ms_n), world_ms_sum = world_ms_sum + VALUES(world_ms_sum)",
				$monitor_id,
				$day,
				...$row
			)
		);
	}

	/**
	 * Rows for the last N local days, keyed by Y-m-d.
	 *
	 * @param int|null $monitor_id Null for all monitors combined.
	 * @return array<string, array<string, int>>
	 */
	public static function range( ?int $monitor_id, int $days ): array {
		global $wpdb;
		$since = self::local_day( gmdate( 'Y-m-d H:i:s', time() - ( $days - 1 ) * DAY_IN_SECONDS ) );
		$sql   = "SELECT day, SUM(checks) AS checks, SUM(ok_sum) AS ok_sum, SUM(iran_n) AS iran_n, SUM(iran_ok_sum) AS iran_ok_sum,
		                 SUM(world_n) AS world_n, SUM(world_ok_sum) AS world_ok_sum, SUM(iran_ms_n) AS iran_ms_n, SUM(iran_ms_sum) AS iran_ms_sum,
		                 SUM(world_ms_n) AS world_ms_n, SUM(world_ms_sum) AS world_ms_sum
		          FROM {$wpdb->prefix}irancheck_daily WHERE day >= %s";
		$args  = array( $since );
		if ( null !== $monitor_id ) {
			$sql   .= ' AND monitor_id = %d';
			$args[] = $monitor_id;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( $sql . ' GROUP BY day', ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments above.
		$out  = array();
		foreach ( $rows ?: array() as $r ) {
			$out[ (string) $r['day'] ] = array_map( 'intval', $r );
		}
		return $out;
	}

	public static function delete_monitor( int $monitor_id ): void {
		global $wpdb;
		$wpdb->delete( Db::table( 'daily' ), array( 'monitor_id' => $monitor_id ) );
	}

	public static function cleanup( int $keep_days ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}irancheck_daily WHERE day < %s", gmdate( 'Y-m-d', time() - $keep_days * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Local (site time zone) calendar day for a UTC datetime.
	 */
	public static function local_day( string $utc ): string {
		$dt = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
		return $dt->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}
}
