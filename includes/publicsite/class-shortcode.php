<?php
/**
 * [irancheck] shortcode and shared front-end renderer.
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;
use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class Shortcode {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_shortcode( 'irancheck', array( $this, 'render_shortcode' ) );
		add_action( 'init', array( $this, 'register_assets' ) );
	}

	public function register_assets(): void {
		wp_register_style( 'irancheck-public', IRANCHECK_URL . 'assets/css/public.css', array(), IRANCHECK_VERSION );
		wp_register_script( 'irancheck-public', IRANCHECK_URL . 'assets/js/public.js', array(), IRANCHECK_VERSION, true );
	}

	/**
	 * Script settings, added once on the first render.
	 */
	private function localize(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		wp_localize_script(
			'irancheck-public',
			'IranCheckPublic',
			array(
				'rest'         => esc_url_raw( rest_url( 'irancheck/v1/public' ) ),
				'pollInterval' => (int) $this->plugin->settings()->get( 'api.poll_interval', 2 ) * 1000,
				'captcha'      => 'math' === $this->plugin->settings()->get( 'front.captcha', 'math' ),
				'i18n'         => array(
					'running'   => __( 'Checking…', 'irancheck' ),
					'error'     => __( 'Something went wrong. Please try again.', 'irancheck' ),
					'iran'      => __( 'Iran', 'irancheck' ),
					'world'     => __( 'Abroad', 'irancheck' ),
					'reachable' => __( 'reachable', 'irancheck' ),
					'blocked'   => __( 'unreachable', 'irancheck' ),
					'notTested' => __( 'not tested', 'irancheck' ),
					'avg'       => __( 'average', 'irancheck' ),
					'share'     => __( 'Copy link', 'irancheck' ),
					'copied'    => __( 'Copied', 'irancheck' ),
				),
			)
		);
	}

	/**
	 * @param array<string, string>|string $atts
	 */
	public function render_shortcode( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'types' => 'http,ping',
				'scope' => 'both',
				'title' => __( 'Is your site reachable from Iran?', 'irancheck' ),
			),
			is_array( $atts ) ? $atts : array(),
			'irancheck'
		);
		return $this->render( $atts );
	}

	/**
	 * Shared renderer for the shortcode and the block.
	 *
	 * @param array{types:string, scope:string, title:string} $atts
	 */
	public function render( array $atts ): string {
		if ( ! $this->plugin->settings()->get( 'front.enabled', true ) ) {
			return '';
		}
		wp_enqueue_style( 'irancheck-public' );
		wp_enqueue_script( 'irancheck-public' );
		$this->localize();

		$allowed = array( 'http', 'ping', 'tcp', 'dns' );
		$types   = array_values( array_intersect( $allowed, array_map( 'trim', explode( ',', (string) $atts['types'] ) ) ) );
		if ( ! $types ) {
			$types = array( 'http' );
		}
		$scope = in_array( $atts['scope'], array( 'both', 'iran', 'world' ), true ) ? $atts['scope'] : 'both';
		$id    = 'irancheck-' . wp_unique_id();

		ob_start();
		?>
		<div class="irancheck" id="<?php echo esc_attr( $id ); ?>" data-scope="<?php echo esc_attr( $scope ); ?>" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<form class="irancheck-form">
				<?php if ( '' !== (string) $atts['title'] ) : ?>
					<strong class="irancheck-title"><?php echo esc_html( (string) $atts['title'] ); ?></strong>
				<?php endif; ?>
				<div class="irancheck-row">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-target"><?php esc_html_e( 'Domain or IP', 'irancheck' ); ?></label>
					<input id="<?php echo esc_attr( $id ); ?>-target" class="irancheck-input irancheck-target" type="text" name="target" placeholder="example.ir" autocomplete="off" required>
					<?php if ( count( $types ) > 1 ) : ?>
						<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-type"><?php esc_html_e( 'Check type', 'irancheck' ); ?></label>
						<select id="<?php echo esc_attr( $id ); ?>-type" class="irancheck-input irancheck-type" name="type">
							<?php foreach ( $types as $type ) : ?>
								<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( Verdicts::types()[ $type ] ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input type="hidden" name="type" class="irancheck-type" value="<?php echo esc_attr( $types[0] ); ?>">
					<?php endif; ?>
					<button class="irancheck-btn" type="submit"><?php esc_html_e( 'Check', 'irancheck' ); ?></button>
				</div>
				<div class="irancheck-row irancheck-captcha" hidden>
					<label class="irancheck-captcha-q" for="<?php echo esc_attr( $id ); ?>-captcha"></label>
					<input id="<?php echo esc_attr( $id ); ?>-captcha" class="irancheck-input irancheck-captcha-a" type="text" inputmode="numeric" autocomplete="off" aria-describedby="<?php echo esc_attr( $id ); ?>-captcha-help">
					<span id="<?php echo esc_attr( $id ); ?>-captcha-help" class="screen-reader-text"><?php esc_html_e( 'Solve the arithmetic question to prove you are human.', 'irancheck' ); ?></span>
				</div>
				<input type="text" name="website" class="irancheck-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
				<p class="irancheck-error" role="alert" hidden></p>
			</form>
			<div class="irancheck-results" aria-live="polite" hidden>
				<div class="irancheck-verdict"></div>
				<div class="irancheck-chips"></div>
				<table class="irancheck-table" hidden>
					<thead><tr><th><?php esc_html_e( 'Location', 'irancheck' ); ?></th><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th><?php esc_html_e( 'Latency', 'irancheck' ); ?></th></tr></thead>
					<tbody></tbody>
				</table>
				<button type="button" class="irancheck-share" hidden></button>
			</div>
			<?php if ( $this->plugin->settings()->get( 'front.show_credit', false ) ) : ?>
				<p class="irancheck-credit"><?php echo esc_html( sprintf( /* translators: %s: service name */ __( 'Powered by %s', 'irancheck' ), 'check-host.net' ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Helper for templates that want the current slow threshold label.
	 */
	public static function threshold_label(): string {
		return Format::ms( (int) Plugin::instance()->settings()->get( 'general.slow_threshold_ms', 300 ) );
	}
}
