<?php
/**
 * Uninstall routine. Removes data only when the user opted in.
 *
 * @package IranCheck
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$irancheck_settings = get_option( 'irancheck_settings', array() );
if ( empty( $irancheck_settings['advanced']['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_results" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_checks" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_incidents" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_monitors" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}irancheck_daily" );
// phpcs:enable

delete_option( 'irancheck_settings' );
delete_option( 'irancheck_db_version' );
delete_option( 'irancheck_nodes_updated' );
delete_option( 'irancheck_api_log' );
delete_option( 'irancheck_nodes_last' );
delete_option( 'irancheck_api_health' );
delete_option( 'irancheck_run_lock' );

$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_irancheck_%' OR option_name LIKE '_transient_timeout_irancheck_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

wp_clear_scheduled_hook( 'irancheck_run_monitors' );
wp_clear_scheduled_hook( 'irancheck_daily_digest' );
wp_clear_scheduled_hook( 'irancheck_cleanup' );
wp_clear_scheduled_hook( 'irancheck_expiry' );
wp_unschedule_hook( 'irancheck_bot_reply' );

$irancheck_role = get_role( 'administrator' );
if ( $irancheck_role ) {
	$irancheck_role->remove_cap( 'manage_irancheck' );
}
