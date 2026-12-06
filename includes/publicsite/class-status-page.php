<?php
/**
 * [irancheck_status] shortcode: a public status page for selected monitors.
 *
 * Shows monitor names (never their addresses), current state and 30-day uptime.
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class StatusPage {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_shortcode( 'irancheck_status', array( $this, 'render' ) );
	}

	/**
	 * @param array<string, string>|string $atts
	 */
	public function render( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'ids'   => '',
				'days'  => '30',
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'irancheck_status'
		);
		$days = max( 7, min( 90, (int) $atts['days'] ) );
		$ids  = array_filter( array_map( 'intval', explode( ',', (string) $atts['ids'] ) ) );

		wp_enqueue_style( 'irancheck-public' );

		$key  = 'irancheck_sp_' . md5( implode( ',', $ids ) . '|' . $days . '|' . $atts['title'] . '|' . determine_locale() );
		$html = get_transient( $key );
		if ( is_string( $html ) ) {
			return $html;
		}

		$monitors = Monitors::for_status_page( $ids );
		$labels   = array(
			'ok'      => __( 'Operational', 'irancheck' ),
			'warn'    => __( 'Degraded', 'irancheck' ),
			'down'    => __( 'Outage', 'irancheck' ),
			'unknown' => __( 'No data', 'irancheck' ),
			'paused'  => __( 'Paused', 'irancheck' ),
		);

		ob_start();
		?>
		<div class="irancheck-status" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( '' !== (string) $atts['title'] ) : ?>
				<h3 class="irancheck-status-title"><?php echo esc_html( (string) $atts['title'] ); ?></h3>
			<?php endif; ?>
			<?php if ( ! $monitors ) : ?>
				<p class="irancheck-status-empty"><?php esc_html_e( 'Nothing to show yet.', 'irancheck' ); ?></p>
			<?php endif; ?>
			<ul class="irancheck-status-list">
				<?php
				foreach ( $monitors as $m ) :
					$state  = $m['enabled'] ? (string) $m['status'] : 'paused';
					$up     = Monitors::uptime( (int) $m['id'], $days );
					?>
					<li class="irancheck-status-row">
						<div class="irancheck-status-head">
							<span class="irancheck-status-name"><?php echo esc_html( (string) $m['name'] ); ?></span>
							<span class="irancheck-status-state irc-s-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $labels[ $state ] ?? $labels['unknown'] ); ?></span>
						</div>
						<div class="irancheck-status-bars" aria-hidden="true">
							<?php foreach ( $up['days'] as $d ) : ?>
								<i class="irc-b-<?php echo esc_attr( $d ); ?>"></i>
							<?php endforeach; ?>
						</div>
						<div class="irancheck-status-meta">
							<?php
							/* translators: 1: uptime percentage, 2: number of days */
							echo esc_html( sprintf( __( '%1$s uptime in the last %2$s days', 'irancheck' ), Format::percent( (float) $up['overall'] ), Format::digits( (string) $days ) ) );
							?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $monitors ) : ?>
				<p class="irancheck-status-updated">
					<?php
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Updated %s', 'irancheck' ), Format::datetime( time(), 'short' ) ) );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
		$html = (string) ob_get_clean();
		set_transient( $key, $html, 5 * MINUTE_IN_SECONDS );
		return $html;
	}
}
