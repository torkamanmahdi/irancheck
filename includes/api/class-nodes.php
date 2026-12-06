<?php
/**
 * Node catalogue: grouping, labels and default selections.
 *
 * @package IranCheck
 */

namespace IranCheck\Api;

use IranCheck\Settings;

defined( 'ABSPATH' ) || exit;

final class Nodes {

	/** @var array<string, array<string, mixed>>|null */
	private ?array $cache = null;

	public function __construct( private Client $client, private Settings $settings ) {}

	/**
	 * All nodes keyed by id, normalized.
	 *
	 * @return array<string, array{id:string, cc:string, country:string, city:string, ip:string, asn:string, region:string, label:string, country_label:string, city_label:string}>
	 */
	public function all( bool $force = false ): array {
		if ( null !== $this->cache && ! $force ) {
			return $this->cache;
		}
		$raw = $this->client->nodes( $force );
		$out = array();
		if ( ! is_wp_error( $raw ) ) {
			foreach ( $raw as $id => $info ) {
				$loc  = (array) ( $info['location'] ?? array() );
				$cc   = strtolower( (string) ( $loc[0] ?? '' ) );
				$node = array(
					'id'            => (string) $id,
					'cc'            => $cc,
					'country'       => (string) ( $loc[1] ?? '' ),
					'city'          => (string) ( $loc[2] ?? '' ),
					'ip'            => (string) ( $info['ip'] ?? '' ),
					'asn'           => (string) ( $info['asn'] ?? '' ),
					'region'        => 'ir' === $cc ? 'iran' : 'world',
					'country_label' => self::country_name( $cc, (string) ( $loc[1] ?? '' ) ),
					'city_label'    => self::city_name( (string) ( $loc[2] ?? '' ) ),
					'operator'      => self::operator( (string) ( $info['asn'] ?? '' ) ),
				);
				$node['label'] = self::label( $node );
				$out[ (string) $id ] = $node;
			}
			uasort(
				$out,
				static fn( array $a, array $b ): int => array( 'iran' !== $a['region'], $a['country_label'], $a['city_label'], $a['id'] ) <=> array( 'iran' !== $b['region'], $b['country_label'], $b['city_label'], $b['id'] )
			);
		}
		$this->cache = $out;
		return $out;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function iran(): array {
		return array_filter( $this->all(), static fn( array $n ): bool => 'iran' === $n['region'] );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function world(): array {
		return array_filter( $this->all(), static fn( array $n ): bool => 'world' === $n['region'] );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		return $this->all()[ $id ] ?? null;
	}

	/**
	 * Keep only known node ids.
	 *
	 * @param mixed $ids Raw list.
	 * @return string[]
	 */
	public function validate( mixed $ids ): array {
		$all = $this->all();
		$out = array();
		foreach ( (array) $ids as $id ) {
			$id = is_string( $id ) ? trim( $id ) : '';
			if ( isset( $all[ $id ] ) ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Default node ids for a smart mode.
	 *
	 * @return string[]
	 */
	public function default_for_mode( string $mode ): array {
		$iran  = array_keys( $this->iran() );
		$world = $this->world();

		$pick_country = function ( array $countries, int $max ) use ( $world ): array {
			$picked = array();
			foreach ( $countries as $cc ) {
				foreach ( $world as $id => $n ) {
					if ( $n['cc'] === $cc ) {
						$picked[] = $id;
						break;
					}
				}
				if ( count( $picked ) >= $max ) {
					break;
				}
			}
			return $picked;
		};

		$default_countries = (array) $this->settings->get( 'general.world_countries', array( 'de', 'us', 'tr', 'nl' ) );

		return match ( $mode ) {
			'filtered' => $iran,
			'sanction' => array_merge( $iran, $pick_country( $default_countries, 2 ) ),
			'custom'   => array(),
			default    => array_merge( $iran, $pick_country( $default_countries, 4 ) ),
		};
	}

	/**
	 * Distinct countries present among world nodes.
	 *
	 * @return array<string, string> cc => localized name
	 */
	public function world_countries(): array {
		$out = array();
		foreach ( $this->world() as $n ) {
			$out[ $n['cc'] ] = $n['country_label'];
		}
		asort( $out );
		return $out;
	}

	/**
	 * Node label: "Tehran · Irancell" for Iran, "Germany · Nuremberg" elsewhere.
	 *
	 * @param array<string, mixed> $node
	 */
	public static function label( array $node ): string {
		if ( 'iran' === $node['region'] ) {
			return $node['city_label'] . ' · ' . ( $node['operator'] ?: $node['asn'] );
		}
		return $node['country_label'] . ( $node['city_label'] ? ' · ' . $node['city_label'] : '' );
	}

	/**
	 * Iranian operator name for an AS number, or '' when unknown.
	 */
	public static function operator( string $asn ): string {
		$n     = (int) preg_replace( '/\D/', '', $asn );
		$names = array(
			197207 => __( 'MCI (Hamrah-e Aval)', 'irancheck' ),
			44244  => __( 'Irancell', 'irancheck' ),
			57218  => __( 'RighTel', 'irancheck' ),
			58224  => __( 'TCI', 'irancheck' ),
			12880  => __( 'ITC', 'irancheck' ),
			50810  => __( 'Mobinnet', 'irancheck' ),
			202468 => __( 'Arvan Cloud', 'irancheck' ),
			31549  => __( 'Shatel', 'irancheck' ),
			43343  => __( 'Asiatech', 'irancheck' ),
			16322  => __( 'ParsOnline', 'irancheck' ),
			42337  => __( 'Respina', 'irancheck' ),
			48159  => __( 'TIC', 'irancheck' ),
			49100  => __( 'Pishgaman', 'irancheck' ),
			25184  => __( 'Afranet', 'irancheck' ),
			56402  => __( 'Dadeh Gostar (HiWeb)', 'irancheck' ),
			39501  => __( 'Sabanet', 'irancheck' ),
		);
		return $names[ $n ] ?? '';
	}

	public static function country_name( string $cc, string $fallback ): string {
		$names = array(
			'ir' => __( 'Iran', 'irancheck' ),
			'us' => __( 'USA', 'irancheck' ),
			'de' => __( 'Germany', 'irancheck' ),
			'ru' => __( 'Russia', 'irancheck' ),
			'ch' => __( 'Switzerland', 'irancheck' ),
			'es' => __( 'Spain', 'irancheck' ),
			'id' => __( 'Indonesia', 'irancheck' ),
			'il' => __( 'Israel', 'irancheck' ),
			'nl' => __( 'Netherlands', 'irancheck' ),
			'se' => __( 'Sweden', 'irancheck' ),
			'tr' => __( 'Turkey', 'irancheck' ),
			'ua' => __( 'Ukraine', 'irancheck' ),
			'at' => __( 'Austria', 'irancheck' ),
			'au' => __( 'Australia', 'irancheck' ),
			'bg' => __( 'Bulgaria', 'irancheck' ),
			'br' => __( 'Brazil', 'irancheck' ),
			'ca' => __( 'Canada', 'irancheck' ),
			'cy' => __( 'Cyprus', 'irancheck' ),
			'fr' => __( 'France', 'irancheck' ),
			'hk' => __( 'Hong Kong', 'irancheck' ),
			'hu' => __( 'Hungary', 'irancheck' ),
			'in' => __( 'India', 'irancheck' ),
			'it' => __( 'Italy', 'irancheck' ),
			'jp' => __( 'Japan', 'irancheck' ),
			'kz' => __( 'Kazakhstan', 'irancheck' ),
			'md' => __( 'Moldova', 'irancheck' ),
			'pl' => __( 'Poland', 'irancheck' ),
			'pt' => __( 'Portugal', 'irancheck' ),
			'ro' => __( 'Romania', 'irancheck' ),
			'rs' => __( 'Serbia', 'irancheck' ),
			'sg' => __( 'Singapore', 'irancheck' ),
			'si' => __( 'Slovenia', 'irancheck' ),
			'gb' => __( 'United Kingdom', 'irancheck' ),
			'vn' => __( 'Vietnam', 'irancheck' ),
			'ae' => __( 'United Arab Emirates', 'irancheck' ),
			'fi' => __( 'Finland', 'irancheck' ),
			'cz' => __( 'Czechia', 'irancheck' ),
			'lt' => __( 'Lithuania', 'irancheck' ),
			'lv' => __( 'Latvia', 'irancheck' ),
			'ee' => __( 'Estonia', 'irancheck' ),
			'no' => __( 'Norway', 'irancheck' ),
			'dk' => __( 'Denmark', 'irancheck' ),
			'be' => __( 'Belgium', 'irancheck' ),
			'ie' => __( 'Ireland', 'irancheck' ),
			'kr' => __( 'South Korea', 'irancheck' ),
			'tw' => __( 'Taiwan', 'irancheck' ),
			'mx' => __( 'Mexico', 'irancheck' ),
			'ar' => __( 'Argentina', 'irancheck' ),
			'za' => __( 'South Africa', 'irancheck' ),
			'sa' => __( 'Saudi Arabia', 'irancheck' ),
			'qa' => __( 'Qatar', 'irancheck' ),
			'am' => __( 'Armenia', 'irancheck' ),
			'ge' => __( 'Georgia', 'irancheck' ),
			'az' => __( 'Azerbaijan', 'irancheck' ),
			'iq' => __( 'Iraq', 'irancheck' ),
			'om' => __( 'Oman', 'irancheck' ),
			'pk' => __( 'Pakistan', 'irancheck' ),
			'cn' => __( 'China', 'irancheck' ),
		);
		return $names[ $cc ] ?? $fallback;
	}

	public static function city_name( string $city ): string {
		$names = array(
			'Tehran'  => __( 'Tehran', 'irancheck' ),
			'Shiraz'  => __( 'Shiraz', 'irancheck' ),
			'Qom'     => __( 'Qom', 'irancheck' ),
			'Mashhad' => __( 'Mashhad', 'irancheck' ),
			'Isfahan' => __( 'Isfahan', 'irancheck' ),
			'Tabriz'  => __( 'Tabriz', 'irancheck' ),
			'Karaj'   => __( 'Karaj', 'irancheck' ),
		);
		return $names[ $city ] ?? $city;
	}
}
