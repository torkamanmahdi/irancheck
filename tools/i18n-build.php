<?php
/**
 * Build languages/irancheck-fa_IR.{po,mo,l10n.php} and the block's JSON from the .pot and tools/fa_IR.php.
 * Usage: php tools/i18n-extract.php && php tools/i18n-build.php
 *
 * @package IranCheck
 */

$root   = dirname( __DIR__ );
$locale = 'fa_IR';
$fa     = require __DIR__ . '/fa_IR.php';
$pot    = (string) file_get_contents( $root . '/languages/irancheck.pot' );

/* ---- parse the .pot ---- */
$entries = array();
$cur     = array( 'refs' => array(), 'flags' => '', 'comments' => array() );
$last    = null;
$unq     = static fn( string $s ): string => stripcslashes( substr( $s, 1, -1 ) );
foreach ( preg_split( '/\r?\n/', $pot ) as $line ) {
	if ( '' === trim( $line ) ) {
		if ( isset( $cur['msgid'] ) ) {
			$entries[] = $cur;
		}
		$cur  = array( 'refs' => array(), 'flags' => '', 'comments' => array() );
		$last = null;
		continue;
	}
	if ( str_starts_with( $line, '#: ' ) ) {
		$cur['refs'][] = substr( $line, 3 );
	} elseif ( str_starts_with( $line, '#, ' ) ) {
		$cur['flags'] = substr( $line, 3 );
	} elseif ( str_starts_with( $line, '#. ' ) ) {
		$cur['comments'][] = substr( $line, 3 );
	} elseif ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d\])?) (".*")$/', $line, $m ) ) {
		$last         = $m[1];
		$cur[ $last ] = $unq( $m[2] );
	} elseif ( $last && preg_match( '/^".*"$/', $line ) ) {
		$cur[ $last ] .= $unq( $line );
	}
}
if ( isset( $cur['msgid'] ) ) {
	$entries[] = $cur;
}

/* ---- translate ---- */
$header  = array_shift( $entries ); // msgid "".
$missing = array();
$done    = array(); // msgid (with context/plural key) => translation.
$po_esc  = static fn( string $s ): string => '"' . addcslashes( $s, "\"\\\n\t" ) . '"';
$date    = gmdate( 'Y-m-d H:i+0000' );
$headers = array(
	'Project-Id-Version'        => 'IranCheck',
	'PO-Revision-Date'          => $date,
	'Language'                  => $locale,
	'MIME-Version'              => '1.0',
	'Content-Type'              => 'text/plain; charset=UTF-8',
	'Content-Transfer-Encoding' => '8bit',
	'Plural-Forms'              => 'nplurals=1; plural=0;',
	'X-Domain'                  => 'irancheck',
);
$po  = "# Persian translation for IranCheck.\nmsgid \"\"\nmsgstr \"\"\n";
foreach ( $headers as $k => $v ) {
	$po .= '"' . $k . ': ' . $v . '\n"' . "\n";
}

$js = array(); // Strings used by blocks/checker/index.js.
foreach ( $entries as $e ) {
	$id  = $e['msgid'];
	$tr  = $fa[ $id ] ?? null;
	if ( null === $tr ) {
		$missing[] = $id;
		continue;
	}
	$key = ( isset( $e['msgctxt'] ) ? $e['msgctxt'] . "\4" : '' ) . $id . ( isset( $e['msgid_plural'] ) ? "\0" . $e['msgid_plural'] : '' );
	$done[ $key ] = $tr;

	$po .= "\n";
	foreach ( $e['refs'] as $r ) {
		$po .= '#: ' . $r . "\n";
	}
	if ( $e['flags'] ) {
		$po .= '#, ' . $e['flags'] . "\n";
	}
	if ( isset( $e['msgctxt'] ) ) {
		$po .= 'msgctxt ' . $po_esc( $e['msgctxt'] ) . "\n";
	}
	$po .= 'msgid ' . $po_esc( $id ) . "\n";
	if ( isset( $e['msgid_plural'] ) ) {
		$po .= 'msgid_plural ' . $po_esc( $e['msgid_plural'] ) . "\n" . 'msgstr[0] ' . $po_esc( $tr ) . "\n";
	} else {
		$po .= 'msgstr ' . $po_esc( $tr ) . "\n";
	}
	foreach ( $e['refs'] as $r ) {
		if ( str_contains( $r, 'blocks/checker/index.js' ) ) {
			$js[ $id ] = array( $tr );
		}
	}
}
file_put_contents( "$root/languages/irancheck-$locale.po", $po );

/* ---- .mo ---- */
ksort( $done, SORT_STRING );
$hdr = '';
foreach ( $headers as $k => $v ) {
	$hdr .= "$k: $v\n";
}
$all   = array( '' => $hdr ) + $done;
$n     = count( $all );
$ids   = '';
$strs  = '';
$o_tab = array();
$t_tab = array();
foreach ( $all as $k => $v ) {
	$o_tab[] = array( strlen( (string) $k ), strlen( $ids ) );
	$ids    .= $k . "\0";
	$t_tab[] = array( strlen( $v ), strlen( $strs ) );
	$strs   .= $v . "\0";
}
$o_start = 28;
$t_start = $o_start + 8 * $n;
$ids_at  = $t_start + 8 * $n;
$strs_at = $ids_at + strlen( $ids );
$mo      = pack( 'V7', 0x950412de, 0, $n, $o_start, $t_start, 0, $ids_at );
foreach ( $o_tab as [ $len, $off ] ) {
	$mo .= pack( 'V2', $len, $ids_at + $off );
}
foreach ( $t_tab as [ $len, $off ] ) {
	$mo .= pack( 'V2', $len, $strs_at + $off );
}
$mo .= $ids . $strs;
file_put_contents( "$root/languages/irancheck-$locale.mo", $mo );

/* ---- .l10n.php (WordPress 6.5+) ---- */
$php = array(
	'domain'        => 'irancheck',
	'plural-forms'  => 'nplurals=1; plural=0;',
	'language'      => $locale,
	'messages'      => array(),
);
foreach ( $done as $k => $v ) {
	$php['messages'][ explode( "\0", (string) $k )[0] ] = $v; // Plurals are keyed by the singular here.
}
file_put_contents( "$root/languages/irancheck-$locale.l10n.php", "<?php\nreturn " . var_export( $php, true ) . ";\n" );

/* ---- block editor JSON ---- */
if ( $js ) {
	$json = array(
		'translation-revision-date' => $date,
		'generator'                 => 'tools/i18n-build.php',
		'domain'                    => 'messages',
		'locale_data'               => array(
			'messages' => array( '' => array( 'domain' => 'messages', 'plural-forms' => 'nplurals=1; plural=0;', 'lang' => $locale ) ) + $js,
		),
	);
	file_put_contents( "$root/languages/irancheck-$locale-" . md5( 'blocks/checker/index.js' ) . '.json', json_encode( $json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
}

echo count( $done ) . ' translated, ' . count( $missing ) . " missing\n";
foreach ( $missing as $m ) {
	echo "  - $m\n";
}
exit( $missing ? 1 : 0 );
