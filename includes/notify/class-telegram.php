<?php
/**
 * Telegram bot channel.
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class Telegram extends Channel {

	public function key(): string {
		return 'telegram';
	}

	public function label(): string {
		return __( 'Telegram', 'irancheck' );
	}

	public function enabled(): bool {
		return (bool) $this->settings->get( 'alerts.' . $this->key() . '.enabled', false )
			&& '' !== (string) $this->settings->get( 'alerts.' . $this->key() . '.token', '' )
			&& '' !== (string) $this->settings->get( 'alerts.' . $this->key() . '.chat_id', '' );
	}

	/**
	 * Bot API base for this channel, e.g. https://api.telegram.org/bot<TOKEN>.
	 */
	public function api( string $method ): string {
		$base  = untrailingslashit( (string) $this->settings->get( 'alerts.' . $this->key() . '.api_base', '' ) ) ?: $this->default_base();
		$token = (string) $this->settings->get( 'alerts.' . $this->key() . '.token', '' );
		// Tokens look like 123456:ABC-def_ghi; keep the colon as is (the API expects it unencoded).
		return $base . '/bot' . preg_replace( '/[^A-Za-z0-9:_-]/', '', $token ) . '/' . $method;
	}

	protected function default_base(): string {
		return 'https://api.telegram.org';
	}

	/**
	 * Call a Bot API method.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>|WP_Error
	 */
	public function call( string $method, array $params = array() ): array|WP_Error {
		$data = $this->post_json( $this->api( $method ), $params );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['ok'] ) ) {
			$desc = isset( $data['description'] ) ? (string) $data['description'] : 'HTTP ' . (int) ( $data['_http'] ?? 0 );
			/* translators: 1: channel name, 2: error description */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%1$s rejected the message: %2$s', 'irancheck' ), $this->label(), $desc ) );
		}
		return $data;
	}

	/**
	 * Send a plain text message to any chat.
	 *
	 * @return true|WP_Error
	 */
	public function message( string $chat_id, string $text ): bool|WP_Error {
		$res = $this->call(
			'sendMessage',
			array(
				'chat_id'                  => $chat_id,
				'text'                     => mb_substr( $text, 0, 4000 ),
				'disable_web_page_preview' => true,
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	public function send( string $subject, string $message, array $context = array() ): bool|WP_Error {
		$token   = (string) $this->settings->get( 'alerts.' . $this->key() . '.token', '' );
		$chat_id = (string) $this->settings->get( 'alerts.' . $this->key() . '.chat_id', '' );
		if ( '' === $token || '' === $chat_id ) {
			/* translators: %s: channel name */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%s is not configured.', 'irancheck' ), $this->label() ) );
		}
		return $this->message( $chat_id, $subject . "\n\n" . $message );
	}
}
