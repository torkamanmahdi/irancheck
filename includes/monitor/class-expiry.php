<?php
/**
 * SSL certificate and domain registration expiry for monitored targets.
 *
 * Runs once a day from the server itself; check-host.net is not involved.
 *
 * @package IranCheck
 */

namespace IranCheck\Monitor;

use IranCheck\Data\Monitors;
use IranCheck\Engine\Target;
use IranCheck\Helpers\Format;
use IranCheck\Notify\Notifier;
use IranCheck\Settings;

defined( 'ABSPATH' ) || exit;

final class Expiry {

	public function __construct( private Settings $settings, private Notifier $notifier ) {}

	public function run(): void {
		$cache = array();
		foreach ( Monitors::all( array( 'limit' => 500 ) ) as $monitor ) {
			if ( ! $monitor['enabled'] ) {
				continue;
			}
			$this->check_monitor( $monitor, $cache );
		}
	}

	/**
	 * Refresh the expiry dates of one monitor and alert when they are close.
	 *
	 * @param array<string, mixed>               $monitor
	 * @param array<string, int|null>            $cache   Lookups shared within one run.
	 * @return array{ssl:int|null, domain:int|null} Unix timestamps.
	 */
	public function check_monitor( array $monitor, array &$cache = array() ): array {
		$t = Target::parse( (string) $monitor['target'], (string) $monitor['type'] );
		if ( is_wp_error( $t ) || filter_var( $t['host'], FILTER_VALIDATE_IP ) ) {
			return array(
				'ssl'    => null,
				'domain' => null,
			);
		}

		$ssl_port = null;
		if ( 'http' === $monitor['type'] && 'https' === $t['scheme'] ) {
			$ssl_port = $t['port'] ?: 443;
		} elseif ( 'tcp' === $monitor['type'] && in_array( (int) $t['port'], array( 443, 8443, 465, 993, 995 ), true ) ) {
			$ssl_port = (int) $t['port'];
		}

		$ssl = null;
		if ( $ssl_port ) {
			$key = 'ssl:' . $t['host'] . ':' . $ssl_port;
			$ssl = $cache[ $key ] ??= self::ssl_expiry( $t['host'], $ssl_port );
		}
		$domain = self::registrable_domain( $t['host'] );
		$dom    = null;
		if ( '' !== $domain ) {
			$key = 'dom:' . $domain;
			$dom = $cache[ $key ] ??= self::domain_expiry( $domain );
		}

		$notified = (string) $monitor['expiry_notified'];
		$days     = (int) $this->settings->get( 'alerts.expiry_days', 14 );
		if ( $days > 0 ) {
			foreach ( array( 'ssl' => $ssl, 'domain' => $dom ) as $kind => $ts ) {
				if ( null === $ts ) {
					continue;
				}
				$left  = (int) floor( ( $ts - time() ) / DAY_IN_SECONDS );
				$stage = self::stage( $left, $days );
				if ( null === $stage ) {
					continue;
				}
				$mark = $kind . ':' . gmdate( 'Ymd', $ts ) . ':' . $stage;
				if ( str_contains( $notified, $mark ) ) {
					continue;
				}
				$this->alert( $monitor, $kind, $ts, $left );
				$notified = trim( $notified . ' ' . $mark );
			}
		}

		Monitors::update(
			(int) $monitor['id'],
			array(
				// A failed lookup (timeout, rate limit) keeps the date we already know.
				'ssl_expires_at'    => $ssl ? gmdate( 'Y-m-d H:i:s', $ssl ) : ( $ssl_port ? ( $monitor['ssl_expires_at'] ?? null ) : null ),
				'domain_expires_at' => $dom ? gmdate( 'Y-m-d H:i:s', $dom ) : ( '' !== $domain ? ( $monitor['domain_expires_at'] ?? null ) : null ),
				'expiry_checked_at' => Format::now(),
				'expiry_notified'   => mb_substr( implode( ' ', array_slice( explode( ' ', $notified ), -4 ) ), 0, 64 ),
			)
		);

		return array(
			'ssl'    => $ssl,
			'domain' => $dom,
		);
	}

	/**
	 * Alert stage for the days left: the threshold, then 7, 3 and 1 day(s). Null when not due yet.
	 */
	private static function stage( int $left, int $threshold ): ?int {
		if ( $left > $threshold ) {
			return null;
		}
		foreach ( array( 1, 3, 7 ) as $s ) {
			if ( $left <= $s && $s <= $threshold ) {
				return $s;
			}
		}
		return $threshold;
	}

