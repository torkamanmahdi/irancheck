<?php
/**
 * REST endpoints for the visitor-facing tool (shortcode / block).
 *
 * @package IranCheck
 */

namespace IranCheck\Rest;

use IranCheck\Data\Checks;
use IranCheck\Engine\Target;
use IranCheck\Helpers\Presenter;
use IranCheck\Plugin;
use IranCheck\PublicSite\Captcha;
use IranCheck\PublicSite\RateLimiter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class PublicController {

	public const NS = 'irancheck/v1';

	public function __construct( private Plugin $plugin ) {}

	/**
	 * Public endpoints are open on purpose; they are protected by the
	 * "enabled" switch, per-IP rate limiting, a captcha and a result token.
	 */
	public function public_permission(): bool|WP_Error {
		if ( ! $this->plugin->settings()->get( 'front.enabled', true ) ) {
			return new WP_Error( 'irancheck_disabled', __( 'The public checker is disabled.', 'irancheck' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/public/captcha',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'captcha' ),
					'permission_callback' => '__return_true', // Intentionally public: the visitor-facing checker. Guarded by the enabled switch, per-IP rate limit, captcha and a per-result token.
				),
			)
		);

		register_rest_route(
			self::NS,
			'/public/checks',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => '__return_true', // Intentionally public: the visitor-facing checker. Guarded by the enabled switch, per-IP rate limit, captcha and a per-result token.
					'args'                => array(
						'target'         => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'type'           => array(
							'type'    => 'string',
							'default' => 'http',
							'enum'    => array( 'http', 'ping', 'tcp', 'dns' ),
						),
						'scope'          => array(
							'type'    => 'string',
							'default' => 'both',
							'enum'    => array( 'both', 'iran', 'world' ),
						),
						'captcha_token'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'captcha_answer' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'website'        => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/public/checks/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => '__return_true', // Intentionally public: the visitor-facing checker. Guarded by the enabled switch, per-IP rate limit, captcha and a per-result token.
					'args'                => array(
						'token' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	public function captcha(): WP_REST_Response|WP_Error {
		$disabled = $this->public_permission();
		if ( is_wp_error( $disabled ) ) {
			return $disabled;
		}
		if ( 'math' !== $this->plugin->settings()->get( 'front.captcha', 'math' ) ) {
			return new WP_REST_Response(
				array(
					'token'    => '',
					'question' => '',
				)
			);
		}
		return new WP_REST_Response( Captcha::issue() );
	}

	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$disabled = $this->public_permission();
		if ( is_wp_error( $disabled ) ) {
			return $disabled;
		}
		$settings = $this->plugin->settings();
		$ip       = RateLimiter::client_ip();

		if ( ! RateLimiter::allow( $ip, (int) $settings->get( 'front.guest_rate', 5 ) ) ) {
			return new WP_Error( 'irancheck_rate', __( 'You have reached the hourly limit. Please try again later.', 'irancheck' ), array( 'status' => 429 ) );
		}
		// Honeypot: a hidden field that people never fill in.
		if ( '' !== (string) $request->get_param( 'website' ) ) {
			RateLimiter::hit( $ip );
			return new WP_Error( 'irancheck_captcha', __( 'The answer to the security question is wrong.', 'irancheck' ), array( 'status' => 400 ) );
		}
		if ( 'math' === $settings->get( 'front.captcha', 'math' ) && ! Captcha::verify( (string) $request->get_param( 'captcha_token' ), (string) $request->get_param( 'captcha_answer' ) ) ) {
			// Wrong answers count toward the hourly limit, so guessing is bounded.
			RateLimiter::hit( $ip );
			return new WP_Error( 'irancheck_captcha', __( 'The answer to the security question is wrong.', 'irancheck' ), array( 'status' => 400 ) );
		}

		$type   = (string) $request->get_param( 'type' );
		$parsed = Target::parse( (string) $request->get_param( 'target' ), $type );
		if ( is_wp_error( $parsed ) ) {
			$parsed->add_data( array( 'status' => 400 ) );
			return $parsed;
		}
		if ( ! Target::is_public_safe( $parsed['host'] ) ) {
			return new WP_Error( 'irancheck_target', __( 'Only public hosts can be checked here.', 'irancheck' ), array( 'status' => 400 ) );
		}

		$scope = (string) $request->get_param( 'scope' );
		$mode  = array(
			'iran'  => 'filtered',
			'world' => 'custom',
		)[ $scope ] ?? 'compare';

		// Someone checked the same address a moment ago: show that result instead of spending quota.
		$recent = Checks::recent_public( $parsed['display'], $type, $mode, (int) $settings->get( 'front.reuse_minutes', 5 ) );
		if ( $recent ) {
			return new WP_REST_Response(
				array(
					'id'    => (int) $recent['id'],
					'token' => self::token( (int) $recent['id'] ),
				),
				200
			);
		}

		$nodes = $this->plugin->nodes();
		$ids   = match ( $scope ) {
			'iran'  => array_keys( $nodes->iran() ),
			'world' => array_slice( array_diff( $nodes->default_for_mode( 'compare' ), array_keys( $nodes->iran() ) ), 0, 4 ),
			default => $nodes->default_for_mode( 'compare' ),
		};

		RateLimiter::hit( $ip );
		$id = $this->plugin->engine()->create(
			array(
				'target' => $parsed['display'],
				'type'   => $type,
				'mode'   => $mode,
				'nodes'  => $ids,
				'source' => 'public',
				'ip'     => $ip,
			)
		);
		if ( is_wp_error( $id ) ) {
			$data = $id->get_error_data();
			if ( ! is_array( $data ) || empty( $data['status'] ) ) {
				$id->add_data( array( 'status' => 400 ) );
			}
			return $id;
		}
		return new WP_REST_Response(
			array(
				'id'    => $id,
				'token' => self::token( $id ),
			),
			201
		);
	}

	public function get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$disabled = $this->public_permission();
		if ( is_wp_error( $disabled ) ) {
			return $disabled;
		}
		$id = (int) $request['id'];
		if ( ! hash_equals( self::token( $id ), (string) $request->get_param( 'token' ) ) ) {
			return new WP_Error( 'irancheck_token', __( 'Invalid result token.', 'irancheck' ), array( 'status' => 403 ) );
		}
		$row = Checks::find( $id );
		if ( ! $row || 'public' !== $row['source'] ) {
			return new WP_Error( 'irancheck_not_found', __( 'Check not found.', 'irancheck' ), array( 'status' => 404 ) );
		}
		$check = $this->plugin->engine()->poll( $id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$presenter = new Presenter( $this->plugin->nodes() );
		$data      = $presenter->check( $check, (bool) $this->plugin->settings()->get( 'front.hide_node_details', true ) );
		unset( $data['results_url'], $data['source'], $data['monitor_id'] );
		return new WP_REST_Response( $data );
	}

	private static function token( int $id ): string {
		return substr( hash_hmac( 'sha256', 'irancheck-public-' . $id, wp_salt( 'auth' ) ), 0, 32 );
	}
}
