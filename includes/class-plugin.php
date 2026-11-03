<?php
/**
 * Plugin bootstrap.
 *
 * @package IranCheck
 */

namespace IranCheck;

use IranCheck\Admin\Admin;
use IranCheck\Admin\Export;
use IranCheck\Api\Client;
use IranCheck\Api\Nodes;
use IranCheck\Engine\CheckEngine;
use IranCheck\Monitor\Incidents;
use IranCheck\Monitor\Scheduler;
use IranCheck\Notify\Notifier;
use IranCheck\PublicSite\Block;
use IranCheck\PublicSite\Shortcode;
use IranCheck\Rest\AdminController;
use IranCheck\Rest\PublicController;

defined( 'ABSPATH' ) || exit;

/**
 * Wires all services together. Services are created lazily and shared.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	/** @var array<string, object> */
	private array $services = array();

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot(): void {
		Installer::maybe_upgrade();

		$this->scheduler()->register();
		$this->notifier()->register();

		add_action( 'rest_api_init', array( $this->admin_rest(), 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->public_rest(), 'register_routes' ) );

		( new Shortcode( $this ) )->register();
		( new Block( $this ) )->register();

		if ( is_admin() ) {
			( new Admin( $this ) )->register();
			( new Export( $this ) )->register();
		}
	}

	public function settings(): Settings {
		return $this->services['settings'] ??= new Settings();
	}

	public function client(): Client {
		return $this->services['client'] ??= new Client( $this->settings() );
	}

	public function nodes(): Nodes {
		return $this->services['nodes'] ??= new Nodes( $this->client(), $this->settings() );
	}

	public function engine(): CheckEngine {
		return $this->services['engine'] ??= new CheckEngine( $this->client(), $this->nodes(), $this->settings() );
	}

	public function notifier(): Notifier {
		return $this->services['notifier'] ??= new Notifier( $this->settings() );
	}

	public function incidents(): Incidents {
		return $this->services['incidents'] ??= new Incidents( $this->settings(), $this->notifier() );
	}

	public function scheduler(): Scheduler {
		return $this->services['scheduler'] ??= new Scheduler( $this->engine(), $this->incidents(), $this->settings(), $this->notifier() );
	}

	public function admin_rest(): AdminController {
		return $this->services['admin_rest'] ??= new AdminController( $this );
	}

	public function public_rest(): PublicController {
		return $this->services['public_rest'] ??= new PublicController( $this );
	}
}
