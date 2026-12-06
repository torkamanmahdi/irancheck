<?php
/**
 * Server-rendered SVG latency chart (daily averages, Iran vs abroad).
 *
 * @package IranCheck
 */

namespace IranCheck\Admin;

use IranCheck\Helpers\Format;

defined( 'ABSPATH' ) || exit;

final class Chart {

	private const W   = 1000;
	private const H   = 220;
	private const PAD = array(
		't' => 10,
		'r' => 12,
		'b' => 22,
		'l' => 44,
	);

	/**
	 * @param array<int, array{day:string, iran:int|null, world:int|null}> $series
	 */
	public static function latency( array $series ): string {
		$values = array();
		foreach ( $series as $p ) {
			foreach ( array( 'iran', 'world' ) as $k ) {
				if ( null !== $p[ $k ] ) {
					$values[] = (int) $p[ $k ];
				}
			}
		}
		if ( ! $values ) {
			return '<p class="irc-muted">' . esc_html__( 'No data yet.', 'irancheck' ) . '</p>';
		}

		$max   = self::nice( max( $values ) );
		$n     = max( 1, count( $series ) - 1 );
		$pw    = self::W - self::PAD['l'] - self::PAD['r'];
		$ph    = self::H - self::PAD['t'] - self::PAD['b'];
		$x     = static fn( int $i ): float => round( self::PAD['l'] + $pw * $i / $n, 1 );
		$y     = static fn( int $v ): float => round( self::PAD['t'] + $ph - $ph * $v / $max, 1 );
		$names = array(
			'iran'  => __( 'Iran', 'irancheck' ),
			'world' => __( 'Abroad', 'irancheck' ),
		);

		$svg = '<svg class="irc-chart" viewBox="0 0 ' . self::W . ' ' . self::H . '" role="img" aria-label="' . esc_attr__( 'Average latency per day', 'irancheck' ) . '">';

		// Recessive grid: 0, half, max.
		foreach ( array( 0, $max / 2, $max ) as $g ) {
			$gy   = $y( (int) $g );
			$svg .= '<line class="irc-gridline" x1="' . self::PAD['l'] . '" y1="' . $gy . '" x2="' . ( self::W - self::PAD['r'] ) . '" y2="' . $gy . '"></line>';
			$svg .= '<text class="irc-axis" x="' . ( self::PAD['l'] - 6 ) . '" y="' . ( $gy + 4 ) . '" text-anchor="end">' . esc_html( Format::digits( (string) (int) $g ) ) . '</text>';
		}
		// First and last day.
		$first = $series[0]['day'] ?? '';
		$last  = $series[ count( $series ) - 1 ]['day'] ?? '';
		// Dates may be Persian: lay them out right-to-left, so the anchors swap.
		$rtl   = is_rtl();
		$dir   = $rtl ? ' direction="rtl"' : '';
		$svg  .= '<text class="irc-axis" x="' . self::PAD['l'] . '" y="' . ( self::H - 4 ) . '" text-anchor="' . ( $rtl ? 'end' : 'start' ) . '"' . $dir . '>' . esc_html( Format::datetime( $first . ' 12:00:00', 'date' ) ) . '</text>';
		$svg  .= '<text class="irc-axis" x="' . ( self::W - self::PAD['r'] ) . '" y="' . ( self::H - 4 ) . '" text-anchor="' . ( $rtl ? 'start' : 'end' ) . '"' . $dir . '>' . esc_html( Format::datetime( $last . ' 12:00:00', 'date' ) ) . '</text>';

		foreach ( array( 'iran', 'world' ) as $k ) {
			$segments = array();
			$current  = array();
			foreach ( $series as $i => $p ) {
				if ( null === $p[ $k ] ) {
					if ( $current ) {
						$segments[] = $current;
					}
					$current = array();
					continue;
				}
				$current[] = $x( $i ) . ',' . $y( (int) $p[ $k ] );
			}
			if ( $current ) {
				$segments[] = $current;
			}
			foreach ( $segments as $seg ) {
				$svg .= '<polyline class="irc-line irc-line-' . $k . '" points="' . esc_attr( implode( ' ', $seg ) ) . '"></polyline>';
			}
			// Hover targets larger than the mark, each with a native tooltip.
			foreach ( $series as $i => $p ) {
				if ( null === $p[ $k ] ) {
					continue;
				}
				$tip  = $names[ $k ] . ' · ' . Format::datetime( $p['day'] . ' 12:00:00', 'date' ) . ' · ' . Format::ms( (int) $p[ $k ] );
				$svg .= '<g class="irc-pt"><circle class="irc-hit" cx="' . $x( $i ) . '" cy="' . $y( (int) $p[ $k ] ) . '" r="8"></circle><circle class="irc-mark irc-mark-' . $k . '" cx="' . $x( $i ) . '" cy="' . $y( (int) $p[ $k ] ) . '" r="3"></circle><title>' . esc_html( $tip ) . '</title></g>';
			}
		}
		$svg .= '</svg>';

		$legend = '<div class="irc-legend"><span><i class="irc-key irc-key-iran"></i>' . esc_html( $names['iran'] ) . '</span><span><i class="irc-key irc-key-world"></i>' . esc_html( $names['world'] ) . '</span><span class="irc-muted">' . esc_html__( 'ms, daily average', 'irancheck' ) . '</span></div>';

		return $legend . $svg;
	}

	/**
	 * Round an axis maximum up to 1, 2, 2.5 or 5 × 10ⁿ.
	 */
	private static function nice( int $v ): int {
		$v   = max( 10, $v );
		$exp = 10 ** (int) floor( log10( $v ) );
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
			if ( $v <= $m * $exp ) {
				return (int) ( $m * $exp );
			}
		}
		return 10 * $exp;
	}
}
