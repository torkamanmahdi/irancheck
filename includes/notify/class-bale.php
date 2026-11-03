<?php
/**
 * Bale (ble.ir) bot channel. The Bale bot API mirrors the Telegram bot API.
 *
 * @package IranCheck
 */

namespace IranCheck\Notify;

defined( 'ABSPATH' ) || exit;

final class Bale extends Telegram {

	protected string $api_base = 'https://tapi.bale.ai/bot';

	public function key(): string {
		return 'bale';
	}

	public function label(): string {
		return __( 'Bale', 'irancheck' );
	}
}
