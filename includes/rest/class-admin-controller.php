<?php
/**
 * REST endpoints used by the admin screens.
 *
 * @package IranCheck
 */

namespace IranCheck\Rest;

use IranCheck\Data\Checks;
use IranCheck\Data\Incidents;
use IranCheck\Data\Monitors;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Presenter;
use IranCheck\Helpers\Verdicts;
use IranCheck\Installer;
use IranCheck\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class AdminController {

	public const NS = 'irancheck/v1';

	public const CHANNELS = array( 'telegram', 'bale', 'sms', 'email', 'webhook' );

	public function __construct( private Plugin $plugin ) {}

	/**
	 * Logged-in users with the capability, or requests carrying the REST API key header.
	 */
	public function permission( WP_REST_Request $request ): bool {
		if ( current_user_can( Installer::CAPABILITY ) ) {
			return true;
		}
		$key = (string) $this->plugin->settings()->get( 'advanced.rest_key', '' );
		$sent = (string) $request->get_header( 'X-IranCheck-Key' );
		return '' !== $key && '' !== $sent && hash_equals( $key, $sent );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/nodes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'nodes' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array( 'refresh' => array( 'type' => 'boolean' ) ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/checks',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_check' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'target'       => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'type'         => array(
							'type'    => 'string',
							'default' => 'http',
							'enum'    => array_keys( Verdicts::types() ),
						),
						'mode'         => array(
							'type'    => 'string',
							'default' => 'compare',
							'enum'    => array_keys( Verdicts::modes() ),
						),
						'nodes'        => array(
							'type'    => 'array',
							'default' => array(),
							'items'   => array( 'type' => 'string' ),
						),
						'port'         => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'save_monitor' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_checks' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/checks/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_check' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/checks/(?P<id>\d+)/rerun',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rerun_check' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/monitors',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_monitors' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_monitor' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/monitors/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_monitor' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_monitor' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/monitors/(?P<id>\d+)/(?P<action>run|toggle|expiry)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'monitor_action' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/incidents',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_incidents' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/service/test',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test_service' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/notify/test',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test_notify' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'channel' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => self::CHANNELS,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/bot/connect',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bot_connect' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'channel' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'telegram', 'bale' ),
						),
						'on'      => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/quota',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'quota' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
	}

	private function presenter(): Presenter {
		return new Presenter( $this->plugin->nodes() );
	}

	/* ---------- nodes ---------- */

	public function nodes( WP_REST_Request $request ): WP_REST_Response {
		$nodes = $this->plugin->nodes();
		$all   = $nodes->all( (bool) $request->get_param( 'refresh' ) );
		return new WP_REST_Response(
			array(
				'nodes'           => array_values( $all ),
				'iran'            => array_keys( $nodes->iran() ),
				'world_countries' => $nodes->world_countries(),
				'defaults'        => array(
					'compare'  => $nodes->default_for_mode( 'compare' ),
					'filtered' => $nodes->default_for_mode( 'filtered' ),
					'sanction' => $nodes->default_for_mode( 'sanction' ),
					'custom'   => array(),
				),
				'updated_ago'     => Format::ago( (int) get_option( 'irancheck_nodes_updated', 0 ) ),
			)
		);
	}

	/* ---------- checks ---------- */

	public function create_check( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$args = array(
			'target'  => (string) $request->get_param( 'target' ),
			'type'    => (string) $request->get_param( 'type' ),
			'mode'    => (string) $request->get_param( 'mode' ),
			'nodes'   => (array) $request->get_param( 'nodes' ),
			'port'    => (int) $request->get_param( 'port' ),
			'source'  => 'manual',
			'user_id' => get_current_user_id(),
		);
		$id   = $this->plugin->engine()->create( $args );
		if ( is_wp_error( $id ) ) {
			return $this->error( $id );
		}

		$monitor_id = 0;
		if ( $request->get_param( 'save_monitor' ) ) {
			$check      = Checks::find( $id );
			$monitor_id = Monitors::insert(
				array(
					'name'         => (string) ( wp_parse_url( ( str_contains( $args['target'], '://' ) ? '' : '//' ) . $args['target'], PHP_URL_HOST ) ?: $args['target'] ),
					'target'       => $check ? $check['target'] : $args['target'],
					'type'         => $args['type'],
					'mode'         => $args['mode'],
					'nodes'        => $check ? $check['nodes'] : $args['nodes'],
					'interval_min' => 5,
					'enabled'      => 1,
					'next_run_at'  => gmdate( 'Y-m-d H:i:s', time() + 5 * MINUTE_IN_SECONDS ),
				)
			);
		}

		return new WP_REST_Response(
			array(
				'id'          => $id,
				'monitor_id'  => $monitor_id,
				'results_url' => admin_url( 'admin.php?page=irancheck-results&check=' . $id ),
			),
			201
		);
	}

	public function get_check( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id    = (int) $request['id'];
		$check = $this->plugin->engine()->poll( $id );
		if ( is_wp_error( $check ) ) {
			return $this->error( $check );
		}
		$data            = $this->presenter()->check( $check );
		$data['history'] = array_map(
			fn( array $c ): array => array(
				'id'            => (int) $c['id'],
				'created_at'    => Format::datetime( $c['created_at'], 'short' ),
				'verdict'       => (string) $c['verdict'],
				'verdict_short' => Verdicts::short( (string) $c['verdict'] ),
				'tone'          => Verdicts::tone( (string) $c['verdict'] ),
				'results_url'   => admin_url( 'admin.php?page=irancheck-results&check=' . (int) $c['id'] ),
			),
			Checks::history( (string) $check['target'], 6, $id )
		);
		return new WP_REST_Response( $data );
	}

	public function list_checks( WP_REST_Request $request ): WP_REST_Response {
		$list = Checks::list(
			array(
				'page'     => (int) $request->get_param( 'page' ) ?: 1,
				'per_page' => (int) $request->get_param( 'per_page' ) ?: 20,
				'target'   => sanitize_text_field( (string) $request->get_param( 'target' ) ),
				'verdict'  => sanitize_key( (string) $request->get_param( 'verdict' ) ),
				'source'   => sanitize_key( (string) $request->get_param( 'source' ) ),
			)
		);
		$presenter = $this->presenter();
		return new WP_REST_Response(
			array(
				'items' => array_map( fn( array $c ): array => $presenter->check( array_merge( $c, array( 'results' => array(), 'analysis' => $c['summary'] ) ) ), $list['items'] ),
				'total' => $list['total'],
			)
		);
	}

	public function rerun_check( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$old = Checks::find( (int) $request['id'] );
		if ( ! $old ) {
			return new WP_Error( 'irancheck_not_found', __( 'Check not found.', 'irancheck' ), array( 'status' => 404 ) );
		}
		$id = $this->plugin->engine()->create(
			array(
				'target'  => $old['target'],
				'type'    => $old['type'],
				'mode'    => $old['mode'],
				'nodes'   => $old['nodes'],
				'source'  => 'manual',
				'user_id' => get_current_user_id(),
			)
		);
		if ( is_wp_error( $id ) ) {
			return $this->error( $id );
		}
		return new WP_REST_Response(
			array(
				'id'          => $id,
				'results_url' => admin_url( 'admin.php?page=irancheck-results&check=' . $id ),
			),
			201
		);
	}

	/* ---------- monitors ---------- */

	public function list_monitors( WP_REST_Request $request ): WP_REST_Response {
		$presenter = $this->presenter();
		$items     = Monitors::all(
			array(
				'status' => sanitize_key( (string) $request->get_param( 'status' ) ),
				'search' => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			)
		);
		return new WP_REST_Response(
			array(
				'items'  => array_map( fn( array $m ): array => $presenter->monitor( $m ), $items ),
				'counts' => Monitors::counts(),
			)
		);
	}

	public function save_monitor( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id       = isset( $request['id'] ) ? (int) $request['id'] : 0;
		$existing = $id ? Monitors::find( $id ) : null;
		if ( $id && ! $existing ) {
			return new WP_Error( 'irancheck_not_found', __( 'Monitor not found.', 'irancheck' ), array( 'status' => 404 ) );
		}

		$type = sanitize_key( (string) $request->get_param( 'type' ) );
		if ( ! isset( Verdicts::types()[ $type ] ) ) {
			$type = 'http';
		}
		$mode = sanitize_key( (string) $request->get_param( 'mode' ) );
		if ( ! isset( Verdicts::modes()[ $mode ] ) ) {
			$mode = 'compare';
		}
		$port   = (int) Format::to_latin_digits( (string) $request->get_param( 'port' ) );
		$target = \IranCheck\Engine\Target::parse( (string) $request->get_param( 'target' ), $type, $port ?: null );
		if ( is_wp_error( $target ) ) {
			return $this->error( $target );
		}
		$nodes = $this->plugin->nodes()->validate( (array) $request->get_param( 'nodes' ) );
		if ( ! $nodes ) {
			$nodes = $this->plugin->nodes()->default_for_mode( $mode );
		}
		$channels = array_values( array_intersect( self::CHANNELS, array_map( 'sanitize_key', (array) $request->get_param( 'channels' ) ) ) );
		if ( ! $existing && null === $request->get_param( 'channels' ) ) {
			$channels = self::CHANNELS;
		}
		$interval = max( 1, min( 1440, (int) Format::to_latin_digits( (string) $request->get_param( 'interval_min' ) ) ?: 5 ) );
		$name     = sanitize_text_field( (string) $request->get_param( 'name' ) );

		$data = array(
			'name'         => '' !== $name ? mb_substr( $name, 0, 120 ) : $target['host'],
			'target'       => $target['display'],
			'type'         => $type,
			'mode'         => $mode,
			'nodes'        => $nodes,
			'interval_min' => $interval,
			'channels'     => implode( ',', $channels ),
			'is_public'    => $request->get_param( 'is_public' ) ? 1 : 0,
		);
		$hours = $request->get_param( 'maintenance_hours' );
		if ( null !== $hours && '' !== $hours ) {
			$hours                     = max( 0, min( 720, (int) Format::to_latin_digits( (string) $hours ) ) );
			$data['maintenance_until'] = $hours ? gmdate( 'Y-m-d H:i:s', time() + $hours * HOUR_IN_SECONDS ) : null;
		}

		if ( $existing ) {
			Monitors::update( $id, $data );
		} else {
			$data['enabled'] = 1;
			$id              = Monitors::insert( $data );
		}
		$monitor = Monitors::find( $id );
		return new WP_REST_Response( $this->presenter()->monitor( $monitor ?? array() ), $existing ? 200 : 201 );
	}

	public function delete_monitor( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		if ( ! Monitors::find( $id ) ) {
			return new WP_Error( 'irancheck_not_found', __( 'Monitor not found.', 'irancheck' ), array( 'status' => 404 ) );
		}
		Monitors::delete( $id );
		return new WP_REST_Response( array( 'deleted' => $id ) );
	}

	public function monitor_action( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id      = (int) $request['id'];
		$monitor = Monitors::find( $id );
		if ( ! $monitor ) {
			return new WP_Error( 'irancheck_not_found', __( 'Monitor not found.', 'irancheck' ), array( 'status' => 404 ) );
		}
		if ( 'toggle' === $request['action'] ) {
			Monitors::update(
				$id,
				array(
					'enabled'     => $monitor['enabled'] ? 0 : 1,
					'next_run_at' => Format::now(),
				)
			);
			return new WP_REST_Response( $this->presenter()->monitor( Monitors::find( $id ) ?? array() ) );
		}

		if ( 'expiry' === $request['action'] ) {
			( new \IranCheck\Monitor\Expiry( $this->plugin->settings(), $this->plugin->notifier() ) )->check_monitor( $monitor );
			return new WP_REST_Response( $this->presenter()->monitor( Monitors::find( $id ) ?? array() ) );
		}

		$check = $this->plugin->scheduler()->run_monitor( $monitor, 25 );
		if ( null === $check ) {
			return new WP_Error( 'irancheck_service', __( 'The check service could not be reached.', 'irancheck' ), array( 'status' => 502 ) );
		}
		return new WP_REST_Response(
			array(
				'monitor' => $this->presenter()->monitor( Monitors::find( $id ) ?? array() ),
				'check'   => $this->presenter()->check( $check ),
			)
		);
	}

	/* ---------- incidents ---------- */

	public function list_incidents( WP_REST_Request $request ): WP_REST_Response {
		$status    = sanitize_key( (string) $request->get_param( 'status' ) );
		$presenter = $this->presenter();
		$items     = Incidents::recent( 50, in_array( $status, array( 'open', 'resolved' ), true ) ? $status : null );
		return new WP_REST_Response( array( 'items' => array_map( fn( array $i ): array => $presenter->incident( $i ), $items ) ) );
	}

	/* ---------- service & notifications ---------- */

	public function test_service(): WP_REST_Response {
		$result = $this->plugin->client()->test();
		if ( $result['ok'] ) {
			$this->plugin->nodes()->all( true );
		}
		$result['ms_human'] = Format::ms( $result['ms'] );
		$result['nodes_human'] = Format::digits( (string) $result['nodes'] );
		return new WP_REST_Response( $result );
	}

	public function test_notify( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->plugin->notifier()->test( (string) $request->get_param( 'channel' ) );
		if ( is_wp_error( $result ) ) {
			return $this->error( $result );
		}
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	public function bot_connect( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->plugin->bot()->connect( (string) $request->get_param( 'channel' ), (bool) $request->get_param( 'on' ) );
		if ( is_wp_error( $result ) ) {
			return $this->error( $result );
		}
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	public function quota(): WP_REST_Response {
		[ $used, $limit ] = $this->plugin->client()->quota_usage();
		return new WP_REST_Response(
			array(
				'used'    => $used,
				'limit'   => $limit,
				'percent' => $limit ? (int) round( 100 * $used / $limit ) : 0,
				/* translators: 1: used checks, 2: hourly quota */
				'label'   => Format::digits( sprintf( __( '%1$d of %2$d', 'irancheck' ), $used, $limit ) ),
			)
		);
	}

	private function error( WP_Error $error ): WP_Error {
		$data = $error->get_error_data();
		if ( ! is_array( $data ) || empty( $data['status'] ) ) {
			$error->add_data( array( 'status' => 400 ) );
		}
		return $error;
	}
}
