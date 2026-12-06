<?php
/**
 * Builds alert messages and dispatches them to the enabled channels.
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;
use IranCheck\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Notifier {

	/** @var array<string, Channel>|null */
	private ?array $channels = null;

	public function __construct( private Settings $settings ) {}

	public function register(): void {
		add_action( 'irancheck_daily_digest', array( $this, 'send_digest' ) );
		add_action( 'irancheck_service_failing', array( $this, 'service_failing' ) );
		add_action( 'irancheck_service_restored', array( $this, 'service_restored' ) );
	}

	/**
	 * @return array<string, Channel>
	 */
	public function channels(): array {
		if ( null === $this->channels ) {
			$this->channels = array(
				'telegram' => new Telegram( $this->settings ),
				'bale'     => new Bale( $this->settings ),
				'sms'      => new Sms( $this->settings ),
				'email'    => new Email( $this->settings ),
				'webhook'  => new Webhook( $this->settings ),
			);
		}
		return $this->channels;
	}

	/**
	 * Keys of channels that are configured and switched on.
	 *
	 * @return string[]
	 */
	public function enabled_keys(): array {
		return array_keys( array_filter( $this->channels(), static fn( Channel $c ): bool => $c->enabled() ) );
	}

	/**
	 * Send a test message through one channel.
	 *
	 * @return true|WP_Error
	 */
	public function test( string $key ): bool|WP_Error {
		$channel = $this->channels()[ $key ] ?? null;
		if ( ! $channel ) {
			return new WP_Error( 'irancheck_channel', __( 'Unknown channel.', 'irancheck' ) );
		}
		return $channel->send(
			__( 'IranCheck test message', 'irancheck' ),
			sprintf(
				/* translators: 1: site name, 2: date/time */
				__( 'Alerts from %1$s are working. Sent at %2$s.', 'irancheck' ),
				wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ),
				Format::datetime( time() )
			)
		);
	}

	/**
	 * Notify about a monitor event.
	 *
	 * @param string               $event    down | still_down | recovered.
	 * @param array<string, mixed> $monitor  Monitor row.
	 * @param array<string, mixed> $check    Check with analysis.
	 * @param array<string, mixed> $incident Incident row.
	 * @return string[] Channels that accepted the message.
	 */
	public function notify( string $event, array $monitor, array $check, array $incident ): array {
		$verdict = (string) ( $check['verdict'] ?? Verdicts::UNKNOWN );
		if ( $this->in_quiet_hours() && Verdicts::DOWN !== $verdict && 'recovered' !== $event ) {
			return array();
		}

		[ $subject, $message ] = $this->compose( $event, $monitor, $check, $incident );

		$context = array(
			'event'   => $event,
			'target'  => (string) $monitor['target'],
			'monitor' => array(
				'id'   => (int) $monitor['id'],
				'name' => (string) $monitor['name'],
				'type' => (string) $monitor['type'],
			),
			'verdict' => $verdict,
			'iran_ok' => $check['analysis']['iran_ok'] ?? null,
			'world_ok' => $check['analysis']['world_ok'] ?? null,
			'reasons' => array_values( (array) ( $check['analysis']['reasons'] ?? array() ) ),
			'check_id' => (int) ( $check['id'] ?? 0 ),
		);
		$sent = $this->send_all( $subject, $message, (array) $monitor['channels'], $event, $context );

		/**
		 * Fires after an alert was dispatched.
		 *
		 * @param string               $event
		 * @param array<string, mixed> $monitor
		 * @param string[]             $sent
		 */
		do_action( 'irancheck_alert_sent', $event, $monitor, $sent );

		return $sent;
	}

	/**
	 * Send a message through the given channels (null = every enabled channel).
	 *
	 * @param string[]|null        $keys
	 * @param array<string, mixed> $context
	 * @return string[] Channels that accepted the message.
	 */
	public function send_all( string $subject, string $message, ?array $keys = null, string $event = 'info', array $context = array() ): array {
		$enabled = $this->enabled_keys();
		$wanted  = null === $keys ? $enabled : array_intersect( $keys, $enabled );
		$sent    = array();
		foreach ( $wanted as $key ) {
			$result = $this->channels()[ $key ]->send( $subject, $message, array_merge( array( 'event' => $event ), $context ) );
			if ( true === $result ) {
				$sent[] = $key;
			}
		}
		return $sent;
	}

	/**
	 * The check service has failed several times in a row: monitoring is effectively stopped.
	 *
	 * @param array<string, mixed> $health
	 */
	public function service_failing( array $health ): void {
		$this->send_all(
			__( '⚠️ IranCheck cannot reach the check service', 'irancheck' ),
			(string) $health['error'] . "\n" . __( 'Monitors are not being checked until the connection is back.', 'irancheck' ) . "\n" . admin_url( 'admin.php?page=irancheck-settings&tab=advanced' ),
			null,
			'service_down'
		);
	}

	/**
	 * @param array<string, mixed> $health
	 */
	public function service_restored( array $health ): void {
		$this->send_all(
			__( '✅ IranCheck is connected to the check service again', 'irancheck' ),
			/* translators: %s: duration */
			sprintf( __( 'Connection was lost for %s.', 'irancheck' ), Format::duration( max( 0, time() - (int) $health['since'] ) ) ),
			null,
			'service_up'
		);
	}

	/**
	 * @param array<string, mixed> $monitor
	 * @param array<string, mixed> $check
	 * @param array<string, mixed> $incident
	 * @return array{0:string,1:string}
	 */
	private function compose( string $event, array $monitor, array $check, array $incident ): array {
		$name    = (string) $monitor['name'];
		$target  = (string) $monitor['target'];
		$verdict = (string) ( $check['verdict'] ?? Verdicts::UNKNOWN );
		$a       = (array) ( $check['analysis'] ?? array() );
		$site    = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

		switch ( $event ) {
			case 'recovered':
				/* translators: %s: monitor name */
				$subject  = sprintf( __( '✅ %s is back', 'irancheck' ), $name );
				$start    = (int) strtotime( $incident['started_at'] . ' UTC' );
				$duration = Format::duration( time() - $start );
				/* translators: 1: target, 2: outage duration */
				$lead = sprintf( __( '%1$s is reachable again. The outage lasted %2$s.', 'irancheck' ), $target, $duration );
				break;
			case 'changed':
				/* translators: 1: monitor name, 2: verdict */
				$subject = sprintf( __( '🟠 %1$s changed: %2$s', 'irancheck' ), $name, Verdicts::short( $verdict ) );
				/* translators: 1: target, 2: verdict label */
				$lead = sprintf( __( '%1$s: %2$s', 'irancheck' ), $target, Verdicts::label( $verdict ) );
				break;
			case 'still_down':
				/* translators: 1: monitor name, 2: verdict */
				$subject = sprintf( __( '🔴 %1$s still failing: %2$s', 'irancheck' ), $name, Verdicts::short( $verdict ) );
				/* translators: 1: target, 2: verdict label */
				$lead = sprintf( __( '%1$s: %2$s', 'irancheck' ), $target, Verdicts::label( $verdict ) );
				break;
			default:
				/* translators: 1: monitor name, 2: verdict */
				$subject = sprintf( __( '🔴 %1$s: %2$s', 'irancheck' ), $name, Verdicts::short( $verdict ) );
				/* translators: 1: target, 2: verdict label */
				$lead = sprintf( __( '%1$s: %2$s', 'irancheck' ), $target, Verdicts::label( $verdict ) );
		}

		$lines   = array( $lead );
		$iran    = (array) ( $a['iran'] ?? array() );
		$world   = (array) ( $a['world'] ?? array() );
		if ( ! empty( $iran['total'] ) ) {
			/* translators: 1: successful nodes, 2: total nodes */
			$lines[] = sprintf( __( 'From Iran: %1$d of %2$d nodes OK', 'irancheck' ), (int) $iran['success'], (int) $iran['total'] );
		}
		if ( ! empty( $world['total'] ) ) {
			/* translators: 1: successful nodes, 2: total nodes */
			$lines[] = sprintf( __( 'From abroad: %1$d of %2$d nodes OK', 'irancheck' ), (int) $world['success'], (int) $world['total'] );
		}
		foreach ( (array) ( $a['reasons'] ?? array() ) as $reason ) {
			$lines[] = $reason;
		}
		$lines[] = '';
		$lines[] = Format::datetime( time() );
		$lines[] = admin_url( 'admin.php?page=irancheck-results&check=' . (int) $check['id'] );
		$lines[] = $site;

		return array( $subject, implode( "\n", $lines ) );
	}

	private function in_quiet_hours(): bool {
		if ( ! $this->settings->get( 'alerts.quiet_hours', false ) ) {
			return false;
		}
		$now  = (int) current_time( 'H' ) * 60 + (int) current_time( 'i' );
		$from = self::minutes( (string) $this->settings->get( 'alerts.quiet_from', '00:00' ) );
		$to   = self::minutes( (string) $this->settings->get( 'alerts.quiet_to', '07:00' ) );
		if ( $from === $to ) {
			return false;
		}
		if ( $from < $to ) {
			return $now >= $from && $now < $to;
		}
		return $now >= $from || $now < $to; // Crosses midnight.
	}

	private static function minutes( string $hm ): int {
		[ $h, $m ] = array_map( 'intval', explode( ':', $hm . ':0' ) );
		return $h * 60 + $m;
	}

	/**
	 * Daily summary of all monitors.
	 */
	public function send_digest(): void {
		if ( ! $this->settings->get( 'alerts.daily_digest', true ) ) {
			return;
		}
		$keys = $this->enabled_keys();
		if ( ! $keys ) {
			return;
		}
		$counts = Monitors::counts();
		$uptime = Monitors::global_uptime( 1 );
		$open   = Incidents::recent( 10, 'open' );

		/* translators: %s: site name */
		$subject = sprintf( __( 'Daily IranCheck summary for %s', 'irancheck' ), wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
		$lines   = array(
			/* translators: 1: healthy, 2: warning, 3: down, 4: paused */
			sprintf( __( 'Monitors: %1$d healthy, %2$d warning, %3$d down, %4$d paused', 'irancheck' ), $counts['ok'], $counts['warn'], $counts['down'], $counts['paused'] ),
			/* translators: %s: percentage */
			sprintf( __( 'Uptime in the last 24 hours: %s', 'irancheck' ), Format::percent( (float) $uptime['overall'] ) ),
		);
		if ( $open ) {
			$lines[] = '';
			$lines[] = __( 'Open incidents:', 'irancheck' );
			foreach ( $open as $i ) {
				$lines[] = '• ' . ( $i['monitor_name'] ?? '' ) . ' — ' . Verdicts::short( (string) $i['verdict'] ) . ' — ' . Format::datetime( $i['started_at'], 'short' );
			}
		} else {
			$lines[] = __( 'No open incidents.', 'irancheck' );
		}
		$lines[] = '';
		$lines[] = admin_url( 'admin.php?page=irancheck' );

		$message = implode( "\n", $lines );
		$this->send_all( $subject, $message, $keys, 'digest' );
	}
}
