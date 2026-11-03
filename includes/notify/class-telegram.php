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

	protected string $api_base = 'https://api.telegram.org/bot';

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

	public function send( string $subject, string $message ): bool|WP_Error {
		$token   = (string) $this->settings->get( 'alerts.' . $this->key() . '.token', '' );
		$chat_id = (string) $this->settings->get( 'alerts.' . $this->key() . '.chat_id', '' );
		if ( '' === $token || '' === $chat_id ) {
			/* translators: %s: channel name */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%s is not configured.', 'irancheck' ), $this->label() ) );
		}
		$data = $this->post_json(
			$this->api_base . rawurlencode( $token ) . '/sendMessage',
			array(
				'chat_id'                  => $chat_id,
				'text'                     => $subject . "\n\n" . $message,
				'disable_web_page_preview' => true,
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['ok'] ) ) {
			$desc = isset( $data['description'] ) ? (string) $data['description'] : 'HTTP ' . (int) ( $data['_http'] ?? 0 );
			/* translators: 1: channel name, 2: error description */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%1$s rejected the message: %2$s', 'irancheck' ), $this->label(), $desc ) );
		}
		return true;
	}
}
