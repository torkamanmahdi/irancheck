<?php
/**
 * Applies a finished check to its monitor and opens/resolves incidents.
 *
 * @package IranCheck
 */

namespace IranCheck\Monitor;

use IranCheck\Data\Incidents as IncidentsRepo;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;
use IranCheck\Notify\Notifier;
use IranCheck\Settings;

defined( 'ABSPATH' ) || exit;

final class Incidents {

	public function __construct( private Settings $settings, private Notifier $notifier ) {}

	/**
	 * @param array<string, mixed> $monitor Monitor row.
	 * @param array<string, mixed> $check   Check with analysis (may be a failed submission: pass null verdict).
	 */
	public function evaluate( array $monitor, ?array $check ): void {
		$now      = Format::now();
		$next_run = gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $monitor['interval_min'] ) * MINUTE_IN_SECONDS );

		if ( null === $check ) {
			// The API could not be reached; do not count it as an outage of the target.
			Monitors::update(
				(int) $monitor['id'],
				array(
					'last_run_at' => $now,
					'next_run_at' => $next_run,
				)
			);
			return;
		}

		$verdict  = (string) $check['verdict'];
		$status   = Verdicts::monitor_status_for( $verdict );
		$analysis = (array) ( $check['analysis'] ?? array() );
		$failed   = 'down' === $status;
		$streak   = $failed ? (int) $monitor['consecutive_failures'] + 1 : 0;

		Monitors::update(
			(int) $monitor['id'],
			array(
				'status'               => $status,
				'status_iran'          => self::region_status( $analysis['iran_ok'] ?? null ),
				'status_world'         => self::region_status( $analysis['world_ok'] ?? null ),
				'verdict'              => $verdict,
				'consecutive_failures' => $streak,
				'last_check_id'        => (int) $check['id'],
				'last_run_at'          => $now,
				'next_run_at'          => $next_run,
			)
		);
		$monitor['consecutive_failures'] = $streak;

		$open      = IncidentsRepo::open_for( (int) $monitor['id'] );
		$threshold = max( 1, (int) $this->settings->get( 'general.failures_before_alert', 3 ) );

		if ( $failed ) {
			if ( ! $open && $streak >= $threshold ) {
				$cause = implode( ' ', (array) ( $analysis['reasons'] ?? array() ) );
				$id    = IncidentsRepo::insert(
					array(
						'monitor_id'     => (int) $monitor['id'],
						'status'         => 'open',
						'verdict'        => $verdict,
						'started_at'     => $now,
						'cause'          => $cause,
						'first_check_id' => (int) $check['id'],
						'last_check_id'  => (int) $check['id'],
					)
				);
				$incident = array_merge( array( 'id' => $id, 'started_at' => $now ), IncidentsRepo::open_for( (int) $monitor['id'] ) ?? array() );
				$sent     = $this->notifier->notify( 'down', $monitor, $check, $incident );
				IncidentsRepo::update( $id, array( 'notified' => implode( ',', $sent ) ) );
				do_action( 'irancheck_incident_opened', $id, $monitor, $check );
			} elseif ( $open ) {
				IncidentsRepo::update(
					(int) $open['id'],
					array(
						'last_check_id' => (int) $check['id'],
						'verdict'       => $verdict,
					)
				);
				if ( 'every' === (string) $this->settings->get( 'alerts.when', 'change' ) ) {
					$this->notifier->notify( 'still_down', $monitor, $check, $open );
				}
			}
			return;
		}

		if ( $open ) {
			IncidentsRepo::update(
				(int) $open['id'],
				array(
					'status'        => 'resolved',
					'resolved_at'   => $now,
					'last_check_id' => (int) $check['id'],
				)
			);
			$sent = $this->notifier->notify( 'recovered', $monitor, $check, $open );
			if ( $sent ) {
				IncidentsRepo::update( (int) $open['id'], array( 'notified' => implode( ',', array_unique( array_merge( (array) $open['notified'], $sent ) ) ) ) );
			}
			do_action( 'irancheck_incident_resolved', (int) $open['id'], $monitor, $check );
		}
	}

	private static function region_status( mixed $ok ): string {
		if ( null === $ok ) {
			return 'unknown';
		}
		return $ok ? 'ok' : 'bad';
	}
}
