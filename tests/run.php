<?php
/**
 * Dependency-free tests for the pure parts of the plugin (no WordPress needed).
 * Usage: php tests/run.php
 *
 * @package IranCheck
 */

// phpcs:ignoreFile

define( 'ABSPATH', __DIR__ . '/' );
define( 'IRANCHECK_DIR', dirname( __DIR__ ) . '/' );

/* ---- minimal WordPress stubs ---- */
$GLOBALS['ic_transients'] = array();
function __( $s ) { return $s; }
function _n( $s, $p, $n ) { return 1 === (int) $n ? $s : $p; }
function wp_rand( $a, $b ) { return random_int( $a, $b ); }
function wp_generate_password( $n ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function wp_salt() { return 'test-salt'; }
function get_transient( $k ) { return $GLOBALS['ic_transients'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['ic_transients'][ $k ] = $v; return true; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function determine_locale() { return 'en_US'; }
function get_option( $k, $d = false ) { return $d; }
class WP_Error {
	public function __construct( public string $code = '', public string $message = '' ) {}
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }

spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'IranCheck\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class, 10 ) );
		$name  = array_pop( $parts );
		$file  = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $name ) );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$path  = IRANCHECK_DIR . 'includes/' . $dir . 'class-' . $file . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);

use IranCheck\Engine\Analyzer;
use IranCheck\Engine\Normalizer;
use IranCheck\Engine\Target;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;
use IranCheck\Monitor\Expiry;
use IranCheck\PublicSite\Captcha;

/* ---- tiny runner ---- */
$fails = 0;
$count = 0;
function check( string $name, $got, $want ): void {
	global $fails, $count;
	$count++;
	if ( $got === $want ) {
		echo "  ok   $name\n";
		return;
	}
	$fails++;
	echo "  FAIL $name\n       got:  " . var_export( $got, true ) . "\n       want: " . var_export( $want, true ) . "\n";
}
function row( string $region, string $status, ?int $ms = 50, string $asn = '', string $ip = '', string $code = '200' ): array {
	return array( 'region' => $region, 'status' => $status, 'time_ms' => $ms, 'code' => $code, 'ip' => $ip, 'asn' => $asn, 'node' => uniqid(), 'message' => '' );
}

echo "Normalizer\n";
check( 'censor ip detected', Normalizer::is_censor_ip( '10.10.34.35' ), true );
check( 'normal ip not censor', Normalizer::is_censor_ip( '10.10.3.4' ), false );
check( 'http 200 is ok', Normalizer::normalize( 'http', array( array( 1, 0.12, 'OK', '200', '1.2.3.4' ) ) )['status'], 'ok' );
check( 'http 451 is blocked', Normalizer::normalize( 'http', array( array( 1, 0.12, 'Unavailable', '451', '1.2.3.4' ) ) )['status'], 'blocked' );
check( 'http via 10.10.34.x is censored', Normalizer::normalize( 'http', array( array( 1, 0.05, 'OK', '200', '10.10.34.36' ) ) )['status'], 'censored' );
check( 'http timeout', Normalizer::normalize( 'http', array( array( 0, 10.0, 'Connection timed out' ) ) )['status'], 'timeout' );
check( 'null result is pending', Normalizer::normalize( 'http', null ), null );

