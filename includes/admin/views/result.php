<?php
/**
 * Single check result (polls while running).
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var array<string, mixed>|null     $check
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Data\Checks;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_back = admin_url( 'admin.php?page=irancheck-results' );
if ( ! $check ) {
	echo '<p><a href="' . esc_url( $irancheck_back ) . '">← ' . esc_html__( 'History', 'irancheck' ) . '</a></p><div class="notice notice-error"><p>' . esc_html__( 'Check not found.', 'irancheck' ) . '</p></div>';
	return;
}

$irancheck         = $presenter->check( $check );
$irancheck_a       = $irancheck['analysis'];
$irancheck_hist    = Checks::history( $irancheck['target'], 6, $irancheck['id'] );
$irancheck_running = 'running' === $irancheck['status'];
$irancheck_pct     = $irancheck['progress']['total'] ? (int) round( 100 * $irancheck['progress']['done'] / $irancheck['progress']['total'] ) : 0;
$irancheck_region  = static function ( array $r ): array {
	return match ( $r['state'] ) {
		'none'    => array( 'mute', __( 'Not tested', 'irancheck' ) ),
		'pending' => array( 'mute', __( 'Waiting…', 'irancheck' ) ),
		'ok'      => array( 'ok', __( 'Reachable', 'irancheck' ) ),
		default   => array( 'bad', __( 'Unreachable', 'irancheck' ) ),
	};
};
?>
<p class="irc-back"><a href="<?php echo esc_url( $irancheck_back ); ?>">← <?php esc_html_e( 'History', 'irancheck' ); ?></a></p>

<div class="irc-head" id="irc-result" data-check="<?php echo esc_attr( (string) $irancheck['id'] ); ?>" data-running="<?php echo $irancheck_running ? '1' : '0'; ?>">
	<div>
		<h1 class="irc-ltr-inline"><?php echo esc_html( $irancheck['target'] ); ?></h1>
		<p class="irc-muted"><?php echo esc_html( $irancheck['type_label'] . ' · ' . $irancheck['created_at'] ); ?></p>
	</div>
	<div class="irc-actions">
		<button class="button button-primary" type="button" id="irc-rerun" data-check="<?php echo esc_attr( (string) $irancheck['id'] ); ?>"><?php esc_html_e( 'Run again', 'irancheck' ); ?></button>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-monitors&add=1&target=' . rawurlencode( $irancheck['target'] ) . '&type=' . $irancheck['type'] . '&mode=' . $irancheck['mode'] ) ); ?>"><?php esc_html_e( 'Monitor', 'irancheck' ); ?></a>
		<details class="irc-menu">
			<summary class="button" aria-label="<?php esc_attr_e( 'More', 'irancheck' ); ?>">⋯</summary>
			<div class="irc-menu-list">
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export&check=' . $irancheck['id'] ), 'irancheck_export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'irancheck' ); ?></a>
				<?php if ( $irancheck['permanent_link'] ) : ?>
					<a href="<?php echo esc_url( $irancheck['permanent_link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open on check-host.net', 'irancheck' ); ?></a>
				<?php endif; ?>
				<?php if ( 'traceroute' !== $irancheck['type'] ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck&type=traceroute&target=' . rawurlencode( $irancheck['target'] ) ) ); ?>"><?php esc_html_e( 'Traceroute', 'irancheck' ); ?></a>
				<?php endif; ?>
			</div>
		</details>
	</div>
</div>

<div class="irc-progress" <?php echo $irancheck_running ? '' : 'hidden'; ?>><i style="width:<?php echo esc_attr( (string) $irancheck_pct ); ?>%"></i></div>

<section class="irc-card irc-verdict irc-tone-<?php echo esc_attr( $irancheck['tone'] ); ?>">
	<strong class="irc-verdict-title"><?php echo esc_html( $irancheck['verdict_label'] ); ?></strong>
	<?php foreach ( $irancheck_a['reasons'] as $irancheck_reason ) : ?>
		<p><?php echo esc_html( $irancheck_reason ); ?></p>
	<?php endforeach; ?>
	<div class="irc-regions">
		<?php foreach ( array( 'iran' => __( 'Iran', 'irancheck' ), 'world' => __( 'Abroad', 'irancheck' ) ) as $irancheck_key => $irancheck_label ) : ?>
			<?php [ $irancheck_tone, $irancheck_text ] = $irancheck_region( $irancheck_a[ $irancheck_key ] ); ?>
			<div class="irc-region">
				<span class="irc-muted"><?php echo esc_html( $irancheck_label ); ?></span>
				<span><?php echo wp_kses( Admin::dot( $irancheck_tone ), Admin::kses() ); ?> <?php echo esc_html( $irancheck_text ); ?></span>
				<?php if ( $irancheck_a[ $irancheck_key ]['total'] ) : ?>
					<span class="irc-muted irc-num"><?php echo esc_html( $irancheck_a[ $irancheck_key ]['ratio_label'] . ' · ' . $irancheck_a[ $irancheck_key ]['avg_human'] ); ?></span>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
</section>

<section class="irc-card">
	<table class="irc-table" id="irc-results-table">
		<thead><tr><th><?php esc_html_e( 'Location', 'irancheck' ); ?></th><th><?php esc_html_e( 'Status', 'irancheck' ); ?></th><th><?php esc_html_e( 'Latency', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( 'IP', 'irancheck' ); ?></th></tr></thead>
		<tbody>
			<?php foreach ( $irancheck['results'] as $irancheck_r ) : ?>
				<tr class="irc-row" data-node="<?php echo esc_attr( $irancheck_r['node'] ); ?>" title="<?php echo esc_attr( $irancheck_r['message'] ); ?>">
					<td><?php echo esc_html( $irancheck_r['label'] ); ?></td>
					<td><?php echo wp_kses( Admin::chip( $irancheck_r['tone'], $irancheck_r['status_label'] . ( $irancheck_r['code'] && 'pending' !== $irancheck_r['status'] ? ' · ' . $irancheck_r['code'] : '' ) ), Admin::kses() ); ?></td>
					<td class="irc-num"><?php echo esc_html( $irancheck_r['time_human'] ); ?></td>
					<td class="irc-ltr-inline irc-muted irc-hide-sm"><?php echo esc_html( $irancheck_r['ip'] ?: '—' ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</section>

<?php if ( $irancheck_hist ) : ?>
	<p class="irc-history">
		<span class="irc-muted"><?php esc_html_e( 'Earlier:', 'irancheck' ); ?></span>
		<?php foreach ( $irancheck_hist as $irancheck_h ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_h['id'] ) ); ?>" title="<?php echo esc_attr( Format::datetime( $irancheck_h['created_at'], 'short' ) ); ?>"><?php echo wp_kses( Admin::chip( Verdicts::tone( (string) $irancheck_h['verdict'] ), Format::datetime( $irancheck_h['created_at'], 'short' ) ), Admin::kses() ); ?></a>
		<?php endforeach; ?>
	</p>
<?php endif; ?>
