<?php
/**
 * بازرس دیتابیس — حجم جدول‌ها، وضعیت autoload، گزینه‌های حجیم و الگوی query کند.
 *
 * خط قرمزها:
 *  - هیچ SQL تغییردهنده اجرا نمی‌شود؛ EXPLAIN روی query تغییردهنده ممنوع.
 *  - اندازه‌گیری autoload به‌صورت دسته‌ای محدود انجام می‌شود (bounded batch)
 *    و «تقریبی» گزارش می‌شود؛ تفکیک دقیق از تقریبی مشخص است.
 *  - آگاهی از رفتار autoload نسخه‌های مختلف WP (yes/on/auto-on)؛
 *    فقط 'yes' ملاک نیست.
 *  - SQL نمونه فقط fingerprint یا redact‌شده؛ نسبت دادن به افزونه فقط
 *    با call-site معتبر.
 *  - SAVEQUERIES سراسری فعال نمی‌شود؛ نمونه‌گیری فقط opt-in و محدود
 *    به درخواست نمونهٔ خود افزونه است.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\Redactor;
use WpDoctor\Security\SqlFingerprint;

defined( 'ABSPATH' ) || exit;

final class DatabaseCollector extends BaseCollector {

        private $settings;

        /** اندازهٔ هر دسته هنگام اندازه‌گیری حجم autoload. */
        private const BATCH_ROWS = 500;

        public function __construct( ?SettingsRepository $settings = null ) {
                $this->settings = $settings ?? new SettingsRepository();
        }

        public function id(): string {
                return Scope::DATABASE;
        }

        public function title_fa(): string {
                return 'بازرس دیتابیس';
        }

        public function time_budget(): float {
                return 18.0;
        }

        public function capability_probe(): array {
                global $wpdb;
                if ( ! $wpdb instanceof \wpdb ) {
                        return array( 'available' => false, 'reason' => 'شیء دیتابیس وردپرس در دسترس نیست.' );
                }
                return array( 'available' => true, 'reason' => null );
        }

        public function collect( Scope $scope ): array {
                $this->start_clock();
                $evidence = array();

                $evidence[] = $this->table_sizes();
                $evidence[] = $this->options_stats();
                $evidence[] = $this->big_options();
                $evidence[] = $this->collected_query_sample();

                foreach ( $evidence as $ev ) {
                        $ev->with_scope( $scope->collectors() );
                }

                return $evidence;
        }

        /** حجم جدول‌ها از information_schema (اگر مجاز باشد). */
        private function table_sizes(): Evidence {
                global $wpdb;

                $measurements = array(
                        'tables'        => array(),
                        'engine'        => 'unknown',
                        'available'     => false,
                );

                // تشخیص engine.
                if ( class_exists( 'WP_SQLite_DB' ) && $wpdb instanceof \WP_SQLite_DB ) {
                        $measurements['engine'] = 'sqlite';
                } elseif ( ! empty( $wpdb->use_mysqli ) ) {
                        $measurements['engine'] = 'mysql/mariadb';
                }

                if ( 'mysql/mariadb' === $measurements['engine'] ) {
                        $db_name = defined( 'DB_NAME' ) ? DB_NAME : '';
                        try {
                                // فقط جدول‌های همین سایت؛ پرس‌وجوی واحد و ارزان از information_schema.
                                $rows = $wpdb->get_results(
                                        $wpdb->prepare(
                                                "SELECT TABLE_NAME AS tname, ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024, 0) AS size_kb, TABLE_ROWS AS trows
                                                 FROM information_schema.TABLES
                                                 WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s
                                                 ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC
                                                 LIMIT 100",
                                                $db_name,
                                                $wpdb->esc_like( $wpdb->base_prefix ) . '%'
                                        ),
                                        ARRAY_A
                                );
                                if ( is_array( $rows ) ) {
                                        $measurements['available'] = true;
                                        foreach ( $rows as $row ) {
                                                // نام جدول core افزونه نیست — نمایش نام نسبتا امن است؛ ولی برای سازگاری redaction نام کاربر در prefix انجام نمی‌شود چون خود prefix عمومی است.
                                                $measurements['tables'][] = array(
                                                        'name'     => (string) $row['tname'],
                                                        'size_kb'   => (int) $row['size_kb'],
                                                        'rows'     => null === $row['trows'] ? 'unknown' : (int) $row['trows'],
                                                );
                                        }
                                }
                        } catch ( \Throwable $e ) {
                                $measurements['available'] = false;
                                return Evidence::unknown( $this->id(), 'information_schema', 'خواندن information_schema ممکن نشد؛ مجوز دسترسی ممکن است محدود باشد.' );
                        }
                } else {
                        return Evidence::unknown(
                                $this->id(),
                                'information_schema',
                                'در این محیط (SQLite) نمای information_schema موجود نیست؛ حجم دقیق جدول‌ها قابل اندازه‌گیری نیست.'
                        );
                }

                if ( ! $measurements['available'] ) {
                        return Evidence::unknown( $this->id(), 'information_schema', 'داده‌ای از information_schema دریافت نشد.' );
                }

                return Evidence::make(
                        $this->id(),
                        'information_schema',
                        $measurements,
                        $this->sampling_note(
                                'حجم جدول‌ها از نمای information_schema خوانده شد (تخمینی؛ آمار ممکن است کش‌شده باشد).',
                                array( 'TABLE_ROWS در MySQL InnoDB تخمینی است.' )
                        )
                );
        }

        /**
         * آمار گزینه‌ها: تعداد کل/بر اساس autoload و حجم «تقریبی» autoload
         * با پیمایش دسته‌ای محدود (budget-bound) — نه SUM روی کل جدول.
         */
        private function options_stats(): Evidence {
                global $wpdb;
                $options = $wpdb->options;

                $measurements = array(
                        'options_total_count'   => 'unknown',
                        'autoload_groups'       => array(),
                        'autoload_size_approx'  => 'unknown',
                        'measured_rows'         => 0,
                        'measurement_complete'  => false,
                        'transients_autoload'   => 'unknown',
                );

                // ۱) تعداد کل — پرس‌وجوی شمارش روی کل جدول برای سایت‌های خیلی بزرگ هزینه دارد؛
                // اما COUNT(*) بدون WHERE در MySQL ارزان است (ایندکس کوچک). برای اطمینان از بودجه،
                // فقط یکبار اجرا می‌شود.
                $total = $wpdb->get_var( "SELECT COUNT(*) FROM {$options}" );
                if ( null !== $total ) {
                        $measurements['options_total_count'] = (int) $total;
                }

                // ۲) گروه‌بندی بر اساس مقدار autoload (آگاه از yes/on/auto در WP 6.6+).
                $groups = $wpdb->get_results(
                        "SELECT autoload, COUNT(*) AS c FROM {$options} GROUP BY autoload",
                        ARRAY_A
                );
                if ( is_array( $groups ) ) {
                        $map = array();
                        foreach ( $groups as $g ) {
                                $map[ (string) $g['autoload'] ] = (int) $g['c'];
                        }
                        $measurements['autoload_groups'] = $map;
                }

                // ۳) حجم تقریبی autoload — پیمایش دسته‌ای با سقف زمان.
                $measurements = array_merge( $measurements, $this->approx_autoload_size( $options ) );

                // ۴) سهم transients در autoload.
                $t = $wpdb->get_var(
                        "SELECT COUNT(*) FROM {$options} WHERE autoload IN ('yes','on','auto') AND option_name LIKE '\_transient\_%'"
                );
                if ( null !== $t ) {
                        $measurements['transients_autoload'] = (int) $t;
                }

                $limitations = array();
                if ( ! $measurements['measurement_complete'] ) {
                        $limitations[] = 'اندازه‌گیری حجم autoload به‌دلیل سقف زمان ناقص ماند؛ عدد گزارش‌شده کمبرین حداقل (lower bound) است.';
                }

                return Evidence::make(
                        $this->id(),
                        'bounded_batch',
                        $measurements,
                        $this->sampling_note(
                                'حجم autoload با پیمایش دسته‌ای ۵۰۰ ردیفی از option_id صعودی اندازه‌گیری شد (تقریبی).',
                                $limitations,
                                isset( $measurements['coverage'] ) ? $measurements['coverage'] : 0.5
                        )
                );
        }

        private function approx_autoload_size( string $options_table ): array {
                global $wpdb;

                $result = array(
                        'autoload_size_approx' => 'unknown',
                        'measured_rows'        => 0,
                        'measurement_complete' => false,
                        'coverage'             => 0.0,
                );

                $total_autoload = 0;
                $last_id        = 0;
                $measured_rows  = 0;
                $complete       = false;

                while ( $this->has_time_budget() ) {
                        $rows = $wpdb->get_results(
                                $wpdb->prepare(
                                        "SELECT option_id, LENGTH(option_value) AS len
                                         FROM {$options_table}
                                         WHERE option_id > %d AND autoload IN ('yes','on','auto')
                                         ORDER BY option_id ASC
                                         LIMIT %d",
                                        $last_id,
                                        self::BATCH_ROWS
                                ),
                                ARRAY_A
                        );
                        if ( ! is_array( $rows ) || array() === $rows ) {
                                $complete = true;
                                break;
                        }
                        foreach ( $rows as $row ) {
                                $total_autoload += (int) $row['len'];
                                $last_id         = (int) $row['option_id'];
                                ++$measured_rows;
                        }
                        if ( count( $rows ) < self::BATCH_ROWS ) {
                                $complete = true;
                                break;
                        }
                }

                $result['autoload_size_approx'] = $total_autoload;
                $result['measured_rows']         = $measured_rows;
                $result['measurement_complete']  = $complete;

                // پوشش: نسبت ردیف‌های اندازه‌گیری‌شده به کل autoload.
                $groups = array();
                $g      = $wpdb->get_results( "SELECT autoload, COUNT(*) AS c FROM {$options_table} GROUP BY autoload", ARRAY_A );
                if ( is_array( $g ) ) {
                        foreach ( $g as $row ) {
                                $groups[ (string) $row['autoload'] ] = (int) $row['c'];
                        }
                }
                $autoload_total = 0;
                foreach ( $groups as $key => $count ) {
                        if ( in_array( $key, array( 'yes', 'on', 'auto' ), true ) ) {
                                $autoload_total += $count;
                        }
                }
                $result['coverage'] = $autoload_total > 0 ? min( 1.0, $measured_rows / $autoload_total ) : 0.0;

                return $result;
        }

        /** گزینه‌های حجیم (بدون نمایش مقدار). */
        private function big_options(): Evidence {
                global $wpdb;
                $options = $wpdb->options;

                $rows = $wpdb->get_results(
                        "SELECT option_name, LENGTH(option_value) AS size_bytes, autoload
                         FROM {$options}
                         ORDER BY size_bytes DESC
                         LIMIT 20",
                        ARRAY_A
                );

                $measurements = array(
                        'big_options' => array(),
                );
                if ( is_array( $rows ) ) {
                        foreach ( $rows as $row ) {
                                $measurements['big_options'][] = array(
                                        'option_name' => Redactor::text( (string) $row['option_name'] ),
                                        'size_bytes'  => (int) $row['size_bytes'],
                                        'autoload'    => (string) $row['autoload'],
                                        // مقدار هرگز ذخیره/نمایش داده نمی‌شود.
                                );
                        }
                } else {
                        return Evidence::unknown( $this->id(), 'bounded_query', 'خواندن گزینه‌های حجیم ممکن نشد.' );
                }

                return Evidence::make(
                        $this->id(),
                        'bounded_query',
                        $measurements,
                        $this->sampling_note(
                                '۲۰ گزینهٔ حجیم بر اساس LENGTH (بدون مقدار).',
                                array( 'LENGTH بایت‌های ذخیره‌سازی است؛ فشرده‌سازی احتمالی در سطح جدول لحاظ نشده است.' )
                        )
                );
        }

        /**
         * نمونهٔ queryهای کندِ «اندازه‌گیری‌شده» — اگر sampling در همین درخواست
         * فعال بوده باشد از $wpdb->queries خوانده می‌شود (فقط همین درخواست، نه سراسری).
         */
        private function collected_query_sample(): Evidence {
                global $wpdb;

                $enabled = ! empty( $this->settings->get( 'query_sampling_enabled' ) );
                if ( ! $enabled ) {
                        return Evidence::skipped(
                                $this->id(),
                                'sampled_request',
                                'نمونه‌گیری query فعال نیست (opt-in). هیچ کوئری از صفحات عمومی ثبت نمی‌شود.'
                        );
                }

                $slow_ms = (int) $this->settings->get( 'query_slow_ms', 100 );
                $queries = ( isset( $wpdb->queries ) && is_array( $wpdb->queries ) ) ? $wpdb->queries : array();

                $slow = array();
                $total_time = 0.0;
                $count      = 0;
                foreach ( $queries as $q ) {
                        if ( ! is_array( $q ) || count( $q ) < 2 ) {
                                continue;
                        }
                        ++$count;
                        $sql     = (string) $q[0];
                        $elapsed = (float) $q[1];
                        $total_time += $elapsed;
                        if ( $elapsed * 1000 < $slow_ms ) {
                                continue;
                        }
                        $caller   = isset( $q[2] ) ? (string) $q[2] : '';
                        $attribution = $this->attribute_caller( $caller );

                        list( $fp, $safe ) = SqlFingerprint::safe( $sql );
                        $slow[] = array(
                                'duration_ms'   => round( $elapsed * 1000, 2 ),
                                'fingerprint'   => $safe ? $fp : '<redacted>',
                                'caller_plugin' => $attribution, // فقط با call-site معتبر؛ وگرنه unknown.
                        );
                }

                // فقط ۱۵ نمونهٔ کند نگه می‌داریم (سقف).
                $slow = $this->cap( $slow, 15 );

                $measurements = array(
                        'queries_total_in_sample' => $count,
                        'total_query_time_ms'     => round( $total_time * 1000, 2 ),
                        'slow_threshold_ms'       => $slow_ms,
                        'slow_queries'            => $slow,
                        'sample_scope'            => 'این درخواست مدیریتی خود افزونه (نه صفحات عمومی)',
                );

                return Evidence::make(
                        $this->id(),
                        'sampled_request',
                        $measurements,
                        $this->sampling_note(
                                'نمونه‌گیری محدود به همین درخواست مدیریتی انجام شد؛ SAVEQUERIES سراسری فعال نشده است.',
                                array(
                                        'این الگو نمایندهٔ صفحات عمومی نیست و فقط سیگنال اولیه است.',
                                        'نسبت دادن به افزونه فقط با call-site معتبر انجام شده است.',
                                ),
                                0.2
                        )
                );
        }

        /**
         * نسبت دادن query به افزونه فقط با call-site معتبر (مسیر فایل در stack).
         * نام جدول یا هم‌زمانی ملاک نیست.
         */
        private function attribute_caller( string $stack ): string {
                if ( '' === $stack ) {
                        return 'unknown';
                }
                $plugin_dir = WP_PLUGIN_DIR;
                $theme_dirs = array( get_theme_root(), get_template_directory(), get_stylesheet_directory() );

                $paths = array_merge( array( $plugin_dir ), $theme_dirs );
                foreach ( $paths as $dir ) {
                        if ( '' !== $dir && false !== strpos( $stack, (string) $dir ) ) {
                                if ( preg_match( '#' . preg_quote( (string) $dir, '#' ) . '/([^/\\\\]+)/#', $stack, $m ) ) {
                                        return basename( (string) $dir ) . ':' . Redactor::text( (string) $m[1] );
                                }
                                return basename( (string) $dir );
                        }
                }
                // هستهٔ وردپرس.
                if ( false !== strpos( $stack, ABSPATH . 'wp-includes' ) || false !== strpos( $stack, ABSPATH . 'wp-admin' ) ) {
                        return 'wordpress-core';
                }
                return 'unknown';
        }
}