echo "Analyzer\n";
$ok_all = array( row( 'iran', 'ok' ), row( 'iran', 'ok' ), row( 'world', 'ok' ), row( 'world', 'ok' ) );
check( 'all ok', Analyzer::analyze( 'http', $ok_all, 1000 )['verdict'], Verdicts::OK );
check( 'slow', Analyzer::analyze( 'http', array( row( 'iran', 'ok', 900 ), row( 'world', 'ok', 900 ) ), 300 )['verdict'], Verdicts::SLOW );
$filtered = array( row( 'iran', 'timeout', null ), row( 'iran', 'timeout', null ), row( 'world', 'ok' ), row( 'world', 'ok' ) );
check( 'iran timeouts + world ok = filtered', Analyzer::analyze( 'http', $filtered, 1000 )['verdict'], Verdicts::FILTERED );
$censored = array( row( 'iran', 'censored', 20, '', '10.10.34.35' ), row( 'iran', 'censored', 20, '', '10.10.34.35' ), row( 'world', 'ok', 50, '', '5.6.7.8' ) );
$a        = Analyzer::analyze( 'http', $censored, 1000 );
check( 'censor ip = filtered', $a['verdict'], Verdicts::FILTERED );
check( 'censor ip = confirmed', $a['confirmed'], true );
check( 'censor ip excluded from ip list', $a['ips'], array( '5.6.7.8' ) );
$sanction = array( row( 'iran', 'blocked', 50, '', '', '403' ), row( 'iran', 'blocked', 50, '', '', '403' ), row( 'world', 'ok' ) );
check( 'iran 403 = blocked_iran', Analyzer::analyze( 'http', $sanction, 1000 )['verdict'], Verdicts::BLOCKED_IRAN );
$down = array( row( 'iran', 'timeout', null ), row( 'world', 'error', null ) );
check( 'all failing = down', Analyzer::analyze( 'http', $down, 1000 )['verdict'], Verdicts::DOWN );
$op = array( row( 'iran', 'ok', 50, 'AS197207' ), row( 'iran', 'ok', 50, 'AS197207' ), row( 'iran', 'timeout', null, 'AS44244' ), row( 'iran', 'ok', 50, 'AS58224' ), row( 'world', 'ok' ) );
$a  = Analyzer::analyze( 'http', $op, 1000 );
check( 'one operator down = partial', $a['verdict'], Verdicts::PARTIAL );
check( 'operator named', $a['operators_down'], array( 'Irancell' ) );

echo "Format\n";
check( 'from_jalali 1403-01-01', Format::from_jalali( 1403, 1, 1 ), array( 2024, 3, 20 ) );
check( 'from_jalali 1404-12-29', Format::from_jalali( 1404, 12, 29 ), array( 2026, 3, 20 ) );
check( 'to_jalali round trip', Format::to_jalali( 2024, 3, 20 ), array( 1403, 1, 1 ) );
check( 'latin digits', Format::to_latin_digits( '۱۴۰۳-۰۱-۰۱' ), '1403-01-01' );

echo "Expiry\n";
check( 'whois gregorian', Expiry::parse_whois_date( "domain: x.ir\nexpire-date: 2027-05-01\n" ), gmmktime( 0, 0, 0, 5, 1, 2027 ) );
check( 'whois jalali', Expiry::parse_whois_date( "expire-date: 1406-02-11\n" ), gmmktime( 0, 0, 0, 5, 1, 2027 ) );
check( 'whois missing', Expiry::parse_whois_date( 'no match' ), null );
check( 'registrable .ir', Expiry::registrable_domain( 'www.shop.example.ir' ), 'example.ir' );
check( 'registrable .co.ir', Expiry::registrable_domain( 'www.example.co.ir' ), 'example.co.ir' );
check( 'registrable .com', Expiry::registrable_domain( 'a.b.example.com' ), 'example.com' );
check( 'registrable single label', Expiry::registrable_domain( 'localhost' ), '' );

echo "Target\n";
$t = Target::parse( 'https://Example.ir/path', 'http' );
check( 'url host', is_array( $t ) ? $t['host'] : $t, 'example.ir' );
check( 'empty target', is_wp_error( Target::parse( '', 'http' ) ), true );
check( 'bad port', is_wp_error( Target::parse( 'example.ir:70000', 'tcp' ) ), true );

echo "Captcha\n";
$c = Captcha::issue();
check( 'token shape', (bool) preg_match( '/^\d+\.[A-Za-z0-9]+\.[a-f0-9]{32}$/', $c['token'] ), true );
check( 'too fast is rejected', Captcha::verify( $c['token'], '5' ), false );
$sign   = new ReflectionMethod( Captcha::class, 'sign' );
$issued = time() - 10;
$token  = $issued . '.abc123.' . $sign->invoke( null, '7', $issued, 'abc123' );
check( 'wrong answer rejected', Captcha::verify( $token, '8' ), false );
check( 'right answer accepted', Captcha::verify( $token, '۷' ), true );
check( 'replay rejected', Captcha::verify( $token, '7' ), false );

echo "\n" . ( $count - $fails ) . "/$count passed\n";
exit( $fails ? 1 : 0 );
