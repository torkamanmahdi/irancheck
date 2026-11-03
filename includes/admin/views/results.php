<?php
/**
 * Results history list.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Helpers\Presenter  $presenter
 * @var int                           $page
 * @var string                        $search
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Data\Checks;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_per  = 20;
$irancheck_list = Checks::list(
	array(
		'page'     => $page,
		'per_page' => $irancheck_per,
		'target'   => $search,
	)
);
$irancheck_pages = (int) ceil( $irancheck_list['total'] / $irancheck_per );
?>
<div class="wrap irc-wrap">
	<div class="irc-page-head">
		<div>
			<h1 class="irc-title"><?php esc_html_e( 'Results', 'irancheck' ); ?></h1>
			<p class="irc-sub"><?php esc_html_e( 'Every manual, monitor and visitor check, newest first.', 'irancheck' ); ?></p>
		</div>
		<form method="get" class="irc-inline irc-gap-sm">
			<input type="hidden" name="page" value="irancheck-results">
			<label class="screen-reader-text" for="irc-search"><?php esc_html_e( 'Search target', 'irancheck' ); ?></label>
			<input id="irc-search" class="irc-input irc-ltr" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search target…', 'irancheck' ); ?>">
			<button class="irc-btn" type="submit"><?php esc_html_e( 'Search', 'irancheck' ); ?></button>
		</form>
	</div>

	<section class="irc-card">
		<div class="irc-scroll">
			<table class="irc-table">
				<thead><tr><th><?php esc_html_e( 'Time', 'irancheck' ); ?></th><th><?php esc_html_e( 'Target', 'irancheck' ); ?></th><th><?php esc_html_e( 'Type', 'irancheck' ); ?></th><th><?php esc_html_e( 'Source', 'irancheck' ); ?></th><th><?php esc_html_e( 'From Iran', 'irancheck' ); ?></th><th><?php esc_html_e( 'From abroad', 'irancheck' ); ?></th><th><?php esc_html_e( 'Avg. latency', 'irancheck' ); ?></th><th><?php esc_html_e( 'Verdict', 'irancheck' ); ?></th><th></th></tr></thead>
				<tbody>
					<?php if ( ! $irancheck_list['items'] ) : ?>
						<tr><td colspan="9" class="irc-empty"><?php esc_html_e( 'No checks match.', 'irancheck' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $irancheck_list['items'] as $irancheck_c ) : ?>
						<?php
						$irancheck_a   = $presenter->analysis( $irancheck_c['summary'] );
						$irancheck_src = match ( $irancheck_c['source'] ) {
							'monitor' => __( 'Monitor', 'irancheck' ),
							'public'  => __( 'Visitor', 'irancheck' ),
							default   => __( 'Manual', 'irancheck' ),
						};
						$irancheck_verdict = 'running' === $irancheck_c['status'] ? Verdicts::PENDING : $irancheck_c['verdict'];
						?>
						<tr>
							<td class="irc-num"><?php echo esc_html( Format::datetime( $irancheck_c['created_at'], 'short' ) ); ?></td>
							<td class="irc-ltr-inline"><?php echo esc_html( $irancheck_c['target'] ); ?></td>
							<td><?php echo esc_html( Verdicts::types()[ $irancheck_c['type'] ] ?? $irancheck_c['type'] ); ?></td>
							<td class="irc-sub-t"><?php echo esc_html( $irancheck_src ); ?></td>
							<td><?php echo wp_kses( $irancheck_a['iran']['total'] ? Admin::chip( 'ok' === $irancheck_a['iran']['state'] ? 'ok' : 'flt', $irancheck_a['iran']['ratio_label'] ) : '—', \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><?php echo wp_kses( $irancheck_a['world']['total'] ? Admin::chip( 'ok' === $irancheck_a['world']['state'] ? 'ok' : 'bad', $irancheck_a['world']['ratio_label'] ) : '—', \IranCheck\Admin\Admin::kses() ); ?></td>
							<td class="irc-num"><?php echo esc_html( $irancheck_a['all']['avg_human'] ); ?></td>
							<td><?php echo wp_kses( Admin::chip( Verdicts::tone( $irancheck_verdict ), Verdicts::short( $irancheck_verdict ) ), \IranCheck\Admin\Admin::kses() ); ?></td>
							<td><a class="irc-btn irc-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_c['id'] ) ); ?>"><?php esc_html_e( 'Details', 'irancheck' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if ( $irancheck_pages > 1 ) : ?>
			<div class="irc-card-foot">
				<span class="irc-sub-t">
					<?php
					/* translators: 1: current page, 2: total pages, 3: total checks */
					printf( esc_html__( 'Page %1$s of %2$s · %3$s checks', 'irancheck' ), esc_html( Format::digits( (string) $page ) ), esc_html( Format::digits( (string) $irancheck_pages ) ), esc_html( Format::digits( (string) $irancheck_list['total'] ) ) );
					?>
				</span>
				<span class="irc-inline irc-gap-sm">
					<?php if ( $page > 1 ) : ?>
						<a class="irc-btn irc-sm" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page - 1, 's' => $search ) ) ); ?>"><?php esc_html_e( 'Previous', 'irancheck' ); ?></a>
					<?php endif; ?>
					<?php if ( $page < $irancheck_pages ) : ?>
						<a class="irc-btn irc-sm" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page + 1, 's' => $search ) ) ); ?>"><?php esc_html_e( 'Next', 'irancheck' ); ?></a>
					<?php endif; ?>
				</span>
			</div>
		<?php endif; ?>
	</section>
</div>
