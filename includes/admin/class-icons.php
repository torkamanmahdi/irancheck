<?php
/**
 * Inline SVG icons used by the admin screens.
 *
 * @package IranCheck
 */

namespace IranCheck\Admin;

defined( 'ABSPATH' ) || exit;

final class Icons {

	private const PATHS = array(
		'plus'     => '<path d="M12 5v14M5 12h14"/>',
		'play'     => '<path d="M6 4l14 8-14 8z"/>',
		'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/>',
		'monitor'  => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8"/>',
		'trend'    => '<path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/>',
		'alert'    => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17h.01"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
		'shield'   => '<path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/>',
		'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a1 1 0 011-1h10"/>',
		'download' => '<path d="M12 3v12M6 11l6 6 6-6M4 21h16"/>',
		'refresh'  => '<path d="M20 12a8 8 0 11-2.3-5.7"/><path d="M20 4v5h-5"/>',
		'list'     => '<path d="M4 7h16M4 12h10M4 17h7"/>',
		'chevron'  => '<path d="M6 9l6 6 6-6"/>',
		'check'    => '<path d="M5 12l5 5L20 7"/>',
		'edit'     => '<path d="M4 20h4l10-10-4-4L4 16z"/>',
		'pause'    => '<path d="M8 5v14M16 5v14"/>',
		'trash'    => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
		'telegram' => '<path d="M21 4L3 11l6 2 2 6 3-4 5 3z"/>',
		'bale'     => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
		'email'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
	);

	/**
	 * Escaped inline SVG for a known icon.
	 */
	public static function svg( string $name, string $class = 'irc-ico' ): string {
		$path = self::PATHS[ $name ] ?? '';
		if ( '' === $path ) {
			return '';
		}
		return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
	}
}
