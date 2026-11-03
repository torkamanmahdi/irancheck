<?php
/**
 * Admin menu, screens, assets and settings form handling.
 *
 * @package IranCheck
 */

namespace IranCheck\Admin;

use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Presenter;
use IranCheck\Helpers\Verdicts;
use IranCheck\Installer;
use IranCheck\Monitor\Scheduler;
use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const SLUG = 'irancheck';

	/** @var array<string, string> page slug => hook suffix */
	private array $hooks = array();

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
		add_action( 'admin_post_irancheck_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_irancheck_reset_settings', array( $this, 'reset_settings' ) );
		add_action( 'admin_post_irancheck_clear_cache', array( $this, 'clear_cache' ) );
		add_action( 'admin_post_irancheck_regenerate_key', array( $this, 'regenerate_key' ) );
		add_action( 'admin_post_irancheck_export_settings', array( $this, 'export_settings' ) );
		add_action( 'admin_post_irancheck_import_settings', array( $this, 'import_settings' ) );
		add_filter( 'plugin_action_links_' . IRANCHECK_BASENAME, array( $this, 'action_links' ) );
	}

	public function menu(): void {
		$cap  = Installer::CAPABILITY;
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l2-6 4 12 2-6h6"/></svg>' );

		$this->hooks['irancheck'] = (string) add_menu_page( __( 'IranCheck', 'irancheck' ), __( 'IranCheck', 'irancheck' ), $cap, self::SLUG, array( $this, 'page_dashboard' ), $icon, 58 );

		$this->hooks['irancheck']           = (string) add_submenu_page( self::SLUG, __( 'Dashboard', 'irancheck' ), __( 'Dashboard', 'irancheck' ), $cap, self::SLUG, array( $this, 'page_dashboard' ) );
		$this->hooks['irancheck-new']       = (string) add_submenu_page( self::SLUG, __( 'New check', 'irancheck' ), __( 'New check', 'irancheck' ), $cap, 'irancheck-new', array( $this, 'page_new' ) );
		$this->hooks['irancheck-results']   = (string) add_submenu_page( self::SLUG, __( 'Results', 'irancheck' ), __( 'Results', 'irancheck' ), $cap, 'irancheck-results', array( $this, 'page_results' ) );
		$this->hooks['irancheck-monitors']  = (string) add_submenu_page( self::SLUG, __( 'Monitors', 'irancheck' ), __( 'Monitors', 'irancheck' ), $cap, 'irancheck-monitors', array( $this, 'page_monitors' ) );
		$this->hooks['irancheck-settings']  = (string) add_submenu_page( self::SLUG, __( 'Settings', 'irancheck' ), __( 'Settings', 'irancheck' ), $cap, 'irancheck-settings', array( $this, 'page_settings' ) );
	}

	public function assets( string $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'irancheck-admin', IRANCHECK_URL . 'assets/css/admin.css', array(), IRANCHECK_VERSION );
		wp_enqueue_script( 'irancheck-admin', IRANCHECK_URL . 'assets/js/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), IRANCHECK_VERSION, true );
		wp_set_script_translations( 'irancheck-admin', 'irancheck' );

		$page = array_search( $hook, $this->hooks, true );
		wp_localize_script(
			'irancheck-admin',
			'IranCheckAdmin',
			array(
				'page'         => $page,
				'restBase'     => 'irancheck/v1',
				'pollInterval' => (int) $this->plugin->settings()->get( 'api.poll_interval', 2 ) * 1000,
				'persianDigits' => Format::use_persian_digits(),
				'urls'         => array(
					'dashboard' => admin_url( 'admin.php?page=irancheck' ),
					'new'       => admin_url( 'admin.php?page=irancheck-new' ),
					'results'   => admin_url( 'admin.php?page=irancheck-results' ),
					'monitors'  => admin_url( 'admin.php?page=irancheck-monitors' ),
					'export'    => wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export' ), 'irancheck_export' ),
				),
				'verdicts'     => Verdicts::all(),
				'statuses'     => Verdicts::statuses(),
				'types'        => Verdicts::types(),
				'i18n'         => array(
					'confirmDelete' => __( 'Delete this monitor and its incidents?', 'irancheck' ),
					'running'       => __( 'Running…', 'irancheck' ),
					'copied'        => __( 'Link copied.', 'irancheck' ),
					'error'         => __( 'Something went wrong.', 'irancheck' ),
					/* translators: %s: number of selected nodes */
					'nodesSelected' => __( '%s selected', 'irancheck' ),
					'sent'          => __( 'Test message sent.', 'irancheck' ),
					'connected'     => __( 'Connected', 'irancheck' ),
					'saved'         => __( 'Saved.', 'irancheck' ),
				),
			)
		);
	}

	/**
	 * @param array<string, string> $links
	 * @return array<string, string>
	 */
	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=irancheck-settings' ) ) . '">' . esc_html__( 'Settings', 'irancheck' ) . '</a>' );
		return $links;
	}

	public function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( Installer::CAPABILITY ) || ! Monitors::count() ) {
			return;
		}
		$counts = Monitors::counts();
		if ( $counts['down'] > 0 ) {
			$tone = 'bad';
			/* translators: %s: number of monitors */
			$text = sprintf( _n( 'IranCheck: %s monitor down', 'IranCheck: %s monitors down', $counts['down'], 'irancheck' ), Format::digits( (string) $counts['down'] ) );
		} elseif ( $counts['warn'] > 0 ) {
			$tone = 'warn';
			/* translators: %s: number of monitors */
			$text = sprintf( _n( 'IranCheck: %s warning', 'IranCheck: %s warnings', $counts['warn'], 'irancheck' ), Format::digits( (string) $counts['warn'] ) );
		} else {
			$tone = 'ok';
			$text = __( 'IranCheck: all monitors healthy', 'irancheck' );
		}
		$bar->add_node(
			array(
				'id'    => 'irancheck-status',
				'title' => '<span class="irc-bar-dot irc-bar-' . esc_attr( $tone ) . '"></span>' . esc_html( $text ),
				'href'  => admin_url( 'admin.php?page=irancheck-monitors' ),
				'meta'  => array( 'class' => 'irancheck-bar' ),
			)
		);
	}

	/* ---------- pages ---------- */

	private function render( string $view, array $data = array() ): void {
		$data['plugin']    = $this->plugin;
		$data['settings']  = $this->plugin->settings();
		$data['presenter'] = new Presenter( $this->plugin->nodes() );
		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		require IRANCHECK_DIR . 'includes/admin/views/' . $view . '.php';
	}

	public function page_dashboard(): void {
		$this->render( 'dashboard' );
	}

	public function page_new(): void {
		$this->render(
			'new-check',
			array(
				'prefill' => array(
					'target' => isset( $_GET['target'] ) ? sanitize_text_field( wp_unslash( $_GET['target'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'type'   => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : (string) $this->plugin->settings()->get( 'general.default_type', 'http' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				),
			)
		);
	}

	public function page_results(): void {
		$check_id = isset( $_GET['check'] ) ? absint( $_GET['check'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $check_id ) {
			$check = $this->plugin->engine()->get( $check_id );
			$this->render( 'result', array( 'check' => is_wp_error( $check ) ? null : $check ) );
			return;
		}
		$this->render(
			'results',
			array(
				'page'   => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
	}

	public function page_monitors(): void {
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->render(
			'monitors',
			array(
				'status'  => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'search'  => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'edit'    => $edit_id ? Monitors::find( $edit_id ) : null,
				'adding'  => isset( $_GET['add'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'prefill' => array(
					'target' => isset( $_GET['target'] ) ? sanitize_text_field( wp_unslash( $_GET['target'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'type'   => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'http', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'mode'   => isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : 'compare', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				),
			)
		);
	}

	public function page_settings(): void {
		$this->render( 'settings' );
	}

	/* ---------- form handlers ---------- */

	public function save_settings(): void {
		check_admin_referer( 'irancheck_save_settings' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		$raw = isset( $_POST['irancheck'] ) && is_array( $_POST['irancheck'] ) ? wp_unslash( $_POST['irancheck'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Settings::sanitize().
		$this->plugin->settings()->update( $this->plugin->settings()->sanitize( $raw ) );
		Scheduler::reschedule_digest();
		$this->redirect_settings( 'saved' );
	}

	public function reset_settings(): void {
		check_admin_referer( 'irancheck_reset_settings' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		$key = (string) $this->plugin->settings()->get( 'advanced.rest_key', '' );
		delete_option( \IranCheck\Settings::OPTION );
		$this->plugin->settings()->update( array( 'advanced' => array( 'rest_key' => $key ) ) );
		Scheduler::reschedule_digest();
		$this->redirect_settings( 'reset' );
	}

	public function clear_cache(): void {
		check_admin_referer( 'irancheck_clear_cache' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		global $wpdb;
		delete_transient( \IranCheck\Api\Client::NODES_TRANSIENT );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_irancheck_c_%' OR option_name LIKE '_transient_timeout_irancheck_c_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->redirect_settings( 'cache' );
	}

	public function regenerate_key(): void {
		check_admin_referer( 'irancheck_regenerate_key' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		$this->plugin->settings()->update( array( 'advanced' => array( 'rest_key' => wp_generate_password( 32, false ) ) ) );
		$this->redirect_settings( 'key' );
	}

	/**
	 * Download the settings as JSON, without secrets.
	 */
	public function export_settings(): void {
		check_admin_referer( 'irancheck_export_settings' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		$data = $this->plugin->settings()->all();
		foreach ( array( 'telegram', 'bale' ) as $ch ) {
			$data['alerts'][ $ch ]['token'] = '';
		}
		$data['advanced']['rest_key']      = '';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="irancheck-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	public function import_settings(): void {
		check_admin_referer( 'irancheck_import_settings' );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
		$tmp = isset( $_FILES['irancheck_import']['tmp_name'] ) ? (string) $_FILES['irancheck_import']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path from PHP's upload handling.
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->redirect_settings( 'import_failed' );
		}
		$json = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) ) {
			$this->redirect_settings( 'import_failed' );
		}
		$clean = $this->plugin->settings()->sanitize( $data );
		// Never let an import overwrite secrets with blanks.
		unset( $clean['alerts']['telegram']['token'], $clean['alerts']['bale']['token'], $clean['advanced']['rest_key'] );
		$this->plugin->settings()->update( $clean );
		Scheduler::reschedule_digest();
		$this->redirect_settings( 'imported' );
	}

	private function redirect_settings( string $notice ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => 'irancheck-settings', 'notice' => $notice ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- view helpers ---------- */

	/**
	 * Allowed markup for the small HTML fragments (chips, dots, icons) echoed by the views.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function kses(): array {
		$svg_common = array(
			'class'           => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);
		return array(
			'span'   => array(
				'class' => true,
				'title' => true,
			),
			'svg'    => array_merge(
				$svg_common,
				array(
					'viewbox'     => true,
					'aria-hidden' => true,
					'role'        => true,
				)
			),
			'path'   => array( 'd' => true ),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'   => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
		);
	}

	public static function chip( string $tone, string $text ): string {
		return '<span class="irc-chip irc-' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}

	public static function dot( string $tone, string $title = '' ): string {
		return '<span class="irc-dot irc-d-' . esc_attr( $tone ) . '"' . ( $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '></span>';
	}

	public static function region_tone( string $status ): string {
		return match ( $status ) {
			'ok'  => 'ok',
			'bad' => 'bad',
			default => 'mute',
		};
	}

	public static function open_incidents(): int {
		return Incidents::count_open();
	}
}
