<?php
/**
 * Shapes database rows into arrays for the REST API and templates.
 *
 * @package IranCheck
 */

namespace IranCheck\Helpers;

use IranCheck\Api\Nodes;
use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;

defined( 'ABSPATH' ) || exit;

final class Presenter {

	public function __construct( private Nodes $nodes ) {}

	/**
	 * @param array<string, mixed> $check Output of CheckEngine::get().
	 * @return array<string, mixed>
	 */
	public function check( array $check, bool $hide_node_details = false ): array {
		$analysis = (array) ( $check['analysis'] ?? array() );
		$results  = array();
		$done     = 0;
		foreach ( (array) ( $check['results'] ?? array() ) as $r ) {
			if ( 'pending' !== $r['status'] ) {
				$done++;
			}
			$results[] = $this->result( $r, $hide_node_details );
		}
		$verdict = (string) ( $check['verdict'] ?? Verdicts::PENDING );
		if ( 'running' === $check['status'] ) {
			$verdict = Verdicts::PENDING;
		}
		$elapsed = null;
		if ( ! empty( $check['completed_at'] ) ) {
			$elapsed = max( 0, (int) strtotime( $check['completed_at'] . ' UTC' ) - (int) strtotime( $check['created_at'] . ' UTC' ) );
		}

		return array(
			'id'                => (int) $check['id'],
			'target'            => (string) $check['target'],
			'type'              => (string) $check['type'],
			'type_label'        => Verdicts::types()[ $check['type'] ] ?? $check['type'],
			'mode'              => (string) $check['mode'],
			'mode_label'        => Verdicts::modes()[ $check['mode'] ]['label'] ?? $check['mode'],
			'status'            => (string) $check['status'],
			'verdict'           => $verdict,
			'verdict_label'     => Verdicts::label( $verdict ),
			'verdict_short'     => Verdicts::short( $verdict ),
			'tone'              => Verdicts::tone( $verdict ),
			'source'            => (string) $check['source'],
			'monitor_id'        => $check['monitor_id'],
			'request_id'        => $hide_node_details ? '' : (string) $check['request_id'],
			'permanent_link'    => $hide_node_details ? '' : (string) $check['permanent_link'],
			'created_at'        => Format::datetime( $check['created_at'] ),
			'created_at_short'  => Format::datetime( $check['created_at'], 'short' ),
			'created_at_time'   => Format::datetime( $check['created_at'], 'time' ),
			'created_ago'       => Format::ago( $check['created_at'] ),
			'completed_at'      => Format::datetime( $check['completed_at'] ?? null ),
			'elapsed'           => null === $elapsed ? '' : Format::digits( (string) $elapsed ),
			'progress'          => array(
				'done'  => $done,
				'total' => count( $results ),
			),
			'progress_label'    => Format::digits( sprintf( '%d/%d', $done, count( $results ) ) ),
			'analysis'          => $this->analysis( $analysis ),
			'results'           => $results,
			'results_url'       => admin_url( 'admin.php?page=irancheck-results&check=' . (int) $check['id'] ),
		);
	}

	/**
	 * @param array<string, mixed> $r Result row.
	 * @return array<string, mixed>
	 */
	public function result( array $r, bool $hide_node_details = false ): array {
		$node   = $this->nodes->get( (string) $r['node'] );
		$status = (string) $r['status'];
		$label  = $node ? $node['label'] : (string) $r['node'];
		if ( $hide_node_details ) {
			$label = $node ? ( 'iran' === $node['region'] ? $node['city_label'] : $node['country_label'] ) : (string) $r['region'];
		}
		return array(
			'node'          => $hide_node_details ? '' : (string) $r['node'],
			'label'         => $label,
			'region'        => (string) $r['region'],
			'cc'            => (string) $r['cc'],
			'country_label' => $node ? $node['country_label'] : (string) $r['country'],
			'city_label'    => $node ? $node['city_label'] : (string) $r['city'],
			'asn'           => $hide_node_details ? '' : (string) $r['asn'],
			'status'        => $status,
			'status_label'  => Verdicts::status_label( $status ),
			'tone'          => Verdicts::status_tone( $status ),
			'code'          => Format::digits( (string) $r['code'] ),
			'message'       => (string) $r['message'],
			'time_ms'       => $r['time_ms'],
			'time_human'    => null === $r['time_ms'] ? '—' : Format::ms( (int) $r['time_ms'] ),
			'ip'            => $hide_node_details ? '' : (string) $r['ip'],
			'detail'        => $hide_node_details ? array() : (array) ( $r['detail'] ?? array() ),
		);
	}

