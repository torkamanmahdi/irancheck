<?php
/**
 * Dashboard screen.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Settings           $settings
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Data\Checks;
use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_counts   = Monitors::counts();
$irancheck_uptime   = Monitors::global_uptime( 30 );
$irancheck_open     = Incidents::count_open();
$irancheck_today    = Checks::count_since( ( new DateTimeImmutable( 'today', wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) );
[ $irancheck_used, $irancheck_limit ] = $plugin->client()->quota_usage();
$irancheck_nodes    = $plugin->nodes();
$irancheck_iran     = $irancheck_nodes->iran();
$irancheck_monitors = Monitors::all( array( 'limit' => 8 ) );
$irancheck_matrix   = Checks::results_for( array_filter( array_column( $irancheck_monitors, 'last_check_id' ) ) );
$irancheck_recent   = Checks::list( array( 'per_page' => 6, 'source' => 'manual' ) )['items'];
$irancheck_events   = Incidents::recent( 5 );
$irancheck_nodes_ok = ! is_wp_error( $plugin->client()->nodes() );

// Iran cities and world countries shown as matrix columns.
$irancheck_iran_cols  = array();
foreach ( $irancheck_iran as $irancheck_n ) {
	$irancheck_iran_cols[ $irancheck_n['city'] ] = $irancheck_n['city_label'];
}
$irancheck_world_cols = array();
foreach ( (array) $settings->get( 'general.world_countries', array( 'de', 'us', 'tr' ) ) as $irancheck_cc ) {
	$irancheck_world_cols[ $irancheck_cc ] = \IranCheck\Api\Nodes::country_name( $irancheck_cc, strtoupper( $irancheck_cc ) );
}
$irancheck_world_cols = array_slice( $irancheck_world_cols, 0, 3, true );

$irancheck_cell = static function ( array $results, string $key, string $by ): string {
	$worst = null;
	$rank  = array( 'ok' => 0, 'slow' => 1, 'pending' => 1, 'error' => 3, 'timeout' => 4, 'blocked' => 5 );
	foreach ( $results as $r ) {
		if ( $r[ $by ] !== $key ) {
			continue;
		}
		if ( null === $worst || ( $rank[ $r['status'] ] ?? 3 ) > ( $rank[ $worst ] ?? 3 ) ) {
			$worst = $r['status'];
		}
	}
	if ( null === $worst ) {
		return Admin::dot( 'mute', __( 'No data', 'irancheck' ) );
	}
	$tone = match ( $worst ) {
		'ok'      => 'ok',
		'slow', 'error', 'pending' => 'warn',
		'timeout' => 'flt',
		'blocked' => 'bad',
		default   => 'mute',
	};
	return Admin::dot( $tone, Verdicts::status_label( $worst ) );
};
?>
<div class="wrap irc-wrap" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">

	<div class="irc-page-head">
		<div>
			<h1 class="irc-title"><?php esc_html_e( 'IranCheck', 'irancheck' ); ?></h1>
			<p class="irc-sub"><?php esc_html_e( 'Reachability of your sites and servers from inside Iran and from the world', 'irancheck' ); ?> · <?php echo esc_html( Format::datetime( time() ) ); ?></p>
		</div>
		<div class="irc-actions">
			<a class="irc-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors&add=1' ) ); ?>"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'plus' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Add monitor', 'irancheck' ); ?></a>
			<a class="irc-btn irc-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-new' ) ); ?>"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'play' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'New check', 'irancheck' ); ?></a>
		</div>
	</div>

	<?php if ( ! $irancheck_nodes_ok ) : ?>
		<div class="notice notice-error irc-notice"><p><?php esc_html_e( 'The check service could not be reached. Checks will not work until the connection is restored.', 'irancheck' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-settings#api' ) ); ?>"><?php esc_html_e( 'Open connection settings', 'irancheck' ); ?></a></p></div>
	<?php endif; ?>

	<form class="irc-card irc-quick" id="irc-quick-form">
		<label for="irc-quick-target" class="irc-quick-label"><?php esc_html_e( 'Quick check', 'irancheck' ); ?></label>
		<input id="irc-quick-target" class="irc-input irc-ltr irc-grow" type="text" placeholder="example.ir, 185.1.2.3 <?php esc_attr_e( 'or', 'irancheck' ); ?> https://…" autocomplete="off">
		<label for="irc-quick-type" class="screen-reader-text"><?php esc_html_e( 'Check type', 'irancheck' ); ?></label>
		<select id="irc-quick-type" class="irc-input irc-select">
			<?php foreach ( Verdicts::types() as $irancheck_k => $irancheck_label ) : ?>
				<option value="<?php echo esc_attr( $irancheck_k ); ?>" <?php selected( $irancheck_k, $settings->get( 'general.default_type', 'http' ) ); ?>><?php echo esc_html( $irancheck_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="irc-btn irc-primary" type="submit"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'globe' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Check from Iran and the world', 'irancheck' ); ?></button>
		<span class="irc-sub-t irc-full">
			<?php
			printf(
				/* translators: 1: number of Iranian nodes, 2: number of foreign nodes */
				esc_html__( 'Default: %1$s Iranian nodes + %2$s international nodes · results in about 10 seconds', 'irancheck' ),
				esc_html( Format::digits( (string) count( $irancheck_iran ) ) ),
				esc_html( Format::digits( (string) max( 0, count( $irancheck_nodes->default_for_mode( 'compare' ) ) - count( $irancheck_iran ) ) ) )
			);
			?>
		</span>
		<span class="irc-form-error" id="irc-quick-error" hidden></span>
	</form>

	<div class="irc-kpis">
		<div class="irc-card irc-kpi">
			<span class="irc-sub-t irc-kpi-label"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'monitor' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Active monitors', 'irancheck' ); ?></span>
			<span class="irc-kpi-value"><?php echo esc_html( Format::digits( (string) ( $irancheck_counts['total'] - $irancheck_counts['paused'] ) ) ); ?></span>
			<span class="irc-sub-t">
				<?php
				/* translators: %s: count */
				echo wp_kses( Admin::chip( 'ok', sprintf( __( '%s healthy', 'irancheck' ), Format::digits( (string) $irancheck_counts['ok'] ) ) ), \IranCheck\Admin\Admin::kses() );
				/* translators: %s: count */
				echo wp_kses( ' ' . Admin::chip( 'warn', sprintf( __( '%s warning', 'irancheck' ), Format::digits( (string) $irancheck_counts['warn'] ) ) ), \IranCheck\Admin\Admin::kses() );
				/* translators: %s: count */
				echo wp_kses( ' ' . Admin::chip( 'bad', sprintf( __( '%s down', 'irancheck' ), Format::digits( (string) $irancheck_counts['down'] ) ) ), \IranCheck\Admin\Admin::kses() );
				?>
			</span>
		</div>
		<div class="irc-card irc-kpi">
			<span class="irc-sub-t irc-kpi-label"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'trend' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Uptime, last 30 days', 'irancheck' ); ?></span>
			<span class="irc-kpi-value"><?php echo esc_html( Format::percent( (float) $irancheck_uptime['overall'] ) ); ?></span>
			<span class="irc-sub-t">
				<?php
				printf(
					/* translators: 1: uptime from Iran, 2: uptime from abroad */
					esc_html__( 'from Iran %1$s · from abroad %2$s', 'irancheck' ),
					esc_html( null === $irancheck_uptime['iran'] ? '—' : Format::percent( (float) $irancheck_uptime['iran'] ) ),
					esc_html( null === $irancheck_uptime['world'] ? '—' : Format::percent( (float) $irancheck_uptime['world'] ) )
				);
				?>
			</span>
		</div>
		<div class="irc-card irc-kpi">
			<span class="irc-sub-t irc-kpi-label"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'alert' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Open incidents', 'irancheck' ); ?></span>
			<span class="irc-kpi-value <?php echo $irancheck_open ? 'irc-text-bad' : ''; ?>"><?php echo esc_html( Format::digits( (string) $irancheck_open ) ); ?></span>
			<span class="irc-sub-t">
				<?php
				$irancheck_last_open = Incidents::recent( 1, 'open' );
				if ( $irancheck_last_open ) {
					/* translators: 1: monitor name, 2: time ago */
					printf( esc_html__( 'Latest: %1$s · %2$s', 'irancheck' ), esc_html( (string) $irancheck_last_open[0]['monitor_name'] ), esc_html( Format::ago( $irancheck_last_open[0]['started_at'] ) ) );
				} else {
					esc_html_e( 'Nothing open right now', 'irancheck' );
				}
				?>
			</span>
		</div>
		<div class="irc-card irc-kpi">
			<span class="irc-sub-t irc-kpi-label"><?php echo wp_kses( \IranCheck\Admin\Icons::svg( 'clock' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Checks today', 'irancheck' ); ?></span>
			<span class="irc-kpi-value"><?php echo esc_html( Format::digits( (string) $irancheck_today ) ); ?></span>
			<span class="irc-sub-t">
				<?php
				/* translators: 1: used, 2: limit */
				printf( esc_html__( 'Hourly API quota: %1$s of %2$s used', 'irancheck' ), esc_html( Format::digits( (string) $irancheck_used ) ), esc_html( Format::digits( (string) $irancheck_limit ) ) );
				?>
			</span>
		</div>
	</div>

	<div class="irc-cols">

		<section class="irc-card irc-main">
			<div class="irc-card-head">
				<div>
					<h2 class="irc-h3"><?php esc_html_e( 'Iran / world reachability matrix', 'irancheck' ); ?></h2>
					<span class="irc-sub-t"><?php esc_html_e( 'Latest result of each monitor, by node location', 'irancheck' ); ?></span>
				</div>
				<div class="irc-legend">
					<span><?php echo wp_kses( Admin::dot( 'ok' ), \IranCheck\Admin\Admin::kses() ); ?> <?php esc_html_e( 'Reachable', 'irancheck' ); ?></span>
					<span><?php echo wp_kses( Admin::dot( 'warn' ), \IranCheck\Admin\Admin::kses() ); ?> <?php esc_html_e( 'Slow / error', 'irancheck' ); ?></span>
					<span><?php echo wp_kses( Admin::dot( 'flt' ), \IranCheck\Admin\Admin::kses() ); ?> <?php esc_html_e( 'Possible filtering', 'irancheck' ); ?></span>
					<span><?php echo wp_kses( Admin::dot( 'bad' ), \IranCheck\Admin\Admin::kses() ); ?> <?php esc_html_e( 'Possible block / down', 'irancheck' ); ?></span>
				</div>
			</div>
			<div class="irc-scroll">
				<table class="irc-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Target', 'irancheck' ); ?></th>
							<?php $irancheck_first = true; foreach ( $irancheck_iran_cols as $irancheck_label ) : ?>
								<th class="irc-center <?php echo $irancheck_first ? 'irc-sep' : ''; ?>"><?php echo esc_html( $irancheck_label ); ?></th>
								<?php $irancheck_first = false; ?>
							<?php endforeach; ?>
							<?php $irancheck_first = true; foreach ( $irancheck_world_cols as $irancheck_label ) : ?>
								<th class="irc-center <?php echo $irancheck_first ? 'irc-sep' : ''; ?>"><?php echo esc_html( $irancheck_label ); ?></th>
								<?php $irancheck_first = false; ?>
							<?php endforeach; ?>
							<th><?php esc_html_e( 'Verdict', 'irancheck' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $irancheck_monitors ) : ?>
							<tr><td colspan="<?php echo esc_attr( (string) ( 2 + count( $irancheck_iran_cols ) + count( $irancheck_world_cols ) ) ); ?>" class="irc-empty"><?php esc_html_e( 'No monitors yet. Add one to see the matrix fill up.', 'irancheck' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $irancheck_monitors as $irancheck_m ) : ?>
							<?php $irancheck_res = $irancheck_matrix[ (int) $irancheck_m['last_check_id'] ] ?? array(); ?>
							<tr>
								<td>
									<div class="irc-stack">
										<strong><?php echo esc_html( $irancheck_m['name'] ); ?></strong>
										<span class="irc-sub-t irc-ltr-inline"><?php echo esc_html( $irancheck_m['target'] ); ?> · <?php echo esc_html( Verdicts::types()[ $irancheck_m['type'] ] ?? $irancheck_m['type'] ); ?></span>
									</div>
								</td>
								<?php $irancheck_first = true; foreach ( array_keys( $irancheck_iran_cols ) as $irancheck_city ) : ?>
									<td class="irc-center <?php echo $irancheck_first ? 'irc-sep' : ''; ?>"><?php echo wp_kses( $irancheck_cell( $irancheck_res, $irancheck_city, 'city' ), \IranCheck\Admin\Admin::kses() ); ?></td>
									<?php $irancheck_first = false; ?>
								<?php endforeach; ?>
								<?php $irancheck_first = true; foreach ( array_keys( $irancheck_world_cols ) as $irancheck_cc ) : ?>
									<td class="irc-center <?php echo $irancheck_first ? 'irc-sep' : ''; ?>"><?php echo wp_kses( $irancheck_cell( $irancheck_res, $irancheck_cc, 'cc' ), \IranCheck\Admin\Admin::kses() ); ?></td>
									<?php $irancheck_first = false; ?>
								<?php endforeach; ?>
								<td><?php echo wp_kses( Admin::chip( $irancheck_m['enabled'] ? Verdicts::tone( $irancheck_m['verdict'] ) : 'mute', $irancheck_m['enabled'] ? Verdicts::label( $irancheck_m['verdict'] ) : __( 'Paused', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="irc-card-foot">
				<span class="irc-sub-t">
					<?php
					/* translators: 1: shown, 2: total */
					printf( esc_html__( '%1$s of %2$s monitors shown', 'irancheck' ), esc_html( Format::digits( (string) count( $irancheck_monitors ) ) ), esc_html( Format::digits( (string) $irancheck_counts['total'] ) ) );
					?>
				</span>
				<a class="irc-link" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors' ) ); ?>"><?php esc_html_e( 'View all monitors', 'irancheck' ); ?></a>
			</div>
		</section>

		<aside class="irc-side">
			<section class="irc-card">
				<div class="irc-card-head irc-stack">
					<h2 class="irc-h3"><?php esc_html_e( 'Nodes inside Iran', 'irancheck' ); ?></h2>
					<span class="irc-sub-t">
						<?php
						/* translators: 1: node count, 2: operator count */
						printf( esc_html__( '%1$s active nodes · %2$s different operators', 'irancheck' ), esc_html( Format::digits( (string) count( $irancheck_iran ) ) ), esc_html( Format::digits( (string) count( array_unique( array_column( $irancheck_iran, 'asn' ) ) ) ) ) );
						?>
					</span>
				</div>
				<ul class="irc-list">
					<?php foreach ( $irancheck_iran as $irancheck_n ) : ?>
						<li class="irc-list-row">
							<span class="irc-inline"><?php echo wp_kses( Admin::dot( 'ok' ), \IranCheck\Admin\Admin::kses() ); ?><span><?php echo esc_html( $irancheck_n['city_label'] ); ?></span><span class="irc-sub-t irc-ltr-inline"><?php echo esc_html( $irancheck_n['asn'] ); ?></span></span>
							<span class="irc-sub-t irc-ltr-inline"><?php echo esc_html( $irancheck_n['ip'] ); ?></span>
						</li>
					<?php endforeach; ?>
					<?php if ( ! $irancheck_iran ) : ?>
						<li class="irc-list-row irc-sub-t"><?php esc_html_e( 'Node list unavailable.', 'irancheck' ); ?></li>
					<?php endif; ?>
				</ul>
			</section>

			<section class="irc-card">
				<div class="irc-card-head"><h2 class="irc-h3"><?php esc_html_e( 'Recent incidents', 'irancheck' ); ?></h2></div>
				<ul class="irc-list">
					<?php if ( ! $irancheck_events ) : ?>
						<li class="irc-list-row irc-sub-t"><?php esc_html_e( 'No incidents recorded.', 'irancheck' ); ?></li>
					<?php endif; ?>
					<?php foreach ( $irancheck_events as $irancheck_e ) : ?>
						<?php $irancheck_p = $presenter->incident( $irancheck_e ); ?>
						<li class="irc-list-row irc-top">
							<?php echo wp_kses( Admin::dot( 'open' === $irancheck_p['status'] ? $irancheck_p['tone'] : 'ok' ), \IranCheck\Admin\Admin::kses() ); ?>
							<div class="irc-stack">
								<span><strong><?php echo esc_html( $irancheck_p['monitor_name'] ); ?></strong> — <?php echo esc_html( 'open' === $irancheck_p['status'] ? $irancheck_p['verdict_short'] : __( 'back to normal', 'irancheck' ) ); ?></span>
								<span class="irc-sub-t"><?php echo esc_html( $irancheck_p['started_at'] ); ?><?php echo $irancheck_p['notified_label'] ? ' · ' . esc_html( $irancheck_p['notified_label'] ) : ''; ?><?php echo 'resolved' === $irancheck_p['status'] ? ' · ' . esc_html( $irancheck_p['duration'] ) : ''; ?></span>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		</aside>
	</div>

	<section class="irc-card">
		<div class="irc-card-head">
			<h2 class="irc-h3"><?php esc_html_e( 'Latest manual checks', 'irancheck' ); ?></h2>
			<a class="irc-link" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results' ) ); ?>"><?php esc_html_e( 'Full history', 'irancheck' ); ?></a>
		</div>
		<div class="irc-scroll">
			<table class="irc-table">
				<thead><tr><th><?php esc_html_e( 'Time', 'irancheck' ); ?></th><th><?php esc_html_e( 'Target', 'irancheck' ); ?></th><th><?php esc_html_e( 'Type', 'irancheck' ); ?></th><th><?php esc_html_e( 'From Iran', 'irancheck' ); ?></th><th><?php esc_html_e( 'From abroad', 'irancheck' ); ?></th><th><?php esc_html_e( 'Avg. latency', 'irancheck' ); ?></th><th><?php esc_html_e( 'Verdict', 'irancheck' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php if ( ! $irancheck_recent ) : ?>
						<tr><td colspan="8" class="irc-empty"><?php esc_html_e( 'No checks yet. Run your first one from the box above.', 'irancheck' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $irancheck_recent as $irancheck_c ) : ?>
						<?php
						$irancheck_a   = $presenter->analysis( $irancheck_c['summary'] );
						$irancheck_avg = $irancheck_a['all']['avg_ms'];
						$irancheck_w   = null === $irancheck_avg ? 0 : min( 100, (int) round( 100 * $irancheck_avg / 1000 ) );
						?>
						<tr>
							<td class="irc-num"><?php echo esc_html( Format::datetime( $irancheck_c['created_at'], 'short' ) ); ?></td>
							<td class="irc-ltr-inline"><?php echo esc_html( $irancheck_c['target'] ); ?></td>
							<td><?php echo esc_html( Verdicts::types()[ $irancheck_c['type'] ] ?? $irancheck_c['type'] ); ?></td>
							<td><?php echo wp_kses( $irancheck_a['iran']['total'] ? Admin::chip( 'ok' === $irancheck_a['iran']['state'] ? 'ok' : 'flt', $irancheck_a['iran']['ratio_label'] ) : '—', \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><?php echo wp_kses( $irancheck_a['world']['total'] ? Admin::chip( 'ok' === $irancheck_a['world']['state'] ? 'ok' : 'bad', $irancheck_a['world']['ratio_label'] ) : '—', \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><div class="irc-inline"><span class="irc-lat"><i class="irc-lat-<?php echo esc_attr( Verdicts::tone( $irancheck_c['verdict'] ) ); ?>" style="width:<?php echo esc_attr( (string) max( 4, $irancheck_w ) ); ?>%"></i></span><span class="irc-num"><?php echo esc_html( $irancheck_a['all']['avg_human'] ); ?></span></div></td>
							<td><?php echo wp_kses( Admin::chip( Verdicts::tone( $irancheck_c['verdict'] ), Verdicts::short( $irancheck_c['verdict'] ) ), \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><a class="irc-btn irc-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_c['id'] ) ); ?>"><?php esc_html_e( 'Details', 'irancheck' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>
</div>
