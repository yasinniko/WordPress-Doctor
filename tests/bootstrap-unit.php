<?php
/**
 * PHPUnit bootstrap برای تست‌های واحد — بدون وردپرس.
 * کلاس‌های دامنه باید در isolation قابل بارگذاری باشند.
 */

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

// شبیه‌سازی حداقلی محیط (ABSPATH برای فایل‌های دارای گارد).
define( 'ABSPATH', '/tmp/wp-fake-ABSPATH/' );
define( 'WPDT_VERSION', '1.0.0-test' );
define( 'WPDT_DIR', dirname( __DIR__ ) . '/' );

// شبیه‌سازی توابع وردپرس لازم برای کلاس‌های دامنه/امنیت (هرچه استفاده شده).
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0 ) {
		return json_encode( $data, $flags );
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) { return $v; }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ) ); }
}

require_once WPDT_DIR . 'src/Autoload.php';

// Autoload انتظار WPDT_DIR دارد؛ کلاس‌ها از آنجا بارگذاری می‌شوند.
\WpDoctor\Autoload::register();
