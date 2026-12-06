<?php
/**
 * One monitor: status, uptime, latency, expiry and incidents.
 *
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var array<string, mixed>          $monitor
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Admin\Chart;
use IranCheck\Data\Incidents;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_m     = $presenter->monitor( $monitor );
$irancheck_u     = $irancheck_m['uptime'];
$irancheck_inc   = Incidents::for_monitor( $irancheck_m['id'], 10 );
$irancheck_base  = admin_url( 'admin.php?page=irancheck-monitors' );
$irancheck_pct   = static fn( $v ): string => null === $v ? '—' : Format::percent( (float) $v );
$irancheck_days  = static function ( ?array $e ): string {
	if ( ! $e ) {
		return '—';
	}
	/* translators: 1: date, 2: number of days left */
	return Format::digits( sprintf( _n( '%1$s (%2$s day)', '%1$s (%2$s days)', max( 0, $e['days'] ), 'irancheck' ), $e['date'], max( 0, $e['days'] ) ) );
};
?>
<p class="irc-back"><a href="<?php echo esc_url( $irancheck_base ); ?>">← <?php esc_html_e( 'Monitors', 'irancheck' ); ?></a></p>

<div class="irc-head" id="irc-monitor" data-id="<?php echo esc_attr( (string) $irancheck_m['id'] ); ?>">
	<div>
		<h1><bdi><?php echo esc_html( $irancheck_m['name'] ); ?></bdi> <?php echo wp_kses( Admin::chip( $irancheck_m['enabled'] ? Verdicts::tone( $irancheck_m['verdict'] ) : 'mute', $irancheck_m['enabled'] ? $irancheck_m['verdict_short'] : __( 'Paused', 'irancheck' ) ), Admin::kses() ); ?></h1>
		<p class="irc-muted"><span class="irc-ltr-inline"><?php echo esc_html( $irancheck_m['target'] ); ?></span> · <?php echo esc_html( $irancheck_m['type_label'] . ' · ' . $irancheck_m['interval_label'] ); ?></p>
	</div>
	<div class="irc-actions">
		<span data-id="<?php echo esc_attr( (string) $irancheck_m['id'] ); ?>">
			<button type="button" class="button button-primary" data-action="run"><?php esc_html_e( 'Run now', 'irancheck' ); ?></button>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'edit', $irancheck_m['id'], $irancheck_base ) ); ?>"><?php esc_html_e( 'Edit', 'irancheck' ); ?></a>
			<button type="button" class="button" data-action="toggle"><?php echo $irancheck_m['enabled'] ? esc_html__( 'Pause', 'irancheck' ) : esc_html__( 'Resume', 'irancheck' ); ?></button>
		</span>
	</div>
</div>

<?php Admin::health_notice(); ?>

<?php if ( $irancheck_m['maintenance'] ) : ?>
	<div class="notice notice-info irc-notice"><p>
		<?php
		/* translators: %s: date and time */
		echo esc_html( sprintf( __( 'Alerts muted until %s.', 'irancheck' ), $irancheck_m['maintenance'] ) );
		?>
	</p></div>
<?php endif; ?>

<div class="irc-stats">
	<div class="irc-stat"><span class="irc-muted"><?php esc_html_e( 'Uptime 30 days', 'irancheck' ); ?></span><strong class="irc-num"><?php echo esc_html( $irancheck_m['uptime_label'] ); ?></strong></div>
	<div class="irc-stat"><span class="irc-muted"><?php esc_html_e( 'Iran', 'irancheck' ); ?></span><strong class="irc-num"><?php echo esc_html( $irancheck_pct( $irancheck_u['iran'] ) ); ?></strong></div>
	<div class="irc-stat"><span class="irc-muted"><?php esc_html_e( 'Abroad', 'irancheck' ); ?></span><strong class="irc-num"><?php echo esc_html( $irancheck_pct( $irancheck_u['world'] ) ); ?></strong></div>
	<div class="irc-stat"><span class="irc-muted"><?php esc_html_e( 'Last check', 'irancheck' ); ?></span><strong>
		<?php if ( $irancheck_m['results_url'] ) : ?>
			<a href="<?php echo esc_url( $irancheck_m['results_url'] ); ?>"><?php echo esc_html( $irancheck_m['last_run_ago'] ); ?></a>
		<?php else : ?>
			—
		<?php endif; ?>
	</strong></div>
