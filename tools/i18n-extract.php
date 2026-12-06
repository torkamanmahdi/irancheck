<?php
/**
 * Extract translatable strings into languages/irancheck.pot.
 * Usage: php tools/i18n-extract.php
 *
 * @package IranCheck
 */

$root  = dirname( __DIR__ );
$funcs = array(
	'__'             => array( 's' ),
	'_e'             => array( 's' ),
	'esc_html__'     => array( 's' ),
	'esc_html_e'     => array( 's' ),
	'esc_attr__'     => array( 's' ),
	'esc_attr_e'     => array( 's' ),
	'_x'             => array( 's', 'c' ),
	'_n'             => array( 's', 'p' ),
	'_n_noop'        => array( 's', 'p' ),
);
$found = array(); // key => [msgid, plural, context, refs[]].

$add = static function ( string $s, ?string $p, ?string $c, string $ref ) use ( &$found ): void {
	$key = ( null === $c ? '' : $c . "\4" ) . $s;
	if ( ! isset( $found[ $key ] ) ) {
		$found[ $key ] = array( $s, $p, $c, array(), array() );
	}
	$found[ $key ][3][] = $ref;
};

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$files = array();
foreach ( $it as $f ) {
	$rel = strtr( substr( $f->getPathname(), strlen( $root ) + 1 ), DIRECTORY_SEPARATOR, '/' );
	if ( preg_match( '#^(vendor|node_modules|tests|tools|\.git)/#', $rel ) ) {
		continue;
	}
	if ( preg_match( '/\.(php|js)$/', $rel ) ) {
		$files[] = $rel;
	}
}
sort( $files );

foreach ( $files as $rel ) {
	$code = file_get_contents( $root . '/' . $rel );
	if ( str_ends_with( $rel, '.js' ) ) {
		// Minimal JS support: __( 'text', 'irancheck' ) with single quotes.
		if ( preg_match_all( '/\b(__|_x)\(\s*\'([^\']*)\'\s*,\s*(?:\'([^\']*)\'\s*,\s*)?\'irancheck\'/', $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $x ) {
				$line = substr_count( substr( $code, 0, $x[0][1] ), "\n" ) + 1;
				$s    = stripcslashes( $x[2][0] );
				$c    = '_x' === $x[1][0] && isset( $x[3] ) ? stripcslashes( $x[3][0] ) : null;
				$add( $s, null, $c, $rel . ':' . $line );
			}
		}
		continue;
	}
	$tokens  = token_get_all( $code );
	$count   = count( $tokens );
	$comment = '';
	for ( $i = 0; $i < $count; $i++ ) {
		$t = $tokens[ $i ];
		if ( is_array( $t ) && T_COMMENT === $t[0] && str_contains( $t[1], 'translators:' ) ) {
			$comment = trim( preg_replace( '#^/\*+|\*+/$|^//#', '', $t[1] ) );
			continue;
		}
		if ( ! is_array( $t ) || T_STRING !== $t[0] || ! isset( $funcs[ $t[1] ] ) ) {
			continue;
		}
		$j = $i + 1;
		while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			$j++;
		}
		if ( '(' !== ( $tokens[ $j ] ?? null ) ) {
			continue;
		}
		// Collect the first literal arguments.
		$args  = array();
		$depth = 0;
		$cur   = null;
		for ( $k = $j + 1; $k < $count; $k++ ) {
			$tk = $tokens[ $k ];
			if ( '(' === $tk || '[' === $tk ) {
				$depth++;
			} elseif ( ')' === $tk || ']' === $tk ) {
				if ( 0 === $depth ) {
					$args[] = $cur;
					break;
				}
				$depth--;
			} elseif ( ',' === $tk && 0 === $depth ) {
				$args[] = $cur;
				$cur    = null;
			} elseif ( is_array( $tk ) && T_CONSTANT_ENCAPSED_STRING === $tk[0] && 0 === $depth ) {
				$q   = $tk[1][0];
				$raw = substr( $tk[1], 1, -1 );
				$cur = "'" === $q ? strtr( $raw, array( "\\'" => "'", '\\\\' => '\\' ) ) : stripcslashes( $raw );
			}
		}
		$spec = $funcs[ $t[1] ];
		$s    = $args[0] ?? null;
		if ( null === $s ) {
			continue;
		}
		$p   = 'p' === ( $spec[1] ?? '' ) ? ( $args[1] ?? null ) : null;
		$c   = 'c' === ( $spec[1] ?? '' ) ? ( $args[1] ?? null ) : null;
		$add( $s, $p, $c, $rel . ':' . $t[2] );
		if ( $comment ) {
			$key = ( null === $c ? '' : $c . "\4" ) . $s;
			$found[ $key ][4][] = $comment;
			$comment = '';
		}
	}
}

$esc = static fn( string $s ): string => '"' . addcslashes( $s, "\"\\\n\t" ) . '"';
$header = file_exists( $root . '/irancheck.php' ) && preg_match( '/Version:\s*(\S+)/', (string) file_get_contents( $root . '/irancheck.php' ), $vm ) ? $vm[1] : '0';
$out  = "# Copyright (C) " . gmdate( 'Y' ) . " Mahdi Torkaman\n# This file is distributed under the GPLv2 or later.\nmsgid \"\"\nmsgstr \"\"\n";
foreach ( array(
	'Project-Id-Version: IranCheck ' . $header,
	'Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/irancheck',
	'POT-Creation-Date: ' . gmdate( 'Y-m-d H:i+0000' ),
	'MIME-Version: 1.0',
	'Content-Type: text/plain; charset=UTF-8',
	'Content-Transfer-Encoding: 8bit',
	'X-Generator: tools/i18n-extract.php',
	'X-Domain: irancheck',
) as $h ) {
	$out .= '"' . $h . '\n"' . "\n";
}
foreach ( $found as $e ) {
	[ $s, $p, $c, $refs, $comments ] = $e;
	$out .= "\n";
	foreach ( array_unique( $comments ) as $cm ) {
		$out .= '#. ' . $cm . "\n";
	}
	$out .= '#: ' . implode( ' ', array_slice( $refs, 0, 6 ) ) . "\n";
	if ( preg_match( '/%(\d\$)?[sd]/', $s ) ) {
		$out .= "#, php-format\n";
	}
	if ( null !== $c ) {
		$out .= 'msgctxt ' . $esc( $c ) . "\n";
	}
	$out .= 'msgid ' . $esc( $s ) . "\n";
	if ( null !== $p ) {
		$out .= 'msgid_plural ' . $esc( $p ) . "\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n";
	} else {
		$out .= "msgstr \"\"\n";
	}
}
// Keep the file untouched when only the creation date would change, so CI can compare it.
$pot      = $root . '/languages/irancheck.pot';
$old      = is_file( $pot ) ? (string) file_get_contents( $pot ) : '';
$no_dates = static fn( string $s ): string => (string) preg_replace( '/^"POT-Creation-Date: [^"]*"\n/m', '', $s );
if ( $no_dates( $old ) !== $no_dates( $out ) ) {
	file_put_contents( $pot, $out );
}
echo count( $found ) . " strings\n";
