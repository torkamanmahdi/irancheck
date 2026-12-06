<?php
/**
 * Repository for checks and per-node results.
 *
 * @package IranCheck
 */

namespace IranCheck\Data;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables, names are built from $wpdb->prefix.

final class Checks {

	/**
	 * @param array<string, mixed> $data
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		if ( isset( $data['nodes'] ) && is_array( $data['nodes'] ) ) {
			$data['nodes'] = wp_json_encode( $data['nodes'] );
		}
		if ( isset( $data['summary'] ) && is_array( $data['summary'] ) ) {
			$data['summary'] = wp_json_encode( $data['summary'] );
		}
		$wpdb->insert( Db::table( 'checks' ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		if ( isset( $data['summary'] ) && is_array( $data['summary'] ) ) {
			$data['summary'] = wp_json_encode( $data['summary'] );
		}
		$wpdb->update( Db::table( 'checks' ), $data, array( 'id' => $id ) );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_checks WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * @param array<string, mixed> $args page, per_page, source, monitor_id, target, verdict.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function list( array $args = array() ): array {
		global $wpdb;
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$where    = array( '1=1' );
		$params   = array();

		if ( ! empty( $args['source'] ) ) {
			$where[]  = 'source = %s';
			$params[] = (string) $args['source'];
		}
		if ( ! empty( $args['monitor_id'] ) ) {
			$where[]  = 'monitor_id = %d';
			$params[] = (int) $args['monitor_id'];
		}
		if ( ! empty( $args['target'] ) ) {
			$where[]  = 'target LIKE %s';
			$params[] = '%' . $wpdb->esc_like( (string) $args['target'] ) . '%';
		}
		if ( ! empty( $args['verdict'] ) ) {
			$where[]  = 'verdict = %s';
			$params[] = (string) $args['verdict'];
		}

		// Keep at least one placeholder so the query always goes through prepare().
		$where[]   = 'id > %d';
		$params[]  = 0;
		$sql_where = implode( ' AND ', $where );
		$offset    = ( $page - 1 ) * $per_page;

		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}irancheck_checks WHERE {$sql_where}", ...$params ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $sql_where holds only placeholders and column names.
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_checks WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d", ...array_merge( $params, array( $per_page, $offset ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- see above.
			ARRAY_A
		);

		return array(
			'items' => array_map( array( self::class, 'hydrate' ), $rows ?: array() ),
			'total' => $total,
		);
	}

	/**
	 * Latest checks for the same target (history panel).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function history( string $target, int $limit = 6, int $exclude_id = 0 ): array {
		global $wpdb;
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_checks WHERE target = %s AND id <> %d AND status = 'done' ORDER BY id DESC LIMIT %d", $target, $exclude_id, $limit ),
			ARRAY_A
		);
		return array_map( array( self::class, 'hydrate' ), $rows ?: array() );
	}

	public static function count_since( string $since_utc, ?string $source = null ): int {
		global $wpdb;
		if ( $source ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}irancheck_checks WHERE created_at >= %s AND source = %s", $since_utc, $source ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}irancheck_checks WHERE created_at >= %s", $since_utc ) );
	}

	/**
	 * Delete checks (and their results) older than N days, in batches, within a time budget.
	 *
	 * @return int Number of deleted checks.
	 */
	public static function cleanup( int $days, int $budget_seconds = 20 ): int {
		global $wpdb;
		if ( $days <= 0 ) {
			return 0;
		}
		$cutoff   = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$deadline = microtime( true ) + $budget_seconds;
		$deleted  = 0;
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}irancheck_checks WHERE created_at < %s ORDER BY id ASC LIMIT 500", $cutoff ) );
			if ( ! $ids ) {
				break;
			}
			$in = implode( ',', array_map( 'intval', $ids ) );
			$wpdb->query( "DELETE FROM {$wpdb->prefix}irancheck_results WHERE check_id IN ({$in})" );
			$wpdb->query( "DELETE FROM {$wpdb->prefix}irancheck_checks WHERE id IN ({$in})" );
			$deleted += count( $ids );
		} while ( count( $ids ) === 500 && microtime( true ) < $deadline );
		return $deleted;
	}

	/**
	 * Monitor checks that are still waiting for node answers.
	 *
	 * @return int[]
	 */
	public static function running_monitor_checks( int $limit = 50 ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}irancheck_checks WHERE status = 'running' AND source = 'monitor' ORDER BY id ASC LIMIT %d", $limit ) ) );
	}

	/**
	 * A recent finished (or running) public check of the same target, to reuse instead of spending quota.
	 */
	public static function recent_public( string $target, string $type, string $mode, int $minutes ): ?array {
		global $wpdb;
		if ( $minutes <= 0 ) {
			return null;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - $minutes * MINUTE_IN_SECONDS );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_checks WHERE source = 'public' AND target = %s AND type = %s AND mode = %s AND created_at >= %s ORDER BY id DESC LIMIT 1", $target, $type, $mode, $since ),
			ARRAY_A
		);
		return $row ? self::hydrate( $row ) : null;
	}

	/* ---------- results ---------- */

	/**
	 * @param array<string, mixed> $data
	 */
	public static function insert_result( array $data ): int {
		global $wpdb;
		if ( isset( $data['detail'] ) && is_array( $data['detail'] ) ) {
			$data['detail'] = wp_json_encode( $data['detail'] );
		}
		$wpdb->insert( Db::table( 'results' ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function update_result( int $id, array $data ): void {
		global $wpdb;
		if ( isset( $data['detail'] ) && is_array( $data['detail'] ) ) {
			$data['detail'] = wp_json_encode( $data['detail'] );
		}
		$wpdb->update( Db::table( 'results' ), $data, array( 'id' => $id ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function results( int $check_id ): array {
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}irancheck_results WHERE check_id = %d ORDER BY region = 'world', id ASC", $check_id ), ARRAY_A );
		$out   = array();
		foreach ( $rows ?: array() as $row ) {
			$row['id']       = (int) $row['id'];
			$row['check_id'] = (int) $row['check_id'];
			$row['time_ms']  = null === $row['time_ms'] ? null : (int) $row['time_ms'];
			$row['detail']   = Db::json( $row['detail'] );
			$out[]           = $row;
		}
		return $out;
	}

	/**
	 * Latest result per region for a list of check ids (matrix on the dashboard).
	 *
	 * @param int[] $check_ids
	 * @return array<int, array<int, array<string, mixed>>> check_id => results
	 */
	public static function results_for( array $check_ids ): array {
		global $wpdb;
		$check_ids = array_values( array_filter( array_map( 'intval', $check_ids ) ) );
		if ( ! $check_ids ) {
			return array();
		}
		$in    = implode( ',', $check_ids );
		$rows  = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}irancheck_results WHERE check_id IN ({$in}) ORDER BY id ASC", ARRAY_A );
		$out   = array();
		foreach ( $rows ?: array() as $row ) {
			$row['time_ms']           = null === $row['time_ms'] ? null : (int) $row['time_ms'];
			$row['detail']            = Db::json( $row['detail'] );
			$out[ (int) $row['check_id'] ][] = $row;
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$row['id']         = (int) $row['id'];
		$row['monitor_id'] = null === $row['monitor_id'] ? null : (int) $row['monitor_id'];
		$row['user_id']    = null === $row['user_id'] ? null : (int) $row['user_id'];
		$row['nodes']      = Db::json( $row['nodes'] );
		$row['summary']    = Db::json( $row['summary'] );
		$row['ok']         = null === $row['ok'] ? null : (bool) $row['ok'];
		$row['iran_ok']    = null === $row['iran_ok'] ? null : (bool) $row['iran_ok'];
		$row['world_ok']   = null === $row['world_ok'] ? null : (bool) $row['world_ok'];
		return $row;
	}
}
