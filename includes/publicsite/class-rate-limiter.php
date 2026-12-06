<?php
/**
 * Per-IP hourly rate limit for the public tool.
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class RateLimiter {

	/** Header holding the visitor IP behind a CDN / reverse proxy. */
	private const HEADERS = array(
		'cf'        => 'HTTP_CF_CONNECTING_IP',
		'arvan'     => 'HTTP_AR_REAL_IP',
		'real'      => 'HTTP_X_REAL_IP',
		'forwarded' => 'HTTP_X_FORWARDED_FOR',
	);

	/**
	 * Visitor IP. Behind Cloudflare, ArvanCloud or a reverse proxy every request comes from
	 * the proxy, so the configured header is read instead of REMOTE_ADDR.
	 */
	public static function client_ip(): string {
		$mode   = (string) Plugin::instance()->settings()->get( 'front.ip_header', 'remote' );
		$header = self::HEADERS[ $mode ] ?? '';
		if ( '' !== $header && ! empty( $_SERVER[ $header ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- checked by !empty() above.
			$ip  = trim( explode( ',', $raw )[0] );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	private static function key( string $ip ): string {
		return 'irancheck_rl_' . md5( $ip . wp_salt( 'nonce' ) . gmdate( 'YmdH' ) );
	}

	/**
	 * Whether the IP still has quota this hour.
	 */
	public static function allow( string $ip, int $limit ): bool {
		return (int) get_transient( self::key( $ip ) ) < $limit;
	}

	public static function hit( string $ip ): void {
		$key = self::key( $ip );
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}
}
