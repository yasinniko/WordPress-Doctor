<?php
/**
 * بازرس دیتابیس — حجم جدول‌ها، اندازه‌گیری دقیق/محدود autoload، گزینه‌های حجیم
 * و query کندِ اندازه‌گیری‌شده. (WPD-DB-001/002/003, R004)
 *
 * خط قرمزها:
 *  - هیچ SQL تغییردهنده اجرا نمی‌شود؛ EXPLAIN روی query تغییردهنده ممنوع.
 *  - autoload فقط با API رسمی wp_autoload_values_to_autoload() (WP 6.6+)
 *    تشخیص داده می‌شود — پوشش کامل yes/on/auto/auto-on و fallback مستند
 *    برای نسخه‌های قدیمی. مقدار auto-off به‌درستی «غیر-autoload» است.
 *  - هیچ GROUP BY / ORDER BY LENGTH روی کل جدول اجرا نمی‌شود (full scan
 *    ممنوع): همهٔ آمار از پیمایش keyset محدود (option_id صعودی، دستهٔ ۱۰۰۰)
 *    در یک «گذر واحد» محاسبه می‌شود؛ تفکیک دقیق از تقریبی مشخص است.
 *  - تفکیک نتیجهٔ «صفر واقعی» از خطای query؛ اندازه‌گیری ناقص هرگز
 *    به‌عنوان سلامت گزارش نمی‌شود (measurement_complete + coverage).
 *  - option_value هرگز خوانده/ذخیره نمی‌شود؛ فقط LENGTH و نام.
 *  - SQL نمونه فقط fingerprint امن؛ SAVEQUERIES سراسری فعال نمی‌شود؛
 *    نمونه‌گیری فقط opt-in و محدود به درخواست مدیریتی خود ابزار است
 *    (QueryProfiler — مکانیزم واقعی ثابت SAVEQUERIES در همین request).
 *  - در نبود دسترسی information_schema وضعیت unknown ثبت می‌شود.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\Redactor;

defined( 'ABSPATH' ) || exit;

final class DatabaseCollector extends BaseCollector {

        /** اندازهٔ هر دستهٔ پیمایش keyset. */
        public const BATCH_ROWS = 1000;

        /** سقف پرس‌وجوهای این collector (بودجهٔ عملیاتی صریح). */
        public const QUERY_BUDGET = 300;

        /** سقف ردیف‌های خوانده‌شده (بودجهٔ عملیاتی صریح). */
        public const ROW_BUDGET = 60000;

        /** تعداد گزینه‌های حجیم گزارش‌شده. */
        public const BIG_OPTIONS_LIMIT = 20;

        private $settings;

        /** شمارنده‌های بودجهٔ این اجرا. */
        private $queries_used = 0;
        private $rows_read    = 0;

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
                $this->queries_used = 0;
                $this->rows_read   = 0;
                $evidence = array();

                $inventory = $this->options_inventory();
                $evidence[] = $this->table_sizes();
                $evidence[] = $this->options_stats( $inventory );
                $evidence[] = $this->big_options( $inventory );
                $evidence[] = $this->measured_query_sample();

                foreach ( $evidence as $ev ) {
                        $ev->with_scope( $scope->collectors() );
                }

                return $evidence;
        }

        /**
         * مقادیر autoload طبق رفتار واقعی نسخهٔ وردپرس (WPD-DB-001).
         *
         * WP 6.6+ : API رسمی wp_autoload_values_to_autoload() →
         *           yes/on/auto-on/auto (auto-off گنجانده نمی‌شود).
         * 6.4–6.5 : yes/on/auto (بدون API).
         * < 6.4   : yes (رفتار هسته).
         *
         * @return string[]
         */
        public static function autoload_values(): array {
                if ( function_exists( 'wp_autoload_values_to_autoload' ) ) {
                        $values = wp_autoload_values_to_autoload();
                        if ( is_array( $values ) && array() !== $values ) {
                                return array_values( array_unique( array_map( 'strval', $values ) ) );
                        }
                }
                global $wp_version;
                if ( isset( $wp_version ) && version_compare( (string) $wp_version, '6.6', '>=' ) ) {
                        return array( 'yes', 'on', 'auto-on', 'auto' );
                }
                if ( isset( $wp_version ) && version_compare( (string) $wp_version, '6.4', '>=' ) ) {
                        return array( 'yes', 'on', 'auto' );
                }
                return array( 'yes' );
        }

        /**
         * گذر واحدِ bounded keyset روی جدول options (WPD-DB-002):
         * شمارش گروه‌های autoload + حجم دقیق autoload + گزینه‌های حجیم —
         * همه در یک پیمایش با سقف زمان/کوئری/ردیف. جایگزین پرس‌وجوهای
         * GROUP BY و ORDER BY LENGTH (full scan) نسخهٔ قبل.
         *
         * @return array شمارش‌ها + big rows + وضعیت کامل بودن
         */
        private function options_inventory(): array {
                global $wpdb;
                $table = $wpdb->options;

                $autoload_values = self::autoload_values();

                $result = array(
                        'groups'            => array(),   // مقدار => تعداد
                        'autoload_values'   => $autoload_values,
                        'autoload_bytes'    => 0,          // دقیق (LENGTH) در ردیف‌های اندازه‌گیری‌شده
                        'autoload_rows'     => 0,
                        'big_rows'          => array(),    // [name, len, autoload] — فقط LENGTH، بدون مقدار
                        'rows_scanned'      => 0,
                        'measurement_complete' => false,
                        'budget_exhausted'  => null,
                );

                $last_id = 0;
                while ( true ) {
                        if ( ! $this->has_time_budget() ) {
                                $result['budget_exhausted'] = 'time';
                                break;
                        }
                        if ( $this->queries_used >= self::QUERY_BUDGET ) {
                                $result['budget_exhausted'] = 'queries';
                                break;
                        }
                        if ( $this->rows_read >= self::ROW_BUDGET ) {
                                $result['budget_exhausted'] = 'rows';
                                break;
                        }

                        $rows = $wpdb->get_results(
                                $wpdb->prepare(
                                        "SELECT option_id, option_name, autoload, LENGTH(option_value) AS len
                                         FROM {$table}
                                         WHERE option_id > %d
                                         ORDER BY option_id ASC
                                         LIMIT %d",
                                        $last_id,
                                        self::BATCH_ROWS
                                ),
                                ARRAY_A
                        );
                        ++$this->queries_used;
                        if ( ! is_array( $rows ) ) {
                                // خطای query ≠ صفر واقعی؛ اندازه‌گیری ناقص.
                                $result['budget_exhausted'] = 'query_error';
                                break;
                        }
                        if ( array() === $rows ) {
                                $result['measurement_complete'] = true;
                                break;
                        }
                        foreach ( $rows as $row ) {
                                $autoload = (string) $row['autoload'];
                                $len      = (int) $row['len'];
                                $result['groups'][ $autoload ] = ( $result['groups'][ $autoload ] ?? 0 ) + 1;
                                if ( in_array( $autoload, $autoload_values, true ) ) {
                                        $result['autoload_bytes'] += $len;
                                        ++$result['autoload_rows'];
                                }
                                $result['big_rows'][] = array(
                                        'option_name' => (string) $row['option_name'],
                                        'len'          => $len,
                                        'autoload'     => $autoload,
                                );
                                $last_id = (int) $row['option_id'];
                                ++$result['rows_scanned'];
                                ++$this->rows_read;
                        }
                        if ( count( $rows ) < self::BATCH_ROWS ) {
                                $result['measurement_complete'] = true;
                                break;
                        }
                }

                return $result;
        }

        /** حجم جدول‌ها از information_schema (اگر مجاز باشد). */
        private function table_sizes(): Evidence {
                global $wpdb;

                $measurements = array(
                        'tables'     => array(),
                        'engine'     => 'unknown',
                        'db_version' => 'unknown',
                        'available'  => false,
                );

                // تشخیص engine — لایهٔ سازگاری SQLite هرگز MySQL گزارش نمی‌شود.
                if ( class_exists( 'WP_SQLite_DB' ) && $wpdb instanceof \WP_SQLite_DB ) {
                        $measurements['engine'] = 'sqlite-compat-layer';
                } elseif ( ! empty( $wpdb->use_mysqli ) ) {
                        $measurements['engine'] = 'mysql/mariadb';
                }
                $db_version = $wpdb->db_version();
                if ( is_string( $db_version ) && '' !== $db_version ) {
                        $measurements['db_version'] = $db_version;
                }

                if ( 'mysql/mariadb' === $measurements['engine'] ) {
                        $db_name = defined( 'DB_NAME' ) ? DB_NAME : '';
                        try {
                                // فقط جدول‌های همین سایت؛ پرس‌وجوی واحد از information_schema.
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
                                                $measurements['tables'][] = array(
                                                        'name'    => (string) $row['tname'],
                                                        'size_kb' => (int) $row['size_kb'],
                                                        'rows'    => null === $row['trows'] ? 'unknown' : (int) $row['trows'],
                                                );
                                        }
                                }
                        } catch ( \Throwable $e ) {
                                return Evidence::unknown( $this->id(), 'information_schema', 'خواندن information_schema ممکن نشد؛ مجوز دسترسی ممکن است محدود باشد.' );
                        }
                } else {
                        return Evidence::unknown(
                                $this->id(),
                                'information_schema',
                                'در این محیط نمای information_schema موجود نیست؛ حجم دقیق جدول‌ها قابل اندازه‌گیری نیست.'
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
         * آمار گزینه‌ها از نتیجهٔ گذر واحد bounded — بدون GROUP BY روی کل جدول.
         * تفکیک نتیجهٔ صفر واقعی از خطا/نقص اندازه‌گیری صریح است.
         */
        private function options_stats( array $inventory ): Evidence {
                global $wpdb;
                $options = $wpdb->options;

                $measurements = array(
                        'options_total_count'   => 'unknown',
                        'autoload_values_rule'  => $inventory['autoload_values'],
                        'autoload_groups'        => array(),
                        'autoload_size_bytes'   => 0,          // دقیق در ردیف‌های اندازه‌گیری‌شده
                        'autoload_rows'          => 0,
                        'measured_rows'          => $inventory['rows_scanned'],
                        'measurement_complete'   => $inventory['measurement_complete'],
                        'coverage'              => 0.0,
                        'transients_autoload'   => 'unknown',
                );

                // ۱) تعداد کل — COUNT(*) بدون WHERE (ارزان؛ یک‌بار).
                $total = $wpdb->get_var( "SELECT COUNT(*) FROM {$options}" );
                if ( null !== $total ) {
                        $measurements['options_total_count'] = (int) $total;
                }

                // ۲) گروه‌ها از گذر محدود (بدون GROUP BY روی کل جدول).
                ksort( $inventory['groups'] );
                $measurements['autoload_groups'] = $inventory['groups'];

                // ۳) حجم دقیق autoload (LENGTH در ردیف‌های اندازه‌گیری‌شده).
                $measurements['autoload_size_bytes'] = $inventory['autoload_bytes'];
                $measurements['autoload_rows']       = $inventory['autoload_rows'];

                // ۴) پوشش اندازه‌گیری — نسبت ردیف‌های پیموده‌شده به کل.
                if ( is_int( $measurements['options_total_count'] ) && $measurements['options_total_count'] > 0 ) {
                        $measurements['coverage'] = min( 1.0, $measurements['measured_rows'] / $measurements['options_total_count'] );
                }

                // ۵) سهم transients در autoload (از دادهٔ همین گذر؛ بدون پرس‌وجوی اضافه).
                $transient_count = 0;
                foreach ( $inventory['big_rows'] as $row ) {
                        if ( 0 === strpos( $row['option_name'], '_transient_' ) && in_array( $row['autoload'], $inventory['autoload_values'], true ) ) {
                                ++$transient_count;
                        }
                }
                $measurements['transients_autoload'] = $inventory['measurement_complete'] ? $transient_count : 'unknown';

                $limitations = array(
                        'LENGTH بایت‌های ذخیره‌سازی است؛ فشرده‌سازی احتمالی سطح جدول لحاظ نشده است.',
                        'مقادیر auto-off به‌درستی خارج از autoload شمرده می‌شوند (رفتار WP 6.6+).',
                );
                if ( ! $inventory['measurement_complete'] ) {
                        $limitations[] = sprintf(
                                'اندازه‌گیری به دلیل رسیدن به سقف بودجه (%s) ناقص ماند؛ اعداد lower bound هستند و سایت نباید سالم فرض شود.',
                                (string) $inventory['budget_exhausted']
                        );
                }

                return Evidence::make(
                        $this->id(),
                        'bounded_single_pass',
                        $measurements,
                        $this->sampling_note(
                                'گذر واحد محدود (keyset ۱۰۰۰ ردیفی) روی جدول options؛ بدون GROUP BY/ORDER BY روی کل جدول.',
                                $limitations,
                                (float) $measurements['coverage']
                        )
                );
        }

        /** گزینه‌های حجیم — از همان گذر واحد؛ مرتب‌سازی در PHP (نه در دیتابیس). */
        private function big_options( array $inventory ): Evidence {
                $big = $inventory['big_rows'];
                usort( $big, static function ( $a, $b ) {
                        return $b['len'] <=> $a['len'];
                } );
                $top = array_slice( $big, 0, self::BIG_OPTIONS_LIMIT );

                $measurements = array(
                        'big_options' => array(),
                );
                foreach ( $top as $row ) {
                        $measurements['big_options'][] = array(
                                'option_name' => Redactor::text( $row['option_name'] ),
                                'size_bytes'  => $row['len'],
                                'autoload'    => $row['autoload'],
                                // مقدار هرگز ذخیره/نمایش داده نمی‌شود.
                        );
                }
                $measurements['top_n_scope'] = $inventory['measurement_complete']
                        ? 'همهٔ گزینه‌ها'
                        : 'فقط ردیف‌های اندازه‌گیری‌شده (lower bound)';

                $limitations = array( 'LENGTH بایت‌های ذخیره‌سازی است.' );
                if ( ! $inventory['measurement_complete'] ) {
                        $limitations[] = 'فهرست فقط میان ردیف‌های پیموده‌شده معتبر است؛ گزینه‌های حجیم خارج از پنجرهٔ بودجه ممکن است وجود داشته باشند.';
                }

                return Evidence::make(
                        $this->id(),
                        'bounded_single_pass',
                        $measurements,
                        $this->sampling_note(
                                sprintf( 'فهرست %d گزینهٔ حجیم از گذر واحد؛ مرتب‌سازی در PHP نه در دیتابیس.', self::BIG_OPTIONS_LIMIT ),
                                $limitations,
                                $inventory['measurement_complete'] ? 1.0 : ( $inventory['rows_scanned'] > 0 ? 0.5 : 0.0 )
                        )
                );
        }

        /**
         * نمونهٔ queryهای کندِ اندازه‌گیری‌شده — فقط اگر sampling فعال باشد،
         * با مکانیزم واقعی (QueryProfiler) روی همین درخواست مدیریتی.
         */
        private function measured_query_sample(): Evidence {
                $enabled = ! empty( $this->settings->get( 'query_sampling_enabled' ) );
                if ( ! $enabled ) {
                        return Evidence::skipped(
                                $this->id(),
                                'sampled_request',
                                'نمونه‌گیری query فعال نیست (opt-in). هیچ کوئری از صفحات عمومی ثبت نمی‌شود.'
                        );
                }

                $slow_ms = (int) $this->settings->get( 'query_slow_ms', 100 );

                // workload کنترل‌شده: پرس‌وجوهای خودِ همین گام اندازه‌گیری
                // (جدول options یک‌بار محدود خوانده می‌شود؛ بدون اجرای دوبارهٔ
                // اندازه‌گیری‌های قبلی).
                $profiler_result = QueryProfiler::profile(
                        static function () {
                                global $wpdb;
                                $table = $wpdb->options;
                                $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE option_id > %d LIMIT 1", 0 ) );
                                $wpdb->get_results( "SELECT option_id FROM {$table} ORDER BY option_id ASC LIMIT 5", ARRAY_A );
                        },
                        (float) $slow_ms
                );

                if ( empty( $profiler_result['available'] ) ) {
                        return Evidence::unknown(
                                $this->id(),
                                'sampled_request',
                                (string) ( $profiler_result['reason_fa'] ?? 'مکانیزم نمونه‌گیری در این محیط در دسترس نیست.' )
                        );
                }

                $measurements = array(
                        'mechanism'               => $profiler_result['mechanism'],
                        'queries_in_window'        => $profiler_result['queries_in_window'],
                        'total_query_time_ms'    => $profiler_result['total_query_time_ms'],
                        'slow_threshold_ms'       => $profiler_result['slow_threshold_ms'],
                        'slow_queries'             => $profiler_result['slow_queries'],
                        'sample_scope'             => 'این درخواست مدیریتی خود افزونه (نه صفحات عمومی)',
                );

                return Evidence::make(
                        $this->id(),
                        'sampled_request',
                        $measurements,
                        $this->sampling_note(
                                'نمونه‌گیری محدود به همین درخواست مدیریتی با مکانیزم واقعی SAVEQUERIES (request-scoped) انجام شد؛ wp-config تغییر نکرده است.',
                                array(
                                        'این الگو نمایندهٔ صفحات عمومی نیست و فقط سیگنال اولیه است؛ نباید به workload سایت تعمیم داده شود.',
                                        'نسبت دادن به افزونه فقط با call-site معتبر انجام شده است.',
                                        'هیچ SQL خامی ذخیره نمی‌شود؛ فقط fingerprint امن.',
                                ),
                                0.2
                        )
                );
        }
}
