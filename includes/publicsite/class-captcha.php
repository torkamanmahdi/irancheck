<?php
/**
 * Built-in arithmetic captcha. No third-party service involved.
 *
 * Stateless: the token carries the expiry and an HMAC of the answer, so issuing a
 * question writes nothing to the database. A solved token is remembered until it
 * expires so it cannot be replayed.
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

use IranCheck\Helpers\Format;

defined( 'ABSPATH' ) || exit;

final class Captcha {

	private const TTL      = 600;
	private const MIN_TIME = 2;

	/**
	 * @return array{token:string, question:string}
	 */
	public static function issue(): array {
		$a     = wp_rand( 2, 9 );
		$b     = wp_rand( 1, 9 );
		$plus  = (bool) wp_rand( 0, 1 );
		$ans   = $plus ? $a + $b : $a; // subtraction keeps results positive: (a+b) - b.
		$left  = $plus ? $a : $a + $b;
		$now   = time();
		$nonce = wp_generate_password( 10, false );
		$token = $now . '.' . $nonce . '.' . self::sign( (string) $ans, $now, $nonce );
		return array(
			'token'    => $token,
			'question' => Format::digits( sprintf( '%d %s %d = ?', $left, $plus ? '+' : '−', $b ) ),
		);
	}

	public static function verify( string $token, string $answer ): bool {
		if ( ! preg_match( '/^(\d+)\.([A-Za-z0-9]+)\.([a-f0-9]{32})$/', $token, $m ) ) {
			return false;
		}
		$issued = (int) $m[1];
		$age    = time() - $issued;
		if ( $age < self::MIN_TIME || $age > self::TTL ) {
			return false;
		}
		$answer = trim( Format::to_latin_digits( $answer ) );
		if ( ! preg_match( '/^\d{1,2}$/', $answer ) || ! hash_equals( self::sign( $answer, $issued, $m[2] ), $m[3] ) ) {
			return false;
		}
		$used = 'irancheck_cap_' . $m[2];
		if ( get_transient( $used ) ) {
			return false;
		}
		set_transient( $used, 1, self::TTL );
		return true;
	}

	private static function sign( string $answer, int $issued, string $nonce ): string {
		return substr( hash_hmac( 'sha256', $answer . '|' . $issued . '|' . $nonce, wp_salt( 'nonce' ) ), 0, 32 );
	}
}
