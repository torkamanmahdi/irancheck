<?php
/**
 * Bale (ble.ir) bot channel. The Bale bot API mirrors the Telegram bot API.
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

defined( 'ABSPATH' ) || exit;

final class Bale extends Telegram {

	protected function default_base(): string {
		return 'https://tapi.bale.ai';
	}

	public function key(): string {
		return 'bale';
	}

	public function label(): string {
		return __( 'Bale', 'irancheck' );
	}
}
