<?php
/**
 * Monitors: list and add/edit form.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var string                        $status
 * @var string                        $search
 * @var array<string, mixed>|null     $edit
 * @var bool                          $adding
 * @var array{target:string,type:string,mode:string} $prefill
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Presenter;
use IranCheck\Helpers\Verdicts;
use IranCheck\Rest\AdminController;

defined( 'ABSPATH' ) || exit;

$irancheck_counts   = Monitors::counts();
$irancheck_monitors = Monitors::all(
	array(
		'status' => $status,
		'search' => $search,
		'limit'  => 200,
	)
);
$irancheck_enabled  = $plugin->notifier()->enabled_keys();
$irancheck_base     = admin_url( 'admin.php?page=irancheck-monitors' );
$irancheck_filters  = array(
	''       => array( __( 'All', 'irancheck' ), $irancheck_counts['total'] ),
	'down'   => array( __( 'Down', 'irancheck' ), $irancheck_counts['down'] ),
	'warn'   => array( __( 'Warning', 'irancheck' ), $irancheck_counts['warn'] ),
	'paused' => array( __( 'Paused', 'irancheck' ), $irancheck_counts['paused'] ),
);
?>
<div class="irc-head">
	<h1><?php esc_html_e( 'Monitors', 'irancheck' ); ?></h1>
	<div class="irc-actions">
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export' ), 'irancheck_export' ) ); ?>"><?php esc_html_e( 'Report (CSV)', 'irancheck' ); ?></a>
		<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'add', 1, $irancheck_base ) ); ?>"><?php esc_html_e( 'Add monitor', 'irancheck' ); ?></a>
	</div>
</div>

<?php Admin::health_notice(); ?>

<?php
if ( $adding || $edit ) :
	$irancheck_f = array(
		'id'           => $edit['id'] ?? 0,
		'name'         => $edit['name'] ?? '',
		'target'       => $edit['target'] ?? $prefill['target'],
		'type'         => $edit['type'] ?? ( isset( Verdicts::types()[ $prefill['type'] ] ) ? $prefill['type'] : 'http' ),
		'mode'         => $edit['mode'] ?? ( isset( Verdicts::modes()[ $prefill['mode'] ] ) ? $prefill['mode'] : 'compare' ),
		'nodes'        => $edit['nodes'] ?? array(),
		'interval_min' => $edit['interval_min'] ?? 5,
		'channels'     => $edit['channels'] ?? AdminController::CHANNELS,
		'is_public'    => ! empty( $edit['is_public'] ),
	);
	?>
	<form class="irc-card" id="irc-monitor-form" data-id="<?php echo esc_attr( (string) $irancheck_f['id'] ); ?>">
		<h2><?php echo $edit ? esc_html__( 'Edit monitor', 'irancheck' ) : esc_html__( 'New monitor', 'irancheck' ); ?></h2>
		<div class="irc-grid">
			<label class="irc-field"><span><?php esc_html_e( 'Address', 'irancheck' ); ?></span><input name="target" class="irc-ltr" type="text" value="<?php echo esc_attr( $irancheck_f['target'] ); ?>" placeholder="https://example.ir" required></label>
			<label class="irc-field"><span><?php esc_html_e( 'Name', 'irancheck' ); ?></span><input name="name" type="text" value="<?php echo esc_attr( $irancheck_f['name'] ); ?>"></label>
			<label class="irc-field"><span><?php esc_html_e( 'Type', 'irancheck' ); ?></span>
				<select name="type">
					<?php foreach ( Verdicts::types() as $irancheck_k => $irancheck_l ) : ?>
						<option value="<?php echo esc_attr( $irancheck_k ); ?>" <?php selected( $irancheck_k, $irancheck_f['type'] ); ?>><?php echo esc_html( $irancheck_l ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="irc-field"><span><?php esc_html_e( 'Every', 'irancheck' ); ?></span>
				<select name="interval_min">
					<?php foreach ( array( 1, 2, 5, 10, 15, 30, 60, 180, 360, 720, 1440 ) as $irancheck_i ) : ?>
						<option value="<?php echo esc_attr( (string) $irancheck_i ); ?>" <?php selected( $irancheck_i, (int) $irancheck_f['interval_min'] ); ?>><?php echo esc_html( $irancheck_i >= 60 ? Format::duration( $irancheck_i * 60 ) : Format::digits( sprintf( /* translators: %s: minutes */ _n( '%s minute', '%s minutes', $irancheck_i, 'irancheck' ), $irancheck_i ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<fieldset class="irc-field">
			<span><?php esc_html_e( 'Alerts', 'irancheck' ); ?></span>
			<div class="irc-checks">
				<?php foreach ( AdminController::CHANNELS as $irancheck_ch ) : ?>
					<label class="<?php echo in_array( $irancheck_ch, $irancheck_enabled, true ) ? '' : 'irc-off'; ?>"><input type="checkbox" name="channels[]" value="<?php echo esc_attr( $irancheck_ch ); ?>" <?php checked( in_array( $irancheck_ch, (array) $irancheck_f['channels'], true ) ); ?>> <?php echo esc_html( Presenter::channel_label( $irancheck_ch ) ); ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<details class="irc-more">
			<summary><?php esc_html_e( 'Options', 'irancheck' ); ?></summary>
			<div class="irc-grid">
				<?php
				$irancheck_selected = (array) $irancheck_f['nodes'];
				$irancheck_mode     = (string) $irancheck_f['mode'];
				require __DIR__ . '/partials/nodes.php';
				?>
				<label class="irc-field"><span><?php esc_html_e( 'Port', 'irancheck' ); ?></span><input name="port" class="irc-ltr small-text" type="text" inputmode="numeric" placeholder="443"></label>
				<label class="irc-field"><span><?php esc_html_e( 'Mute alerts for (hours)', 'irancheck' ); ?></span><input name="maintenance_hours" class="irc-ltr small-text" type="text" inputmode="numeric" placeholder="0"></label>
				<label class="irc-inline"><input type="checkbox" name="is_public" value="1" <?php checked( $irancheck_f['is_public'] ); ?>> <?php esc_html_e( 'Show on the status page', 'irancheck' ); ?></label>
			</div>
		</details>
		<p class="irc-error" hidden></p>
		<p class="irc-form-foot">
			<button class="button button-primary" type="submit"><?php echo $edit ? esc_html__( 'Save', 'irancheck' ) : esc_html__( 'Create', 'irancheck' ); ?></button>
			<a class="button-link" href="<?php echo esc_url( $irancheck_base ); ?>"><?php esc_html_e( 'Cancel', 'irancheck' ); ?></a>
		</p>
	</form>
