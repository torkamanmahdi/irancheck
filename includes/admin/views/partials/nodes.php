<?php
/**
 * Node picker (check form and monitor form).
 *
 * @var \IranCheck\Plugin $plugin
 * @var string[]          $irancheck_selected
 * @var string            $irancheck_mode
 * @package IranCheck
 */

use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_nodes = $plugin->nodes();
$irancheck_defs  = array(
	'compare'  => $irancheck_nodes->default_for_mode( 'compare' ),
	'filtered' => $irancheck_nodes->default_for_mode( 'filtered' ),
	'sanction' => $irancheck_nodes->default_for_mode( 'sanction' ),
	'custom'   => array(),
);
?>
<div class="irc-nodes-box" data-defaults="<?php echo esc_attr( (string) wp_json_encode( $irancheck_defs ) ); ?>">
	<label class="irc-field">
		<span><?php esc_html_e( 'Nodes', 'irancheck' ); ?></span>
		<select name="mode" class="irc-mode">
			<?php foreach ( Verdicts::modes() as $irancheck_k => $irancheck_m ) : ?>
				<option value="<?php echo esc_attr( $irancheck_k ); ?>" <?php selected( $irancheck_k, $irancheck_mode ); ?>><?php echo esc_html( $irancheck_m['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<div class="irc-nodes" <?php echo 'custom' === $irancheck_mode ? '' : 'hidden'; ?>>
		<?php foreach ( array( $irancheck_nodes->iran(), $irancheck_nodes->world() ) as $irancheck_group ) : ?>
			<div class="irc-node-group">
				<?php foreach ( $irancheck_group as $irancheck_n ) : ?>
					<label class="irc-node"><input type="checkbox" name="nodes[]" value="<?php echo esc_attr( $irancheck_n['id'] ); ?>" <?php checked( in_array( $irancheck_n['id'], $irancheck_selected, true ) ); ?>><?php echo esc_html( $irancheck_n['label'] ); ?></label>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
	</div>
</div>