	/**
	 * @param array<string, mixed> $a
	 * @return array<string, mixed>
	 */
	public function analysis( array $a ): array {
		$region = function ( array $s ): array {
			$total   = (int) ( $s['total'] ?? 0 );
			$success = (int) ( $s['success'] ?? 0 );
			return array(
				'total'         => $total,
				'success'       => $success,
				'failed'        => (int) ( $s['failed'] ?? 0 ),
				'pending'       => (int) ( $s['pending'] ?? 0 ),
				'blocked'       => (int) ( $s['blocked'] ?? 0 ),
				'timeout'       => (int) ( $s['timeout'] ?? 0 ),
				'slow'          => (int) ( $s['slow'] ?? 0 ),
				'ratio_label'   => Format::digits( sprintf( '%d/%d', $success, $total ) ),
				'success_ratio' => (float) ( $s['success_ratio'] ?? 0 ),
				'avg_ms'        => $s['avg_ms'] ?? null,
				'avg_human'     => isset( $s['avg_ms'] ) && null !== $s['avg_ms'] ? Format::ms( (int) $s['avg_ms'] ) : '—',
				'min_human'     => isset( $s['min_ms'] ) && null !== $s['min_ms'] ? Format::ms( (int) $s['min_ms'] ) : '—',
				'max_human'     => isset( $s['max_ms'] ) && null !== $s['max_ms'] ? Format::ms( (int) $s['max_ms'] ) : '—',
				'codes'         => (array) ( $s['codes'] ?? array() ),
				'state'         => self::region_state( $total, $success, (int) ( $s['pending'] ?? 0 ) ),
			);
		};
		$all = $region( (array) ( $a['all'] ?? array() ) );
		$all['success_percent'] = $all['total'] ? Format::percent( round( 100 * $all['success'] / $all['total'], 1 ) ) : '—';

		return array(
			'verdict'      => (string) ( $a['verdict'] ?? Verdicts::PENDING ),
			'iran'         => $region( (array) ( $a['iran'] ?? array() ) ),
			'world'        => $region( (array) ( $a['world'] ?? array() ) ),
			'all'          => $all,
			'reasons'      => array_values( (array) ( $a['reasons'] ?? array() ) ),
			'dns_mismatch' => ! empty( $a['dns_mismatch'] ),
			'ips'          => array_values( (array) ( $a['ips'] ?? array() ) ),
		);
	}

