<?php
/**
 * WP-Cron integration: runs due monitors, daily digest, expiry checks and cleanup.
 *
 * @package IranCheck
 */

namespace IranCheck\Monitor;

use IranCheck\Data\Checks;
use IranCheck\Data\Daily;
use IranCheck\Data\Monitors;
use IranCheck\Engine\CheckEngine;
use IranCheck\Helpers\Format;
use IranCheck\Notify\Notifier;
use IranCheck\Settings;

defined( 'ABSPATH' ) || exit;

final class Scheduler {

	public const HOOK_RUN     = 'irancheck_run_monitors';
	public const HOOK_DIGEST  = 'irancheck_daily_digest';
	public const HOOK_CLEANUP = 'irancheck_cleanup';
	public const HOOK_EXPIRY  = 'irancheck_expiry';
	public const INTERVAL     = 'irancheck_minute';
	private const LOCK        = 'irancheck_run_lock';

	/** Seconds one cron tick may spend waiting for node answers. */
	private const TICK_BUDGET = 25;

	public function __construct(
		private CheckEngine $engine,
		private Incidents $incidents,
		private Settings $settings,
		private Notifier $notifier
	) {}

	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::HOOK_RUN, array( $this, 'run_due_monitors' ) );
		add_action( self::HOOK_CLEANUP, array( $this, 'cleanup' ) );
		add_action( self::HOOK_EXPIRY, array( $this, 'check_expiry' ) );
		add_action( 'irancheck_check_completed', array( $this, 'on_check_completed' ), 10, 1 );
	}

	/**
	 * @param array<string, array<string, mixed>> $schedules
	 * @return array<string, array<string, mixed>>
	 */
	public function add_schedule( array $schedules ): array {
		return self::add_schedule_static( $schedules );
	}

	/**
	 * @param array<string, array<string, mixed>> $schedules
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_schedule_static( array $schedules ): array {
		$schedules[ self::INTERVAL ] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute (IranCheck)', 'irancheck' ),
		);
		return $schedules;
	}

	public static function schedule_events(): void {
		// On activation the plugin is loaded after plugins_loaded, so make sure the custom interval exists.
		add_filter( 'cron_schedules', array( self::class, 'add_schedule_static' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		if ( ! wp_next_scheduled( self::HOOK_RUN ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::INTERVAL, self::HOOK_RUN );
		}
		if ( ! wp_next_scheduled( self::HOOK_CLEANUP ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_CLEANUP );
		}
		if ( ! wp_next_scheduled( self::HOOK_EXPIRY ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'daily', self::HOOK_EXPIRY );
		}
		self::reschedule_digest();
	}

	public static function unschedule_events(): void {
		foreach ( array( self::HOOK_RUN, self::HOOK_CLEANUP, self::HOOK_DIGEST, self::HOOK_EXPIRY ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		delete_option( self::LOCK );
	}

	/**
	 * (Re)schedule the daily digest at the configured local time.
	 */
	public static function reschedule_digest(): void {
		wp_clear_scheduled_hook( self::HOOK_DIGEST );
		$settings = new Settings();
		if ( ! $settings->get( 'alerts.daily_digest', true ) ) {
			return;
		}
		$time = (string) $settings->get( 'alerts.digest_time', '08:00' );
		$next = new \DateTimeImmutable( 'today ' . $time, wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next = $next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'daily', self::HOOK_DIGEST );
	}

	/**
	 * Cron entry point.
	 *
	 * 1. Submit every due monitor at once (one API call each, no waiting).
	 * 2. Poll all running monitor checks together until they finish or the tick budget runs out.
	 *    Checks that are still running are picked up by the next tick.
	 */
	public function run_due_monitors(): void {
		if ( ! $this->lock() ) {
			return;
		}
		try {
			$deadline = microtime( true ) + self::TICK_BUDGET;
			foreach ( Monitors::due( 30 ) as $monitor ) {
				$this->submit( $monitor );
			}
			$this->poll_running( $deadline );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Run one monitor now and wait for the result (used by "Run now", the bot and WP-CLI).
	 *
	 * @param array<string, mixed> $monitor Monitor row.
	 * @return array<string, mixed>|null The finished check, or null when the API was unavailable.
	 */
	public function run_monitor( array $monitor, int $budget_seconds = 25 ): ?array {
		$check_id = $this->submit( $monitor );
		if ( ! $check_id ) {
			return null;
		}
		$check = $this->engine->run_blocking( $check_id, $budget_seconds );
		return is_wp_error( $check ) ? null : $check;
	}

	/**
	 * Applies a finished monitor check to its monitor (incidents and alerts).
	 */
	public function on_check_completed( int $check_id ): void {
		$row = Checks::find( $check_id );
		if ( ! $row || 'monitor' !== $row['source'] || ! $row['monitor_id'] ) {
			return;
		}
		$monitor = Monitors::find( (int) $row['monitor_id'] );
		$check   = $this->engine->get( $check_id );
		if ( $monitor && ! is_wp_error( $check ) ) {
			$this->incidents->evaluate( $monitor, $check );
		}
	}

	public function cleanup(): void {
		Checks::cleanup( (int) $this->settings->get( 'advanced.history_days', 90 ) );
		Daily::cleanup( 400 );
	}

	public function check_expiry(): void {
		( new Expiry( $this->settings, $this->notifier ) )->run();
	}

	/**
	 * @param array<string, mixed> $monitor
	 * @return int Check id, 0 on failure.
	 */
	private function submit( array $monitor ): int {
		$interval = max( 1, (int) $monitor['interval_min'] );
		Monitors::update(
			(int) $monitor['id'],
			array(
				'last_run_at' => Format::now(),
				'next_run_at' => gmdate( 'Y-m-d H:i:s', time() + $interval * MINUTE_IN_SECONDS ),
			)
		);
		$check_id = $this->engine->create(
			array(
				'target'     => $monitor['target'],
				'type'       => $monitor['type'],
				'mode'       => $monitor['mode'],
				'nodes'      => $monitor['nodes'],
				'source'     => 'monitor',
				'monitor_id' => (int) $monitor['id'],
			)
		);
		return is_wp_error( $check_id ) ? 0 : $check_id;
	}

	private function poll_running( float $deadline ): void {
		$interval = max( 2, (int) $this->settings->get( 'api.poll_interval', 2 ) );
		while ( true ) {
			$running = Checks::running_monitor_checks( 50 );
			if ( ! $running ) {
				return;
			}
			if ( microtime( true ) + $interval > $deadline ) {
				return;
			}
			sleep( $interval );
			foreach ( $running as $id ) {
				$this->engine->poll( $id );
			}
		}
	}

	/**
	 * Atomic lock: add_option() fails when the row already exists.
	 */
	private function lock(): bool {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK, 0 );
		if ( $since && $since < time() - 120 ) {
			delete_option( self::LOCK );
			return add_option( self::LOCK, time(), '', false );
		}
		return false;
	}
}
