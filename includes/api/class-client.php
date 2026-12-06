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
	public const LAST_NODES      = 'irancheck_nodes_last';
	public const HEALTH_OPTION   = 'irancheck_api_health';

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
		if ( is_wp_error( $data ) || empty( $data['nodes'] ) || ! is_array( $data['nodes'] ) ) {
			// Fall back to the last good list so a short outage does not stop every check.
			$last = get_option( self::LAST_NODES, array() );
			if ( ! $force && is_array( $last ) && $last ) {
				set_transient( self::NODES_TRANSIENT, $last, 15 * MINUTE_IN_SECONDS );
				return $last;
			}
			return is_wp_error( $data ) ? $data : new WP_Error( 'irancheck_bad_nodes', __( 'The node list returned by the service was empty.', 'irancheck' ) );
		}
		set_transient( self::NODES_TRANSIENT, $data['nodes'], 12 * HOUR_IN_SECONDS );
		update_option( self::LAST_NODES, $data['nodes'], false );
		update_option( 'irancheck_nodes_updated', time(), false );
		return $data['nodes'];
	}

	/**
	 * Submit a check. Returns the API response (request_id, permanent_link, nodes).
	 *
	 * Monitors are not limited by the hourly quota (their volume is fixed by their
	 * intervals); manual and visitor checks are, and visitor checks have their own cap.
	 *
	 * @param string   $type   ping|http|tcp|udp|dns|traceroute.
	 * @param string   $host   Target in API form.
	 * @param string[] $nodes  Node ids.
	 * @param string   $source manual|monitor|public.
	 * @return array<string, mixed>|WP_Error
	 */
	public function submit( string $type, string $host, array $nodes, string $source = 'manual' ): array|WP_Error {
		$ttl       = 'monitor' === $source ? 0 : (int) $this->settings->get( 'api.cache_ttl', 60 );
		$cache_key = 'irancheck_c_' . md5( $type . '|' . $host . '|' . implode( ',', $nodes ) );

		if ( $ttl > 0 ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$quota = $this->check_quota( $source );
		if ( is_wp_error( $quota ) ) {
			return $quota;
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

		$this->bump_quota( $source );
		if ( $ttl > 0 ) {
			set_transient( $cache_key, $data, $ttl );
		}
		$data['cached'] = false;
		return $data;
	}

	/**
	 * @return true|WP_Error
	 */
	private function check_quota( string $source ): bool|WP_Error {
		if ( 'monitor' === $source ) {
			return true;
		}
		[ $used, $limit ] = $this->quota_usage();
		if ( $used >= $limit ) {
			return new WP_Error(
				'irancheck_quota',
				/* translators: %d: hourly quota */
				sprintf( __( 'Hourly limit of %d checks reached. Try again later.', 'irancheck' ), $limit ),
				array( 'status' => 429 )
			);
		}
		if ( 'public' === $source ) {
			$cap = (int) $this->settings->get( 'api.public_quota', 30 );
			if ( (int) get_transient( $this->quota_key( 'public' ) ) >= $cap ) {
				return new WP_Error( 'irancheck_quota', __( 'The checker is busy right now. Please try again later.', 'irancheck' ), array( 'status' => 429 ) );
			}
		}
		return true;
	}

	/**
	 * Fetch (possibly partial) results of a request.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function result( string $request_id ): array|WP_Error {
		// Many visitors may poll the same check; answer them from a 2-second cache.
		$key    = 'irancheck_r_' . md5( $request_id );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data = $this->request( '/check-result/' . rawurlencode( $request_id ) );
		if ( ! is_wp_error( $data ) ) {
			set_transient( $key, $data, 2 );
		}
		return $data;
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
	 * Manual + visitor checks this hour, against the hourly quota.
	 *
	 * @return array{0:int,1:int} used, limit
	 */
	public function quota_usage(): array {
		$used  = (int) get_transient( $this->quota_key( 'manual' ) ) + (int) get_transient( $this->quota_key( 'public' ) );
		$limit = (int) $this->settings->get( 'api.hourly_quota', 100 );
		return array( $used, $limit );
	}

	private function bump_quota( string $source ): void {
		$key  = $this->quota_key( $source );
		$used = (int) get_transient( $key );
		set_transient( $key, $used + 1, HOUR_IN_SECONDS );
	}

	private function quota_key( string $source ): string {
		$source = in_array( $source, array( 'public', 'monitor' ), true ) ? $source : 'manual';
		return 'irancheck_quota_' . $source . '_' . gmdate( 'YmdH' );
	}

	/**
	 * Consecutive failures talking to the service.
	 *
	 * @return array{fail:int, since:int, error:string, alerted:bool}
	 */
	public static function health(): array {
		$h = get_option( self::HEALTH_OPTION, array() );
		return array(
			'fail'    => (int) ( $h['fail'] ?? 0 ),
			'since'   => (int) ( $h['since'] ?? 0 ),
			'error'   => (string) ( $h['error'] ?? '' ),
			'alerted' => ! empty( $h['alerted'] ),
		);
	}

	private function track_health( bool $ok, string $error = '' ): void {
		$h = self::health();
		if ( $ok ) {
			if ( $h['fail'] > 0 ) {
				update_option( self::HEALTH_OPTION, array(), false );
				if ( $h['alerted'] ) {
					do_action( 'irancheck_service_restored', $h );
				}
			}
			return;
		}
		$h['fail']++;
		$h['since'] = $h['since'] ?: time();
		$h['error'] = $error;
		update_option( self::HEALTH_OPTION, $h, false );
		if ( ! $h['alerted'] && $h['fail'] >= 5 ) {
			$h['alerted'] = true;
			update_option( self::HEALTH_OPTION, $h, false );
			do_action( 'irancheck_service_failing', $h );
		}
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
			'user-agent' => 'Mozilla/5.0 (compatible; IranCheck/' . IRANCHECK_VERSION . ')',
		);

		$response = wp_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			$this->log( $path, 0, $response->get_error_message() );
			$this->track_health( false, $response->get_error_message() );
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
			/* translators: %d: HTTP status code */
			$this->track_health( false, sprintf( __( 'The check service answered with HTTP %d.', 'irancheck' ), $code ) );
			return new WP_Error(
				'irancheck_http_status',
				/* translators: %d: HTTP status code */
				sprintf( __( 'The check service answered with HTTP %d.', 'irancheck' ), $code )
			);
		}

		$data = json_decode( $body, true );
		$this->track_health( is_array( $data ), __( 'The check service returned an unreadable response.', 'irancheck' ) );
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
