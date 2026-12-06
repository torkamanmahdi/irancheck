<?php
/**
 * Compares Iranian and foreign node results and produces a verdict.
 *
 * @package IranCheck
 */

namespace IranCheck\Engine;

use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

final class Analyzer {

	/**
	 * @param array<int, array<string, mixed>> $results Rows with region, status, time_ms, code, ip.
	 * @return array<string, mixed>
	 */
	public static function analyze( string $type, array $results, int $slow_threshold_ms ): array {
		$latency_types = array( 'http', 'tcp', 'ping' );
		foreach ( $results as &$r ) {
			if ( 'ok' === $r['status'] && in_array( $type, $latency_types, true ) && null !== $r['time_ms'] && $r['time_ms'] > $slow_threshold_ms ) {
				$r['status'] = 'slow';
			}
		}
		unset( $r );

		$iran  = self::stats( array_filter( $results, static fn( array $r ): bool => 'iran' === $r['region'] ) );
		$world = self::stats( array_filter( $results, static fn( array $r ): bool => 'world' === $r['region'] ) );
		$all   = self::stats( $results );

		// "Slow" only when a whole region is slow on average, or at least half of its nodes are.
		$region_slow = static fn( array $s ): bool => $s['success'] > 0 && ( ( null !== $s['avg_ms'] && $s['avg_ms'] > $slow_threshold_ms ) || $s['slow'] * 2 >= $s['success'] );
		$reasons     = array();
		$verdict     = self::verdict( $iran, $world, $all, $reasons, $region_slow( $iran ) || $region_slow( $world ) );

		// Operators (inside Iran) on which every node failed while others in Iran succeeded.
		$operators_down = self::operators_down( $results );
		if ( $operators_down && in_array( $verdict, array( Verdicts::PARTIAL, Verdicts::OK, Verdicts::SLOW ), true ) ) {
			/* translators: %s: list of operator names */
			$reasons[] = sprintf( __( 'Unreachable on: %s.', 'irancheck' ), implode( '، ', $operators_down ) );
			$verdict   = Verdicts::PARTIAL;
		}

		$ips          = array_values( array_unique( array_filter( array_column( $results, 'ip' ), static fn( $ip ): bool => '' !== (string) $ip && ! Normalizer::is_censor_ip( (string) $ip ) ) ) );
		$dns_mismatch = count( $ips ) > 1 && 'dns' !== $type;
		if ( $dns_mismatch ) {
			/* translators: %s: list of IP addresses */
			$reasons[] = sprintf( __( 'Different IPs per node: %s (CDN, split DNS or tampering).', 'irancheck' ), implode( ', ', $ips ) );
		}

		return array(
			'verdict'      => $verdict,
			'iran'         => $iran,
			'world'        => $world,
			'all'          => $all,
			'reasons'      => $reasons,
			'dns_mismatch' => $dns_mismatch,
			'confirmed'    => $iran['censored'] > 0,
			'operators_down' => $operators_down,
			'ips'          => $ips,
			'ok'           => in_array( $verdict, array( Verdicts::OK, Verdicts::SLOW, Verdicts::PARTIAL ), true ),
			'iran_ok'      => $iran['total'] ? $iran['success_ratio'] >= 0.5 : null,
			'world_ok'     => $world['total'] ? $world['success_ratio'] >= 0.5 : null,
			'results'      => $results,
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $results
	 * @return string[]
	 */
	private static function operators_down( array $results ): array {
		$by = array();
		foreach ( $results as $r ) {
			if ( 'iran' !== $r['region'] || 'pending' === $r['status'] ) {
				continue;
			}
			$name = \IranCheck\Api\Nodes::operator( (string) ( $r['asn'] ?? '' ) ) ?: (string) ( $r['asn'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$by[ $name ] ??= array( 0, 0 );
			$by[ $name ][0]++;
			if ( in_array( $r['status'], array( 'ok', 'slow' ), true ) ) {
				$by[ $name ][1]++;
			}
		}
		$down = array_keys( array_filter( $by, static fn( array $c ): bool => 0 === $c[1] ) );
		$up   = array_filter( $by, static fn( array $c ): bool => $c[1] > 0 );
		return $up ? $down : array();
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<string, mixed>
	 */
	public static function stats( array $rows ): array {
		$s = array(
			'total'         => 0,
			'pending'       => 0,
			'ok'            => 0,
			'slow'          => 0,
			'timeout'       => 0,
			'blocked'       => 0,
			'censored'      => 0,
			'error'         => 0,
			'success'       => 0,
			'failed'        => 0,
			'success_ratio' => 0.0,
			'avg_ms'        => null,
			'min_ms'        => null,
			'max_ms'        => null,
			'codes'         => array(),
		);
		$times = array();
		foreach ( $rows as $r ) {
			$s['total']++;
			$st = (string) $r['status'];
			if ( isset( $s[ $st ] ) ) {
				$s[ $st ]++;
			}
			if ( in_array( $st, array( 'ok', 'slow' ), true ) ) {
				$s['success']++;
				if ( null !== $r['time_ms'] ) {
					$times[] = (int) $r['time_ms'];
				}
			} elseif ( 'pending' !== $st ) {
				$s['failed']++;
			}
			if ( '' !== (string) $r['code'] ) {
				$s['codes'][ (string) $r['code'] ] = ( $s['codes'][ (string) $r['code'] ] ?? 0 ) + 1;
			}
		}
		$decided            = $s['total'] - $s['pending'];
		$s['success_ratio'] = $decided > 0 ? $s['success'] / $decided : 0.0;
		if ( $times ) {
			$s['avg_ms'] = (int) round( array_sum( $times ) / count( $times ) );
			$s['min_ms'] = min( $times );
			$s['max_ms'] = max( $times );
		}
		return $s;
	}

	/**
	 * @param array<string, mixed> $i Iran stats.
	 * @param array<string, mixed> $w World stats.
	 * @param array<string, mixed> $a All stats.
	 * @param string[]             $reasons Filled with explanations.
	 */
	private static function verdict( array $i, array $w, array $a, array &$reasons, bool $slow ): string {
		if ( 0 === $a['total'] ) {
			return Verdicts::UNKNOWN;
		}
		if ( $a['pending'] === $a['total'] ) {
			return Verdicts::PENDING;
		}

		$i_has  = $i['total'] > $i['pending'];
		$w_ok   = $w['total'] > $w['pending'] && $w['success_ratio'] >= 0.5;

		// Iranian DNS pointing at the national filtering server is proof, not a guess.
		if ( $i['censored'] > 0 && $i['censored'] * 2 >= $i['total'] - $i['pending'] && ( $w_ok || $w['total'] === 0 ) ) {
			$reasons[] = __( 'Resolves to the filtering server (10.10.34.x) in Iran: filtered.', 'irancheck' );
			return Verdicts::FILTERED;
		}
		$w_has  = $w['total'] > $w['pending'];
		$i_fine = $i_has && $i['success_ratio'] >= 0.5;
		$w_fine = $w_has && $w['success_ratio'] >= 0.5;

		if ( $i_has && $w_has ) {
			if ( $i_fine && $w_fine ) {
				if ( $a['failed'] > 0 ) {
					/* translators: %d: number of failed nodes */
					$reasons[] = sprintf( _n( '%d node could not reach the target while the rest succeeded.', '%d nodes could not reach the target while the rest succeeded.', $a['failed'], 'irancheck' ), $a['failed'] );
					return Verdicts::PARTIAL;
				}
				if ( $slow ) {
					$reasons[] = __( 'Reachable everywhere, but slow.', 'irancheck' );
					return Verdicts::SLOW;
				}
				if ( $i['slow'] > 0 || $w['slow'] > 0 ) {
					/* translators: %d: number of slow nodes */
					$reasons[] = sprintf( _n( 'Every node received a valid answer; %d node was slower than the threshold.', 'Every node received a valid answer; %d nodes were slower than the threshold.', $i['slow'] + $w['slow'], 'irancheck' ), $i['slow'] + $w['slow'] );
					return Verdicts::OK;
				}
				$reasons[] = __( 'Reachable from every node.', 'irancheck' );
				return Verdicts::OK;
			}
			if ( ! $i_fine && $w_fine ) {
				if ( $i['blocked'] >= max( 1, $i['timeout'] + $i['error'] ) ) {
					$reasons[] = __( '403/451 from Iran, OK from abroad: Iranian IPs are blocked by the server or its CDN.', 'irancheck' );
					return Verdicts::BLOCKED_IRAN;
				}
				$reasons[] = __( 'Times out or resets in Iran, OK from abroad: likely filtered.', 'irancheck' );
				return Verdicts::FILTERED;
			}
			if ( $i_fine && ! $w_fine ) {
				if ( $w['blocked'] > 0 ) {
					$reasons[] = __( '403/451 from abroad, OK from Iran: visitors outside Iran are blocked.', 'irancheck' );
				} else {
					$reasons[] = __( 'Unreachable from abroad, OK from Iran: international traffic is dropped.', 'irancheck' );
				}
				return Verdicts::BLOCKED_WORLD;
			}
			$reasons[] = __( 'Unreachable from Iran and abroad: the server is down.', 'irancheck' );
			return Verdicts::DOWN;
		}

		// Only one region was tested.
		$s = $i_has ? $i : $w;
		if ( $s['success_ratio'] >= 0.5 ) {
			if ( $s['failed'] > 0 ) {
				return Verdicts::PARTIAL;
			}
			return $slow ? Verdicts::SLOW : Verdicts::OK;
		}
		if ( $i_has ) {
			if ( $s['blocked'] >= max( 1, $s['timeout'] + $s['error'] ) ) {
				$reasons[] = __( '403/451 from Iran: Iranian visitors are likely blocked.', 'irancheck' );
				return Verdicts::BLOCKED_IRAN;
			}
			if ( $s['timeout'] >= max( 1, $s['error'] ) ) {
				$reasons[] = __( 'Most Iranian nodes time out: filtering or downtime. Compare with abroad to tell.', 'irancheck' );
				return Verdicts::FILTERED;
			}
		}
		$reasons[] = __( 'The selected nodes could not reach the target.', 'irancheck' );
		return Verdicts::DOWN;
	}
}
