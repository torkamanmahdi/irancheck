<?php
/**
 * WP-CLI commands.
 *
 * @package IranCheck
 */

namespace IranCheck\Cli;

use IranCheck\Bot\Bot;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Presenter;
use IranCheck\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Check sites from Iran and abroad, and manage monitors.
 */
final class Command {

	public function __construct( private Plugin $plugin ) {}

	/**
	 * Check a domain, IP or URL from Iranian and foreign nodes.
	 *
	 * ## OPTIONS
	 *
	 * <target>
	 * : Domain, IP or URL.
	 *
	 * [--type=<type>]
	 * : http, ping, tcp, udp, dns or traceroute.
	 * ---
	 * default: http
	 * ---
	 *
	 * [--mode=<mode>]
	 * : compare, filtered or sanction.
	 * ---
	 * default: compare
	 * ---
	 *
	 * [--format=<format>]
	 * : text or json.
	 * ---
	 * default: text
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp irancheck check example.ir
	 *     wp irancheck check example.ir --type=ping --format=json
	 *
	 * @param array<int, string>    $args
	 * @param array<string, string> $assoc
	 */
	public function check( array $args, array $assoc ): void {
		$id = $this->plugin->engine()->create(
			array(
				'target' => $args[0],
				'type'   => $assoc['type'] ?? 'http',
				'mode'   => $assoc['mode'] ?? 'compare',
				'source' => 'manual',
			)
		);
		if ( is_wp_error( $id ) ) {
			\WP_CLI::error( $id->get_error_message() );
		}
		$check = $this->plugin->engine()->run_blocking( $id, 45 );
		if ( is_wp_error( $check ) ) {
			\WP_CLI::error( $check->get_error_message() );
		}
		$p = ( new Presenter( $this->plugin->nodes() ) )->check( $check );
		if ( 'json' === ( $assoc['format'] ?? 'text' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $p, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		\WP_CLI::line( Bot::summary( $p ) );
		$rows = array_map(
			static fn( array $r ): array => array(
				'node'    => $r['label'],
				'status'  => $r['status_label'],
				'code'    => $r['code'],
				'latency' => $r['time_human'],
				'ip'      => $r['ip'],
			),
			$p['results']
		);
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'node', 'status', 'code', 'latency', 'ip' ) );
	}

	/**
	 * List monitors.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand monitors
	 * @param array<int, string>    $args
	 * @param array<string, string> $assoc
	 */
	public function monitors( array $args, array $assoc ): void {
		$rows = array_map(
			static fn( array $m ): array => array(
				'id'       => $m['id'],
				'name'     => $m['name'],
				'target'   => $m['target'],
				'type'     => $m['type'],
				'interval' => $m['interval_min'],
				'status'   => $m['enabled'] ? $m['status'] : 'paused',
				'verdict'  => $m['verdict'],
			),
			Monitors::all( array( 'limit' => 500 ) )
		);
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'id', 'name', 'target', 'type', 'interval', 'status', 'verdict' ) );
	}

	/**
	 * Run due monitors now (use it from the system cron instead of wp-cron.php).
	 *
	 * ## OPTIONS
	 *
	 * [<id>]
	 * : Run only this monitor, even if it is not due.
	 *
	 * ## EXAMPLES
	 *
	 *     * * * * * wp irancheck run --path=/var/www/html --quiet
	 *
	 * @param array<int, string> $args
	 */
	public function run( array $args ): void {
		if ( ! empty( $args[0] ) ) {
			$monitor = Monitors::find( (int) $args[0] );
			if ( ! $monitor ) {
				\WP_CLI::error( 'Monitor not found.' );
			}
			$check = $this->plugin->scheduler()->run_monitor( $monitor, 45 );
			if ( null === $check ) {
				\WP_CLI::error( 'The check service could not be reached.' );
			}
			\WP_CLI::success( Bot::summary( ( new Presenter( $this->plugin->nodes() ) )->check( $check ) ) );
			return;
		}
		$this->plugin->scheduler()->run_due_monitors();
		\WP_CLI::success( 'Done.' );
	}

	/**
	 * Delete history older than the retention setting and refresh SSL / domain expiry dates.
	 */
	public function maintenance(): void {
		$this->plugin->scheduler()->cleanup();
		$this->plugin->scheduler()->check_expiry();
		\WP_CLI::success( 'Done.' );
	}
}
