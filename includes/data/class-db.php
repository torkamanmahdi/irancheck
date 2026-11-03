<?php
/**
 * Database schema.
 *
 * @package IranCheck
 */

namespace IranCheck\Data;

defined( 'ABSPATH' ) || exit;

final class Db {

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'irancheck_' . $name;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$checks    = self::table( 'checks' );
		$results   = self::table( 'results' );
		$monitors  = self::table( 'monitors' );
		$incidents = self::table( 'incidents' );

		dbDelta(
			"CREATE TABLE {$checks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  request_id varchar(40) NOT NULL DEFAULT '',
  permanent_link varchar(255) NOT NULL DEFAULT '',
  target varchar(255) NOT NULL DEFAULT '',
  type varchar(16) NOT NULL DEFAULT 'http',
  mode varchar(16) NOT NULL DEFAULT 'custom',
  nodes longtext NULL,
  status varchar(16) NOT NULL DEFAULT 'running',
  verdict varchar(20) NOT NULL DEFAULT 'pending',
  summary longtext NULL,
  ok tinyint(1) NULL,
  iran_ok tinyint(1) NULL,
  world_ok tinyint(1) NULL,
  source varchar(16) NOT NULL DEFAULT 'manual',
  monitor_id bigint(20) unsigned NULL,
  user_id bigint(20) unsigned NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  completed_at datetime NULL,
  PRIMARY KEY  (id),
  KEY request_id (request_id),
  KEY monitor_id (monitor_id),
  KEY created_at (created_at),
  KEY target (target(100))
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$results} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  check_id bigint(20) unsigned NOT NULL,
  node varchar(64) NOT NULL DEFAULT '',
  region varchar(8) NOT NULL DEFAULT 'world',
  cc varchar(2) NOT NULL DEFAULT '',
  country varchar(64) NOT NULL DEFAULT '',
  city varchar(64) NOT NULL DEFAULT '',
  asn varchar(16) NOT NULL DEFAULT '',
  node_ip varchar(45) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'pending',
  code varchar(16) NOT NULL DEFAULT '',
  message varchar(255) NOT NULL DEFAULT '',
  time_ms int(10) unsigned NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  detail longtext NULL,
  PRIMARY KEY  (id),
  KEY check_id (check_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$monitors} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(120) NOT NULL DEFAULT '',
  target varchar(255) NOT NULL DEFAULT '',
  type varchar(16) NOT NULL DEFAULT 'http',
  mode varchar(16) NOT NULL DEFAULT 'compare',
  nodes longtext NULL,
  interval_min smallint(5) unsigned NOT NULL DEFAULT 5,
  enabled tinyint(1) NOT NULL DEFAULT 1,
  status varchar(16) NOT NULL DEFAULT 'unknown',
  status_iran varchar(16) NOT NULL DEFAULT 'unknown',
  status_world varchar(16) NOT NULL DEFAULT 'unknown',
  verdict varchar(20) NOT NULL DEFAULT 'pending',
  consecutive_failures smallint(5) unsigned NOT NULL DEFAULT 0,
  last_check_id bigint(20) unsigned NULL,
  last_run_at datetime NULL,
  next_run_at datetime NULL,
  channels varchar(100) NOT NULL DEFAULT 'telegram,bale,email',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY next_run (enabled, next_run_at)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$incidents} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  monitor_id bigint(20) unsigned NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'open',
  verdict varchar(20) NOT NULL DEFAULT '',
  started_at datetime NOT NULL,
  resolved_at datetime NULL,
  cause text NULL,
  notified varchar(255) NOT NULL DEFAULT '',
  first_check_id bigint(20) unsigned NULL,
  last_check_id bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY monitor_id (monitor_id),
  KEY status (status)
) {$charset};"
		);
	}

	public static function drop(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_results" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_checks" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_incidents" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_monitors" );
		// phpcs:enable
	}

	/**
	 * Decode a JSON column into an array.
	 *
	 * @return array<mixed>
	 */
	public static function json( mixed $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return array();
		}
		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : array();
	}
}
