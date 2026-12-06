<?php
/**
 * Plugin settings: defaults, access and sanitization.
 *
 * @package IranCheck
 */

namespace IranCheck;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'irancheck_settings';

	/** @var array<string, mixed>|null */
	private ?array $cache = null;

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'general'  => array(
				'calendar'              => 'auto', // auto | jalali | gregorian.
				'digits'                => 'auto', // auto | fa | latin.
				'slow_threshold_ms'     => 300,
				'failures_before_alert' => 3,
				'successes_before_recovery' => 1,
				'default_type'          => 'http',
				'iran_nodes'            => 'all', // all | list of node ids.
				'world_countries'       => array( 'de', 'us', 'tr', 'nl' ),
			),
			'api'      => array(
				'endpoint'      => 'https://check-host.net',
				'mirror'        => '',
				'timeout'       => 15,
				'cache_ttl'     => 60,
				'hourly_quota'  => 100,
				'public_quota'  => 30,
				'poll_interval' => 2,
			),
			'alerts'   => array(
				'telegram'     => array(
					'enabled'  => false,
					'token'    => '',
					'chat_id'  => '',
					'api_base' => 'https://api.telegram.org',
					'commands' => false,
					'allowed'  => '',
				),
				'bale'         => array(
					'enabled'  => false,
					'token'    => '',
					'chat_id'  => '',
					'api_base' => 'https://tapi.bale.ai',
					'commands' => false,
					'allowed'  => '',
				),
				'email'        => array(
					'enabled'    => true,
					'recipients' => '',
				),
				'sms'          => array(
					'enabled'    => false,
					'provider'   => 'kavenegar', // kavenegar | melipayamak.
					'api_key'    => '',
					'username'   => '',
					'password'   => '',
					'sender'     => '',
					'recipients' => '',
				),
				'webhook'      => array(
					'enabled' => false,
					'url'     => '',
					'secret'  => '',
				),
				'on_degraded'  => false,
				'expiry_days'  => 14,
				'when'         => 'change', // change | every.
				'daily_digest' => true,
				'digest_time'  => '08:00',
				'quiet_hours'  => false,
				'quiet_from'   => '00:00',
				'quiet_to'     => '07:00',
			),
			'front'    => array(
				'enabled'           => true,
				'guest_rate'        => 5,
				'captcha'           => 'math', // math | none.
				'ip_header'         => 'remote', // remote | cf | arvan | real | forwarded.
				'reuse_minutes'     => 5,
				'hide_node_details' => true,
				'show_credit'       => false,
			),
			'advanced' => array(
				'history_days'        => 90,
				'rest_key'            => '',
				'bot_secret'          => '',
				'log_api'             => false,
				'delete_on_uninstall' => false,
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * Dot-path getter, e.g. get( 'api.timeout' ).
	 */
	public function get( string $path, mixed $default = null ): mixed {
		$value = $this->all();
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $default;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/**
	 * Merge a partial settings array into the stored settings.
	 *
	 * @param array<string, mixed> $partial Already sanitized values.
	 */
	public function update( array $partial ): void {
		$merged      = self::merge( $this->all(), $partial );
		$this->cache = $merged;
		update_option( self::OPTION, $merged, true );
	}

	/**
	 * Sanitize raw form input into a settings array.
	 *
	 * @param array<string, mixed> $in Raw input.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $in ): array {
		$d   = self::defaults();
		$out = array();

		$g              = (array) ( $in['general'] ?? array() );
		$out['general'] = array(
			'calendar'              => self::one_of( $g['calendar'] ?? '', array( 'auto', 'jalali', 'gregorian' ), $d['general']['calendar'] ),
			'digits'                => self::one_of( $g['digits'] ?? '', array( 'auto', 'fa', 'latin' ), $d['general']['digits'] ),
			'slow_threshold_ms'     => self::int_range( $g['slow_threshold_ms'] ?? 0, 50, 10000, $d['general']['slow_threshold_ms'] ),
			'failures_before_alert' => self::int_range( $g['failures_before_alert'] ?? 0, 1, 20, $d['general']['failures_before_alert'] ),
			'successes_before_recovery' => self::int_range( $g['successes_before_recovery'] ?? 0, 1, 20, $d['general']['successes_before_recovery'] ),
			'default_type'          => self::one_of( $g['default_type'] ?? '', array( 'http', 'ping', 'tcp', 'udp', 'dns', 'traceroute' ), 'http' ),
			'iran_nodes'            => 'all',
			'world_countries'       => self::country_list( $g['world_countries'] ?? array() ),
		);

		$a          = (array) ( $in['api'] ?? array() );
		$endpoint   = esc_url_raw( trim( (string) ( $a['endpoint'] ?? '' ) ) );
		$out['api'] = array(
			'endpoint'      => $endpoint ? untrailingslashit( $endpoint ) : $d['api']['endpoint'],
			'mirror'        => untrailingslashit( esc_url_raw( trim( (string) ( $a['mirror'] ?? '' ) ) ) ),
			'timeout'       => self::int_range( $a['timeout'] ?? 0, 5, 60, $d['api']['timeout'] ),
			'cache_ttl'     => self::int_range( $a['cache_ttl'] ?? 0, 0, 3600, $d['api']['cache_ttl'] ),
			'hourly_quota'  => self::int_range( $a['hourly_quota'] ?? 0, 1, 10000, $d['api']['hourly_quota'] ),
			'public_quota'  => self::int_range( $a['public_quota'] ?? 0, 0, 10000, $d['api']['public_quota'] ),
			'poll_interval' => self::int_range( $a['poll_interval'] ?? 0, 1, 10, $d['api']['poll_interval'] ),
		);

		$al            = (array) ( $in['alerts'] ?? array() );
		$em            = (array) ( $al['email'] ?? array() );
		$sm            = (array) ( $al['sms'] ?? array() );
		$wh            = (array) ( $al['webhook'] ?? array() );
		$out['alerts'] = array(
			'telegram'     => $this->bot_channel( (array) ( $al['telegram'] ?? array() ), 'telegram' ),
			'bale'         => $this->bot_channel( (array) ( $al['bale'] ?? array() ), 'bale' ),
			'email'        => array(
				'enabled'    => ! empty( $em['enabled'] ),
				'recipients' => self::email_list( (string) ( $em['recipients'] ?? '' ) ),
			),
			'sms'          => array(
				'enabled'    => ! empty( $sm['enabled'] ),
				'provider'   => self::one_of( $sm['provider'] ?? '', array( 'kavenegar', 'melipayamak' ), 'kavenegar' ),
				'api_key'    => self::secret( $sm['api_key'] ?? '', (string) $this->get( 'alerts.sms.api_key', '' ) ),
				'username'   => sanitize_text_field( (string) ( $sm['username'] ?? '' ) ),
				'password'   => self::secret( $sm['password'] ?? '', (string) $this->get( 'alerts.sms.password', '' ) ),
				'sender'     => preg_replace( '/[^0-9+]/', '', Helpers\Format::to_latin_digits( (string) ( $sm['sender'] ?? '' ) ) ) ?? '',
				'recipients' => self::phone_list( (string) ( $sm['recipients'] ?? '' ) ),
			),
			'webhook'      => array(
				'enabled' => ! empty( $wh['enabled'] ),
				'url'     => esc_url_raw( trim( (string) ( $wh['url'] ?? '' ) ), array( 'https', 'http' ) ),
				'secret'  => self::secret( $wh['secret'] ?? '', (string) $this->get( 'alerts.webhook.secret', '' ) ),
			),
			'when'         => self::one_of( $al['when'] ?? '', array( 'change', 'every' ), 'change' ),
			'on_degraded'  => ! empty( $al['on_degraded'] ),
			'expiry_days'  => self::int_range( $al['expiry_days'] ?? 0, 0, 90, $d['alerts']['expiry_days'] ),
			'daily_digest' => ! empty( $al['daily_digest'] ),
			'digest_time'  => self::time_hm( (string) ( $al['digest_time'] ?? '' ), '08:00' ),
			'quiet_hours'  => ! empty( $al['quiet_hours'] ),
			'quiet_from'   => self::time_hm( (string) ( $al['quiet_from'] ?? '' ), '00:00' ),
			'quiet_to'     => self::time_hm( (string) ( $al['quiet_to'] ?? '' ), '07:00' ),
		);

		$f            = (array) ( $in['front'] ?? array() );
		$out['front'] = array(
			'enabled'           => ! empty( $f['enabled'] ),
			'guest_rate'        => self::int_range( $f['guest_rate'] ?? 0, 1, 1000, $d['front']['guest_rate'] ),
			'captcha'           => self::one_of( $f['captcha'] ?? '', array( 'math', 'none' ), 'math' ),
			'ip_header'         => self::one_of( $f['ip_header'] ?? '', array( 'remote', 'cf', 'arvan', 'real', 'forwarded' ), 'remote' ),
			'reuse_minutes'     => self::int_range( $f['reuse_minutes'] ?? '', 0, 120, $d['front']['reuse_minutes'] ),
			'hide_node_details' => ! empty( $f['hide_node_details'] ),
			'show_credit'       => ! empty( $f['show_credit'] ),
		);

		$adv             = (array) ( $in['advanced'] ?? array() );
		$out['advanced'] = array(
			'history_days'        => self::int_range( $adv['history_days'] ?? 0, 0, 3650, $d['advanced']['history_days'] ),
			'rest_key'            => (string) $this->get( 'advanced.rest_key', '' ),
			'bot_secret'          => (string) $this->get( 'advanced.bot_secret', '' ),
			'log_api'             => ! empty( $adv['log_api'] ),
			'delete_on_uninstall' => ! empty( $adv['delete_on_uninstall'] ),
		);

		return $out;
	}

	/* ---------- helpers ---------- */

	/**
	 * Telegram / Bale channel settings.
	 *
	 * @param array<string, mixed> $in
	 * @return array<string, mixed>
	 */
	private function bot_channel( array $in, string $key ): array {
		$d    = self::defaults()['alerts'][ $key ];
		$base = esc_url_raw( trim( (string) ( $in['api_base'] ?? '' ) ), array( 'https', 'http' ) );
		return array(
			'enabled'  => ! empty( $in['enabled'] ),
			'token'    => self::secret( $in['token'] ?? '', (string) $this->get( 'alerts.' . $key . '.token', '' ) ),
			'chat_id'  => sanitize_text_field( (string) ( $in['chat_id'] ?? '' ) ),
			'api_base' => $base ? untrailingslashit( preg_replace( '#/bot$#', '', $base ) ?? $base ) : $d['api_base'],
			'commands' => ! empty( $in['commands'] ),
			'allowed'  => implode( ', ', array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', sanitize_text_field( (string) ( $in['allowed'] ?? '' ) ) ) ?: array() ), static fn( string $v ): bool => (bool) preg_match( '/^-?\d+$/', $v ) ) ),
		);
	}

	private static function phone_list( string $raw ): string {
		$raw   = Helpers\Format::to_latin_digits( $raw );
		$items = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', $raw ) ?: array() ) );
		$valid = array();
		foreach ( $items as $p ) {
			$p = preg_replace( '/[^0-9+]/', '', $p ) ?? '';
			if ( strlen( $p ) >= 10 ) {
				$valid[] = $p;
			}
		}
		return implode( ', ', array_unique( $valid ) );
	}

	/**
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $over
	 * @return array<string, mixed>
	 */
	private static function merge( array $base, array $over ): array {
		foreach ( $over as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
				$base[ $k ] = self::merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * @param string[] $allowed
	 */
	private static function one_of( mixed $value, array $allowed, string $default ): string {
		$value = is_string( $value ) ? $value : '';
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	private static function int_range( mixed $value, int $min, int $max, int $default ): int {
		$value = Helpers\Format::to_latin_digits( (string) $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return $default;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Keep the stored secret when the form sends the mask back unchanged.
	 */
	private static function secret( mixed $value, string $current ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value || preg_match( '/^[\x{2022}*]+$/u', $value ) ) {
			return $current;
		}
		return sanitize_text_field( $value );
	}

	private static function email_list( string $raw ): string {
		$items = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', $raw ) ?: array() ) );
		$valid = array();
		foreach ( $items as $email ) {
			if ( is_email( $email ) ) {
				$valid[] = sanitize_email( $email );
			}
		}
		return implode( ', ', array_unique( $valid ) );
	}

	private static function time_hm( string $raw, string $default ): string {
		$raw = Helpers\Format::to_latin_digits( trim( $raw ) );
		return preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $raw ) ? $raw : $default;
	}

	/**
	 * @return string[]
	 */
	private static function country_list( mixed $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,]+/', $raw ) ?: array();
		}
		$out = array();
		foreach ( (array) $raw as $cc ) {
			$cc = strtolower( sanitize_key( (string) $cc ) );
			if ( preg_match( '/^[a-z]{2}$/', $cc ) && 'ir' !== $cc ) {
				$out[] = $cc;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