	/**
	 * @param array<string, mixed> $m Monitor row.
	 * @return array<string, mixed>
	 */
	public function monitor( array $m, bool $with_uptime = true ): array {
		$status = $m['enabled'] ? (string) $m['status'] : 'paused';
		$out    = array(
			'id'                   => (int) $m['id'],
			'name'                 => (string) $m['name'],
			'target'               => (string) $m['target'],
			'type'                 => (string) $m['type'],
			'type_label'           => Verdicts::types()[ $m['type'] ] ?? $m['type'],
			'mode'                 => (string) $m['mode'],
			'nodes'                => (array) $m['nodes'],
			'interval_min'         => (int) $m['interval_min'],
			/* translators: %s: number of minutes */
			'interval_label'       => Format::digits( sprintf( _n( 'every %s minute', 'every %s minutes', (int) $m['interval_min'], 'irancheck' ), (int) $m['interval_min'] ) ),
			'enabled'              => (bool) $m['enabled'],
			'status'               => $status,
			'status_label'         => Verdicts::monitor_statuses()[ $status ]['label'] ?? $status,
			'tone'                 => Verdicts::monitor_statuses()[ $status ]['tone'] ?? 'mute',
			'status_iran'          => (string) $m['status_iran'],
			'status_world'         => (string) $m['status_world'],
			'verdict'              => (string) $m['verdict'],
			'verdict_short'        => empty( $m['last_check_id'] ) ? __( 'Not checked yet', 'irancheck' ) : Verdicts::short( (string) $m['verdict'] ),
			'consecutive_failures' => (int) $m['consecutive_failures'],
			'last_check_id'        => $m['last_check_id'],
			'last_run_ago'         => Format::ago( $m['last_run_at'] ),
			'next_run_at'          => Format::datetime( $m['next_run_at'], 'time' ),
			'channels'             => (array) $m['channels'],
			'is_public'            => ! empty( $m['is_public'] ),
			'maintenance'          => ! empty( $m['maintenance_until'] ) && strtotime( $m['maintenance_until'] . ' UTC' ) > time() ? Format::datetime( $m['maintenance_until'], 'short' ) : '',
			'ssl_expires'          => self::expiry( $m['ssl_expires_at'] ?? null ),
			'domain_expires'       => self::expiry( $m['domain_expires_at'] ?? null ),
			'results_url'          => $m['last_check_id'] ? admin_url( 'admin.php?page=irancheck-results&check=' . (int) $m['last_check_id'] ) : '',
		);
		if ( $with_uptime ) {
			$u              = Monitors::uptime( (int) $m['id'], 30 );
			$out['uptime']  = $u;
			$out['uptime_label'] = $u['total'] ? Format::percent( (float) $u['overall'] ) : '—';
			$out['uptime_tone']  = $u['overall'] >= 99.9 ? 'ok' : ( $u['overall'] >= 99 ? 'warn' : 'bad' );
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $i Incident row (joined with monitor name).
	 * @return array<string, mixed>
	 */
	public function incident( array $i ): array {
		$start = (int) strtotime( $i['started_at'] . ' UTC' );
		$end   = ! empty( $i['resolved_at'] ) ? (int) strtotime( $i['resolved_at'] . ' UTC' ) : time();
		return array(
			'id'            => (int) $i['id'],
			'monitor_id'    => (int) $i['monitor_id'],
			'monitor_name'  => (string) ( $i['monitor_name'] ?? '' ),
			'target'        => (string) ( $i['monitor_target'] ?? '' ),
			'status'        => (string) $i['status'],
			'status_label'  => 'open' === $i['status'] ? __( 'Open', 'irancheck' ) : __( 'Resolved', 'irancheck' ),
			'tone'          => 'open' === $i['status'] ? Verdicts::tone( (string) $i['verdict'] ) : 'ok',
			'verdict'       => (string) $i['verdict'],
			'verdict_short' => Verdicts::short( (string) $i['verdict'] ),
			'started_at'    => Format::datetime( $i['started_at'], 'short' ),
			'resolved_at'   => Format::datetime( $i['resolved_at'] ?? null, 'short' ),
			'duration'      => Format::duration( max( 0, $end - $start ) ),
			'cause'         => (string) ( $i['cause'] ?? '' ),
			'notified'      => (array) $i['notified'],
			'notified_label' => implode( '، ', array_map( array( self::class, 'channel_label' ), (array) $i['notified'] ) ),
			'results_url'   => ! empty( $i['last_check_id'] ) ? admin_url( 'admin.php?page=irancheck-results&check=' . (int) $i['last_check_id'] ) : '',
		);
	}

	/**
	 * @return array{date:string, days:int, tone:string}|null
	 */
	private static function expiry( ?string $utc ): ?array {
		if ( empty( $utc ) ) {
			return null;
		}
		$days = (int) floor( ( strtotime( $utc . ' UTC' ) - time() ) / DAY_IN_SECONDS );
		return array(
			'date' => Format::datetime( $utc, 'date' ),
			'days' => $days,
			'tone' => $days < 7 ? 'bad' : ( $days < 30 ? 'warn' : 'ok' ),
		);
	}

	/**
	 * none (no nodes) | pending (nothing decided yet) | ok | bad.
	 */
	private static function region_state( int $total, int $success, int $pending ): string {
		if ( 0 === $total ) {
			return 'none';
		}
		$decided = $total - $pending;
		if ( $decided <= 0 ) {
			return 'pending';
		}
		return $success / $decided >= 0.5 ? 'ok' : 'bad';
	}

	public static function channel_label( string $key ): string {
		return match ( $key ) {
			'telegram' => __( 'Telegram', 'irancheck' ),
			'bale'     => __( 'Bale', 'irancheck' ),
			'sms'      => __( 'SMS', 'irancheck' ),
			'email'    => __( 'Email', 'irancheck' ),
			'webhook'  => __( 'Webhook', 'irancheck' ),
			default    => $key,
		};
	}

	/**
	 * Open incidents count helper for the admin bar.
	 */
	public static function open_incidents(): int {
		return Incidents::count_open();
	}
}
