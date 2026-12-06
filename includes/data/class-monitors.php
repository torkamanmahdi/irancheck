<?php
/**
 * Repository for monitors.
 *
 * @package IranCheck
 */

namespace IranCheck\Data;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables, names are built from $wpdb->prefix.

final class Monitors {

	/**
	 * @param array<string, mixed> $data
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( isset( $data['nodes'] ) && is_array( $data['nodes'] ) ) {
			$data['nodes'] = wp_json_encode( $data['nodes'] );
		}
		$data['created_at']  = $now;
		$data['updated_at']  = $now;
		$data['next_run_at'] = $data['next_run_at'] ?? $now;
		$wpdb->insert( Db::table( 'monitors' ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		if ( isset( $data['nodes'] ) && is_array( $data['nodes'] ) ) {
			$data['nodes'] = wp_json_encode( $data['nodes'] );
		}
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$wpdb->update( Db::table( 'monitors' ), $data, array( 'id' => $id ) );
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Db::table( 'monitors' ), array( 'id' => $id ) );
		$wpdb->delete( Db::table( 'incidents' ), array( 'monitor_id' => $id ) );
		Daily::delete_monitor( $id );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_monitors WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * @param array<string, mixed> $args status (ok|warn|down|paused), search, limit, offset.
	 * @return array<int, array<string, mixed>>
	 */
	public static function all( array $args = array() ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			if ( 'paused' === $args['status'] ) {
				$where[] = 'enabled = 0';
			} else {
				$where[]  = 'enabled = 1 AND status = %s';
				$params[] = (string) $args['status'];
			}
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR target LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$limit  = max( 1, min( 500, (int) ( $args['limit'] ?? 100 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$sql_where = implode( ' AND ', $where );
		$params[]  = $limit;
		$params[]  = $offset;
		$rows      = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_monitors WHERE {$sql_where} ORDER BY enabled DESC, name ASC LIMIT %d OFFSET %d", ...$params ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $sql_where holds only placeholders and column names.
			ARRAY_A
		);
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	public static function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}irancheck_monitors" );
	}

	/**
	 * @return array{ok:int, warn:int, down:int, paused:int, unknown:int, total:int}
	 */
	public static function counts(): array {
		global $wpdb;
		$rows  = $wpdb->get_results( "SELECT enabled, status, COUNT(*) AS c FROM {$wpdb->prefix}irancheck_monitors GROUP BY enabled, status", ARRAY_A );
		$out   = array(
			'ok'      => 0,
			'warn'    => 0,
			'down'    => 0,
			'paused'  => 0,
			'unknown' => 0,
			'total'   => 0,
		);
		foreach ( $rows ?: array() as $row ) {
			$c = (int) $row['c'];
			if ( ! (int) $row['enabled'] ) {
				$out['paused'] += $c;
			} elseif ( isset( $out[ $row['status'] ] ) ) {
				$out[ $row['status'] ] += $c;
			} else {
				$out['unknown'] += $c;
			}
			$out['total'] += $c;
		}
		return $out;
	}

	/**
	 * Monitors whose next run is due.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function due( int $limit = 10 ): array {
		global $wpdb;
		$now   = gmdate( 'Y-m-d H:i:s' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_monitors WHERE enabled = 1 AND (next_run_at IS NULL OR next_run_at <= %s) ORDER BY next_run_at ASC LIMIT %d", $now, $limit ),
			ARRAY_A
		);
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	/**
	 * Uptime figures for the last N local days, from the daily table.
	 *
	 * @return array{total:int, overall:float, iran:float|null, world:float|null, days: array<int, string>, series: array<int, array<string, mixed>>}
	 */
	public static function uptime( int $monitor_id, int $days = 30 ): array {
		return self::summarize( Daily::range( $monitor_id, $days ), $days );
	}

	/**
	 * Uptime across all monitors (dashboard KPI and daily digest).
	 *
	 * @return array{total:int, overall:float, iran:float|null, world:float|null, days: array<int, string>, series: array<int, array<string, mixed>>}
	 */
	public static function global_uptime( int $days = 30 ): array {
		return self::summarize( Daily::range( null, $days ), $days );
	}

	/**
	 * @param array<string, array<string, int>> $by_day
	 * @return array{total:int, overall:float, iran:float|null, world:float|null, days: array<int, string>, series: array<int, array<string, mixed>>}
	 */
	private static function summarize( array $by_day, int $days ): array {
		$t = array_fill_keys( array( 'checks', 'ok_sum', 'iran_n', 'iran_ok_sum', 'world_n', 'world_ok_sum' ), 0 );
		foreach ( $by_day as $row ) {
			foreach ( $t as $k => $v ) {
				$t[ $k ] = $v + (int) $row[ $k ];
			}
		}

		$bars   = array();
		$series = array();
		$today  = new \DateTimeImmutable( 'now', wp_timezone() );
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day = $today->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
			$row = $by_day[ $day ] ?? null;
			if ( ! $row || ! $row['checks'] ) {
				$bars[]   = 'none';
				$series[] = array(
					'day'   => $day,
					'up'    => null,
					'iran'  => null,
					'world' => null,
				);
				continue;
			}
			$ratio    = $row['ok_sum'] / $row['checks'];
			$bars[]   = $ratio >= 0.999 ? 'ok' : ( $ratio >= 0.9 ? 'warn' : 'bad' );
			$series[] = array(
				'day'   => $day,
				'up'    => round( 100 * $ratio, 2 ),
				'iran'  => $row['iran_ms_n'] ? (int) round( $row['iran_ms_sum'] / $row['iran_ms_n'] ) : null,
				'world' => $row['world_ms_n'] ? (int) round( $row['world_ms_sum'] / $row['world_ms_n'] ) : null,
			);
		}

		return array(
			'total'   => $t['checks'],
			'overall' => $t['checks'] ? round( 100 * $t['ok_sum'] / $t['checks'], 2 ) : 100.0,
			'iran'    => $t['iran_n'] ? round( 100 * $t['iran_ok_sum'] / $t['iran_n'], 2 ) : null,
			'world'   => $t['world_n'] ? round( 100 * $t['world_ok_sum'] / $t['world_n'], 2 ) : null,
			'days'    => $bars,
			'series'  => $series,
		);
	}

	/**
	 * Monitors listed on the public status page.
	 *
	 * @param int[] $ids Explicit ids; empty means every monitor marked public.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_status_page( array $ids = array() ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( $ids ) {
			$in   = implode( ',', $ids );
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}irancheck_monitors WHERE id IN ({$in}) ORDER BY name ASC", ARRAY_A );
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}irancheck_monitors WHERE is_public = 1 ORDER BY name ASC", ARRAY_A );
		}
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$row['id']                   = (int) $row['id'];
		$row['interval_min']         = (int) $row['interval_min'];
		$row['enabled']              = (bool) $row['enabled'];
		$row['is_public']            = ! empty( $row['is_public'] );
		$row['consecutive_failures'] = (int) $row['consecutive_failures'];
		$row['consecutive_ok']       = (int) ( $row['consecutive_ok'] ?? 0 );
		$row['last_check_id']        = null === $row['last_check_id'] ? null : (int) $row['last_check_id'];
		$row['nodes']                = Db::json( $row['nodes'] );
		$row['channels']             = array_values( array_filter( explode( ',', (string) $row['channels'] ) ) );
		return $row;
	}
}
