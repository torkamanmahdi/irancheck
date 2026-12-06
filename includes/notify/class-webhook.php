<?php
/**
 * Generic webhook channel: POSTs a JSON event, signed with HMAC-SHA256 when a secret is set.
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Webhook extends Channel {

	public function key(): string {
		return 'webhook';
	}

	public function label(): string {
		return __( 'Webhook', 'irancheck' );
	}

	public function enabled(): bool {
		return (bool) $this->settings->get( 'alerts.webhook.enabled', false ) && '' !== $this->url();
	}

	public function send( string $subject, string $message, array $context = array() ): bool|WP_Error {
		$url = $this->url();
		if ( '' === $url ) {
			return new WP_Error( 'irancheck_channel', __( 'No webhook address is configured.', 'irancheck' ) );
		}
		$payload = array_merge(
			array(
				'event'   => 'test',
				'subject' => $subject,
				'message' => $message,
				'site'    => home_url( '/' ),
				'time'    => gmdate( 'c' ),
			),
			$context
		);
		$body    = (string) wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$headers = array(
			'Content-Type' => 'application/json; charset=utf-8',
			'User-Agent'   => 'IranCheck/' . IRANCHECK_VERSION,
		);
		$secret  = (string) $this->settings->get( 'alerts.webhook.secret', '' );
		if ( '' !== $secret ) {
			$headers['X-IranCheck-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $secret );
		}
		$res = wp_safe_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code < 200 || $code >= 300 ) {
			/* translators: %d: HTTP status code */
			return new WP_Error( 'irancheck_channel', sprintf( __( 'The webhook answered with HTTP %d.', 'irancheck' ), $code ) );
		}
		return true;
	}

	private function url(): string {
		return trim( (string) $this->settings->get( 'alerts.webhook.url', '' ) );
	}
}
