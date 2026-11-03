<?php
/**
 * Per-IP hourly rate limit for the public tool.
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

defined( 'ABSPATH' ) || exit;

final class RateLimiter {

	public static function client_ip(): string {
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
