<?php
/**
 * Built-in arithmetic captcha. No third-party service involved.
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

use IranCheck\Helpers\Format;

defined( 'ABSPATH' ) || exit;

final class Captcha {

	/**
	 * @return array{token:string, question:string}
	 */
	public static function issue(): array {
		$a     = wp_rand( 2, 9 );
		$b     = wp_rand( 1, 9 );
		$plus  = (bool) wp_rand( 0, 1 );
		$token = wp_generate_password( 20, false );
		$ans   = $plus ? $a + $b : $a + $b - $b; // subtraction keeps results positive: (a+b) - b.
		$left  = $plus ? $a : $a + $b;
		$right = $b;
		set_transient( 'irancheck_cap_' . $token, (string) $ans, 10 * MINUTE_IN_SECONDS );
		$question = sprintf( '%d %s %d = ?', $left, $plus ? '+' : '−', $right );
		return array(
			'token'    => $token,
			'question' => Format::digits( $question ),
		);
	}

	public static function verify( string $token, string $answer ): bool {
		$token = preg_replace( '/[^A-Za-z0-9]/', '', $token ) ?? '';
		if ( '' === $token ) {
			return false;
		}
		$expected = get_transient( 'irancheck_cap_' . $token );
		delete_transient( 'irancheck_cap_' . $token );
		if ( false === $expected ) {
			return false;
		}
		return trim( Format::to_latin_digits( $answer ) ) === (string) $expected;
	}
}
