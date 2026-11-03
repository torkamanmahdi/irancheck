<?php
/**
 * HTTP client for the public check-host.net API.
 *
 * @package IranCheck
 */

namespace IranCheck\Api;

use IranCheck\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Client {

	public const NODES_TRANSIENT = 'irancheck_nodes';
	public const LOG_OPTION      = 'irancheck_api_log';

	public function __construct( private Settings $settings ) {}

	/**
	 * Base URL: the mirror when configured, else the main endpoint.
	 */
	public function base_url(): string {
		$mirror = trim( (string) $this->settings->get( 'api.mirror', '' ) );
		if ( '' !== $mirror ) {
			return untrailingslashit( $mirror );
		}
		return untrailingslashit( (string) $this->settings->get( 'api.endpoint', 'https://check-host.net' ) );
	}

	/**
	 * Node list, cached for 12 hours.
	 *
	 * @return array<string, array{asn:string, ip:string, location:array{0:string,1:string,2:string}}>|WP_Error
	 */
	public function nodes( bool $force = false ): array|WP_Error {
		if ( ! $force ) {
			$cached = get_transient( self::NODES_TRANSIENT );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}
		$data = $this->request( '/nodes/hosts' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['nodes'] ) || ! is_array( $data['nodes'] ) ) {
			return new WP_Error( 'irancheck_bad_nodes', __( 'The node list returned by the service was empty.', 'irancheck' ) );
		}
		set_transient( self::NODES_TRANSIENT, $data['nodes'], 12 * HOUR_IN_SECONDS );
		update_option( 'irancheck_nodes_updated', time(), false );
		return $data['nodes'];
	}

	/**
	 * Submit a check. Returns the API response (request_id, permanent_link, nodes).
	 *
	 * @param string   $type  ping|http|tcp|udp|dns|traceroute.
	 * @param string   $host  Target in API form.
	 * @param string[] $nodes Node ids.
	 * @return array<string, mixed>|WP_Error
	 */
	public function submit( string $type, string $host, array $nodes ): array|WP_Error {
		$ttl       = (int) $this->settings->get( 'api.cache_ttl', 60 );
		$cache_key = 'irancheck_c_' . md5( $type . '|' . $host . '|' . implode( ',', $nodes ) );

		if ( $ttl > 0 ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		[ $used, $limit ] = $this->quota_usage();
		if ( $used >= $limit ) {
			return new WP_Error(
				'irancheck_quota',
				/* translators: %d: hourly quota */
				sprintf( __( 'The hourly quota of %d checks has been reached. Try again later or raise the quota in Settings.', 'irancheck' ), $limit )
			);
		}

		$query = array( 'host' => $host );
		$data  = $this->request( '/check-' . $type, $query, $nodes );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['ok'] ) || empty( $data['request_id'] ) ) {
			$msg = isset( $data['error'] ) ? (string) $data['error'] : __( 'The service did not accept the request.', 'irancheck' );
			return new WP_Error( 'irancheck_rejected', $msg );
		}

		$this->bump_quota();
		if ( $ttl > 0 ) {
			set_transient( $cache_key, $data, $ttl );
		}
		$data['cached'] = false;
		return $data;
	}

	/**
	 * Fetch (possibly partial) results of a request.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function result( string $request_id ): array|WP_Error {
		return $this->request( '/check-result/' . rawurlencode( $request_id ) );
	}

	/**
	 * Connection test: refreshes the node list and measures latency.
	 *
	 * @return array{ok:bool, nodes:int, ms:int, message:string}
	 */
	public function test(): array {
		$start = microtime( true );
		$nodes = $this->nodes( true );
		$ms    = (int) round( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $nodes ) ) {
			return array(
				'ok'      => false,
				'nodes'   => 0,
				'ms'      => $ms,
				'message' => $nodes->get_error_message(),
			);
		}
		return array(
			'ok'      => true,
			'nodes'   => count( $nodes ),
			'ms'      => $ms,
			'message' => '',
		);
	}

	/**
	 * @return array{0:int,1:int} used, limit
	 */
	public function quota_usage(): array {
		$used  = (int) get_transient( $this->quota_key() );
		$limit = (int) $this->settings->get( 'api.hourly_quota', 100 );
		return array( $used, $limit );
	}

	private function bump_quota(): void {
		$key  = $this->quota_key();
		$used = (int) get_transient( $key );
		set_transient( $key, $used + 1, HOUR_IN_SECONDS );
	}

	private function quota_key(): string {
		return 'irancheck_quota_' . gmdate( 'YmdH' );
	}

	/**
	 * Perform a GET request and decode JSON.
	 *
	 * @param array<string, string> $query Query args.
	 * @param string[]              $nodes Repeated node= params.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request( string $path, array $query = array(), array $nodes = array() ): array|WP_Error {
		$url = $this->base_url() . $path;
		if ( $query ) {
			$url = add_query_arg( array_map( 'rawurlencode', $query ), $url );
		}
		foreach ( $nodes as $node ) {
			$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . 'node=' . rawurlencode( $node );
		}

		$args = array(
			'timeout'    => (int) $this->settings->get( 'api.timeout', 15 ),
			'headers'    => array( 'Accept' => 'application/json' ),
			// check-host.net answers 403 to the default WordPress agent string; a browser-style one is accepted.
			'user-agent' => 'Mozilla/5.0 (compatible; IranCheck/' . IRANCHECK_VERSION . '; +' . home_url( '/' ) . ')',
		);

		$response = wp_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			$this->log( $path, 0, $response->get_error_message() );
			return new WP_Error(
				'irancheck_http',
				/* translators: %s: error message */
				sprintf( __( 'Could not reach the check service: %s', 'irancheck' ), $response->get_error_message() )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$this->log( $path, $code, strlen( $body ) . ' bytes' );

		if ( 200 !== $code ) {
			return new WP_Error(
				'irancheck_http_status',
				/* translators: %d: HTTP status code */
				sprintf( __( 'The check service answered with HTTP %d.', 'irancheck' ), $code )
			);
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'irancheck_json', __( 'The check service returned an unreadable response.', 'irancheck' ) );
		}
		return $data;
	}

	private function log( string $path, int $code, string $note ): void {
		if ( ! $this->settings->get( 'advanced.log_api', false ) ) {
			return;
		}
		$log   = get_option( self::LOG_OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			't'    => gmdate( 'Y-m-d H:i:s' ),
			'path' => $path,
			'code' => $code,
			'note' => $note,
		);
		update_option( self::LOG_OPTION, array_slice( $log, -50 ), false );
	}
}
