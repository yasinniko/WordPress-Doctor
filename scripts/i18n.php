#!/usr/bin/env php
<?php
/**
 * ابزار i18n وردپرس‌پزشک:
 *  1) wrap: رشته‌های literal فارسی در esc_html('...') → esc_html__('...', 'wp-doctor-toolkit')
 *  2) pot: استخراج رشته‌های ترجمه‌پذیر به languages/wp-doctor-toolkit.pot
 *  3) po2mo: کامپایل PO به MO (delegation به po2mo.php)
 *
 * استفاده:
 *   php i18n.php wrap
 *   php i18n.php pot
 *   php po2mo.php languages/fa_IR.po languages/fa_IR.mo
 */

error_reporting( E_ALL );

$root = dirname( __DIR__ );
$cmd  = $argv[1] ?? '';

function collect_files( string $root ): array {
        $dirs = array( $root . '/src', $root . '/templates' );
        $files = array();
        foreach ( $dirs as $dir ) {
                $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir ) );
                foreach ( $it as $file ) {
                        if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
                                $files[] = $file->getPathname();
                        }
                }
        }
        $files[] = $root . '/wp-doctor-toolkit.php';
        $files[] = $root . '/uninstall.php';
        sort( $files );
        return $files;
}

if ( 'wrap' === $cmd ) {
        $changed = 0;
        foreach ( collect_files( $root ) as $file ) {
                $code = file_get_contents( $file );
                if ( false === $code ) { continue; }
                // فقط literalهای تک‌کوتیشن‌شده (با فضای اختیاری) بدون کوتیشن داخلی.
                $new = preg_replace(
                        "~esc_html\(\s*'([^'\\\\]+)'\s*\)~",
                        "esc_html__('$1', 'wp-doctor-toolkit')",
                        $code,
                        -1,
                        $count
                );
                if ( $count > 0 ) {
                        file_put_contents( $file, $new );
                        $changed += $count;
                        echo "  {$file}: {$count} رشته\n";
                }
        }
        echo "جمع: {$changed} رشته ترجمه‌پذیر شد.\n";
        exit( 0 );
}

if ( 'pot' === $cmd ) {
        $entries = array();
        foreach ( collect_files( $root ) as $file ) {
                $code = file_get_contents( $file );
                if ( false === $code ) { continue; }
                $rel = str_replace( $root . '/', '', $file );

                // الگوهای استخراج: __, esc_html__, esc_attr__, _e, esc_html_e
                $patterns = array(
                        "~(?:^|[^a-zA-Z0-9_\\$])(?:__|esc_html__|esc_attr__|_e|esc_html_e)\(\s*'((?:[^'\\\\]|\\\\.)*)'\s*,\s*'wp-doctor-toolkit'~su",
                        "~(?:^|[^a-zA-Z0-9_\\$])(?:__|esc_html__|esc_attr__|_e|esc_html_e)\(\s*\"((?:[^\"\\\\]|\\\\.)*)\"\s*,\s*'wp-doctor-toolkit'~su",
                );
                foreach ( $patterns as $p ) {
                        preg_match_all( $p, $code, $m, PREG_OFFSET_CAPTURE );
                        foreach ( $m[1] as $match ) {
                                $string = stripcslashes( $match[0] );
                                $line = substr_count( substr( $code, 0, $match[1] ), "\n" ) + 1;
                                $entries[ $string ][ $rel ][] = $line;
                        }
                }
                // رشته‌های بدون text-domain در فایل entrypoint (نباید باشد؛ صرفاً برای اطمینان skip می‌شود).
        }

        $pot = "# Copyright (C) 2026 wp-doctor-toolkit\n"
                . "# This file is distributed under the GPL-2.0-or-later license.\n"
                . 'msgid ""' . "\n" . 'msgstr ""' . "\n"
                . '"Project-Id-Version: wp-doctor-toolkit 1.0.0\\n"'
                . "\n" . '"MIME-Version: 1.0\\n"' . "\n"
                . '"Content-Type: text/plain; charset=UTF-8\\n"' . "\n"
                . '"Content-Transfer-Encoding: 8bit\\n"' . "\n"
                . '"Language: fa_IR\\n"' . "\n\n";

        ksort( $entries, SORT_STRING );
        foreach ( $entries as $string => $refs ) {
                $ref_lines = array();
                foreach ( $refs as $rel => $lines ) {
                        foreach ( array_slice( array_unique( $lines ), 0, 5 ) as $l ) {
                                $ref_lines[] = $rel . ':' . $l;
                        }
                }
                $pot .= '#: ' . implode( ' ', $ref_lines ) . "\n";
                $pot .= 'msgid "' . addcslashes( $string, "\n\r\t\"\\" ) . '"' . "\n";
                $pot .= 'msgstr ""' . "\n\n";
        }

        file_put_contents( $root . '/languages/wp-doctor-toolkit.pot', $pot );
        echo 'POT با ' . count( $entries ) . " رشته ساخته شد.\n";
        exit( 0 );
}

if ( 'po2mo' === $cmd ) {
	// کامپایل به اسکریپت مستقل po2mo.php سپرده می‌شود (فرمت استاندارد gettext).
	$args = array_slice( $argv, 2 );
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/po2mo.php' ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $args ) ) );
	exit( 0 );
}

fwrite( STDERR, "دستور نامعتبر. (wrap|pot|po2mo)\n" );
exit( 1 );
