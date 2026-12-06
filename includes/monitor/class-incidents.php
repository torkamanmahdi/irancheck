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
	 * @param array<string, mixed> $check   Finished check with analysis.
	 */
	public function evaluate( array $monitor, array $check ): void {
		$now      = Format::now();
		$verdict  = (string) $check['verdict'];
		$status   = Verdicts::monitor_status_for( $verdict );
		$analysis = (array) ( $check['analysis'] ?? array() );
		$failed   = 'down' === $status || ( 'warn' === $status && $this->settings->get( 'alerts.on_degraded', false ) );
		$streak   = $failed ? (int) $monitor['consecutive_failures'] + 1 : 0;
		$ok_run   = $failed ? 0 : (int) ( $monitor['consecutive_ok'] ?? 0 ) + 1;

		Monitors::update(
			(int) $monitor['id'],
			array(
				'status'               => $status,
				'status_iran'          => self::region_status( $analysis['iran_ok'] ?? null ),
				'status_world'         => self::region_status( $analysis['world_ok'] ?? null ),
				'verdict'              => $verdict,
				'consecutive_failures' => $streak,
				'consecutive_ok'       => min( 65535, $ok_run ),
				'last_check_id'        => (int) $check['id'],
			)
		);

		$open      = IncidentsRepo::open_for( (int) $monitor['id'] );
		$threshold = max( 1, (int) $this->settings->get( 'general.failures_before_alert', 3 ) );
		$recovery  = max( 1, (int) $this->settings->get( 'general.successes_before_recovery', 1 ) );
		$quiet     = self::in_maintenance( $monitor );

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
				$incident = IncidentsRepo::open_for( (int) $monitor['id'] ) ?? array(
					'id'         => $id,
					'started_at' => $now,
				);
				$sent     = $quiet ? array() : $this->notifier->notify( 'down', $monitor, $check, $incident );
				IncidentsRepo::update( $id, array( 'notified' => implode( ',', $sent ) ) );
				do_action( 'irancheck_incident_opened', $id, $monitor, $check );
			} elseif ( $open ) {
				$changed = (string) $open['verdict'] !== $verdict;
				IncidentsRepo::update(
					(int) $open['id'],
					array(
						'last_check_id' => (int) $check['id'],
						'verdict'       => $verdict,
					)
				);
				if ( ! $quiet && ( $changed || 'every' === (string) $this->settings->get( 'alerts.when', 'change' ) ) ) {
					$this->notifier->notify( $changed ? 'changed' : 'still_down', $monitor, $check, $open );
				}
			}
			return;
		}

		if ( $open && $ok_run >= $recovery ) {
			IncidentsRepo::update(
				(int) $open['id'],
				array(
					'status'        => 'resolved',
					'resolved_at'   => $now,
					'last_check_id' => (int) $check['id'],
				)
			);
			$sent = $quiet ? array() : $this->notifier->notify( 'recovered', $monitor, $check, $open );
			if ( $sent ) {
				IncidentsRepo::update( (int) $open['id'], array( 'notified' => implode( ',', array_unique( array_merge( (array) $open['notified'], $sent ) ) ) ) );
			}
			do_action( 'irancheck_incident_resolved', (int) $open['id'], $monitor, $check );
		}
	}

	/**
	 * Whether alerts for this monitor are muted by a maintenance window.
	 *
	 * @param array<string, mixed> $monitor
	 */
	public static function in_maintenance( array $monitor ): bool {
		return ! empty( $monitor['maintenance_until'] ) && strtotime( $monitor['maintenance_until'] . ' UTC' ) > time();
	}

	private static function region_status( mixed $ok ): string {
		if ( null === $ok ) {
			return 'unknown';
		}
		return $ok ? 'ok' : 'bad';
	}
}
