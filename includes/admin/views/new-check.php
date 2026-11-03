<?php
/**
 * New check screen.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Settings           $settings
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var array{target:string,type:string} $prefill
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Admin\Icons;
use IranCheck\Data\Checks;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_nodes  = $plugin->nodes();
$irancheck_iran   = $irancheck_nodes->iran();
$irancheck_world  = $irancheck_nodes->world();
$irancheck_defs   = $irancheck_nodes->default_for_mode( 'compare' );
[ $irancheck_used, $irancheck_limit ] = $plugin->client()->quota_usage();
$irancheck_recent = Checks::list( array( 'per_page' => 3, 'source' => 'manual' ) )['items'];
$irancheck_type   = isset( Verdicts::types()[ $prefill['type'] ] ) ? $prefill['type'] : 'http';
$irancheck_world_by_country = array();
foreach ( $irancheck_world as $irancheck_n ) {
	$irancheck_world_by_country[ $irancheck_n['cc'] ][] = $irancheck_n;
}
?>
<div class="wrap irc-wrap">

	<div class="irc-page-head">
		<div>
			<h1 class="irc-title"><?php esc_html_e( 'New check', 'irancheck' ); ?></h1>
			<p class="irc-sub"><?php esc_html_e( 'Check a domain or IP from nodes inside Iran and around the world at the same time.', 'irancheck' ); ?></p>
		</div>
	</div>

	<div class="irc-cols">

		<form class="irc-card irc-main irc-form" id="irc-new-form" data-defaults="<?php echo esc_attr( wp_json_encode( array( 'compare' => $irancheck_defs, 'filtered' => $irancheck_nodes->default_for_mode( 'filtered' ), 'sanction' => $irancheck_nodes->default_for_mode( 'sanction' ), 'custom' => array() ) ) ); ?>">

			<div class="irc-field">
				<label class="irc-lbl" for="irc-target"><?php esc_html_e( 'Target', 'irancheck' ); ?></label>
				<div class="irc-inline irc-wrap-row">
					<input id="irc-target" name="target" class="irc-input irc-ltr irc-grow irc-lg" type="text" value="<?php echo esc_attr( $prefill['target'] ); ?>" placeholder="https://example.ir" autocomplete="off" required>
					<select id="irc-from-monitor" class="irc-input irc-select" aria-label="<?php esc_attr_e( 'Pick from monitors', 'irancheck' ); ?>">
						<option value=""><?php esc_html_e( 'From monitors…', 'irancheck' ); ?></option>
						<?php foreach ( \IranCheck\Data\Monitors::all( array( 'limit' => 100 ) ) as $irancheck_m ) : ?>
							<option value="<?php echo esc_attr( $irancheck_m['target'] ); ?>" data-type="<?php echo esc_attr( $irancheck_m['type'] ); ?>"><?php echo esc_html( $irancheck_m['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<span class="irc-sub-t"><?php esc_html_e( 'Domain, IP, or a full address with port (e.g. mail.example.ir:25). Persian (IDN) domains are converted automatically.', 'irancheck' ); ?></span>
			</div>

			<div class="irc-field">
				<span class="irc-lbl"><?php esc_html_e( 'Check type', 'irancheck' ); ?></span>
				<div class="irc-seg" role="group" aria-label="<?php esc_attr_e( 'Check type', 'irancheck' ); ?>">
					<?php foreach ( Verdicts::types() as $irancheck_k => $irancheck_label ) : ?>
						<button type="button" class="irc-seg-btn <?php echo $irancheck_k === $irancheck_type ? 'irc-on' : ''; ?>" data-type="<?php echo esc_attr( $irancheck_k ); ?>" aria-pressed="<?php echo $irancheck_k === $irancheck_type ? 'true' : 'false'; ?>"><?php echo esc_html( $irancheck_label ); ?></button>
					<?php endforeach; ?>
				</div>
				<input type="hidden" name="type" id="irc-type" value="<?php echo esc_attr( $irancheck_type ); ?>">
			</div>

			<div class="irc-field">
				<span class="irc-lbl"><?php esc_html_e( 'Smart mode', 'irancheck' ); ?></span>
				<div class="irc-modes">
					<?php foreach ( Verdicts::modes() as $irancheck_k => $irancheck_mode ) : ?>
						<label class="irc-mode <?php echo 'compare' === $irancheck_k ? 'irc-on' : ''; ?>">
							<input type="radio" name="mode" value="<?php echo esc_attr( $irancheck_k ); ?>" <?php checked( 'compare', $irancheck_k ); ?>>
							<span class="irc-stack">
								<strong><?php echo esc_html( $irancheck_mode['label'] ); ?></strong>
								<span class="irc-sub-t"><?php echo esc_html( $irancheck_mode['description'] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="irc-field" id="irc-nodes-field">
				<div class="irc-row-between">
					<span class="irc-lbl"><?php esc_html_e( 'Nodes', 'irancheck' ); ?> <span class="irc-chip irc-mute" id="irc-nodes-count"></span></span>
					<span class="irc-inline irc-gap">
						<a href="#" class="irc-link" data-nodes="all"><?php esc_html_e( 'Select all', 'irancheck' ); ?></a>
						<a href="#" class="irc-link" data-nodes="none"><?php esc_html_e( 'None', 'irancheck' ); ?></a>
						<a href="#" class="irc-link" data-nodes="iran"><?php esc_html_e( 'Iran only', 'irancheck' ); ?></a>
					</span>
				</div>

				<div class="irc-stack irc-gap-sm">
					<span class="irc-sub-t irc-strong">
						<?php
						/* translators: %s: node count */
						printf( esc_html__( 'Inside Iran (%s)', 'irancheck' ), esc_html( Format::digits( (string) count( $irancheck_iran ) ) ) );
						?>
					</span>
					<div class="irc-nodes">
						<?php foreach ( $irancheck_iran as $irancheck_n ) : ?>
							<label class="irc-node"><input type="checkbox" name="nodes[]" value="<?php echo esc_attr( $irancheck_n['id'] ); ?>"><span><?php echo esc_html( $irancheck_n['city_label'] ); ?></span><span class="irc-sub-t irc-ltr-inline"><?php echo esc_html( $irancheck_n['asn'] ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="irc-stack irc-gap-sm">
					<span class="irc-sub-t irc-strong">
						<?php
						/* translators: %s: node count */
						printf( esc_html__( 'Outside Iran (%s)', 'irancheck' ), esc_html( Format::digits( (string) count( $irancheck_world ) ) ) );
						?>
					</span>
					<div class="irc-nodes" id="irc-world-nodes">
						<?php
						$irancheck_shown = 0;
						foreach ( $irancheck_world as $irancheck_n ) :
							$irancheck_shown++;
							$irancheck_hidden = $irancheck_shown > 10 && ! in_array( $irancheck_n['id'], $irancheck_defs, true );
							?>
							<label class="irc-node <?php echo $irancheck_hidden ? 'irc-more-node' : ''; ?>" <?php echo $irancheck_hidden ? 'hidden' : ''; ?>><input type="checkbox" name="nodes[]" value="<?php echo esc_attr( $irancheck_n['id'] ); ?>"><span><?php echo esc_html( $irancheck_n['label'] ); ?></span></label>
						<?php endforeach; ?>
						<?php if ( count( $irancheck_world ) > 10 ) : ?>
							<button type="button" class="irc-btn irc-pill" id="irc-more-nodes">
								<?php
								/* translators: %s: number of additional nodes */
								printf( esc_html__( '+ %s more nodes', 'irancheck' ), esc_html( Format::digits( (string) max( 0, count( $irancheck_world ) - 10 ) ) ) );
								?>
							</button>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<details class="irc-details">
				<summary><?php echo wp_kses( Icons::svg( 'chevron' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Advanced options', 'irancheck' ); ?></summary>
				<div class="irc-grid-3">
					<div class="irc-field"><label class="irc-sub-t" for="irc-port"><?php esc_html_e( 'Port (TCP/UDP)', 'irancheck' ); ?></label><input id="irc-port" name="port" class="irc-input irc-ltr" type="text" inputmode="numeric" placeholder="443"></div>
					<div class="irc-field"><label class="irc-sub-t" for="irc-save"><?php esc_html_e( 'After it finishes', 'irancheck' ); ?></label><label class="irc-sw" for="irc-save"><input type="checkbox" id="irc-save" name="save_monitor" value="1"><?php esc_html_e( 'Save as a monitor', 'irancheck' ); ?></label></div>
				</div>
			</details>

			<div class="irc-form-foot">
				<button class="irc-btn irc-primary irc-wide" type="submit"><?php echo wp_kses( Icons::svg( 'play' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Start check', 'irancheck' ); ?></button>
				<span class="irc-form-error" id="irc-new-error" hidden></span>
				<span class="irc-sub-t irc-push"><?php esc_html_e( 'Usually takes 8 to 15 seconds', 'irancheck' ); ?></span>
			</div>
		</form>

		<aside class="irc-side">
			<section class="irc-card irc-pad">
				<h2 class="irc-h3"><?php esc_html_e( 'check-host.net API quota', 'irancheck' ); ?></h2>
				<div class="irc-row-between irc-sm-text"><span><?php esc_html_e( 'This hour', 'irancheck' ); ?></span><span class="irc-num"><?php /* translators: 1: used, 2: limit */ printf( esc_html__( '%1$s of %2$s', 'irancheck' ), esc_html( Format::digits( (string) $irancheck_used ) ), esc_html( Format::digits( (string) $irancheck_limit ) ) ); ?></span></div>
				<div class="irc-bar"><div class="irc-bar-fill" style="width:<?php echo esc_attr( (string) ( $irancheck_limit ? min( 100, (int) round( 100 * $irancheck_used / $irancheck_limit ) ) : 0 ) ); ?>%"></div></div>
				<span class="irc-sub-t">
					<?php
					/* translators: %s: seconds */
					printf( esc_html__( 'Identical checks are cached for %s seconds so the quota is not wasted.', 'irancheck' ), esc_html( Format::digits( (string) $settings->get( 'api.cache_ttl', 60 ) ) ) );
					?>
				</span>
			</section>

			<section class="irc-card irc-pad">
				<h2 class="irc-h3"><?php esc_html_e( 'How does the automatic verdict work?', 'irancheck' ); ?></h2>
				<ul class="irc-bullets">
					<li><?php echo wp_kses( Admin::dot( 'flt' ), \IranCheck\Admin\Admin::kses() ); ?><span><strong><?php esc_html_e( 'Possible filtering:', 'irancheck' ); ?></strong> <?php esc_html_e( 'Iranian nodes time out or get reset while foreign nodes answer normally.', 'irancheck' ); ?></span></li>
					<li><?php echo wp_kses( Admin::dot( 'bad' ), \IranCheck\Admin\Admin::kses() ); ?><span><strong><?php esc_html_e( 'Possible block:', 'irancheck' ); ?></strong> <?php esc_html_e( 'One side receives 403/451 or an “Access denied” page while the other side gets 200.', 'irancheck' ); ?></span></li>
					<li><?php echo wp_kses( Admin::dot( 'warn' ), \IranCheck\Admin\Admin::kses() ); ?><span><strong><?php esc_html_e( 'Slow:', 'irancheck' ); ?></strong> <?php /* translators: %s: milliseconds */ printf( esc_html__( 'A valid answer, but slower than the configured threshold (currently %s).', 'irancheck' ), esc_html( Format::ms( (int) $settings->get( 'general.slow_threshold_ms', 300 ) ) ) ); ?></span></li>
					<li><?php echo wp_kses( Admin::dot( 'ok' ), \IranCheck\Admin\Admin::kses() ); ?><span><strong><?php esc_html_e( 'Reachable:', 'irancheck' ); ?></strong> <?php esc_html_e( 'Every node received a successful answer in a reasonable time.', 'irancheck' ); ?></span></li>
				</ul>
			</section>

			<section class="irc-card irc-pad">
				<h2 class="irc-h3"><?php esc_html_e( 'Your recent checks', 'irancheck' ); ?></h2>
				<ul class="irc-mini-list">
					<?php if ( ! $irancheck_recent ) : ?>
						<li class="irc-sub-t"><?php esc_html_e( 'Nothing yet.', 'irancheck' ); ?></li>
					<?php endif; ?>
					<?php foreach ( $irancheck_recent as $irancheck_c ) : ?>
						<li><a class="irc-link irc-ltr-inline" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_c['id'] ) ); ?>"><?php echo esc_html( $irancheck_c['target'] ); ?></a><?php echo wp_kses( Admin::chip( Verdicts::tone( $irancheck_c['verdict'] ), Verdicts::short( $irancheck_c['verdict'] ) ), \IranCheck\Admin\Admin::kses() ); ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		</aside>
	</div>
</div>
