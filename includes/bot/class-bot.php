<?php
/**
 * Interactive Bale / Telegram bot: answers commands sent to the alert bot.
 *
 * Commands: /status, /check <domain>, /incidents, /id, /help (Persian aliases too).
 * Only chats listed in the settings may use it; anyone else only gets their chat ID.
 *
 * @package IranCheck
 */

namespace IranCheck\Bot;

use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Presenter;
use IranCheck\Helpers\Verdicts;
use IranCheck\Notify\Telegram;
use IranCheck\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class Bot {

	public const HOOK_REPLY = 'irancheck_bot_reply';
	public const CHANNELS   = array( 'telegram', 'bale' );

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( self::HOOK_REPLY, array( $this, 'finish_check' ), 10, 3 );
	}

	public function routes(): void {
		register_rest_route(
			'irancheck/v1',
			'/bot/(?P<channel>telegram|bale)/(?P<secret>[A-Za-z0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'webhook' ),
					'permission_callback' => '__return_true', // Called by the Bale / Telegram servers; authenticated by the secret in the URL and the chat allow-list.
				),
			)
		);
	}

	/**
	 * Webhook entry point. Always answers 200 so the messenger does not retry.
	 */
	public function webhook( WP_REST_Request $request ): WP_REST_Response {
		$channel = (string) $request['channel'];
		$secret  = (string) $this->plugin->settings()->get( 'advanced.bot_secret', '' );
		if ( '' === $secret || ! hash_equals( $secret, (string) $request['secret'] ) || ! $this->plugin->settings()->get( 'alerts.' . $channel . '.commands', false ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}
		$update  = (array) $request->get_json_params();
		$message = (array) ( $update['message'] ?? $update['edited_message'] ?? array() );
		$chat_id = isset( $message['chat']['id'] ) ? (string) $message['chat']['id'] : '';
		$text    = trim( (string) ( $message['text'] ?? '' ) );
		if ( '' !== $chat_id && '' !== $text ) {
			$reply = $this->handle( $channel, $chat_id, $text );
			if ( '' !== $reply ) {
				$this->bot( $channel )->message( $chat_id, $reply );
			}
		}
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Turn a message into a reply (empty string = no reply).
	 */
	public function handle( string $channel, string $chat_id, string $text ): string {
		$text  = Format::to_latin_digits( $text );
		$parts = preg_split( '/\s+/u', $text, 2 ) ?: array( '' );
		$cmd   = mb_strtolower( preg_replace( '/@\S+$/', '', ltrim( $parts[0], '/' ) ) ?? '' );
		$arg   = trim( $parts[1] ?? '' );

		$aliases = array(
			'start'     => 'help',
			'help'      => 'help',
			'راهنما'    => 'help',
			'status'    => 'status',
			'وضعیت'     => 'status',
			'check'     => 'check',
			'چک'        => 'check',
			'بررسی'     => 'check',
			'incidents' => 'incidents',
			'رخدادها'   => 'incidents',
			'id'        => 'id',
		);
		$action = $aliases[ $cmd ] ?? '';
		// A bare domain is a check.
		if ( '' === $action && preg_match( '/^[^\s\/]+\.[^\s]+$/u', $text ) ) {
			$action = 'check';
			$arg    = $text;
		}

		if ( ! $this->allowed( $channel, $chat_id ) ) {
			if ( in_array( $action, array( 'help', 'id' ), true ) ) {
				/* translators: %s: chat ID */
				return sprintf( __( 'Your chat ID: %s', 'irancheck' ), $chat_id ) . "\n" . __( 'Add it to the allowed chats in IranCheck settings to use this bot.', 'irancheck' );
			}
			return '';
		}

		return match ( $action ) {
			'status'    => $this->status(),
			'check'     => $this->start_check( $channel, $chat_id, $arg ),
			'incidents' => $this->incidents(),
			/* translators: %s: chat ID */
			'id'        => sprintf( __( 'Your chat ID: %s', 'irancheck' ), $chat_id ),
			default     => $this->help(),
		};
	}

	private function help(): string {
		return implode(
			"\n",
			array(
				__( 'IranCheck commands:', 'irancheck' ),
				'/status — ' . __( 'state of all monitors', 'irancheck' ),
				'/check example.ir — ' . __( 'check a site from Iran and abroad', 'irancheck' ),
				'/incidents — ' . __( 'open incidents', 'irancheck' ),
				'/id — ' . __( 'show this chat ID', 'irancheck' ),
			)
		);
	}

	private function status(): string {
		$monitors = Monitors::all( array( 'limit' => 40 ) );
		if ( ! $monitors ) {
			return __( 'No monitors yet.', 'irancheck' );
		}
		$icons = array(
			'ok'      => '🟢',
			'warn'    => '🟡',
			'down'    => '🔴',
			'unknown' => '⚪',
		);
		$lines = array();
		foreach ( $monitors as $m ) {
			$state   = $m['enabled'] ? (string) $m['status'] : 'paused';
			$icon    = $m['enabled'] ? ( $icons[ $state ] ?? '⚪' ) : '⏸';
			$label   = $m['enabled'] ? Verdicts::short( (string) $m['verdict'] ) : __( 'Paused', 'irancheck' );
			$lines[] = $icon . ' ' . $m['name'] . ' — ' . $label;
		}
		return implode( "\n", $lines );
	}

	private function incidents(): string {
		$open = Incidents::recent( 20, 'open' );
		if ( ! $open ) {
			return '✅ ' . __( 'No open incidents.', 'irancheck' );
		}
		$lines = array();
		foreach ( $open as $i ) {
			$lines[] = '🔴 ' . ( $i['monitor_name'] ?? '' ) . ' — ' . Verdicts::short( (string) $i['verdict'] ) . ' — ' . Format::ago( $i['started_at'] );
		}
		return implode( "\n", $lines );
	}

	private function start_check( string $channel, string $chat_id, string $target ): string {
		if ( '' === $target ) {
			return __( 'Send a domain, e.g. /check example.ir', 'irancheck' );
		}
		$id = $this->plugin->engine()->create(
			array(
				'target' => $target,
				'type'   => 'http',
				'mode'   => 'compare',
				'source' => 'manual',
			)
		);
		if ( is_wp_error( $id ) ) {
			return '⚠️ ' . $id->get_error_message();
		}
		// Answer the webhook now; the result follows from a background cron run.
		wp_schedule_single_event( time(), self::HOOK_REPLY, array( $channel, $chat_id, $id ) );
		spawn_cron();
		/* translators: %s: target */
		return sprintf( __( '⏳ Checking %s …', 'irancheck' ), $target );
	}

	/**
	 * Cron: wait for a check started from the bot and send the result.
	 */
	public function finish_check( string $channel, string $chat_id, int $check_id ): void {
		$check = $this->plugin->engine()->run_blocking( $check_id, 40 );
		if ( is_wp_error( $check ) ) {
			$this->bot( $channel )->message( $chat_id, '⚠️ ' . $check->get_error_message() );
			return;
		}
		$this->bot( $channel )->message( $chat_id, self::summary( ( new Presenter( $this->plugin->nodes() ) )->check( $check ) ) );
	}

	/**
	 * Short plain-text summary of a finished check.
	 *
	 * @param array<string, mixed> $p Presenter::check() output.
	 */
	public static function summary( array $p ): string {
		$icon  = array(
			'ok'   => '🟢',
			'warn' => '🟡',
			'flt'  => '🟠',
			'bad'  => '🔴',
		)[ $p['tone'] ] ?? '⚪';
		$a     = $p['analysis'];
		$lines = array( $icon . ' ' . $p['target'], $p['verdict_label'] );
		if ( $a['iran']['total'] ) {
			$lines[] = __( 'Iran', 'irancheck' ) . ': ' . $a['iran']['ratio_label'] . ' · ' . $a['iran']['avg_human'];
		}
		if ( $a['world']['total'] ) {
			$lines[] = __( 'Abroad', 'irancheck' ) . ': ' . $a['world']['ratio_label'] . ' · ' . $a['world']['avg_human'];
		}
		foreach ( array_slice( $a['reasons'], 0, 2 ) as $r ) {
			$lines[] = $r;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Register (or remove) the webhook with the messenger.
	 *
	 * @return true|WP_Error
	 */
	public function connect( string $channel, bool $on = true ): bool|WP_Error {
		$bot = $this->bot( $channel );
		if ( '' === (string) $this->plugin->settings()->get( 'alerts.' . $channel . '.token', '' ) ) {
			/* translators: %s: channel name */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%s is not configured.', 'irancheck' ), $bot->label() ) );
		}
		$res = $on
			? $bot->call(
				'setWebhook',
				array(
					'url'             => $this->webhook_url( $channel ),
					'allowed_updates' => array( 'message' ),
				)
			)
			: $bot->call( 'deleteWebhook' );
		return is_wp_error( $res ) ? $res : true;
	}

	public function webhook_url( string $channel ): string {
		return rest_url( 'irancheck/v1/bot/' . $channel . '/' . (string) $this->plugin->settings()->get( 'advanced.bot_secret', '' ) );
	}

	private function allowed( string $channel, string $chat_id ): bool {
		$list = array_merge(
			array( (string) $this->plugin->settings()->get( 'alerts.' . $channel . '.chat_id', '' ) ),
			array_map( 'trim', explode( ',', (string) $this->plugin->settings()->get( 'alerts.' . $channel . '.allowed', '' ) ) )
		);
		return in_array( $chat_id, array_filter( $list ), true );
	}

	private function bot( string $channel ): Telegram {
		$bot = $this->plugin->notifier()->channels()[ $channel ] ?? null;
		return $bot instanceof Telegram ? $bot : $this->plugin->notifier()->channels()['telegram'];
	}
}