</div>

<section class="irc-card">
	<div class="irc-card-head"><h2><?php esc_html_e( 'Uptime', 'irancheck' ); ?></h2></div>
	<?php echo wp_kses( Admin::uptime_strip( $irancheck_u['days'] ), Admin::kses() ); ?>
</section>

<section class="irc-card">
	<div class="irc-card-head"><h2><?php esc_html_e( 'Response time', 'irancheck' ); ?></h2></div>
	<?php echo wp_kses( Chart::latency( $irancheck_u['series'] ), Admin::kses() ); ?>
</section>

<?php if ( in_array( $irancheck_m['type'], array( 'http', 'tcp' ), true ) ) : ?>
	<section class="irc-card">
		<div class="irc-card-head">
			<h2><?php esc_html_e( 'Expiry', 'irancheck' ); ?></h2>
			<button type="button" class="button-link" id="irc-expiry" data-id="<?php echo esc_attr( (string) $irancheck_m['id'] ); ?>"><?php esc_html_e( 'Refresh', 'irancheck' ); ?></button>
		</div>
		<table class="irc-table irc-kv">
			<tr><th><?php esc_html_e( 'SSL certificate', 'irancheck' ); ?></th><td><?php echo $irancheck_m['ssl_expires'] ? wp_kses( Admin::dot( $irancheck_m['ssl_expires']['tone'] ), Admin::kses() ) : ''; ?> <?php echo esc_html( $irancheck_days( $irancheck_m['ssl_expires'] ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Domain', 'irancheck' ); ?></th><td><?php echo $irancheck_m['domain_expires'] ? wp_kses( Admin::dot( $irancheck_m['domain_expires']['tone'] ), Admin::kses() ) : ''; ?> <?php echo esc_html( $irancheck_days( $irancheck_m['domain_expires'] ) ); ?></td></tr>
		</table>
	</section>
<?php endif; ?>

<section class="irc-card">
	<div class="irc-card-head"><h2><?php esc_html_e( 'Incidents', 'irancheck' ); ?></h2></div>
	<?php if ( ! $irancheck_inc ) : ?>
		<p class="irc-empty"><?php esc_html_e( 'No incidents.', 'irancheck' ); ?></p>
	<?php else : ?>
		<table class="irc-table">
			<thead><tr><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th><?php esc_html_e( 'Started', 'irancheck' ); ?></th><th><?php esc_html_e( 'Duration', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( 'Cause', 'irancheck' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $irancheck_inc as $irancheck_i ) : ?>
					<?php $irancheck_p = $presenter->incident( $irancheck_i ); ?>
					<tr>
						<td><?php echo wp_kses( Admin::chip( $irancheck_p['tone'], 'open' === $irancheck_p['status'] ? $irancheck_p['verdict_short'] : $irancheck_p['status_label'] ), Admin::kses() ); ?></td>
						<td class="irc-num">
							<?php if ( $irancheck_p['results_url'] ) : ?>
								<a href="<?php echo esc_url( $irancheck_p['results_url'] ); ?>"><?php echo esc_html( $irancheck_p['started_at'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $irancheck_p['started_at'] ); ?>
							<?php endif; ?>
						</td>
						<td class="irc-num"><?php echo esc_html( $irancheck_p['duration'] ); ?></td>
						<td class="irc-muted irc-hide-sm"><?php echo esc_html( $irancheck_p['cause'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</section>
