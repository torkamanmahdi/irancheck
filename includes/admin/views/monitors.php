<?php
/**
 * Monitors screen: list, incidents and add/edit form.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Settings           $settings
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var string                        $status
 * @var string                        $search
 * @var array<string, mixed>|null     $edit
 * @var bool                          $adding
 * @var array{target:string,type:string,mode:string} $prefill
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Admin\Icons;
use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_counts   = Monitors::counts();
$irancheck_monitors = Monitors::all(
	array(
		'status' => $status,
		'search' => $search,
		'limit'  => 200,
	)
);
$irancheck_incidents = Incidents::recent( 10 );
$irancheck_nodes     = $plugin->nodes();
$irancheck_iran      = $irancheck_nodes->iran();
$irancheck_world     = $irancheck_nodes->world();
$irancheck_show_form = $adding || $edit;
$irancheck_form      = array(
	'id'           => $edit['id'] ?? 0,
	'name'         => $edit['name'] ?? '',
	'target'       => $edit['target'] ?? $prefill['target'],
	'type'         => $edit['type'] ?? ( isset( Verdicts::types()[ $prefill['type'] ] ) ? $prefill['type'] : 'http' ),
	'mode'         => $edit['mode'] ?? ( isset( Verdicts::modes()[ $prefill['mode'] ] ) ? $prefill['mode'] : 'compare' ),
	'nodes'        => $edit['nodes'] ?? array(),
	'interval_min' => $edit['interval_min'] ?? 5,
	'channels'     => $edit['channels'] ?? array( 'telegram', 'bale', 'email' ),
);
$irancheck_filters = array(
	''       => array( __( 'All', 'irancheck' ), $irancheck_counts['total'], '' ),
	'ok'     => array( __( 'Healthy', 'irancheck' ), $irancheck_counts['ok'], 'ok' ),
	'warn'   => array( __( 'Warning', 'irancheck' ), $irancheck_counts['warn'], 'warn' ),
	'down'   => array( __( 'Down', 'irancheck' ), $irancheck_counts['down'], 'bad' ),
	'paused' => array( __( 'Paused', 'irancheck' ), $irancheck_counts['paused'], 'mute' ),
);
$irancheck_channel_icons = array( 'telegram', 'bale', 'email' );
$irancheck_enabled_channels = $plugin->notifier()->enabled_keys();
?>
<div class="wrap irc-wrap">

	<div class="irc-page-head">
		<div>
			<h1 class="irc-title"><?php esc_html_e( 'Monitors', 'irancheck' ); ?></h1>
			<p class="irc-sub"><?php esc_html_e( 'Automatic, periodic checks from Iran and the world, with alerts the moment the status changes.', 'irancheck' ); ?></p>
		</div>
		<div class="irc-actions">
			<a class="irc-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export' ), 'irancheck_export' ) ); ?>"><?php echo wp_kses( Icons::svg( 'download' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Export monthly report', 'irancheck' ); ?></a>
			<a class="irc-btn irc-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors&add=1' ) ); ?>"><?php echo wp_kses( Icons::svg( 'plus' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Add monitor', 'irancheck' ); ?></a>
		</div>
	</div>

	<?php if ( $irancheck_show_form ) : ?>
		<form class="irc-card irc-form irc-monitor-form" id="irc-monitor-form" data-id="<?php echo esc_attr( (string) $irancheck_form['id'] ); ?>" data-defaults="<?php echo esc_attr( wp_json_encode( array( 'compare' => $irancheck_nodes->default_for_mode( 'compare' ), 'filtered' => $irancheck_nodes->default_for_mode( 'filtered' ), 'sanction' => $irancheck_nodes->default_for_mode( 'sanction' ), 'custom' => array() ) ) ); ?>">
			<div class="irc-row-between">
				<h2 class="irc-h3"><?php echo $edit ? esc_html__( 'Edit monitor', 'irancheck' ) : esc_html__( 'New monitor', 'irancheck' ); ?></h2>
				<a class="irc-link" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors' ) ); ?>"><?php esc_html_e( 'Cancel', 'irancheck' ); ?></a>
			</div>
			<div class="irc-grid-3">
				<div class="irc-field"><label class="irc-lbl" for="irc-m-name"><?php esc_html_e( 'Name', 'irancheck' ); ?></label><input id="irc-m-name" name="name" class="irc-input" type="text" value="<?php echo esc_attr( $irancheck_form['name'] ); ?>" placeholder="<?php esc_attr_e( 'Main shop', 'irancheck' ); ?>"></div>
				<div class="irc-field"><label class="irc-lbl" for="irc-m-target"><?php esc_html_e( 'Target', 'irancheck' ); ?></label><input id="irc-m-target" name="target" class="irc-input irc-ltr" type="text" value="<?php echo esc_attr( $irancheck_form['target'] ); ?>" placeholder="https://example.ir" required></div>
				<div class="irc-field"><label class="irc-lbl" for="irc-m-type"><?php esc_html_e( 'Check type', 'irancheck' ); ?></label><select id="irc-m-type" name="type" class="irc-input irc-select"><?php foreach ( Verdicts::types() as $irancheck_k => $irancheck_l ) : ?><option value="<?php echo esc_attr( $irancheck_k ); ?>" <?php selected( $irancheck_k, $irancheck_form['type'] ); ?>><?php echo esc_html( $irancheck_l ); ?></option><?php endforeach; ?></select></div>
				<div class="irc-field"><label class="irc-lbl" for="irc-m-interval"><?php esc_html_e( 'Interval', 'irancheck' ); ?></label><select id="irc-m-interval" name="interval_min" class="irc-input irc-select"><?php foreach ( array( 1, 2, 5, 10, 15, 30, 60, 180, 360, 720, 1440 ) as $irancheck_i ) : ?><option value="<?php echo esc_attr( (string) $irancheck_i ); ?>" <?php selected( $irancheck_i, (int) $irancheck_form['interval_min'] ); ?>><?php /* translators: %s: minutes */ echo esc_html( Format::digits( sprintf( _n( 'every %s minute', 'every %s minutes', $irancheck_i, 'irancheck' ), $irancheck_i ) ) ); ?></option><?php endforeach; ?></select></div>
				<div class="irc-field"><label class="irc-lbl" for="irc-m-port"><?php esc_html_e( 'Port (TCP/UDP)', 'irancheck' ); ?></label><input id="irc-m-port" name="port" class="irc-input irc-ltr" type="text" inputmode="numeric" placeholder="443"></div>
				<div class="irc-field"><span class="irc-lbl"><?php esc_html_e( 'Alert channels', 'irancheck' ); ?></span><div class="irc-inline irc-wrap-row irc-gap">
					<?php foreach ( $irancheck_channel_icons as $irancheck_ch ) : ?>
						<label class="irc-sw"><input type="checkbox" name="channels[]" value="<?php echo esc_attr( $irancheck_ch ); ?>" <?php checked( in_array( $irancheck_ch, (array) $irancheck_form['channels'], true ) ); ?>><?php echo esc_html( \IranCheck\Helpers\Presenter::channel_label( $irancheck_ch ) ); ?><?php echo in_array( $irancheck_ch, $irancheck_enabled_channels, true ) ? '' : ' <span class="irc-sub-t">(' . esc_html__( 'off', 'irancheck' ) . ')</span>'; ?></label>
					<?php endforeach; ?>
				</div></div>
			</div>
			<div class="irc-field">
				<span class="irc-lbl"><?php esc_html_e( 'Smart mode', 'irancheck' ); ?></span>
				<div class="irc-modes">
					<?php foreach ( Verdicts::modes() as $irancheck_k => $irancheck_mode ) : ?>
						<label class="irc-mode <?php echo $irancheck_k === $irancheck_form['mode'] ? 'irc-on' : ''; ?>"><input type="radio" name="mode" value="<?php echo esc_attr( $irancheck_k ); ?>" <?php checked( $irancheck_k, $irancheck_form['mode'] ); ?>><span class="irc-stack"><strong><?php echo esc_html( $irancheck_mode['label'] ); ?></strong><span class="irc-sub-t"><?php echo esc_html( $irancheck_mode['description'] ); ?></span></span></label>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="irc-field" id="irc-nodes-field">
				<div class="irc-row-between"><span class="irc-lbl"><?php esc_html_e( 'Nodes', 'irancheck' ); ?> <span class="irc-chip irc-mute" id="irc-nodes-count"></span></span><span class="irc-inline irc-gap"><a href="#" class="irc-link" data-nodes="all"><?php esc_html_e( 'Select all', 'irancheck' ); ?></a><a href="#" class="irc-link" data-nodes="none"><?php esc_html_e( 'None', 'irancheck' ); ?></a><a href="#" class="irc-link" data-nodes="iran"><?php esc_html_e( 'Iran only', 'irancheck' ); ?></a></span></div>
				<div class="irc-nodes">
					<?php foreach ( $irancheck_iran as $irancheck_n ) : ?>
						<label class="irc-node"><input type="checkbox" name="nodes[]" value="<?php echo esc_attr( $irancheck_n['id'] ); ?>" <?php checked( in_array( $irancheck_n['id'], (array) $irancheck_form['nodes'], true ) ); ?>><span><?php echo esc_html( $irancheck_n['city_label'] ); ?></span><span class="irc-sub-t irc-ltr-inline"><?php echo esc_html( $irancheck_n['asn'] ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<div class="irc-nodes">
					<?php foreach ( $irancheck_world as $irancheck_n ) : ?>
						<label class="irc-node"><input type="checkbox" name="nodes[]" value="<?php echo esc_attr( $irancheck_n['id'] ); ?>" <?php checked( in_array( $irancheck_n['id'], (array) $irancheck_form['nodes'], true ) ); ?>><span><?php echo esc_html( $irancheck_n['label'] ); ?></span></label>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="irc-form-foot">
				<button class="irc-btn irc-primary irc-wide" type="submit"><?php echo wp_kses( Icons::svg( 'check' ), \IranCheck\Admin\Admin::kses() ); ?><?php echo $edit ? esc_html__( 'Save changes', 'irancheck' ) : esc_html__( 'Create monitor', 'irancheck' ); ?></button>
				<span class="irc-form-error" id="irc-monitor-error" hidden></span>
			</div>
		</form>
	<?php endif; ?>

	<div class="irc-inline irc-wrap-row irc-gap-sm irc-filters">
		<?php foreach ( $irancheck_filters as $irancheck_k => [ $irancheck_label, $irancheck_n, $irancheck_tone ] ) : ?>
			<a class="irc-filter-tab <?php echo $irancheck_k === $status ? 'irc-on' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors' . ( $irancheck_k ? '&status=' . $irancheck_k : '' ) ) ); ?>"><?php echo wp_kses( $irancheck_tone ? Admin::dot( $irancheck_tone ) : '', \IranCheck\Admin\Admin::kses() ); ?><?php echo esc_html( $irancheck_label ); ?> <span class="irc-num"><?php echo esc_html( Format::digits( (string) $irancheck_n ) ); ?></span></a>
		<?php endforeach; ?>
		<form method="get" class="irc-push irc-inline irc-gap-sm">
			<input type="hidden" name="page" value="irancheck-monitors">
			<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
			<label class="screen-reader-text" for="irc-m-search"><?php esc_html_e( 'Search', 'irancheck' ); ?></label>
			<input id="irc-m-search" class="irc-input" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name or domain…', 'irancheck' ); ?>">
		</form>
	</div>

	<section class="irc-card">
		<div class="irc-scroll">
			<table class="irc-table" id="irc-monitors-table">
				<thead><tr><th><?php esc_html_e( 'Monitor', 'irancheck' ); ?></th><th><?php esc_html_e( 'Type', 'irancheck' ); ?></th><th><?php esc_html_e( 'Interval', 'irancheck' ); ?></th><th><?php esc_html_e( 'Iran / world', 'irancheck' ); ?></th><th><?php esc_html_e( 'Uptime, 30 days', 'irancheck' ); ?></th><th><?php esc_html_e( 'Last check', 'irancheck' ); ?></th><th><?php esc_html_e( 'Alerts', 'irancheck' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php if ( ! $irancheck_monitors ) : ?>
						<tr><td colspan="8" class="irc-empty"><?php esc_html_e( 'No monitors here yet.', 'irancheck' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $irancheck_monitors as $irancheck_m ) : ?>
						<?php $irancheck_p = $presenter->monitor( $irancheck_m ); ?>
						<tr data-id="<?php echo esc_attr( (string) $irancheck_p['id'] ); ?>" class="<?php echo $irancheck_p['enabled'] ? '' : 'irc-row-muted'; ?>">
							<td><div class="irc-stack"><strong><?php echo esc_html( $irancheck_p['name'] ); ?></strong><span class="irc-code irc-sub-t"><?php echo esc_html( $irancheck_p['target'] ); ?></span></div></td>
							<td><?php echo wp_kses( Admin::chip( 'mute', $irancheck_p['type_label'] ), \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><?php echo esc_html( $irancheck_p['interval_label'] ); ?></td>
							<td><span class="irc-inline irc-gap-sm"><?php echo wp_kses( Admin::dot( Admin::region_tone( $irancheck_p['status_iran'] ), __( 'Iran', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?><span class="irc-sub-t">/</span><?php echo wp_kses( Admin::dot( Admin::region_tone( $irancheck_p['status_world'] ), __( 'World', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?></span></td>
							<td><div class="irc-inline"><span class="irc-up" aria-hidden="true"><?php foreach ( $irancheck_p['uptime']['days'] as $irancheck_d ) : ?><i class="irc-up-<?php echo esc_attr( $irancheck_d ); ?>"></i><?php endforeach; ?></span><span class="irc-num irc-strong irc-text-<?php echo esc_attr( $irancheck_p['uptime_tone'] ); ?>"><?php echo esc_html( $irancheck_p['uptime_label'] ); ?></span></div></td>
							<td class="irc-num irc-sub-t"><?php echo esc_html( $irancheck_p['last_run_ago'] ); ?><?php if ( $irancheck_p['results_url'] ) : ?> · <a class="irc-link" href="<?php echo esc_url( $irancheck_p['results_url'] ); ?>"><?php echo esc_html( $irancheck_p['verdict_short'] ); ?></a><?php endif; ?></td>
							<td><span class="irc-inline irc-gap-xs"><?php foreach ( $irancheck_channel_icons as $irancheck_ch ) : ?><span class="irc-ch <?php echo in_array( $irancheck_ch, $irancheck_p['channels'], true ) && in_array( $irancheck_ch, $irancheck_enabled_channels, true ) ? '' : 'irc-off'; ?>" title="<?php echo esc_attr( \IranCheck\Helpers\Presenter::channel_label( $irancheck_ch ) ); ?>"><?php echo wp_kses( Icons::svg( $irancheck_ch ), \IranCheck\Admin\Admin::kses() ); ?></span><?php endforeach; ?></span></td>
							<td><span class="irc-inline irc-gap-xs">
								<button type="button" class="irc-ib" data-action="run" aria-label="<?php esc_attr_e( 'Run now', 'irancheck' ); ?>" title="<?php esc_attr_e( 'Run now', 'irancheck' ); ?>"><?php echo wp_kses( Icons::svg( 'play' ), \IranCheck\Admin\Admin::kses() ); ?></button>
								<a class="irc-ib" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors&edit=' . $irancheck_p['id'] ) ); ?>" aria-label="<?php esc_attr_e( 'Edit', 'irancheck' ); ?>" title="<?php esc_attr_e( 'Edit', 'irancheck' ); ?>"><?php echo wp_kses( Icons::svg( 'edit' ), \IranCheck\Admin\Admin::kses() ); ?></a>
								<button type="button" class="irc-ib" data-action="toggle" aria-label="<?php echo $irancheck_p['enabled'] ? esc_attr__( 'Pause', 'irancheck' ) : esc_attr__( 'Resume', 'irancheck' ); ?>" title="<?php echo $irancheck_p['enabled'] ? esc_attr__( 'Pause', 'irancheck' ) : esc_attr__( 'Resume', 'irancheck' ); ?>"><?php echo wp_kses( Icons::svg( $irancheck_p['enabled'] ? 'pause' : 'play' ), \IranCheck\Admin\Admin::kses() ); ?></button>
								<button type="button" class="irc-ib irc-ib-danger" data-action="delete" aria-label="<?php esc_attr_e( 'Delete', 'irancheck' ); ?>" title="<?php esc_attr_e( 'Delete', 'irancheck' ); ?>"><?php echo wp_kses( Icons::svg( 'trash' ), \IranCheck\Admin\Admin::kses() ); ?></button>
							</span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="irc-card-foot">
			<span class="irc-sub-t">
				<?php
				/* translators: 1: shown, 2: total */
				printf( esc_html__( '%1$s of %2$s monitors · each uptime bar column is one of the last 30 days', 'irancheck' ), esc_html( Format::digits( (string) count( $irancheck_monitors ) ) ), esc_html( Format::digits( (string) $irancheck_counts['total'] ) ) );
				?>
			</span>
			<span class="irc-sub-t irc-ltr-inline" id="irc-monitor-notice"></span>
		</div>
	</section>

	<section class="irc-card">
		<div class="irc-card-head">
			<div class="irc-stack"><h2 class="irc-h3"><?php esc_html_e( 'Incidents', 'irancheck' ); ?></h2><span class="irc-sub-t"><?php esc_html_e( 'Every status change creates an incident with its start, end and probable cause.', 'irancheck' ); ?></span></div>
		</div>
		<div class="irc-scroll">
			<table class="irc-table">
				<thead><tr><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th><?php esc_html_e( 'Monitor', 'irancheck' ); ?></th><th><?php esc_html_e( 'Started', 'irancheck' ); ?></th><th><?php esc_html_e( 'Duration', 'irancheck' ); ?></th><th><?php esc_html_e( 'Probable cause', 'irancheck' ); ?></th><th><?php esc_html_e( 'Notified', 'irancheck' ); ?></th></tr></thead>
				<tbody>
					<?php if ( ! $irancheck_incidents ) : ?>
						<tr><td colspan="6" class="irc-empty"><?php esc_html_e( 'No incidents recorded.', 'irancheck' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $irancheck_incidents as $irancheck_i ) : ?>
						<?php $irancheck_p = $presenter->incident( $irancheck_i ); ?>
						<tr>
							<td><?php echo wp_kses( Admin::chip( $irancheck_p['tone'], $irancheck_p['status_label'] ), \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><strong><?php echo esc_html( $irancheck_p['monitor_name'] ); ?></strong><?php if ( $irancheck_p['results_url'] ) : ?> <a class="irc-link irc-sm-text" href="<?php echo esc_url( $irancheck_p['results_url'] ); ?>"><?php esc_html_e( 'details', 'irancheck' ); ?></a><?php endif; ?></td>
							<td class="irc-num"><?php echo esc_html( $irancheck_p['started_at'] ); ?></td>
							<td class="irc-num"><?php echo esc_html( $irancheck_p['duration'] ); ?></td>
							<td><?php echo esc_html( $irancheck_p['verdict_short'] ); ?><?php echo $irancheck_p['cause'] ? ' — <span class="irc-sub-t">' . esc_html( $irancheck_p['cause'] ) . '</span>' : ''; ?></td>
							<td class="irc-sub-t"><?php echo esc_html( $irancheck_p['notified_label'] ?: '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>
</div>