	/**
	 * @param array<string, mixed> $monitor
	 */
	private function alert( array $monitor, string $kind, int $ts, int $left ): void {
		$what = 'ssl' === $kind ? __( 'SSL certificate', 'irancheck' ) : __( 'Domain', 'irancheck' );
		if ( $left < 0 ) {
			/* translators: 1: "SSL certificate" or "Domain", 2: monitor name */
			$subject = sprintf( __( '⚠️ %1$s of %2$s has expired', 'irancheck' ), $what, $monitor['name'] );
		} else {
			/* translators: 1: "SSL certificate" or "Domain", 2: monitor name, 3: number of days */
			$subject = sprintf( __( '⚠️ %1$s of %2$s expires in %3$s days', 'irancheck' ), $what, $monitor['name'], Format::digits( (string) max( 0, $left ) ) );
		}
		$message = $monitor['target'] . "\n" . Format::datetime( $ts, 'date' );
		$this->notifier->send_all( $subject, $message, (array) $monitor['channels'], 'expiry', array( 'target' => (string) $monitor['target'] ) );
	}

	/**
	 * Certificate end date, as a Unix timestamp.
	 */
	public static function ssl_expiry( string $host, int $port = 443 ): ?int {
		if ( ! function_exists( 'openssl_x509_parse' ) || ! function_exists( 'stream_socket_client' ) ) {
			return null;
		}
		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
				),
			)
		);
		$errno  = 0;
		$errstr = '';
		$fp     = @stream_socket_client( 'ssl://' . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreachable hosts are expected.
		if ( ! $fp ) {
			return null;
		}
		$params = stream_context_get_params( $fp );
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$cert = $params['options']['ssl']['peer_certificate'] ?? null;
		if ( ! $cert ) {
			return null;
		}
		$info = openssl_x509_parse( $cert );
		return isset( $info['validTo_time_t'] ) ? (int) $info['validTo_time_t'] : null;
	}

	/**
	 * Registration end date: WHOIS of nic.ir for .ir domains, RDAP for the rest.
	 */
	public static function domain_expiry( string $domain ): ?int {
		if ( str_ends_with( $domain, '.ir' ) || str_ends_with( $domain, '.ایران' ) ) {
			return self::whois_ir( $domain );
		}
		$res = wp_remote_get(
			'https://rdap.org/domain/' . rawurlencode( $domain ),
			array(
				'timeout'     => 10,
				'redirection' => 5,
				'headers'     => array( 'Accept' => 'application/rdap+json, application/json' ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		foreach ( (array) ( $data['events'] ?? array() ) as $event ) {
			if ( 'expiration' === ( $event['eventAction'] ?? '' ) && ! empty( $event['eventDate'] ) ) {
				$ts = strtotime( (string) $event['eventDate'] );
				return $ts ?: null;
			}
		}
		return null;
	}

	private static function whois_ir( string $domain ): ?int {
		$errno  = 0;
		$errstr = '';
		$fp     = @fsockopen( 'whois.nic.ir', 43, $errno, $errstr, 10 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen
		if ( ! $fp ) {
			return null;
		}
		stream_set_timeout( $fp, 10 );
		fwrite( $fp, $domain . "\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$out = '';
		while ( ! feof( $fp ) && strlen( $out ) < 65536 ) {
			$chunk = fread( $fp, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$out .= $chunk;
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return self::parse_whois_date( $out );
	}

	/**
	 * Read the "expire-date" line; nic.ir may answer in the Gregorian or the Jalali calendar.
	 */
	public static function parse_whois_date( string $whois ): ?int {
		if ( ! preg_match( '/expire-date:\s*(\d{4})-(\d{1,2})-(\d{1,2})/i', Format::to_latin_digits( $whois ), $m ) ) {
			return null;
		}
		[ $y, $mo, $d ] = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		if ( $y < 1700 ) {
			[ $y, $mo, $d ] = Format::from_jalali( $y, $mo, $d );
		}
		return gmmktime( 0, 0, 0, $mo, $d, $y );
	}

	/**
	 * example.co.ir from www.shop.example.co.ir. Empty for IPs and single labels.
	 */
	public static function registrable_domain( string $host ): string {
		$labels = explode( '.', strtolower( trim( $host, '.' ) ) );
		$n      = count( $labels );
		if ( $n < 2 ) {
			return '';
		}
		$second = array( 'co', 'com', 'net', 'org', 'ac', 'gov', 'edu', 'id', 'sch' );
		$take   = ( $n >= 3 && 2 === strlen( $labels[ $n - 1 ] ) && in_array( $labels[ $n - 2 ], $second, true ) ) ? 3 : 2;
		return implode( '.', array_slice( $labels, -$take ) );
	}
}
