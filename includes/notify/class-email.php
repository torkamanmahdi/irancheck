<?php
/**
 * Email channel (wp_mail).
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Email extends Channel {

	public function key(): string {
		return 'email';
	}

	public function label(): string {
		return __( 'Email', 'irancheck' );
	}

	public function enabled(): bool {
		return (bool) $this->settings->get( 'alerts.email.enabled', false ) && '' !== $this->recipients();
	}

	private function recipients(): string {
		$list = trim( (string) $this->settings->get( 'alerts.email.recipients', '' ) );
		return '' !== $list ? $list : (string) get_option( 'admin_email' );
	}

	public function send( string $subject, string $message, array $context = array() ): bool|WP_Error {
		$to = $this->split_list( $this->recipients() );
		if ( ! $to ) {
			return new WP_Error( 'irancheck_channel', __( 'No email recipients are configured.', 'irancheck' ) );
		}
		$sent = wp_mail( $to, '[IranCheck] ' . $subject, $message );
		if ( ! $sent ) {
			return new WP_Error( 'irancheck_channel', __( 'WordPress could not send the email. Check your mail configuration.', 'irancheck' ) );
		}
		return true;
	}
}
