#!/usr/bin/env php
<?php
/**
 * کامپایلر PO → MO (فرمت استاندارد gettext).
 *
 * Layout فایل MO:
 *   magic(4) rev(4) N(4) orig_table_off(4) trans_table_off(4) hash_size(4) hash_off(4)
 *   جدول اصلی: N × (length, offset) — offset مطلق از ابتدای فایل
 *   جدول ترجمه: N × (length, offset)
 *   دادهٔ رشته‌های اصلی، هرکدام با \0
 *   دادهٔ رشته‌های ترجمه، هرکدام با \0
 */

$src = $argv[1] ?? '';
$dst = $argv[2] ?? '';
if ( ! $src || ! $dst || ! is_readable( $src ) ) {
	fwrite( STDERR, "usage: po2mo.php <in.po> <out.mo>\n" );
	exit( 1 );
}

$code    = file_get_contents( $src );
$entries = array();

$blocks = preg_split( '~\n\n~', $code );
foreach ( $blocks as $block ) {
	if ( ! preg_match( '~msgid\s+((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)~', $block, $mid ) ) {
		continue;
	}
	if ( ! preg_match( '~msgstr\s+((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)~', $block, $mstr ) ) {
		continue;
	}
	$unquote = function ( $captured ) {
		preg_match_all( '~"((?:[^"\\\\]|\\\\.)*)"~s', $captured, $parts );
		$s = '';
		foreach ( $parts[1] as $p ) {
			$s .= stripcslashes( $p );
		}
		return $s;
	};
	$msgid  = $unquote( $mid[1] );
	$msgstr = $unquote( $mstr[1] );
	if ( '' === $msgid ) {
		continue; // header
	}
	$entries[ $msgid ] = $msgstr;
}

$keys   = array_keys( $entries );
$values = array_values( $entries );
$n      = count( $keys );

$header_len   = 7 * 4;
$orig_table_off = $header_len;
$trans_table_off = $header_len + $n * 8;

$ids_data   = '';
$trans_data = '';
$orig_table = '';
$trans_table = '';
$ids_start  = $trans_table_off + $n * 8;

for ( $i = 0; $i < $n; $i++ ) {
	$k = $keys[ $i ];
	$orig_table .= pack( 'V2', strlen( $k ), $ids_start + strlen( $ids_data ) );
	$ids_data  .= $k . "\x00";
}

$trans_start = $ids_start + strlen( $ids_data );
for ( $i = 0; $i < $n; $i++ ) {
	$v = $values[ $i ];
	$trans_table .= pack( 'V2', strlen( $v ), $trans_start + strlen( $trans_data ) );
	$trans_data  .= $v . "\x00";
}

$mo  = pack( 'V7', 0x950412de, 0, $n, $orig_table_off, $trans_table_off, 0, 0 );
$mo .= $orig_table . $trans_table . $ids_data . $trans_data;

file_put_contents( $dst, $mo );
echo "MO با {$n} رشته در {$dst} کامپایل شد.\n";
