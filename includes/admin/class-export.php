<?php
/**
 * CSV exports (single check, monitors report).
 *
 * @package IranCheck
 */

namespace IranCheck\Admin;

use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Presenter;
use IranCheck\Installer;
use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class Export {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'admin_post_irancheck_export', array( $this, 'handle' ) );
	}

	public function handle(): void {
		check_admin_referer( 'irancheck_export' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		$check_id = isset( $_GET['check'] ) ? absint( $_GET['check'] ) : 0;
		if ( $check_id ) {
			$this->check( $check_id );
		}
		$this->monitors();
	}

	private function check( int $id ): void {
		$check = $this->plugin->engine()->get( $id );
		if ( is_wp_error( $check ) ) {
			wp_die( esc_html( $check->get_error_message() ) );
		}
		$presenter = new Presenter( $this->plugin->nodes() );
		$data      = $presenter->check( $check );

		$rows   = array( array( 'node', 'region', 'country', 'city', 'asn', 'status', 'code', 'message', 'time_ms', 'ip' ) );
		foreach ( $data['results'] as $r ) {
			$rows[] = array( $r['node'], $r['region'], $r['country_label'], $r['city_label'], $r['asn'], $r['status'], $r['code'], $r['message'], (string) ( $r['time_ms'] ?? '' ), $r['ip'] );
		}
		$this->send( 'irancheck-' . $id . '.csv', $rows, array( 'target' => $data['target'], 'type' => $data['type'], 'verdict' => $data['verdict_label'], 'date' => $data['created_at'] ) );
	}

	private function monitors(): void {
		$presenter = new Presenter( $this->plugin->nodes() );
		$rows      = array( array( 'name', 'target', 'type', 'interval_min', 'status', 'uptime_30d', 'uptime_iran', 'uptime_world', 'checks_30d', 'last_run' ) );
		foreach ( Monitors::all( array( 'limit' => 500 ) ) as $m ) {
			$p      = $presenter->monitor( $m );
			$rows[] = array( $p['name'], $p['target'], $p['type'], (string) $p['interval_min'], $p['status'], (string) $p['uptime']['overall'], (string) ( $p['uptime']['iran'] ?? '' ), (string) ( $p['uptime']['world'] ?? '' ), (string) $p['uptime']['total'], (string) $m['last_run_at'] );
		}
		$rows[] = array();
		$rows[] = array( 'incident_id', 'monitor', 'status', 'verdict', 'started_at', 'resolved_at', 'cause' );
		foreach ( Incidents::recent( 200 ) as $i ) {
			$rows[] = array( (string) $i['id'], (string) ( $i['monitor_name'] ?? '' ), $i['status'], $i['verdict'], $i['started_at'], (string) $i['resolved_at'], (string) $i['cause'] );
		}
		$this->send( 'irancheck-monitors-' . gmdate( 'Y-m-d' ) . '.csv', $rows );
	}

	/**
	 * @param array<int, array<int, string>> $rows
	 * @param array<string, string>          $meta
	 */
	private function send( string $filename, array $rows, array $meta = array() ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel renders Persian text.
		foreach ( $meta as $k => $v ) {
			fputcsv( $out, array( $k, $v ) );
		}
		if ( $meta ) {
			fputcsv( $out, array() );
		}
		foreach ( $rows as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
