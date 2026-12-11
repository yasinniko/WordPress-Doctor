<?php
/**
 * QueryProfiler — instrumentation واقعی و محدود queryهای همین درخواست. (WPD-DB-003, R004)
 *
 * مکانیزم واقعی وردپرس (بررسی‌شده روی WP 6.8.3 هسته و لایهٔ SQLite):
 * ثابت SAVEQUERIES — تنها راه رسمی ثبت queryها در $wpdb->queries است.
 * خاصیت قدیمی $wpdb->save_queries در نسخه‌های جدید اثری ندارد و اتکا به آن
 * یافتهٔ همیشه‌خالی تولید می‌کرد (نقص بازبین مستقل).
 *
 * سیاست R004:
 *  - Opt-in صریح (تنظیم query_sampling_enabled).
 *  - فقط در درخواست مدیریتی خود ابزار (گام اسکن) فعال می‌شود؛
 *    SAVEQUERIES سراسری/drop-in/wp-config/general log هرگز تغییر نمی‌کند.
 *  - define در زمان اجرا فقط در همین درخواست؛ پس از پایان request اثری باقی
 *    نمی‌ماند (ثابت را نمی‌توان undefined کرد — تا پایان درخواست فعال می‌ماند؛
 *    محدودیت مستندشده؛ ما فقط پنجرهٔ خود را می‌خوانیم).
 *  - هیچ SQL خام ذخیره نمی‌شود — فقط fingerprint امن + مدت + call-site.
 *  - اگر ثابت از قبل تعریف شده باشد از همان استفاده می‌شود (بدون define مجدد).
 */

namespace WpDoctor\Collectors;

use WpDoctor\Security\Redactor;
use WpDoctor\Security\SqlFingerprint;

defined( 'ABSPATH' ) || exit;

final class QueryProfiler {

        /** حداکثر نمونهٔ کند نگهداری‌شده. */
        public const MAX_SAMPLES = 15;

        /**
                 * آیا instrumentation واقعی در این محیط ممکن است؟
                 */
        public static function supported(): bool {
                global $wpdb;
                if ( ! $wpdb instanceof \wpdb ) {
                        return false;
                }
                if ( ! property_exists( $wpdb, 'queries' ) ) {
                        return false;
                }
                if ( defined( 'SAVEQUERIES' ) && ! SAVEQUERIES ) {
                        // صریحاً false تعریف شده — قابل تعریف مجدد نیست؛ unavailable.
                        return false;
                }
                return true;
        }

        /**
                 * اجرای workload کنترل‌شده با فعال‌سازی مکانیزم واقعی ثبت query.
                 *
                 * @param callable $workload تابعی که پرس‌وجوها را اجرا می‌کند.
                 * @param float   $slow_ms  آستانهٔ کند (میلی‌ثانیه).
                 * @return array خلاصهٔ ساختاریافته (بدون SQL خام)
                 */
        public static function profile( callable $workload, float $slow_ms = 100.0 ): array {
                global $wpdb;

                if ( ! self::supported() ) {
                        return array(
                                'available'             => false,
                                'reason_fa'              => 'مکانیزم ثبت query این نسخهٔ وردپرس در دسترس نیست.',
                                'mechanism'               => 'unknown',
                        );
                }

                $was_defined = defined( 'SAVEQUERIES' );
                if ( ! $was_defined ) {
                        // فقط برای همین درخواست؛ wp-config/drop-in دست نمی‌خورد.
                        define( 'SAVEQUERIES', true );
                }

                $start_index = is_array( $wpdb->queries ?? null ) ? count( $wpdb->queries ) : 0;
                $query_count_before = (int) $wpdb->num_queries;

                $workload();

                $captured = array_slice(
                        is_array( $wpdb->queries ?? null ) ? $wpdb->queries : array(),
                        $start_index
                );

                $slow      = array();
                $total_time = 0.0;
                $count      = 0;
                foreach ( $captured as $q ) {
                        if ( ! is_array( $q ) || count( $q ) < 2 ) {
                                continue;
                        }
                        ++$count;
                        $elapsed = (float) $q[1];
                        $total_time += $elapsed;
                        if ( $elapsed * 1000 < $slow_ms ) {
                                continue;
                        }
                        if ( count( $slow ) >= self::MAX_SAMPLES ) {
                                continue;
                        }
                        $caller    = isset( $q[2] ) ? (string) $q[2] : '';
                        list( $fp, $safe ) = SqlFingerprint::safe( (string) $q[0] );
                        $slow[] = array(
                                'duration_ms'   => round( $elapsed * 1000, 2 ),
                                // SQL خام هرگز ذخیره نمی‌شود؛ فقط fingerprint امن.
                                'fingerprint'   => $safe ? $fp : '<redacted>',
                                'caller_plugin' => self::attribute_caller( $caller ),
                        );
                }

                return array(
                        'available'              => true,
                        'mechanism'               => $was_defined ? 'SAVEQUERIES (predefined)' : 'SAVEQUERIES (request-scoped runtime define)',
                        'queries_in_window'       => $count,
                        'total_query_time_ms'    => round( $total_time * 1000, 2 ),
                        'slow_threshold_ms'      => (int) $slow_ms,
                        'slow_queries'            => $slow,
                        'queries_before_window'  => $query_count_before,
                );
        }

        /**
                 * نسبت دادن query به افزونه فقط با call-site معتبر (مسیر فایل در stack).
                 * نام جدول یا هم‌زمانی ملاک نیست.
                 */
        public static function attribute_caller( string $stack ): string {
                if ( '' === $stack ) {
                        return 'unknown';
                }
                $plugin_dir = WP_PLUGIN_DIR;
                $theme_dirs = array( get_theme_root(), get_template_directory(), get_stylesheet_directory() );

                $paths = array_merge( array( $plugin_dir ), $theme_dirs );
                foreach ( $paths as $dir ) {
                        if ( '' !== (string) $dir && false !== strpos( $stack, (string) $dir ) ) {
                                if ( preg_match( '#' . preg_quote( (string) $dir, '#' ) . '/([^/\\\\]+)/#', $stack, $m ) ) {
                                        return basename( (string) $dir ) . ':' . Redactor::text( (string) $m[1] );
                                }
                                return basename( (string) $dir );
                        }
                }
                if ( false !== strpos( $stack, ABSPATH . 'wp-includes' ) || false !== strpos( $stack, ABSPATH . 'wp-admin' ) ) {
                        return 'wordpress-core';
                }
                return 'unknown';
        }
}
