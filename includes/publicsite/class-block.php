<?php
/**
 * Gutenberg block (server rendered, no build step).
 *
 * @package IranCheck
 */

namespace IranCheck\PublicSite;

use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

final class Block {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	public function register_block(): void {
		register_block_type(
			IRANCHECK_DIR . 'blocks/checker',
			array( 'render_callback' => array( $this, 'render' ) )
		);
		// Bundled editor translations (languages/irancheck-{locale}-{md5}.json).
		wp_set_script_translations( generate_block_asset_handle( 'irancheck/checker', 'editorScript' ), 'irancheck', IRANCHECK_DIR . 'languages' );
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	public function render( array $attributes ): string {
		$shortcode = new Shortcode( $this->plugin );
		$html      = $shortcode->render(
			array(
				'types' => (string) ( $attributes['types'] ?? 'http,ping' ),
				'scope' => (string) ( $attributes['scope'] ?? 'both' ),
				'title' => (string) ( $attributes['title'] ?? __( 'Is your site reachable from Iran?', 'irancheck' ) ),
			)
		);
		if ( '' === $html ) {
			return '';
		}
		$wrapper = get_block_wrapper_attributes();
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}
}
