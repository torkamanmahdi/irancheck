<?php
/**
 * WP-Cron integration: runs due monitors, daily digest and cleanup.
 *
 * @package IranCheck
 */

namespace IranCheck\Monitor;

use IranCheck\Data\Checks;
use IranCheck\Data\Monitors;
use IranCheck\Engine\CheckEngine;
use IranCheck\Notify\Notifier;
use IranCheck\Settings;

defined( 'ABSPATH' ) || exit;

final class Scheduler {

	public const HOOK_RUN     = 'irancheck_run_monitors';
	public const HOOK_DIGEST  = 'irancheck_daily_digest';
	public const HOOK_CLEANUP = 'irancheck_cleanup';
	public const INTERVAL     = 'irancheck_minute';
	private const LOCK        = 'irancheck_run_lock';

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
		self::reschedule_digest();
	}

	public static function unschedule_events(): void {
		wp_clear_scheduled_hook( self::HOOK_RUN );
		wp_clear_scheduled_hook( self::HOOK_CLEANUP );
		wp_clear_scheduled_hook( self::HOOK_DIGEST );
		delete_transient( self::LOCK );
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
	 * Cron entry point: process due monitors within a time budget.
	 */
	public function run_due_monitors(): void {
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 55 );

		$deadline = microtime( true ) + 50;
		try {
			foreach ( Monitors::due( 10 ) as $monitor ) {
				if ( microtime( true ) > $deadline ) {
					break;
				}
				$this->run_monitor( $monitor, (int) min( 25, max( 8, $deadline - microtime( true ) ) ) );
			}
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Run one monitor now and apply the outcome.
	 *
	 * @param array<string, mixed> $monitor Monitor row.
	 * @return array<string, mixed>|null The finished check, or null when the API was unavailable.
	 */
	public function run_monitor( array $monitor, int $budget_seconds = 25 ): ?array {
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
		if ( is_wp_error( $check_id ) ) {
			$this->incidents->evaluate( $monitor, null );
			return null;
		}
		$check = $this->engine->run_blocking( $check_id, $budget_seconds );
		if ( is_wp_error( $check ) ) {
			$this->incidents->evaluate( $monitor, null );
			return null;
		}
		$this->incidents->evaluate( $monitor, $check );
		return $check;
	}

	public function cleanup(): void {
		Checks::cleanup( (int) $this->settings->get( 'advanced.history_days', 90 ) );
	}
}
