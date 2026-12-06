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
		self::install( (string) get_option( 'irancheck_db_version', '' ) );
	}

	public static function deactivate(): void {
		Scheduler::unschedule_events();
	}

	/**
	 * Runs on admin and cron requests; upgrades the schema when the plugin was updated without re-activation.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( 'irancheck_db_version', '' );
		if ( $installed !== IRANCHECK_DB_VERSION ) {
			self::install( $installed );
		}
	}

	private static function install( string $from ): void {
		Db::install();
		self::add_capability();
		Scheduler::schedule_events();

		$settings = new Settings();
		$secrets  = array();
		if ( '' === (string) $settings->get( 'advanced.rest_key' ) ) {
			$secrets['rest_key'] = wp_generate_password( 32, false );
		}
		if ( '' === (string) $settings->get( 'advanced.bot_secret' ) ) {
			$secrets['bot_secret'] = wp_generate_password( 24, false );
		}
		if ( $secrets ) {
			$settings->update( array( 'advanced' => $secrets ) );
		}

		if ( '1' === $from ) {
			Db::backfill_daily();
			// 1.0 stored settings without autoload; they are read on most requests, so autoload them.
			$stored = get_option( Settings::OPTION, null );
			if ( is_array( $stored ) ) {
				delete_option( Settings::OPTION );
				add_option( Settings::OPTION, $stored, '', true );
			}
			delete_option( 'irancheck_db_version' );
		}

		update_option( 'irancheck_db_version', IRANCHECK_DB_VERSION, true );
	}

	private static function add_capability(): void {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAPABILITY ) ) {
			$role->add_cap( self::CAPABILITY );
		}
	}
}
