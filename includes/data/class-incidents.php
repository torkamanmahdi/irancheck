<?php
/**
 * Repository for incidents.
 *
 * @package IranCheck
 */

namespace IranCheck\Data;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables, names are built from $wpdb->prefix.

final class Incidents {

	/**
	 * @param array<string, mixed> $data
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$wpdb->insert( Db::table( 'incidents' ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( Db::table( 'incidents' ), $data, array( 'id' => $id ) );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function open_for( int $monitor_id ): ?array {
		global $wpdb;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_incidents WHERE monitor_id = %d AND status = 'open' ORDER BY id DESC LIMIT 1", $monitor_id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	public static function count_open(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}irancheck_incidents WHERE status = 'open'" );
	}

	/**
	 * Incidents joined with monitor names, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 10, ?string $status = null, int $offset = 0 ): array {
		global $wpdb;
		$status = $status ?: '';
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.*, m.name AS monitor_name, m.target AS monitor_target
				 FROM {$wpdb->prefix}irancheck_incidents i
				 LEFT JOIN {$wpdb->prefix}irancheck_monitors m ON m.id = i.monitor_id
				 WHERE ( %s = '' OR i.status = %s )
				 ORDER BY i.id DESC LIMIT %d OFFSET %d",
				$status,
				$status,
				$limit,
				$offset
			),
			ARRAY_A
		);
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	/**
	 * Incidents of one monitor, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_monitor( int $monitor_id, int $limit = 20 ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}irancheck_incidents WHERE monitor_id = %d ORDER BY id DESC LIMIT %d",
				$monitor_id,
				$limit
			),
			ARRAY_A
		);
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$row['id']         = (int) $row['id'];
		$row['monitor_id'] = (int) $row['monitor_id'];
		$row['notified']   = array_values( array_filter( explode( ',', (string) $row['notified'] ) ) );
		return $row;
	}
}
