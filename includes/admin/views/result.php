<?php
/**
 * Single check result screen (polls while running).
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Settings           $settings
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var array<string, mixed>|null     $check
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Admin\Icons;
use IranCheck\Data\Checks;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

if ( ! $check ) {
	echo '<div class="wrap irc-wrap"><h1 class="irc-title">' . esc_html__( 'Results', 'irancheck' ) . '</h1><div class="notice notice-error"><p>' . esc_html__( 'Check not found.', 'irancheck' ) . '</p></div></div>';
	return;
}

$irancheck    = $presenter->check( $check );
$irancheck_a  = $irancheck['analysis'];
$irancheck_hist = Checks::history( $irancheck['target'], 6, $irancheck['id'] );
$irancheck_running = 'running' === $irancheck['status'];
$irancheck_export  = wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export&check=' . $irancheck['id'] ), 'irancheck_export' );
$irancheck_monitor_url = admin_url( 'admin.php?page=irancheck-monitors&add=1&target=' . rawurlencode( $irancheck['target'] ) . '&type=' . $irancheck['type'] . '&mode=' . $irancheck['mode'] );
?>
<div class="wrap irc-wrap" id="irc-result" data-check="<?php echo esc_attr( (string) $irancheck['id'] ); ?>" data-running="<?php echo $irancheck_running ? '1' : '0'; ?>">

	<div class="irc-page-head">
		<div class="irc-stack">
			<nav class="irc-crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'irancheck' ); ?>"><a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck' ) ); ?>"><?php esc_html_e( 'Dashboard', 'irancheck' ); ?></a><span>/</span><a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results' ) ); ?>"><?php esc_html_e( 'Results', 'irancheck' ); ?></a><span>/</span><span><?php echo esc_html( Format::digits( '#' . $irancheck['id'] ) ); ?></span></nav>
			<h1 class="irc-title irc-inline irc-wrap-row">
				<?php
				/* translators: %s: check type */
				printf( esc_html__( '%s check', 'irancheck' ), esc_html( $irancheck['type_label'] ) );
				?>
				<span class="irc-code irc-title-code"><?php echo esc_html( $irancheck['target'] ); ?></span>
			</h1>
			<p class="irc-sub">
				<?php
				/* translators: 1: request id, 2: date, 3: node count */
				echo wp_kses( sprintf( esc_html__( 'Request %1$s · %2$s · %3$s nodes', 'irancheck' ), '<span class="irc-code">' . esc_html( $irancheck['request_id'] ) . '</span>', esc_html( $irancheck['created_at'] ), esc_html( Format::digits( (string) $irancheck['progress']['total'] ) ) ), \IranCheck\Admin\Admin::kses() );
				?>
			</p>
		</div>
		<div class="irc-actions">
			<?php if ( $irancheck['permanent_link'] ) : ?>
				<button class="irc-btn" type="button" data-copy="<?php echo esc_attr( $irancheck['permanent_link'] ); ?>"><?php echo wp_kses( Icons::svg( 'copy' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Copy permanent link', 'irancheck' ); ?></button>
			<?php endif; ?>
			<a class="irc-btn" href="<?php echo esc_url( $irancheck_export ); ?>"><?php echo wp_kses( Icons::svg( 'download' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Export CSV', 'irancheck' ); ?></a>
			<a class="irc-btn" href="<?php echo esc_url( $irancheck_monitor_url ); ?>"><?php echo wp_kses( Icons::svg( 'plus' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Turn into a monitor', 'irancheck' ); ?></a>
			<button class="irc-btn irc-primary" type="button" id="irc-rerun" data-check="<?php echo esc_attr( (string) $irancheck['id'] ); ?>"><?php echo wp_kses( Icons::svg( 'refresh' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Run again', 'irancheck' ); ?></button>
		</div>
	</div>

	<div class="irc-card irc-progress">
		<span class="irc-strong irc-sm-text"><?php esc_html_e( 'Progress', 'irancheck' ); ?></span>
		<div class="irc-bar irc-grow"><div class="irc-bar-fill <?php echo $irancheck_running ? '' : 'irc-bar-done'; ?>" id="irc-progress-fill" style="width:<?php echo esc_attr( (string) ( $irancheck['progress']['total'] ? (int) round( 100 * $irancheck['progress']['done'] / $irancheck['progress']['total'] ) : 0 ) ); ?>%"></div></div>
		<span class="irc-sub-t irc-num" id="irc-progress-text">
			<?php
			/* translators: 1: answered nodes, 2: total nodes */
			printf( esc_html__( '%1$s of %2$s nodes answered', 'irancheck' ), esc_html( Format::digits( (string) $irancheck['progress']['done'] ) ), esc_html( Format::digits( (string) $irancheck['progress']['total'] ) ) );
			echo $irancheck['elapsed'] ? ' · ' . esc_html( sprintf( /* translators: %s: seconds */ __( '%s s', 'irancheck' ), $irancheck['elapsed'] ) ) : '';
			?>
		</span>
	</div>

	<section class="irc-card irc-verdict" id="irc-verdict">
		<div class="irc-verdict-col">
			<span class="irc-sub-t irc-inline"><?php echo wp_kses( Icons::svg( 'shield' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'From inside Iran', 'irancheck' ); ?></span>
			<span class="irc-verdict-line"><?php echo wp_kses( Admin::dot( in_array( $irancheck_a['iran']['state'], array( 'none', 'pending' ), true ) ? 'mute' : ( 'ok' === $irancheck_a['iran']['state'] ? 'ok' : 'flt' ) ), \IranCheck\Admin\Admin::kses() ); ?><span data-field="iran-state"><?php echo esc_html( 'none' === $irancheck_a['iran']['state'] ? __( 'Not tested', 'irancheck' ) : ( 'pending' === $irancheck_a['iran']['state'] ? __( 'Waiting', 'irancheck' ) : ( 'ok' === $irancheck_a['iran']['state'] ? __( 'Reachable', 'irancheck' ) : __( 'Unreachable', 'irancheck' ) ) ) ); ?></span></span>
			<span class="irc-sub-t" data-field="iran-sub">
				<?php
				/* translators: 1: ratio, 2: average latency */
				printf( esc_html__( '%1$s nodes OK · average %2$s', 'irancheck' ), esc_html( $irancheck_a['iran']['ratio_label'] ), esc_html( $irancheck_a['iran']['avg_human'] ) );
				?>
			</span>
		</div>
		<div class="irc-verdict-col">
			<span class="irc-sub-t irc-inline"><?php echo wp_kses( Icons::svg( 'globe' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'From outside Iran', 'irancheck' ); ?></span>
			<span class="irc-verdict-line"><?php echo wp_kses( Admin::dot( in_array( $irancheck_a['world']['state'], array( 'none', 'pending' ), true ) ? 'mute' : ( 'ok' === $irancheck_a['world']['state'] ? 'ok' : 'bad' ) ), \IranCheck\Admin\Admin::kses() ); ?><span data-field="world-state"><?php echo esc_html( 'none' === $irancheck_a['world']['state'] ? __( 'Not tested', 'irancheck' ) : ( 'pending' === $irancheck_a['world']['state'] ? __( 'Waiting', 'irancheck' ) : ( 'ok' === $irancheck_a['world']['state'] ? __( 'Reachable', 'irancheck' ) : __( 'Restricted', 'irancheck' ) ) ) ); ?></span></span>
			<span class="irc-sub-t" data-field="world-sub">
				<?php
				/* translators: 1: ratio, 2: average latency */
				printf( esc_html__( '%1$s nodes OK · average %2$s', 'irancheck' ), esc_html( $irancheck_a['world']['ratio_label'] ), esc_html( $irancheck_a['world']['avg_human'] ) );
				?>
			</span>
		</div>
		<div class="irc-verdict-main irc-tone-<?php echo esc_attr( $irancheck['tone'] ); ?>" data-field="verdict-box">
			<span class="irc-sub-t"><?php esc_html_e( 'IranCheck verdict', 'irancheck' ); ?></span>
			<span class="irc-verdict-title" data-field="verdict-title"><?php echo esc_html( $irancheck['verdict_label'] ); ?></span>
			<span class="irc-sm-text" data-field="verdict-reasons"><?php echo esc_html( implode( ' ', $irancheck_a['reasons'] ) ); ?></span>
		</div>
	</section>

	<div class="irc-cols">

		<section class="irc-card irc-main">
			<div class="irc-card-head">
				<h2 class="irc-h3"><?php esc_html_e( 'Result per node', 'irancheck' ); ?></h2>
				<div class="irc-inline irc-gap-sm">
					<button type="button" class="irc-btn irc-sm irc-filter irc-on" data-filter="all"><?php esc_html_e( 'All', 'irancheck' ); ?> <span class="irc-num" data-field="count-all"><?php echo esc_html( Format::digits( (string) $irancheck['progress']['total'] ) ); ?></span></button>
					<button type="button" class="irc-btn irc-sm irc-filter" data-filter="failed"><?php esc_html_e( 'Failures only', 'irancheck' ); ?> <span class="irc-num" data-field="count-failed"><?php echo esc_html( Format::digits( (string) $irancheck_a['all']['failed'] ) ); ?></span></button>
					<button type="button" class="irc-btn irc-sm" id="irc-sort-latency"><?php esc_html_e( 'Sort by latency', 'irancheck' ); ?></button>
				</div>
			</div>
			<div class="irc-scroll">
				<table class="irc-table" id="irc-results-table">
					<thead><tr><th><?php esc_html_e( 'Node', 'irancheck' ); ?></th><th><?php esc_html_e( 'Operator / ASN', 'irancheck' ); ?></th><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th><?php esc_html_e( 'Code', 'irancheck' ); ?></th><th><?php esc_html_e( 'Latency', 'irancheck' ); ?></th><th><?php esc_html_e( 'Resolved IP', 'irancheck' ); ?></th><th></th></tr></thead>
					<tbody>
						<?php
						$irancheck_region = '';
						foreach ( $irancheck['results'] as $irancheck_r ) :
							if ( $irancheck_r['region'] !== $irancheck_region ) :
								$irancheck_region = $irancheck_r['region'];
								$irancheck_count  = 'iran' === $irancheck_region ? $irancheck_a['iran']['total'] : $irancheck_a['world']['total'];
								?>
								<tr class="irc-group" data-region="<?php echo esc_attr( $irancheck_region ); ?>"><td colspan="7"><?php echo esc_html( 'iran' === $irancheck_region ? __( 'Inside Iran', 'irancheck' ) : __( 'Outside Iran', 'irancheck' ) ); ?> · <?php /* translators: %s: node count */ printf( esc_html( _n( '%s node', '%s nodes', $irancheck_count, 'irancheck' ) ), esc_html( Format::digits( (string) $irancheck_count ) ) ); ?></td></tr>
							<?php endif; ?>
							<?php
							$irancheck_w = null === $irancheck_r['time_ms'] ? 0 : min( 100, (int) round( 100 * $irancheck_r['time_ms'] / 1000 ) );
							$irancheck_failed = ! in_array( $irancheck_r['status'], array( 'ok', 'slow', 'pending' ), true );
							?>
							<tr class="irc-row <?php echo $irancheck_failed ? 'irc-row-bad' : ''; ?>" data-node="<?php echo esc_attr( $irancheck_r['node'] ); ?>" data-region="<?php echo esc_attr( $irancheck_r['region'] ); ?>" data-failed="<?php echo $irancheck_failed ? '1' : '0'; ?>" data-ms="<?php echo esc_attr( (string) ( $irancheck_r['time_ms'] ?? 999999 ) ); ?>">
								<td><?php echo esc_html( 'iran' === $irancheck_r['region'] ? $irancheck_r['city_label'] : $irancheck_r['country_label'] . ( $irancheck_r['city_label'] ? ' · ' . $irancheck_r['city_label'] : '' ) ); ?></td>
								<td class="irc-code"><?php echo esc_html( $irancheck_r['asn'] ); ?></td>
								<td><?php echo wp_kses( Admin::chip( $irancheck_r['tone'], $irancheck_r['status_label'] ), \IranCheck\Admin\Admin::kses() ); ?></td>
								<td class="irc-num"><?php echo esc_html( $irancheck_r['code'] ?: '—' ); ?></td>
								<td><div class="irc-inline"><span class="irc-lat"><i class="irc-lat-<?php echo esc_attr( $irancheck_r['tone'] ); ?>" style="width:<?php echo esc_attr( (string) max( 0, $irancheck_w ) ); ?>%"></i></span><span class="irc-num"><?php echo esc_html( $irancheck_r['time_human'] ); ?></span></div></td>
								<td class="irc-code"><?php echo esc_html( $irancheck_r['ip'] ?: '—' ); ?></td>
								<td><button type="button" class="irc-link irc-link-btn" data-detail="<?php echo esc_attr( wp_json_encode( array( 'message' => $irancheck_r['message'], 'detail' => $irancheck_r['detail'] ) ) ); ?>"><?php esc_html_e( 'Details', 'irancheck' ); ?></button></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( $irancheck['permanent_link'] ) : ?>
				<div class="irc-card-foot irc-sub-t"><?php esc_html_e( 'Report on check-host.net:', 'irancheck' ); ?> <a class="irc-code" href="<?php echo esc_url( $irancheck['permanent_link'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $irancheck['permanent_link'] ); ?></a></div>
			<?php endif; ?>
		</section>

		<aside class="irc-side">
			<section class="irc-card irc-pad">
				<h2 class="irc-h3"><?php esc_html_e( 'Summary', 'irancheck' ); ?></h2>
				<div class="irc-grid-2 irc-stats">
					<div class="irc-stat"><span class="irc-sub-t"><?php esc_html_e( 'Success rate', 'irancheck' ); ?></span><span class="irc-stat-v" data-field="success"><?php echo esc_html( $irancheck_a['all']['success_percent'] ); ?></span></div>
					<div class="irc-stat"><span class="irc-sub-t"><?php esc_html_e( 'Average latency', 'irancheck' ); ?></span><span class="irc-stat-v" data-field="avg"><?php echo esc_html( $irancheck_a['all']['avg_human'] ); ?></span></div>
					<div class="irc-stat"><span class="irc-sub-t"><?php esc_html_e( 'Fastest', 'irancheck' ); ?></span><span class="irc-stat-v" data-field="min"><?php echo esc_html( $irancheck_a['all']['min_human'] ); ?></span></div>
					<div class="irc-stat"><span class="irc-sub-t"><?php esc_html_e( 'Slowest', 'irancheck' ); ?></span><span class="irc-stat-v" data-field="max"><?php echo esc_html( $irancheck_a['all']['max_human'] ); ?></span></div>
				</div>
			</section>

			<section class="irc-card irc-pad">
				<h2 class="irc-h3"><?php esc_html_e( 'DNS and route', 'irancheck' ); ?></h2>
				<ul class="irc-bullets" data-field="dns">
					<?php if ( count( $irancheck_a['ips'] ) === 1 ) : ?>
						<li><?php echo wp_kses( Admin::dot( 'ok' ), \IranCheck\Admin\Admin::kses() ); ?><span><?php /* translators: %s: IP address */ echo wp_kses( sprintf( esc_html__( 'All nodes resolved the same address: %s (no split between Iran and abroad).', 'irancheck' ), '<span class="irc-code">' . esc_html( $irancheck_a['ips'][0] ) . '</span>' ), \IranCheck\Admin\Admin::kses() ); ?></span></li>
					<?php elseif ( count( $irancheck_a['ips'] ) > 1 ) : ?>
						<li><?php echo wp_kses( Admin::dot( 'warn' ), \IranCheck\Admin\Admin::kses() ); ?><span><?php /* translators: %s: IP list */ echo wp_kses( sprintf( esc_html__( 'Nodes resolved different addresses: %s. Could be a CDN or DNS tampering.', 'irancheck' ), '<span class="irc-code">' . esc_html( implode( ', ', $irancheck_a['ips'] ) ) . '</span>' ), \IranCheck\Admin\Admin::kses() ); ?></span></li>
					<?php else : ?>
						<li><?php echo wp_kses( Admin::dot( 'mute' ), \IranCheck\Admin\Admin::kses() ); ?><span><?php esc_html_e( 'No address information yet.', 'irancheck' ); ?></span></li>
					<?php endif; ?>
				</ul>
				<?php if ( 'traceroute' !== $irancheck['type'] ) : ?>
					<a class="irc-link" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-new&type=traceroute&target=' . rawurlencode( $irancheck['target'] ) ) ); ?>"><?php esc_html_e( 'Run a traceroute from Tehran', 'irancheck' ); ?></a>
				<?php endif; ?>
			</section>

			<section class="irc-card irc-pad">
				<h2 class="irc-h3"><?php esc_html_e( 'History for this target', 'irancheck' ); ?></h2>
				<ul class="irc-mini-list">
					<?php if ( ! $irancheck_hist ) : ?>
						<li class="irc-sub-t"><?php esc_html_e( 'First check of this target.', 'irancheck' ); ?></li>
					<?php endif; ?>
					<?php foreach ( $irancheck_hist as $irancheck_h ) : ?>
						<li><a class="irc-link irc-num" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_h['id'] ) ); ?>"><?php echo esc_html( Format::datetime( $irancheck_h['created_at'], 'short' ) ); ?></a><?php echo wp_kses( Admin::chip( Verdicts::tone( $irancheck_h['verdict'] ), Verdicts::short( $irancheck_h['verdict'] ) ), \IranCheck\Admin\Admin::kses() ); ?></li>
					<?php endforeach; ?>
				</ul>
			</section>
		</aside>
	</div>

	<div class="irc-modal" id="irc-detail-modal" hidden>
		<div class="irc-modal-box" role="dialog" aria-modal="true" aria-labelledby="irc-detail-title">
			<div class="irc-row-between"><h2 class="irc-h3" id="irc-detail-title"><?php esc_html_e( 'Node details', 'irancheck' ); ?></h2><button type="button" class="irc-btn irc-sm" data-close><?php esc_html_e( 'Close', 'irancheck' ); ?></button></div>
			<pre class="irc-pre" id="irc-detail-body"></pre>
		</div>
	</div>
</div>