<?php endif; ?>

<div class="irc-toolbar">
	<nav class="irc-tabs">
		<?php foreach ( $irancheck_filters as $irancheck_k => [ $irancheck_label, $irancheck_n ] ) : ?>
			<a class="<?php echo $irancheck_k === $status ? 'irc-on' : ''; ?>" href="<?php echo esc_url( $irancheck_k ? add_query_arg( 'status', $irancheck_k, $irancheck_base ) : $irancheck_base ); ?>"><?php echo esc_html( $irancheck_label ); ?> <span class="irc-muted"><?php echo esc_html( Format::digits( (string) $irancheck_n ) ); ?></span></a>
		<?php endforeach; ?>
	</nav>
	<form method="get" class="irc-search">
		<input type="hidden" name="page" value="irancheck-monitors">
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search…', 'irancheck' ); ?>" aria-label="<?php esc_attr_e( 'Search', 'irancheck' ); ?>">
	</form>
</div>

<section class="irc-card">
	<?php if ( ! $irancheck_monitors ) : ?>
		<div class="irc-empty">
			<p><?php esc_html_e( 'No monitors here.', 'irancheck' ); ?></p>
			<?php if ( ! $irancheck_counts['total'] ) : ?>
				<button type="button" class="button button-primary" id="irc-monitor-site" data-target="<?php echo esc_attr( home_url( '/' ) ); ?>"><?php esc_html_e( 'Monitor this site', 'irancheck' ); ?></button>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<table class="irc-table" id="irc-monitors-table">
			<thead><tr><th><?php esc_html_e( 'Name', 'irancheck' ); ?></th><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( '30 days', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( 'Last check', 'irancheck' ); ?></th><th></th></tr></thead>
			<tbody>
				<?php foreach ( $irancheck_monitors as $irancheck_m ) : ?>
					<?php $irancheck_p = $presenter->monitor( $irancheck_m ); ?>
					<tr data-id="<?php echo esc_attr( (string) $irancheck_p['id'] ); ?>" class="<?php echo $irancheck_p['enabled'] ? '' : 'irc-paused'; ?>">
						<td>
							<a href="<?php echo esc_url( add_query_arg( 'view', $irancheck_p['id'], $irancheck_base ) ); ?>"><strong><bdi><?php echo esc_html( $irancheck_p['name'] ); ?></bdi></strong></a>
							<div class="irc-muted irc-ltr-inline irc-small"><?php echo esc_html( $irancheck_p['target'] ); ?></div>
						</td>
						<td>
							<?php echo wp_kses( Admin::chip( $irancheck_p['enabled'] ? Verdicts::tone( $irancheck_p['verdict'] ) : 'mute', $irancheck_p['enabled'] ? $irancheck_p['verdict_short'] : __( 'Paused', 'irancheck' ) ), Admin::kses() ); ?>
							<?php if ( $irancheck_p['maintenance'] ) : ?>
								<span class="irc-muted irc-small" title="<?php echo esc_attr( $irancheck_p['maintenance'] ); ?>">🔕</span>
							<?php endif; ?>
						</td>
						<td class="irc-hide-sm"><?php echo wp_kses( Admin::uptime_strip( array_slice( $irancheck_p['uptime']['days'], -30 ) ), Admin::kses() ); ?> <span class="irc-small irc-num"><?php echo esc_html( $irancheck_p['uptime_label'] ); ?></span></td>
						<td class="irc-muted irc-hide-sm"><?php echo esc_html( $irancheck_p['last_run_ago'] ); ?></td>
						<td class="irc-row-actions">
							<button type="button" class="irc-ib" data-action="run" title="<?php esc_attr_e( 'Run now', 'irancheck' ); ?>" aria-label="<?php esc_attr_e( 'Run now', 'irancheck' ); ?>"><?php echo Admin::icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Admin::icon(). ?></button>
							<a class="irc-ib" href="<?php echo esc_url( add_query_arg( 'edit', $irancheck_p['id'], $irancheck_base ) ); ?>" title="<?php esc_attr_e( 'Edit', 'irancheck' ); ?>" aria-label="<?php esc_attr_e( 'Edit', 'irancheck' ); ?>"><?php echo Admin::icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<button type="button" class="irc-ib" data-action="toggle" title="<?php echo $irancheck_p['enabled'] ? esc_attr__( 'Pause', 'irancheck' ) : esc_attr__( 'Resume', 'irancheck' ); ?>" aria-label="<?php echo $irancheck_p['enabled'] ? esc_attr__( 'Pause', 'irancheck' ) : esc_attr__( 'Resume', 'irancheck' ); ?>"><?php echo Admin::icon( $irancheck_p['enabled'] ? 'pause' : 'play' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							<button type="button" class="irc-ib irc-danger" data-action="delete" title="<?php esc_attr_e( 'Delete', 'irancheck' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'irancheck' ); ?>"><?php echo Admin::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</section>

<?php $irancheck_incidents = \IranCheck\Data\Incidents::recent( 8 ); ?>
<?php if ( $irancheck_incidents && ! $adding && ! $edit ) : ?>
	<section class="irc-card">
		<div class="irc-card-head"><h2><?php esc_html_e( 'Incidents', 'irancheck' ); ?></h2></div>
		<table class="irc-table">
			<tbody>
				<?php foreach ( $irancheck_incidents as $irancheck_i ) : ?>
					<?php $irancheck_ip = $presenter->incident( $irancheck_i ); ?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'view', $irancheck_ip['monitor_id'], $irancheck_base ) ); ?>"><bdi><?php echo esc_html( $irancheck_ip['monitor_name'] ?: '#' . $irancheck_ip['monitor_id'] ); ?></bdi</a></td>
						<td><?php echo wp_kses( Admin::chip( $irancheck_ip['tone'], 'open' === $irancheck_ip['status'] ? $irancheck_ip['verdict_short'] : $irancheck_ip['status_label'] ), Admin::kses() ); ?></td>
						<td class="irc-muted irc-num"><?php echo esc_html( $irancheck_ip['started_at'] ); ?></td>
						<td class="irc-muted irc-num irc-hide-sm"><?php echo esc_html( $irancheck_ip['duration'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
<?php endif; ?>
