<?php
/**
 * Check history.
 *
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

$irancheck_per   = 25;
$irancheck_list  = Checks::list(
	array(
		'page'     => $page,
		'per_page' => $irancheck_per,
		'target'   => $search,
	)
);
$irancheck_pages = (int) ceil( $irancheck_list['total'] / $irancheck_per );
$irancheck_src   = array(
	'monitor' => __( 'Monitor', 'irancheck' ),
	'public'  => __( 'Visitor', 'irancheck' ),
	'manual'  => __( 'Manual', 'irancheck' ),
);
?>
<div class="irc-head">
	<h1><?php esc_html_e( 'History', 'irancheck' ); ?></h1>
	<form method="get" class="irc-search">
		<input type="hidden" name="page" value="irancheck-results">
		<input class="irc-ltr" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search…', 'irancheck' ); ?>" aria-label="<?php esc_attr_e( 'Search', 'irancheck' ); ?>">
	</form>
</div>

<section class="irc-card">
	<?php if ( ! $irancheck_list['items'] ) : ?>
		<p class="irc-empty"><?php esc_html_e( 'Nothing here yet.', 'irancheck' ); ?></p>
	<?php else : ?>
		<table class="irc-table">
			<thead><tr><th><?php esc_html_e( 'Target', 'irancheck' ); ?></th><th><?php esc_html_e( 'Result', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( 'Type', 'irancheck' ); ?></th><th class="irc-hide-sm"><?php esc_html_e( 'Source', 'irancheck' ); ?></th><th><?php esc_html_e( 'Time', 'irancheck' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $irancheck_list['items'] as $irancheck_c ) : ?>
					<?php $irancheck_v = 'running' === $irancheck_c['status'] ? Verdicts::PENDING : (string) $irancheck_c['verdict']; ?>
					<tr>
						<td><a class="irc-ltr-inline" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-results&check=' . (int) $irancheck_c['id'] ) ); ?>"><?php echo esc_html( $irancheck_c['target'] ); ?></a></td>
						<td><?php echo wp_kses( Admin::chip( Verdicts::tone( $irancheck_v ), Verdicts::short( $irancheck_v ) ), Admin::kses() ); ?></td>
						<td class="irc-muted irc-hide-sm"><?php echo esc_html( Admin::type_label( (string) $irancheck_c['type'] ) ); ?></td>
						<td class="irc-muted irc-hide-sm"><?php echo esc_html( $irancheck_src[ $irancheck_c['source'] ] ?? $irancheck_c['source'] ); ?></td>
						<td class="irc-muted irc-num"><?php echo esc_html( Format::datetime( $irancheck_c['created_at'], 'short' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<?php if ( $irancheck_pages > 1 ) : ?>
		<p class="irc-foot irc-pager">
			<?php if ( $page > 1 ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page - 1, 's' => $search ) ) ); ?>">‹</a>
			<?php endif; ?>
			<span class="irc-muted"><?php echo esc_html( Format::digits( $page . ' / ' . $irancheck_pages ) ); ?></span>
			<?php if ( $page < $irancheck_pages ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page + 1, 's' => $search ) ) ); ?>">›</a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</section>
