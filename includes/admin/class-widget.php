<?php
/**
 * WordPress dashboard widget: monitor states at a glance.
 *
 * @package IranCheck
 */

namespace IranCheck\Admin;

use IranCheck\Data\Monitors;
use IranCheck\Helpers\Verdicts;
use IranCheck\Installer;
use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class Widget {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'setup' ) );
	}

	public function setup(): void {
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			return;
		}
		wp_add_dashboard_widget( 'irancheck_widget', __( 'IranCheck', 'irancheck' ), array( $this, 'render' ) );
	}

	public function render(): void {
		$monitors = Monitors::all( array( 'limit' => 8 ) );
		$url      = admin_url( 'admin.php?page=irancheck-monitors' );
		if ( ! $monitors ) {
			echo '<p>' . esc_html__( 'No monitors yet.', 'irancheck' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=irancheck' ) ) . '">' . esc_html__( 'Add one', 'irancheck' ) . '</a></p>';
			return;
		}
		echo '<ul style="margin:0">';
		foreach ( $monitors as $m ) {
			$tone = $m['enabled'] ? ( Verdicts::monitor_statuses()[ $m['status'] ]['tone'] ?? 'mute' ) : 'mute';
			$text = $m['enabled'] ? Verdicts::short( (string) $m['verdict'] ) : __( 'Paused', 'irancheck' );
			$dot  = array(
				'ok'   => '#00a32a',
				'warn' => '#dba617',
				'bad'  => '#d63638',
			)[ $tone ] ?? '#a7aaad';
			printf(
				'<li style="display:flex;justify-content:space-between;gap:8px;padding:4px 0"><a href="%1$s"><span style="display:inline-block;width:8px;height:8px;border-radius:50%%;background:%2$s;margin-inline-end:6px"></span>%3$s</a><span style="color:#646970">%4$s</span></li>',
				esc_url( add_query_arg( 'view', (int) $m['id'], $url ) ),
				esc_attr( $dot ),
				esc_html( (string) $m['name'] ),
				esc_html( $text )
			);
		}
		echo '</ul>';
	}
}
