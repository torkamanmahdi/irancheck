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

	/** The author's shop of themes and plugins. */
	public const SHOP_URL = 'https://wpkala.com';

	/** @var array<string, string> page slug => hook suffix */
	private array $hooks = array();

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'shop_link_target' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
		add_action( 'wp_after_admin_bar_render', array( $this, 'admin_bar_style' ) );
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

		add_menu_page( __( 'IranCheck', 'irancheck' ), __( 'IranCheck', 'irancheck' ), $cap, self::SLUG, array( $this, 'page_overview' ), $icon, 58 );

		$this->hooks['irancheck']          = (string) add_submenu_page( self::SLUG, __( 'IranCheck', 'irancheck' ), __( 'Overview', 'irancheck' ), $cap, self::SLUG, array( $this, 'page_overview' ) );
		$this->hooks['irancheck-monitors'] = (string) add_submenu_page( self::SLUG, __( 'Monitors', 'irancheck' ), __( 'Monitors', 'irancheck' ), $cap, 'irancheck-monitors', array( $this, 'page_monitors' ) );
		$this->hooks['irancheck-results']  = (string) add_submenu_page( self::SLUG, __( 'History', 'irancheck' ), __( 'History', 'irancheck' ), $cap, 'irancheck-results', array( $this, 'page_results' ) );
		$this->hooks['irancheck-settings'] = (string) add_submenu_page( self::SLUG, __( 'Settings', 'irancheck' ), __( 'Settings', 'irancheck' ), $cap, 'irancheck-settings', array( $this, 'page_settings' ) );

		/**
		 * Whether to show the link to the author's themes and plugins on wpkala.com.
		 *
		 * @param bool $show Default true.
		 */
		if ( apply_filters( 'irancheck_show_shop_link', true ) ) {
			$label = esc_html__( 'Themes & plugins', 'irancheck' )
				. ' <span class="dashicons dashicons-external" aria-hidden="true" style="font-size:14px;width:14px;height:14px;vertical-align:-2px"></span>'
				. '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'irancheck' ) . '</span>';
			add_submenu_page( self::SLUG, __( 'Themes & plugins', 'irancheck' ), $label, $cap, self::SHOP_URL );
		}
	}

	/**
	 * Open the wpkala.com menu link in a new tab. Nothing is loaded from wpkala.com.
	 */
	public function shop_link_target(): void {
		wp_add_inline_script(
			'common',
			'document.querySelectorAll(' . wp_json_encode( '#adminmenu a[href^="' . self::SHOP_URL . '"]' ) . ').forEach(function(a){a.target="_blank";a.rel="noopener";});'
		);
	}

	public function assets( string $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'irancheck-admin', IRANCHECK_URL . 'assets/css/admin.css', array(), IRANCHECK_VERSION );
		wp_enqueue_script( 'irancheck-admin', IRANCHECK_URL . 'assets/js/admin.js', array( 'wp-api-fetch' ), IRANCHECK_VERSION, true );

		wp_localize_script(
			'irancheck-admin',
			'IranCheckAdmin',
			array(
				'restBase'      => 'irancheck/v1',
				'pollInterval'  => (int) $this->plugin->settings()->get( 'api.poll_interval', 2 ) * 1000,
				'persianDigits' => Format::use_persian_digits(),
				'urls'          => array(
					'monitors' => admin_url( 'admin.php?page=irancheck-monitors' ),
				),
				'i18n'          => array(
					'confirmDelete' => __( 'Delete this monitor?', 'irancheck' ),
					'running'       => __( 'Checking…', 'irancheck' ),
					'copied'        => __( 'Copied.', 'irancheck' ),
					'error'         => __( 'Something went wrong.', 'irancheck' ),
					'sent'          => __( 'Sent.', 'irancheck' ),
					'connected'     => __( 'Connected', 'irancheck' ),
					'done'          => __( 'Done.', 'irancheck' ),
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
			$text = sprintf( _n( '%s down', '%s down', $counts['down'], 'irancheck' ), Format::digits( (string) $counts['down'] ) );
		} elseif ( $counts['warn'] > 0 ) {
			$tone = 'warn';
			/* translators: %s: number of monitors */
			$text = sprintf( _n( '%s warning', '%s warnings', $counts['warn'], 'irancheck' ), Format::digits( (string) $counts['warn'] ) );
		} else {
			$tone = 'ok';
			$text = __( 'All up', 'irancheck' );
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

	public function admin_bar_style(): void {
		if ( current_user_can( Installer::CAPABILITY ) ) {
			echo '<style>#wpadminbar .irc-bar-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-inline-end:6px;vertical-align:middle}#wpadminbar .irc-bar-ok{background:#00a32a}#wpadminbar .irc-bar-warn{background:#dba617}#wpadminbar .irc-bar-bad{background:#d63638}</style>';
		}
	}

	/* ---------- pages ---------- */

	/**
	 * @param array<string, mixed> $data
	 */
	private function render( string $view, array $data = array() ): void {
		$data['plugin']    = $this->plugin;
		$data['settings']  = $this->plugin->settings();
		$data['presenter'] = new Presenter( $this->plugin->nodes() );
		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		echo '<div class="wrap irc" dir="' . ( is_rtl() ? 'rtl' : 'ltr' ) . '">';
		require IRANCHECK_DIR . 'includes/admin/views/' . $view . '.php';
		echo '</div>';
	}

	public function page_overview(): void {
		$this->render(
			'overview',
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
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$view_id = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0;
		if ( $view_id ) {
			$monitor = Monitors::find( $view_id );
			if ( $monitor ) {
				$this->render( 'monitor', array( 'monitor' => $monitor ) );
				return;
			}
		}
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$this->render(
			'monitors',
			array(
				'status'  => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
				'search'  => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'edit'    => $edit_id ? Monitors::find( $edit_id ) : null,
				'adding'  => isset( $_GET['add'] ),
				'prefill' => array(
					'target' => isset( $_GET['target'] ) ? sanitize_text_field( wp_unslash( $_GET['target'] ) ) : '',
					'type'   => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'http',
					'mode'   => isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : 'compare',
				),
			)
		);
		// phpcs:enable
	}

	public function page_settings(): void {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->render( 'settings', array( 'tab' => in_array( $tab, array( 'general', 'alerts', 'public', 'advanced' ), true ) ? $tab : 'general' ) );
	}

	/* ---------- form handlers ---------- */

	private function guard( string $action ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( Installer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'irancheck' ) );
		}
	}

	/**
	 * Each settings tab posts only its own fields; everything else is kept as it is.
	 * Checkboxes post a hidden "0" first so that unticking them is saved.
	 */
	public function save_settings(): void {
		$this->guard( 'irancheck_save_settings' );
		$raw   = isset( $_POST['irancheck'] ) && is_array( $_POST['irancheck'] ) ? wp_unslash( $_POST['irancheck'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Settings::sanitize().
		$clean = $this->plugin->settings()->sanitize( $raw );
		$keep  = array();
		foreach ( $raw as $section => $fields ) {
			if ( isset( $clean[ $section ] ) && is_array( $fields ) ) {
				$keep[ $section ] = array_intersect_key( $clean[ $section ], $fields );
			}
		}
		$this->plugin->settings()->update( $keep );
		Scheduler::reschedule_digest();
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'general';
		$this->redirect_settings( 'saved', $tab );
	}

	public function reset_settings(): void {
		$this->guard( 'irancheck_reset_settings' );
		$keep = array(
			'rest_key'   => (string) $this->plugin->settings()->get( 'advanced.rest_key', '' ),
			'bot_secret' => (string) $this->plugin->settings()->get( 'advanced.bot_secret', '' ),
		);
		delete_option( \IranCheck\Settings::OPTION );
		$this->plugin->settings()->update( array( 'advanced' => $keep ) );
		Scheduler::reschedule_digest();
		$this->redirect_settings( 'reset', 'advanced' );
	}

	public function clear_cache(): void {
		$this->guard( 'irancheck_clear_cache' );
		global $wpdb;
		delete_transient( \IranCheck\Api\Client::NODES_TRANSIENT );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_irancheck\\_c\\_%' OR option_name LIKE '\\_transient\\_timeout\\_irancheck\\_c\\_%' OR option_name LIKE '\\_transient\\_irancheck\\_sp\\_%' OR option_name LIKE '\\_transient\\_timeout\\_irancheck\\_sp\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->redirect_settings( 'cache', 'advanced' );
	}

	public function regenerate_key(): void {
		$this->guard( 'irancheck_regenerate_key' );
		$this->plugin->settings()->update( array( 'advanced' => array( 'rest_key' => wp_generate_password( 32, false ) ) ) );
		$this->redirect_settings( 'key', 'advanced' );
	}

	/**
	 * Download the settings as JSON, without secrets.
	 */
	public function export_settings(): void {
		$this->guard( 'irancheck_export_settings' );
		$data = $this->plugin->settings()->all();
		foreach ( array( 'telegram', 'bale' ) as $ch ) {
			$data['alerts'][ $ch ]['token'] = '';
		}
		$data['alerts']['sms']['api_key']    = '';
		$data['alerts']['sms']['password']   = '';
		$data['alerts']['webhook']['secret'] = '';
		$data['advanced']['rest_key']        = '';
		$data['advanced']['bot_secret']      = '';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="irancheck-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	public function import_settings(): void {
		$this->guard( 'irancheck_import_settings' );
		$tmp = isset( $_FILES['irancheck_import']['tmp_name'] ) ? (string) $_FILES['irancheck_import']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path from PHP's upload handling.
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->redirect_settings( 'import_failed', 'advanced' );
		}
		$json = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		if ( ! is_array( $data ) ) {
			$this->redirect_settings( 'import_failed', 'advanced' );
		}
		$clean = $this->plugin->settings()->sanitize( $data );
		// Never let an import overwrite secrets.
		unset( $clean['alerts']['telegram']['token'], $clean['alerts']['bale']['token'], $clean['alerts']['sms']['api_key'], $clean['alerts']['sms']['password'], $clean['alerts']['webhook']['secret'], $clean['advanced']['rest_key'], $clean['advanced']['bot_secret'] );
		$this->plugin->settings()->update( $clean );
		Scheduler::reschedule_digest();
		$this->redirect_settings( 'imported', 'advanced' );
	}

	private function redirect_settings( string $notice, string $tab ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'irancheck-settings',
					'tab'    => $tab,
					'notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/* ---------- view helpers ---------- */

	/**
	 * Allowed markup for the small HTML fragments (chips, dots, icons, charts) echoed by the views.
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
			'stroke-dasharray' => true,
		);
		return array(
			'span'     => array(
				'class' => true,
				'title' => true,
			),
			'i'        => array(
				'class' => true,
				'title' => true,
			),
			'svg'      => array_merge(
				$svg_common,
				array(
					'viewbox'             => true,
					'aria-hidden'         => true,
					'role'                => true,
					'aria-label'          => true,
					'width'               => true,
					'height'              => true,
					'preserveaspectratio' => true,
				)
			),
			'g'        => $svg_common,
			'path'     => array_merge( $svg_common, array( 'd' => true ) ),
			'polyline' => array_merge( $svg_common, array( 'points' => true ) ),
			'line'     => array_merge(
				$svg_common,
				array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				)
			),
			'circle'   => array_merge(
				$svg_common,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'rect'     => array_merge(
				$svg_common,
				array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
				)
			),
			'text'     => array(
				'x'           => true,
				'y'           => true,
				'class'       => true,
				'text-anchor' => true,
				'direction'   => true,
			),
			'div'      => array( 'class' => true ),
			'title'    => array(),
		);
	}

	public static function chip( string $tone, string $text ): string {
		return '<span class="irc-chip irc-' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}

	public static function dot( string $tone, string $title = '' ): string {
		return '<span class="irc-dot irc-d-' . esc_attr( $tone ) . '"' . ( $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '></span>';
	}

	public static function icon( string $name ): string {
		return wp_kses( Icons::svg( $name ), self::kses() );
	}

	public static function region_tone( string $status ): string {
		return match ( $status ) {
			'ok'  => 'ok',
			'bad' => 'bad',
			default => 'mute',
		};
	}

	/**
	 * Notice shown on every IranCheck screen while the check service is unreachable.
	 */
	public static function health_notice(): void {
		$h = \IranCheck\Api\Client::health();
		if ( $h['fail'] < 3 ) {
			return;
		}
		echo '<div class="notice notice-error irc-notice"><p>' . esc_html__( 'The check service is unreachable, so monitors are not being checked.', 'irancheck' ) . ' <code>' . esc_html( $h['error'] ) . '</code> <a href="' . esc_url( admin_url( 'admin.php?page=irancheck-settings&tab=advanced' ) ) . '">' . esc_html__( 'Connection settings', 'irancheck' ) . '</a></p></div>';
	}

	public static function open_incidents(): int {
		return Incidents::count_open();
	}

	/**
	 * Uptime strip: one cell per day.
	 *
	 * @param string[] $days ok|warn|bad|none.
	 */
	public static function uptime_strip( array $days ): string {
		$labels = array(
			'ok'   => __( 'No downtime', 'irancheck' ),
			'warn' => __( 'Some downtime', 'irancheck' ),
			'bad'  => __( 'Major downtime', 'irancheck' ),
			'none' => __( 'No data', 'irancheck' ),
		);
		$out = '<span class="irc-up" role="img" aria-label="' . esc_attr__( 'Uptime per day', 'irancheck' ) . '">';
		foreach ( $days as $d ) {
			$out .= '<i class="irc-up-' . esc_attr( $d ) . '" title="' . esc_attr( $labels[ $d ] ?? '' ) . '"></i>';
		}
		return $out . '</span>';
	}

	/**
	 * Type label helper for views.
	 */
	public static function type_label( string $type ): string {
		return Verdicts::types()[ $type ] ?? $type;
	}
}
