<?php
/**
 * Creates checks, polls the API and stores normalized results.
 *
 * @package IranCheck
 */

namespace IranCheck\Engine;

use IranCheck\Api\Client;
use IranCheck\Api\Nodes;
use IranCheck\Data\Checks;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;
use IranCheck\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class CheckEngine {

	/** Seconds after which a check is finalized even if some nodes never answered. */
	private const MAX_AGE = 90;

	public function __construct( private Client $client, private Nodes $nodes, private Settings $settings ) {}

	/**
	 * Create and submit a check.
	 *
	 * @param array<string, mixed> $args target, type, mode, nodes (string[]), port, source, monitor_id, user_id, ip.
	 * @return int|WP_Error Check id.
	 */
	public function create( array $args ): int|WP_Error {
		$type = (string) ( $args['type'] ?? 'http' );
		if ( ! isset( Verdicts::types()[ $type ] ) ) {
			return new WP_Error( 'irancheck_type', __( 'Unknown check type.', 'irancheck' ) );
		}
		$mode = (string) ( $args['mode'] ?? 'custom' );
		if ( ! isset( Verdicts::modes()[ $mode ] ) ) {
			$mode = 'custom';
		}

		$port   = isset( $args['port'] ) ? (int) Format::to_latin_digits( (string) $args['port'] ) : null;
		$target = Target::parse( (string) ( $args['target'] ?? '' ), $type, $port );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$node_ids = $this->nodes->validate( $args['nodes'] ?? array() );
		if ( ! $node_ids ) {
			$node_ids = $this->nodes->default_for_mode( $mode );
		}
		if ( ! $node_ids ) {
			return new WP_Error( 'irancheck_nodes', __( 'No nodes available. Check the connection in Settings.', 'irancheck' ) );
		}
		$node_ids = array_slice( $node_ids, 0, 60 );

		$source   = (string) ( $args['source'] ?? 'manual' );
		$response = $this->client->submit( $type, $target['api_host'], $node_ids, $source );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$check_id = Checks::insert(
			array(
				'request_id'     => (string) $response['request_id'],
				'permanent_link' => (string) ( $response['permanent_link'] ?? '' ),
				'target'         => $target['display'],
				'type'           => $type,
				'mode'           => $mode,
				'nodes'          => $node_ids,
				'status'         => 'running',
				'verdict'        => Verdicts::PENDING,
				'source'         => $source,
				'monitor_id'     => isset( $args['monitor_id'] ) ? (int) $args['monitor_id'] : null,
				'user_id'        => isset( $args['user_id'] ) ? (int) $args['user_id'] : null,
				'ip'             => Format::anonymize_ip( (string) ( $args['ip'] ?? '' ) ),
				'created_at'     => Format::now(),
			)
		);

		$accepted = is_array( $response['nodes'] ?? null ) ? array_keys( $response['nodes'] ) : $node_ids;
		foreach ( $accepted as $node_id ) {
			$node = $this->nodes->get( (string) $node_id );
			Checks::insert_result(
				array(
					'check_id' => $check_id,
					'node'     => (string) $node_id,
					'region'   => $node['region'] ?? 'world',
					'cc'       => $node['cc'] ?? '',
					'country'  => $node['country'] ?? '',
					'city'     => $node['city'] ?? '',
					'asn'      => $node['asn'] ?? '',
					'node_ip'  => $node['ip'] ?? '',
					'status'   => 'pending',
				)
			);
		}

		return $check_id;
	}

	/**
	 * Fetch new results from the API and finalize when complete.
	 *
	 * @return array<string, mixed>|WP_Error The check with results and analysis.
	 */
	public function poll( int $check_id ): array|WP_Error {
		$check = Checks::find( $check_id );
		if ( ! $check ) {
			return new WP_Error( 'irancheck_not_found', __( 'Check not found.', 'irancheck' ), array( 'status' => 404 ) );
		}
		if ( 'running' !== $check['status'] ) {
			return $this->get( $check_id );
		}

		$age     = time() - (int) strtotime( $check['created_at'] . ' UTC' );
		$results = Checks::results( $check_id );
		$raw     = $this->client->result( $check['request_id'] );

		if ( is_wp_error( $raw ) ) {
			if ( $age > self::MAX_AGE ) {
				$this->finalize( $check, $results, $raw->get_error_message() );
			}
			return $this->get( $check_id );
		}

		$pending = 0;
		foreach ( $results as &$row ) {
			if ( 'pending' !== $row['status'] ) {
				continue;
			}
			$normalized = Normalizer::normalize( $check['type'], $raw[ $row['node'] ] ?? null );
			if ( null === $normalized ) {
				$pending++;
				continue;
			}
			Checks::update_result( (int) $row['id'], $normalized );
			$row = array_merge( $row, $normalized );
		}
		unset( $row );

		if ( 0 === $pending || $age > self::MAX_AGE ) {
			$this->finalize( $check, $results );
		}
		return $this->get( $check_id );
	}

	/**
	 * Poll until done or the time budget is exhausted (used by cron).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function run_blocking( int $check_id, int $budget_seconds = 25 ): array|WP_Error {
		$deadline = microtime( true ) + $budget_seconds;
		$interval = max( 1, (int) $this->settings->get( 'api.poll_interval', 2 ) );
		do {
			sleep( $interval );
			$data = $this->poll( $check_id );
			if ( is_wp_error( $data ) || 'running' !== $data['status'] ) {
				return $data;
			}
		} while ( microtime( true ) < $deadline );

		// Budget exhausted: finalize with whatever has arrived.
		$check = Checks::find( $check_id );
		if ( $check && 'running' === $check['status'] ) {
			$this->finalize( $check, Checks::results( $check_id ) );
		}
		return $this->get( $check_id );
	}

	/**
	 * Full check record with results and analysis.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get( int $check_id ): array|WP_Error {
		$check = Checks::find( $check_id );
		if ( ! $check ) {
			return new WP_Error( 'irancheck_not_found', __( 'Check not found.', 'irancheck' ), array( 'status' => 404 ) );
		}
		$results = Checks::results( $check_id );
		if ( 'done' === $check['status'] && ! empty( $check['summary'] ) ) {
			$analysis = $check['summary'];
		} else {
			$analysis = Analyzer::analyze( $check['type'], $results, (int) $this->settings->get( 'general.slow_threshold_ms', 300 ) );
			$results  = $analysis['results'];
			unset( $analysis['results'] );
			$analysis['verdict'] = 'running' === $check['status'] ? Verdicts::PENDING : $analysis['verdict'];
		}
		$check['results']  = $results;
		$check['analysis'] = $analysis;
		return $check;
	}

	/**
	 * @param array<string, mixed>             $check
	 * @param array<int, array<string, mixed>> $results
	 */
	private function finalize( array $check, array $results, string $error = '' ): void {
		foreach ( $results as &$row ) {
			if ( 'pending' === $row['status'] ) {
				$row['status']  = 'timeout';
				$row['message'] = '' !== $error ? $error : __( 'The node did not answer in time.', 'irancheck' );
				Checks::update_result(
					(int) $row['id'],
					array(
						'status'  => 'timeout',
						'message' => $row['message'],
					)
				);
			}
		}
		unset( $row );

		$analysis = Analyzer::analyze( $check['type'], $results, (int) $this->settings->get( 'general.slow_threshold_ms', 300 ) );
		foreach ( $analysis['results'] as $r ) {
			if ( 'slow' === $r['status'] ) {
				Checks::update_result( (int) $r['id'], array( 'status' => 'slow' ) );
			}
		}
		unset( $analysis['results'] );

		Checks::update(
			(int) $check['id'],
			array(
				'status'       => 'done',
				'verdict'      => $analysis['verdict'],
				'summary'      => $analysis,
				'ok'           => $analysis['ok'] ? 1 : 0,
				'iran_ok'      => null === $analysis['iran_ok'] ? null : ( $analysis['iran_ok'] ? 1 : 0 ),
				'world_ok'     => null === $analysis['world_ok'] ? null : ( $analysis['world_ok'] ? 1 : 0 ),
				'completed_at' => Format::now(),
			)
		);

		if ( ! empty( $check['monitor_id'] ) ) {
			\IranCheck\Data\Daily::record( (int) $check['monitor_id'], (string) $check['created_at'], $analysis );
		}

		/**
		 * Fires when a check has finished.
		 *
		 * @param int                  $check_id
		 * @param array<string, mixed> $analysis
		 */
		do_action( 'irancheck_check_completed', (int) $check['id'], $analysis );
	}
}
