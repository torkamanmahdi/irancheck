<?php
/**
 * Plugin Name:       Iran Check - Website Access Checker for Iran and the World
 * Description:       See whether a website or server is reachable from inside Iran and from around the world. Detects filtering and geo-blocking, monitors uptime and sends alerts via Telegram, Bale and email. Powered by the public check-host.net API.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Plugin URI:        https://mahditorkaman.com/
 * Author:            Mahdi Torkaman
 * Author URI:        https://mahditorkaman.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       irancheck
 * Domain Path:       /languages
 *
 * @package IranCheck
 */

defined( 'ABSPATH' ) || exit;

define( 'IRANCHECK_VERSION', '1.1.1' );
define( 'IRANCHECK_DB_VERSION', '2' );
define( 'IRANCHECK_FILE', __FILE__ );
define( 'IRANCHECK_DIR', plugin_dir_path( __FILE__ ) );
define( 'IRANCHECK_URL', plugin_dir_url( __FILE__ ) );
define( 'IRANCHECK_BASENAME', plugin_basename( __FILE__ ) );

/**
 * PSR-4 style autoloader for the IranCheck namespace.
 *
 * IranCheck\Api\Client => includes/api/class-client.php
 */
spl_autoload_register(
	static function ( string $class ): void {
		if ( 0 !== strpos( $class, 'IranCheck\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class, 10 ) );
		$name  = array_pop( $parts );
		$file  = 'class-' . strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $name ) ) . '.php';
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$path  = IRANCHECK_DIR . 'includes/' . $dir . $file;
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'IranCheck\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'IranCheck\\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		IranCheck\Plugin::instance()->boot();
	}
);
