<?php
/**
 * Formatting helpers: Jalali dates, Persian digits, durations.
 *
 * @package IranCheck
 */

namespace IranCheck\Helpers;

use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class Format {

	private const FA_DIGITS = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
	private const AR_DIGITS = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
	private const EN_DIGITS = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

	/**
	 * Whether the current locale is a Persian one.
	 */
	public static function is_persian_locale(): bool {
		return 0 === strpos( determine_locale(), 'fa' );
	}

	public static function use_persian_digits(): bool {
		$mode = (string) Plugin::instance()->settings()->get( 'general.digits', 'auto' );
		if ( 'fa' === $mode ) {
			return true;
		}
		if ( 'latin' === $mode ) {
			return false;
		}
		return self::is_persian_locale();
	}

	public static function use_jalali(): bool {
		$mode = (string) Plugin::instance()->settings()->get( 'general.calendar', 'auto' );
		if ( 'jalali' === $mode ) {
			return true;
		}
		if ( 'gregorian' === $mode ) {
			return false;
		}
		return self::is_persian_locale();
	}

	/**
	 * Convert Latin digits to Persian digits when enabled.
	 */
	public static function digits( string|int|float $value ): string {
		$value = (string) $value;
		if ( ! self::use_persian_digits() ) {
			return $value;
		}
		return str_replace( self::EN_DIGITS, self::FA_DIGITS, $value );
	}

	/**
	 * Always convert Persian/Arabic digits to Latin (for input parsing).
	 */
	public static function to_latin_digits( string $value ): string {
		return str_replace( self::AR_DIGITS, self::EN_DIGITS, str_replace( self::FA_DIGITS, self::EN_DIGITS, $value ) );
	}

	/**
	 * Format a number with locale-aware separators.
	 */
	public static function number( float|int $value, int $decimals = 0 ): string {
		if ( self::use_persian_digits() ) {
			return self::digits( number_format( $value, $decimals, '٫', '٬' ) );
		}
		return number_format_i18n( $value, $decimals );
	}

	/**
	 * Milliseconds, e.g. "42 ms".
	 */
	public static function ms( ?int $ms ): string {
		if ( null === $ms ) {
			return '—';
		}
		/* translators: %s: number of milliseconds */
		return sprintf( __( '%s ms', 'irancheck' ), self::number( $ms ) );
	}

	/**
	 * Percentage with up to two decimals, e.g. "99.94%".
	 */
	public static function percent( float $value ): string {
		$decimals = ( 100.0 === $value || 0.0 === $value ) ? 0 : 2;
		return self::number( $value, $decimals ) . ( self::use_persian_digits() ? '٪' : '%' );
	}

	/**
	 * Date/time in the site's time zone, Jalali when enabled.
	 *
	 * @param string|int|null $datetime MySQL datetime (UTC) or timestamp.
	 * @param string          $style    'full' (date + time), 'date', 'time' or 'short' (day month · time).
	 */
	public static function datetime( string|int|null $datetime, string $style = 'full' ): string {
		if ( null === $datetime || '' === $datetime || '0000-00-00 00:00:00' === $datetime ) {
			return '—';
		}
		$ts = is_int( $datetime ) ? $datetime : (int) strtotime( $datetime . ' UTC' );
		if ( $ts <= 0 ) {
			return '—';
		}
		$tz    = wp_timezone();
		$local = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
		$time  = $local->format( 'H:i' );

		if ( self::use_jalali() ) {
			[ $jy, $jm, $jd ] = self::to_jalali( (int) $local->format( 'Y' ), (int) $local->format( 'n' ), (int) $local->format( 'j' ) );
			$month            = self::jalali_month( $jm );
			$date             = sprintf( '%d %s %d', $jd, $month, $jy );
			$short            = sprintf( '%d %s', $jd, $month );
		} else {
			$date  = $local->format( 'j M Y' );
			$short = $local->format( 'j M' );
		}

		$out = match ( $style ) {
			'date'  => $date,
			'time'  => $time,
			'short' => $short . ' · ' . $time,
			default => $date . '، ' . $time,
		};
		return self::digits( $out );
	}

	/**
	 * "5 minutes ago" style string.
	 */
	public static function ago( string|int|null $datetime ): string {
		if ( null === $datetime || '' === $datetime ) {
			return __( 'never', 'irancheck' );
		}
		$ts = is_int( $datetime ) ? $datetime : (int) strtotime( $datetime . ' UTC' );
		if ( $ts <= 0 ) {
			return __( 'never', 'irancheck' );
		}
		/* translators: %s: human readable time difference */
		return self::digits( sprintf( __( '%s ago', 'irancheck' ), human_time_diff( $ts, time() ) ) );
	}

	/**
	 * Duration between two datetimes, e.g. "2 hours 12 minutes".
	 */
	public static function duration( int $seconds ): string {
		$seconds = max( 0, $seconds );
		if ( $seconds < 60 ) {
			/* translators: %s: seconds */
			return self::digits( sprintf( _n( '%s second', '%s seconds', $seconds, 'irancheck' ), $seconds ) );
		}
		$minutes = intdiv( $seconds, 60 );
		if ( $minutes < 60 ) {
			/* translators: %s: minutes */
			return self::digits( sprintf( _n( '%s minute', '%s minutes', $minutes, 'irancheck' ), $minutes ) );
		}
		$hours = intdiv( $minutes, 60 );
		$rem   = $minutes % 60;
		/* translators: %s: hours */
		$h = sprintf( _n( '%s hour', '%s hours', $hours, 'irancheck' ), $hours );
		if ( 0 === $rem ) {
			return self::digits( $h );
		}
		/* translators: %s: minutes */
		$m = sprintf( _n( '%s minute', '%s minutes', $rem, 'irancheck' ), $rem );
		/* translators: 1: hours part, 2: minutes part */
		return self::digits( sprintf( __( '%1$s and %2$s', 'irancheck' ), $h, $m ) );
	}

	/**
	 * Gregorian to Jalali conversion (Khayyam algorithm).
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	public static function to_jalali( int $gy, int $gm, int $gd ): array {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy   += intdiv( $days - 1, 365 );
			$days  = ( $days - 1 ) % 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	public static function jalali_month( int $m ): string {
		$months = array(
			1  => __( 'Farvardin', 'irancheck' ),
			2  => __( 'Ordibehesht', 'irancheck' ),
			3  => __( 'Khordad', 'irancheck' ),
			4  => __( 'Tir', 'irancheck' ),
			5  => __( 'Mordad', 'irancheck' ),
			6  => __( 'Shahrivar', 'irancheck' ),
			7  => __( 'Mehr', 'irancheck' ),
			8  => __( 'Aban', 'irancheck' ),
			9  => __( 'Azar', 'irancheck' ),
			10 => __( 'Dey', 'irancheck' ),
			11 => __( 'Bahman', 'irancheck' ),
			12 => __( 'Esfand', 'irancheck' ),
		);
		return $months[ $m ] ?? '';
	}

	/**
	 * Current UTC time as MySQL datetime.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Jalali (Solar Hijri) date to Gregorian.
	 *
	 * @return array{0:int,1:int,2:int} year, month, day
	 */
	public static function from_jalali( int $jy, int $jm, int $jd ): array {
		$jy  += 1595;
		$days = -355668 + ( 365 * $jy ) + ( intdiv( $jy, 33 ) * 8 ) + intdiv( ( $jy % 33 ) + 3, 4 ) + $jd + ( $jm < 7 ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
		$gy   = 400 * intdiv( $days, 146097 );
		$days = $days % 146097;
		if ( $days > 36524 ) {
			--$days;
			$gy  += 100 * intdiv( $days, 36524 );
			$days = $days % 36524;
			if ( $days >= 365 ) {
				++$days;
			}
		}
		$gy  += 4 * intdiv( $days, 1461 );
		$days = $days % 1461;
		if ( $days > 365 ) {
			$gy  += intdiv( $days - 1, 365 );
			$days = ( $days - 1 ) % 365;
		}
		$gd    = $days + 1;
		$leap  = ( 0 === $gy % 4 && 0 !== $gy % 100 ) || 0 === $gy % 400;
		$month = array( 0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		$gm    = 0;
		while ( $gm < 13 && $gd > $month[ $gm ] ) {
			$gd -= $month[ $gm ];
			++$gm;
		}
		return array( $gy, $gm, $gd );
	}

	/**
	 * Drop the host part of an IP address (last octet / last 80 bits) before storing it.
	 */
	public static function anonymize_ip( string $ip ): string {
		if ( '' === $ip ) {
			return '';
		}
		return function_exists( 'wp_privacy_anonymize_ip' ) ? (string) wp_privacy_anonymize_ip( $ip ) : $ip;
	}

	/**
	 * Mask a secret for display (keeps nothing of the original).
	 */
	public static function mask( string $secret ): string {
		return '' === $secret ? '' : str_repeat( '•', 16 );
	}
}
