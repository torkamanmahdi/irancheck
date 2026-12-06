<?php
/**
 * Base class for notification channels.
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

use IranCheck\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

abstract class Channel {

	public function __construct( protected Settings $settings ) {}

	abstract public function key(): string;

	abstract public function label(): string;

	abstract public function enabled(): bool;

	/**
	 * @param array<string, mixed> $context Structured event data (used by the webhook channel).
	 * @return true|WP_Error
	 */
	abstract public function send( string $subject, string $message, array $context = array() ): bool|WP_Error;

	/**
	 * POST JSON and decode the answer.
	 *
	 * @param array<string, mixed> $body
	 * @param array<string, string> $headers
	 * @return array<string, mixed>|WP_Error
	 */
	protected function post_json( string $url, array $body, array $headers = array() ): array|WP_Error {
		$json     = (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => array_merge( array( 'Content-Type' => 'application/json; charset=utf-8' ), $headers ),
				'body'    => $json,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$data['_http'] = $code;
		return $data;
	}

	protected function get_json( string $url ): array|WP_Error {
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$data['_http'] = $code;
		return $data;
	}

	/**
	 * @return string[]
	 */
	protected function split_list( string $raw ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', $raw ) ?: array() ) ) );
	}
}
