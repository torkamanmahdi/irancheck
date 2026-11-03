<?php
/**
 * Target parsing and validation.
 *
 * @package IranCheck
 */

namespace IranCheck\Engine;

use IranCheck\Helpers\Format;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Target {

	/**
	 * Parse user input into the form the API expects.
	 *
	 * @return array{api_host:string, display:string, host:string, port:int|null, scheme:string}|WP_Error
	 */
	public static function parse( string $input, string $type, ?int $port_override = null ): array|WP_Error {
		$raw = trim( Format::to_latin_digits( $input ) );
		$raw = preg_replace( '/\s+/', '', $raw ) ?? '';
		if ( '' === $raw ) {
			return new WP_Error( 'irancheck_target', __( 'Please enter a domain, IP address or URL.', 'irancheck' ) );
		}
		if ( strlen( $raw ) > 250 ) {
			return new WP_Error( 'irancheck_target', __( 'The target is too long.', 'irancheck' ) );
		}

		$has_scheme = (bool) preg_match( '#^[a-z][a-z0-9+.-]*://#i', $raw );
		$parts      = wp_parse_url( $has_scheme ? $raw : '//' . $raw );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'irancheck_target', __( 'The target could not be understood.', 'irancheck' ) );
		}

		$host = strtolower( (string) $parts['host'] );
		$host = trim( $host, '[]' );
		if ( preg_match( '/[^\x20-\x7e]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			if ( is_string( $ascii ) && '' !== $ascii ) {
				$host = $ascii;
			}
		}

		$is_ip = (bool) filter_var( $host, FILTER_VALIDATE_IP );
		if ( ! $is_ip && ! preg_match( '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host ) ) {
			return new WP_Error( 'irancheck_target', __( 'The host name is not valid.', 'irancheck' ) );
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		if ( null !== $port_override && $port_override > 0 ) {
			$port = $port_override;
		}
		if ( null !== $port && ( $port < 1 || $port > 65535 ) ) {
			return new WP_Error( 'irancheck_target', __( 'The port must be between 1 and 65535.', 'irancheck' ) );
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host_p = filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? '[' . $host . ']' : $host;

		switch ( $type ) {
			case 'http':
				if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
					$scheme = 'https';
				}
				$path     = (string) ( $parts['path'] ?? '' );
				$path     = '' === $path ? '/' : $path;
				$query    = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
				$api_host = $scheme . '://' . $host_p . ( $port ? ':' . $port : '' ) . $path . $query;
				$display  = $api_host;
				break;

			case 'tcp':
			case 'udp':
				if ( null === $port ) {
					$port = 'https' === $scheme ? 443 : ( 'http' === $scheme ? 80 : ( 'udp' === $type ? 53 : 443 ) );
				}
				$api_host = $host_p . ':' . $port;
				$display  = $api_host;
				break;

			default: // ping, dns, traceroute.
				$api_host = $host_p;
				$display  = $host_p;
		}

		return array(
			'api_host' => $api_host,
			'display'  => $display,
			'host'     => $host,
			'port'     => $port,
			'scheme'   => $scheme,
		);
	}

	/**
	 * Whether a host may be checked by anonymous visitors (blocks private networks).
	 */
	public static function is_public_safe( string $host ): bool {
		$host = strtolower( $host );
		if ( 'localhost' === $host || str_ends_with( $host, '.localhost' ) || str_ends_with( $host, '.local' ) || str_ends_with( $host, '.internal' ) || str_ends_with( $host, '.lan' ) ) {
			return false;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return (bool) filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return str_contains( $host, '.' );
	}
}
