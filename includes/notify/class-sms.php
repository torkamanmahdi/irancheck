<?php
/**
 * SMS channel through Iranian gateways (Kavenegar, Melipayamak).
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Sms extends Channel {

	public function key(): string {
		return 'sms';
	}

	public function label(): string {
		return __( 'SMS', 'irancheck' );
	}

	public function enabled(): bool {
		if ( ! $this->settings->get( 'alerts.sms.enabled', false ) || ! $this->recipients() ) {
			return false;
		}
		if ( 'melipayamak' === $this->provider() ) {
			return '' !== $this->opt( 'username' ) && '' !== $this->opt( 'password' ) && '' !== $this->opt( 'sender' );
		}
		return '' !== $this->opt( 'api_key' );
	}

	public function send( string $subject, string $message, array $context = array() ): bool|WP_Error {
		$to = $this->recipients();
		if ( ! $to ) {
			return new WP_Error( 'irancheck_channel', __( 'No phone numbers are configured.', 'irancheck' ) );
		}
		// SMS is short and paid per part: send only the headline and the target.
		$text = trim( $subject . "\n" . ( $context['target'] ?? '' ) );
		return 'melipayamak' === $this->provider() ? $this->melipayamak( $to, $text ) : $this->kavenegar( $to, $text );
	}

	/**
	 * @param string[] $to
	 * @return true|WP_Error
	 */
	private function kavenegar( array $to, string $text ): bool|WP_Error {
		$args = array(
			'receptor' => implode( ',', $to ),
			'message'  => $text,
		);
		if ( '' !== $this->opt( 'sender' ) ) {
			$args['sender'] = $this->opt( 'sender' );
		}
		$res = wp_remote_post(
			'https://api.kavenegar.com/v1/' . rawurlencode( $this->opt( 'api_key' ) ) . '/sms/send.json',
			array(
				'timeout' => 15,
				'body'    => $args,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$status = (int) ( $data['return']['status'] ?? wp_remote_retrieve_response_code( $res ) );
		if ( 200 !== $status ) {
			$msg = (string) ( $data['return']['message'] ?? 'HTTP ' . $status );
			/* translators: 1: channel name, 2: error description */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%1$s rejected the message: %2$s', 'irancheck' ), 'Kavenegar', $msg ) );
		}
		return true;
	}

	/**
	 * @param string[] $to
	 * @return true|WP_Error
	 */
	private function melipayamak( array $to, string $text ): bool|WP_Error {
		$res = wp_remote_post(
			'https://rest.payamak-panel.com/api/SendSMS/SendSMS',
			array(
				'timeout' => 15,
				'body'    => array(
					'username' => $this->opt( 'username' ),
					'password' => $this->opt( 'password' ),
					'to'       => implode( ',', $to ),
					'from'     => $this->opt( 'sender' ),
					'text'     => $text,
					'isflash'  => 'false',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 1 !== (int) ( $data['RetStatus'] ?? 0 ) ) {
			$msg = (string) ( $data['StrRetStatus'] ?? ( 'HTTP ' . wp_remote_retrieve_response_code( $res ) ) );
			/* translators: 1: channel name, 2: error description */
			return new WP_Error( 'irancheck_channel', sprintf( __( '%1$s rejected the message: %2$s', 'irancheck' ), 'Melipayamak', $msg ) );
		}
		return true;
	}

	private function provider(): string {
		return (string) $this->settings->get( 'alerts.sms.provider', 'kavenegar' );
	}

	private function opt( string $key ): string {
		return trim( (string) $this->settings->get( 'alerts.sms.' . $key, '' ) );
	}

	/**
	 * @return string[]
	 */
	private function recipients(): array {
		return $this->split_list( $this->opt( 'recipients' ) );
	}
}
