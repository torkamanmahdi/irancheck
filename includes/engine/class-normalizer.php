<?php
/**
 * Turns raw check-host.net node results into a uniform shape.
 *
 * @package IranCheck
 */

namespace IranCheck\Engine;

defined( 'ABSPATH' ) || exit;

final class Normalizer {

	/**
	 * @param mixed $raw The node's entry in the check-result payload (null = not ready).
	 * @return array{status:string, code:string, message:string, time_ms:int|null, ip:string, detail:array<string, mixed>}|null Null when still pending.
	 */
	public static function normalize( string $type, mixed $raw ): ?array {
		if ( null === $raw ) {
			return null;
		}
		if ( ! is_array( $raw ) || array() === $raw || ( 1 === count( $raw ) && null === $raw[0] ) ) {
			return self::make( 'error', '', __( 'The node could not run the check.', 'irancheck' ) );
		}

		return match ( $type ) {
			'ping'       => self::ping( $raw ),
			'http'       => self::http( $raw ),
			'tcp'        => self::tcp( $raw ),
			'udp'        => self::udp( $raw ),
			'dns'        => self::dns( $raw ),
			'traceroute' => self::traceroute( $raw ),
			default      => self::make( 'error', '', __( 'Unknown check type.', 'irancheck' ) ),
		};
	}

	/**
	 * @param array<mixed> $raw [[ ["OK", 0.011, "ip"], ["TIMEOUT", 3.0], ... ]]
	 */
	private static function ping( array $raw ): array {
		$pings = is_array( $raw[0] ?? null ) ? $raw[0] : array();
		$sent  = 0;
		$ok    = 0;
		$times = array();
		$ip    = '';
		foreach ( $pings as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$sent++;
			if ( 'OK' === ( $p[0] ?? '' ) ) {
				$ok++;
				$times[] = (float) ( $p[1] ?? 0 ) * 1000;
			}
			if ( '' === $ip && ! empty( $p[2] ) && is_string( $p[2] ) ) {
				$ip = $p[2];
			}
		}
		if ( 0 === $sent ) {
			return self::make( 'error', '', __( 'No ping was sent.', 'irancheck' ) );
		}
		$detail = array(
			'sent'     => $sent,
			'received' => $ok,
			'loss'     => (int) round( 100 * ( $sent - $ok ) / $sent ),
			'min_ms'   => $times ? (int) round( min( $times ) ) : null,
			'max_ms'   => $times ? (int) round( max( $times ) ) : null,
		);
		if ( 0 === $ok ) {
			return self::make( 'timeout', '0/' . $sent, __( 'No reply (100% packet loss)', 'irancheck' ), null, $ip, $detail );
		}
		$avg = (int) round( array_sum( $times ) / count( $times ) );
		/* translators: 1: replies received, 2: pings sent */
		$msg = sprintf( __( '%1$d of %2$d replies', 'irancheck' ), $ok, $sent );
		if ( $ok < $sent ) {
			/* translators: %d: packet loss percentage */
			$msg .= ' · ' . sprintf( __( '%d%% loss', 'irancheck' ), $detail['loss'] );
		}
		return self::make( 'ok', $ok . '/' . $sent, $msg, $avg, $ip, $detail );
	}

	/**
	 * @param array<mixed> $raw [[success, time, message, code, ip]]
	 */
	private static function http( array $raw ): array {
		$r = is_array( $raw[0] ?? null ) ? $raw[0] : array();
		if ( ! $r ) {
			return self::make( 'error', '', __( 'Empty answer from the node.', 'irancheck' ) );
		}
		$success = (int) ( $r[0] ?? 0 );
		$ms      = isset( $r[1] ) ? (int) round( (float) $r[1] * 1000 ) : null;
		$message = (string) ( $r[2] ?? '' );
		$code    = (string) ( $r[3] ?? '' );
		$ip      = (string) ( $r[4] ?? '' );
		$detail  = array( 'reason' => $message );

		if ( 1 !== $success ) {
			$status = self::looks_like_timeout( $message ) ? 'timeout' : 'error';
			return self::make( $status, $code, $message ?: __( 'Connection failed', 'irancheck' ), $ms, $ip, $detail );
		}
		$c = (int) $code;
		if ( in_array( $c, array( 403, 451 ), true ) ) {
			return self::make( 'blocked', $code, $code . ' ' . $message, $ms, $ip, $detail );
		}
		if ( $c >= 500 ) {
			return self::make( 'error', $code, $code . ' ' . $message, $ms, $ip, $detail );
		}
		return self::make( 'ok', $code, $code . ' ' . $message, $ms, $ip, $detail );
	}

	/**
	 * @param array<mixed> $raw [{"address":"ip","time":0.05}] or [{"error":"..."}]
	 */
	private static function tcp( array $raw ): array {
		$r = is_array( $raw[0] ?? null ) ? $raw[0] : array();
		if ( isset( $r['error'] ) ) {
			$err    = (string) $r['error'];
			$status = self::looks_like_timeout( $err ) ? 'timeout' : 'error';
			return self::make( $status, '', $err );
		}
		$ms = isset( $r['time'] ) ? (int) round( (float) $r['time'] * 1000 ) : null;
		return self::make( 'ok', 'open', __( 'Connected', 'irancheck' ), $ms, (string) ( $r['address'] ?? '' ) );
	}

