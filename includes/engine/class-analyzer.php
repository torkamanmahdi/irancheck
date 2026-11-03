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

		$ips          = array_values( array_unique( array_filter( array_column( $results, 'ip' ) ) ) );
		$dns_mismatch = count( $ips ) > 1 && 'dns' !== $type;
		if ( $dns_mismatch ) {
			/* translators: %s: list of IP addresses */
			$reasons[] = sprintf( __( 'Nodes resolved the target to different addresses: %s. This can mean a CDN, split DNS, or DNS tampering.', 'irancheck' ), implode( ', ', $ips ) );
		}

		return array(
			'verdict'      => $verdict,
			'iran'         => $iran,
			'world'        => $world,
			'all'          => $all,
			'reasons'      => $reasons,
			'dns_mismatch' => $dns_mismatch,
			'ips'          => $ips,
			'ok'           => in_array( $verdict, array( Verdicts::OK, Verdicts::SLOW, Verdicts::PARTIAL ), true ),
			'iran_ok'      => $iran['total'] ? $iran['success_ratio'] >= 0.5 : null,
			'world_ok'     => $world['total'] ? $world['success_ratio'] >= 0.5 : null,
			'results'      => $results,
		);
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
					$reasons[] = __( 'Every node received a valid answer, but responses are slower than the configured threshold.', 'irancheck' );
					return Verdicts::SLOW;
				}
				if ( $i['slow'] > 0 || $w['slow'] > 0 ) {
					/* translators: %d: number of slow nodes */
					$reasons[] = sprintf( _n( 'Every node received a valid answer; %d node was slower than the threshold.', 'Every node received a valid answer; %d nodes were slower than the threshold.', $i['slow'] + $w['slow'], 'irancheck' ), $i['slow'] + $w['slow'] );
					return Verdicts::OK;
				}
				$reasons[] = __( 'Every node received a valid answer within the expected time.', 'irancheck' );
				return Verdicts::OK;
			}
			if ( ! $i_fine && $w_fine ) {
				if ( $i['blocked'] >= max( 1, $i['timeout'] + $i['error'] ) ) {
					$reasons[] = __( 'Iranian nodes receive 403/451 (access denied) while foreign nodes get a normal answer. The server or its CDN most likely blocks Iranian IP ranges (sanction-style geo-blocking).', 'irancheck' );
					return Verdicts::BLOCKED_IRAN;
				}
				$reasons[] = __( 'Iranian nodes time out or get their connection reset while foreign nodes answer normally. This pattern usually means the target is filtered inside Iran.', 'irancheck' );
				return Verdicts::FILTERED;
			}
			if ( $i_fine && ! $w_fine ) {
				if ( $w['blocked'] > 0 ) {
					$reasons[] = __( 'Foreign nodes receive 403/451 while Iranian nodes get a normal answer. The server restricts visitors from outside Iran (geo-blocking). If this is unintended, review the country whitelist on your firewall or CDN.', 'irancheck' );
				} else {
					$reasons[] = __( 'Foreign nodes cannot connect while Iranian nodes can. The server may only be routed inside Iran, or international traffic is being dropped.', 'irancheck' );
				}
				return Verdicts::BLOCKED_WORLD;
			}
			$reasons[] = __( 'Neither Iranian nor foreign nodes could reach the target. The server itself appears to be down.', 'irancheck' );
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
				$reasons[] = __( 'Iranian nodes receive 403/451 (access denied). The target likely blocks Iranian visitors. Add foreign nodes to confirm.', 'irancheck' );
				return Verdicts::BLOCKED_IRAN;
			}
			if ( $s['timeout'] >= max( 1, $s['error'] ) ) {
				$reasons[] = __( 'Most Iranian nodes time out. This matches filtering, but without foreign nodes it cannot be told apart from downtime. Run a comparison check to confirm.', 'irancheck' );
				return Verdicts::FILTERED;
			}
		}
		$reasons[] = __( 'The selected nodes could not reach the target.', 'irancheck' );
		return Verdicts::DOWN;
	}
}
