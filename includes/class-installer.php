<?php
/**
 * Activation, deactivation and upgrade routines.
 *
 * @package IranCheck
 */

namespace IranCheck;

use IranCheck\Data\Db;
use IranCheck\Monitor\Scheduler;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public const CAPABILITY = 'manage_irancheck';

	public static function activate(): void {
		Db::install();
		self::add_capability();
		Scheduler::schedule_events();

		$settings = new Settings();
		if ( '' === (string) $settings->get( 'advanced.rest_key' ) ) {
			$settings->update( array( 'advanced' => array( 'rest_key' => wp_generate_password( 32, false ) ) ) );
		}

		update_option( 'irancheck_db_version', IRANCHECK_DB_VERSION, false );
	}

	public static function deactivate(): void {
		Scheduler::unschedule_events();
	}

	/**
	 * Runs on every load; upgrades the schema when the plugin was updated without re-activation.
	 */
	public static function maybe_upgrade(): void {
		if ( (string) get_option( 'irancheck_db_version', '' ) !== IRANCHECK_DB_VERSION ) {
			Db::install();
			self::add_capability();
			Scheduler::schedule_events();
			update_option( 'irancheck_db_version', IRANCHECK_DB_VERSION, false );
		}
	}

	private static function add_capability(): void {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAPABILITY ) ) {
			$role->add_cap( self::CAPABILITY );
		}
	}
}
