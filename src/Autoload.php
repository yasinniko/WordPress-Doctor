<?php
/**
 * بارگذار کلاس‌ها — PSR-4 سبک برای فضای نام WpDoctor.
 *
 * بدون Composer در هاست مشتری؛ وابستگی production کاملاً داخل بسته است.
 */

namespace WpDoctor;

defined( 'ABSPATH' ) || exit;

final class Autoload {

        private static $registered = false;

        public static function register(): void {
                if ( self::$registered ) {
                        return;
                }
                spl_autoload_register(
                        static function ( $class ) {
                                if ( 0 !== strpos( $class, 'WpDoctor\\' ) ) {
                                        return;
                                }
                                $relative = substr( $class, 9 ); // حذف "WpDoctor\"
                                $file     = WPDT_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
                                if ( is_readable( $file ) ) {
                                        require_once $file;
                                }
                        }
                );
                self::$registered = true;
        }
}