	/**
	 * @param array<mixed> $raw [{"address":"ip","timeout":1}] or [{"address":"ip","time":0.1}] or [{"error":"..."}]
	 */
	private static function udp( array $raw ): array {
		$r = is_array( $raw[0] ?? null ) ? $raw[0] : array();
		if ( isset( $r['error'] ) ) {
			return self::make( 'error', '', (string) $r['error'] );
		}
		$ip = (string) ( $r['address'] ?? '' );
		if ( ! empty( $r['timeout'] ) ) {
			return self::make( 'ok', 'open|filtered', __( 'No reply (port open or filtered)', 'irancheck' ), null, $ip );
		}
		$ms = isset( $r['time'] ) ? (int) round( (float) $r['time'] * 1000 ) : null;
		return self::make( 'ok', 'open', __( 'Reply received', 'irancheck' ), $ms, $ip );
	}

	/**
	 * @param array<mixed> $raw [{"A":[...],"AAAA":[...],"TTL":n}]
	 */
	private static function dns( array $raw ): array {
		$r    = is_array( $raw[0] ?? null ) ? $raw[0] : array();
		$a    = isset( $r['A'] ) && is_array( $r['A'] ) ? array_values( $r['A'] ) : array();
		$aaaa = isset( $r['AAAA'] ) && is_array( $r['AAAA'] ) ? array_values( $r['AAAA'] ) : array();
		$ttl  = isset( $r['TTL'] ) ? (int) $r['TTL'] : null;
		$all  = array_merge( $a, $aaaa );
		$det  = array(
			'A'    => $a,
			'AAAA' => $aaaa,
			'TTL'  => $ttl,
		);
		if ( ! $all ) {
			return self::make( 'error', 'NXDOMAIN', __( 'No records found', 'irancheck' ), null, '', $det );
		}
		foreach ( $a as $rec ) {
			if ( self::is_censor_ip( (string) $rec ) ) {
				return self::make( 'censored', 'DNS', __( 'Points to the Iranian filtering server', 'irancheck' ), null, (string) $rec, $det );
			}
		}
		return self::make( 'ok', count( $all ) . ' rec', implode( ', ', $all ), null, (string) ( $a[0] ?? $aaaa[0] ?? '' ), $det );
	}

	/**
	 * @param array<mixed> $raw [[ [ {host, query_times:[..]} ], ..., [ {} ] ]]
	 */
	private static function traceroute( array $raw ): array {
		$hops_raw = is_array( $raw[0] ?? null ) ? $raw[0] : array();
		$hops     = array();
		$last_ms  = null;
		$last_ip  = '';
		foreach ( $hops_raw as $i => $hop ) {
			$h     = is_array( $hop[0] ?? null ) ? $hop[0] : array();
			$host  = (string) ( $h['host'] ?? '' );
			$times = array();
			foreach ( (array) ( $h['query_times'] ?? array() ) as $t ) {
				if ( null !== $t && '' !== $t ) {
					$times[] = (float) $t;
				}
			}
			$avg = $times ? (int) round( array_sum( $times ) / count( $times ) ) : null;
			if ( '' !== $host ) {
				$last_ip = $host;
				$last_ms = $avg;
			}
			$hops[] = array(
				'n'    => $i + 1,
				'host' => $host,
				'ms'   => $avg,
			);
		}
		// Drop the trailing empty hop the API appends.
		while ( $hops && '' === end( $hops )['host'] && null === end( $hops )['ms'] ) {
			array_pop( $hops );
		}
		$count = count( $hops );
		if ( 0 === $count || '' === $last_ip ) {
			return self::make( 'timeout', '', __( 'No hop answered', 'irancheck' ), null, '', array( 'hops' => $hops ) );
		}
		/* translators: %d: number of hops */
		return self::make( 'ok', (string) $count, sprintf( _n( '%d hop', '%d hops', $count, 'irancheck' ), $count ), $last_ms, $last_ip, array( 'hops' => $hops ) );
	}

	/**
	 * Addresses of the national filtering servers (the "peyvandha" block page).
	 */
	public static function is_censor_ip( string $ip ): bool {
		return str_starts_with( $ip, '10.10.34.' );
	}

	private static function looks_like_timeout( string $message ): bool {
		return (bool) preg_match( '/timed? ?out|timeout|reset by peer|no route/i', $message );
	}

	/**
	 * @param array<string, mixed> $detail
	 * @return array{status:string, code:string, message:string, time_ms:int|null, ip:string, detail:array<string, mixed>}
	 */
	private static function make( string $status, string $code, string $message, ?int $time_ms = null, string $ip = '', array $detail = array() ): array {
		if ( 'censored' !== $status && self::is_censor_ip( $ip ) ) {
			$status  = 'censored';
			$message = __( 'Answered by the Iranian filtering server', 'irancheck' ) . ( '' !== $message ? ' · ' . $message : '' );
		}
		return array(
			'status'  => $status,
			'code'    => mb_substr( $code, 0, 16 ),
			'message' => mb_substr( $message, 0, 250 ),
			'time_ms' => $time_ms,
			'ip'      => mb_substr( $ip, 0, 45 ),
			'detail'  => $detail,
		);
	}
}
