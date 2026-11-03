<?php
/**
 * Single source of truth for verdict and status labels.
 *
 * @package IranCheck
 */

namespace IranCheck\Helpers;

defined( 'ABSPATH' ) || exit;

final class Verdicts {

	public const OK            = 'ok';
	public const SLOW          = 'slow';
	public const FILTERED      = 'filtered';       // Iranian nodes fail, world fine.
	public const BLOCKED_IRAN  = 'blocked_iran';   // Iranian nodes get 403/451, world fine (sanction / geo-block of Iran).
	public const BLOCKED_WORLD = 'blocked_world';  // World nodes get 403/451 or fail, Iran fine (server blocks foreign visitors).
	public const DOWN          = 'down';
	public const PARTIAL       = 'partial';
	public const PENDING       = 'pending';
	public const UNKNOWN       = 'unknown';

	/**
	 * @return array<string, array{label:string, short:string, tone:string}>
	 */
	public static function all(): array {
		return array(
			self::OK            => array(
				'label' => __( 'Reachable everywhere', 'irancheck' ),
				'short' => __( 'Reachable', 'irancheck' ),
				'tone'  => 'ok',
			),
			self::SLOW          => array(
				'label' => __( 'Reachable but slow', 'irancheck' ),
				'short' => __( 'Slow', 'irancheck' ),
				'tone'  => 'warn',
			),
			self::FILTERED      => array(
				'label' => __( 'Possibly filtered in Iran', 'irancheck' ),
				'short' => __( 'Possible filtering', 'irancheck' ),
				'tone'  => 'flt',
			),
			self::BLOCKED_IRAN  => array(
				'label' => __( 'Blocks visitors from Iran (sanction / geo-block)', 'irancheck' ),
				'short' => __( 'Blocks Iran', 'irancheck' ),
				'tone'  => 'bad',
			),
			self::BLOCKED_WORLD => array(
				'label' => __( 'Blocks visitors from outside Iran (geo-block)', 'irancheck' ),
				'short' => __( 'Blocks abroad', 'irancheck' ),
				'tone'  => 'bad',
			),
			self::DOWN          => array(
				'label' => __( 'Unreachable from everywhere', 'irancheck' ),
				'short' => __( 'Down', 'irancheck' ),
				'tone'  => 'bad',
			),
			self::PARTIAL       => array(
				'label' => __( 'Partially reachable', 'irancheck' ),
				'short' => __( 'Partial', 'irancheck' ),
				'tone'  => 'warn',
			),
			self::PENDING       => array(
				'label' => __( 'Check in progress', 'irancheck' ),
				'short' => __( 'Running', 'irancheck' ),
				'tone'  => 'mute',
			),
			self::UNKNOWN       => array(
				'label' => __( 'Not enough data', 'irancheck' ),
				'short' => __( 'Unknown', 'irancheck' ),
				'tone'  => 'mute',
			),
		);
	}

	public static function label( string $verdict ): string {
		return self::all()[ $verdict ]['label'] ?? self::all()[ self::UNKNOWN ]['label'];
	}

	public static function short( string $verdict ): string {
		return self::all()[ $verdict ]['short'] ?? self::all()[ self::UNKNOWN ]['short'];
	}

	public static function tone( string $verdict ): string {
		return self::all()[ $verdict ]['tone'] ?? 'mute';
	}

	/**
	 * Per-node result statuses.
	 *
	 * @return array<string, array{label:string, tone:string}>
	 */
	public static function statuses(): array {
		return array(
			'ok'      => array(
				'label' => __( 'OK', 'irancheck' ),
				'tone'  => 'ok',
			),
			'slow'    => array(
				'label' => __( 'Slow', 'irancheck' ),
				'tone'  => 'warn',
			),
			'timeout' => array(
				'label' => __( 'Timeout', 'irancheck' ),
				'tone'  => 'flt',
			),
			'blocked' => array(
				'label' => __( 'Blocked', 'irancheck' ),
				'tone'  => 'bad',
			),
			'error'   => array(
				'label' => __( 'Error', 'irancheck' ),
				'tone'  => 'bad',
			),
			'pending' => array(
				'label' => __( 'Waiting', 'irancheck' ),
				'tone'  => 'mute',
			),
		);
	}

	public static function status_label( string $status ): string {
		return self::statuses()[ $status ]['label'] ?? $status;
	}

	public static function status_tone( string $status ): string {
		return self::statuses()[ $status ]['tone'] ?? 'mute';
	}

	/**
	 * Monitor statuses (derived from verdicts).
	 *
	 * @return array<string, array{label:string, tone:string}>
	 */
	public static function monitor_statuses(): array {
		return array(
			'ok'      => array(
				'label' => __( 'Healthy', 'irancheck' ),
				'tone'  => 'ok',
			),
			'warn'    => array(
				'label' => __( 'Warning', 'irancheck' ),
				'tone'  => 'warn',
			),
			'down'    => array(
				'label' => __( 'Down', 'irancheck' ),
				'tone'  => 'bad',
			),
			'paused'  => array(
				'label' => __( 'Paused', 'irancheck' ),
				'tone'  => 'mute',
			),
			'unknown' => array(
				'label' => __( 'Not checked yet', 'irancheck' ),
				'tone'  => 'mute',
			),
		);
	}

	/**
	 * Map a check verdict to a monitor status bucket.
	 */
	public static function monitor_status_for( string $verdict ): string {
		return match ( $verdict ) {
			self::OK => 'ok',
			self::SLOW, self::PARTIAL => 'warn',
			self::FILTERED, self::BLOCKED_IRAN, self::BLOCKED_WORLD, self::DOWN => 'down',
			default => 'unknown',
		};
	}

	/**
	 * Check types.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array(
			'http'       => __( 'HTTP', 'irancheck' ),
			'ping'       => __( 'Ping', 'irancheck' ),
			'tcp'        => __( 'TCP', 'irancheck' ),
			'udp'        => __( 'UDP', 'irancheck' ),
			'dns'        => __( 'DNS', 'irancheck' ),
			'traceroute' => __( 'Traceroute', 'irancheck' ),
		);
	}

	/**
	 * Smart modes.
	 *
	 * @return array<string, array{label:string, description:string}>
	 */
	public static function modes(): array {
		return array(
			'compare'  => array(
				'label'       => __( 'Compare Iran and the world', 'irancheck' ),
				'description' => __( 'All Iranian nodes plus a few selected foreign ones. Detects filtering and geo-blocking automatically.', 'irancheck' ),
			),
			'filtered' => array(
				'label'       => __( 'Is it filtered in Iran?', 'irancheck' ),
				'description' => __( 'Iranian nodes only; measures timeouts and resets across every operator.', 'irancheck' ),
			),
			'sanction' => array(
				'label'       => __( 'Does it block Iranian visitors?', 'irancheck' ),
				'description' => __( 'Compares 403/451 responses and access-denied pages between Iran and abroad.', 'irancheck' ),
			),
			'custom'   => array(
				'label'       => __( 'Pick nodes manually', 'irancheck' ),
				'description' => __( 'Choose any of the available nodes yourself.', 'irancheck' ),
			),
		);
	}
}
