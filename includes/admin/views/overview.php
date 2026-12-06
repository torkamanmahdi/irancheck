<?php
/**
 * Overview: quick check, monitors at a glance, recent checks.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Settings           $settings
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var array{target:string,type:string} $prefill
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Data\Checks;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_counts   = Monitors::counts();
$irancheck_monitors = Monitors::all( array( 'limit' => 10 ) );
$irancheck_recent   = Checks::list( array( 'per_page' => 5, 'source' => 'manual' ) )['items'];
$irancheck_type     = isset( Verdicts::types()[ $prefill['type'] ] ) ? $prefill['type'] : 'http';
$irancheck_uptime   = Monitors::global_uptime( 30 );
?>
<div class="irc-head">
	<h1><?php esc_html_e( 'IranCheck', 'irancheck' ); ?></h1>
	<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors&add=1' ) ); ?>"><?php esc_html_e( 'Add monitor', 'irancheck' ); ?></a>
</div>

<?php Admin::health_notice(); ?>

<form class="irc-card irc-check" id="irc-check-form">
	<div class="irc-check-row">
		<input id="irc-target" name="target" class="irc-ltr" type="text" value="<?php echo esc_attr( $prefill['target'] ); ?>" placeholder="example.ir" autocomplete="off" required aria-label="<?php esc_attr_e( 'Domain, IP or URL', 'irancheck' ); ?>">
		<select name="type" id="irc-type" aria-label="<?php esc_attr_e( 'Check type', 'irancheck' ); ?>">
			<?php foreach ( Verdicts::types() as $irancheck_k => $irancheck_l ) : ?>
				<option value="<?php echo esc_attr( $irancheck_k ); ?>" <?php selected( $irancheck_k, $irancheck_type ); ?>><?php echo esc_html( $irancheck_l ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button button-primary" type="submit"><?php esc_html_e( 'Check', 'irancheck' ); ?></button>
	</div>
	<details class="irc-more">
		<summary><?php esc_html_e( 'Options', 'irancheck' ); ?></summary>
		<div class="irc-grid">
			<?php
			$irancheck_selected = array();
			$irancheck_mode     = 'compare';
			require __DIR__ . '/partials/nodes.php';
			?>
			<label class="irc-field irc-port"><span><?php esc_html_e( 'Port', 'irancheck' ); ?></span><input name="port" class="irc-ltr small-text" type="text" inputmode="numeric" placeholder="443"></label>
			<label class="irc-inline"><input type="checkbox" name="save_monitor" value="1"> <?php esc_html_e( 'Also save as a monitor', 'irancheck' ); ?></label>
		</div>
	</details>
	<p class="irc-error" hidden></p>
</form>

<section class="irc-card">
	<div class="irc-card-head">
		<h2><?php esc_html_e( 'Monitors', 'irancheck' ); ?></h2>
		<?php if ( $irancheck_uptime['total'] ) : ?>
			<span class="irc-muted">
				<?php
				/* translators: %s: uptime percentage */
				echo esc_html( sprintf( __( 'Uptime 30 days: %s', 'irancheck' ), Format::percent( (float) $irancheck_uptime['overall'] ) ) );
				?>
			</span>
		<?php endif; ?>
	</div>
	<?php if ( ! $irancheck_monitors ) : ?>
		<div class="irc-empty">
			<p><?php esc_html_e( 'No monitors yet.', 'irancheck' ); ?></p>
			<button type="button" class="button button-primary" id="irc-monitor-site" data-target="<?php echo esc_attr( home_url( '/' ) ); ?>"><?php esc_html_e( 'Monitor this site', 'irancheck' ); ?></button>
		</div>
	<?php else : ?>
		<table class="irc-table">
			<thead><tr><th><?php esc_html_e( 'Name', 'irancheck' ); ?></th><th><?php esc_html_e( 'Iran', 'irancheck' ); ?></th><th><?php esc_html_e( 'Abroad', 'irancheck' ); ?></th><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( 'Last check', 'irancheck' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $irancheck_monitors as $irancheck_m ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors&view=' . (int) $irancheck_m['id'] ) ); ?>"><strong><bdi><?php echo esc_html( $irancheck_m['name'] ); ?></bdi></strong></a></td>
						<td><?php echo wp_kses( Admin::dot( Admin::region_tone( (string) $irancheck_m['status_iran'] ) ), Admin::kses() ); ?></td>
						<td><?php echo wp_kses( Admin::dot( Admin::region_tone( (string) $irancheck_m['status_world'] ) ), Admin::kses() ); ?></td>
						<td><?php echo wp_kses( Admin::chip( $irancheck_m['enabled'] ? Verdicts::tone( (string) $irancheck_m['verdict'] ) : 'mute', $irancheck_m['enabled'] ? Verdicts::short( (string) $irancheck_m['verdict'] ) : __( 'Paused', 'irancheck' ) ), Admin::kses() ); ?></td>
						<td class="irc-muted irc-hide-sm"><?php echo esc_html( Format::ago( $irancheck_m['last_run_at'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $irancheck_counts['total'] > count( $irancheck_monitors ) ) : ?>
			<p class="irc-foot"><a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors' ) ); ?>"><?php esc_html_e( 'All monitors', 'irancheck' ); ?></a></p>
		<?php endif; ?>
	<?php endif; ?>
</section>

<?php if ( $irancheck_recent ) : ?>
	<section class="irc-card">
		<div class="irc-card-head">
			<h2><?php esc_html_e( 'Recent checks', 'irancheck' ); ?></h2>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results' ) ); ?>"><?php esc_html_e( 'History', 'irancheck' ); ?></a>
		</div>
		<table class="irc-table">
			<tbody>
				<?php foreach ( $irancheck_recent as $irancheck_c ) : ?>
					<?php $irancheck_v = 'running' === $irancheck_c['status'] ? Verdicts::PENDING : (string) $irancheck_c['verdict']; ?>
					<tr>
						<td><a class="irc-ltr-inline" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_c['id'] ) ); ?>"><?php echo esc_html( $irancheck_c['target'] ); ?></a></td>
						<td class="irc-muted"><?php echo esc_html( Admin::type_label( (string) $irancheck_c['type'] ) ); ?></td>
						<td><?php echo wp_kses( Admin::chip( Verdicts::tone( $irancheck_v ), Verdicts::short( $irancheck_v ) ), Admin::kses() ); ?></td>
						<td class="irc-muted irc-hide-sm"><?php echo esc_html( Format::ago( $irancheck_c['created_at'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
<?php endif; ?>
