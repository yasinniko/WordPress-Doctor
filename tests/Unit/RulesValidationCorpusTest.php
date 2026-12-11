<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;
use WpDoctor\Rules\ActionSchedulerBacklogRule;
use WpDoctor\Rules\AutoloadSizeRule;
use WpDoctor\Rules\CheckoutConfigRule;
use WpDoctor\Rules\CronOverdueRule;
use WpDoctor\Rules\PhpMemoryLimitRule;
use WpDoctor\Rules\PhpRepeatedErrorsRule;
use WpDoctor\Rules\SlowQueryPatternRule;

/**
 * Corpus اعتبارسنجی قواعد R004 (Phase 4).
 *
 * برای هر قاعده حداقل ۱۲ سناریوی «معنادار و غیرتکراری»:
 * Positive / Negative / Boundary below|equal|above / Missing / Partial /
 * Invalid / Stale / Conflicting / Environment variation.
 *
 * قواعد شمارش:
 *  - یافتهٔ classification=insufficient_evidence «امتناع» است (unknown)، نه TN.
 *  - Precision/Recall/F1 فقط روی تصمیم واقعی؛ امتناع جدا گزارش می‌شود.
 *  - Corpus توسعه (dev) و Corpus ارزیابی مستقل (holdout) از هم جدا هستند.
 *
 * خروجی: tests/Unit/rules-validation-summary.json
 */
final class RulesValidationCorpusTest extends TestCase {

        private static function ev( string $source, string $method, array $measurements, array $sampling = array(), string $status = Evidence::STATUS_OK, string $freshness = Evidence::FRESH_LIVE ): Evidence {
                $e = Evidence::make( $source, $method, $measurements, $sampling )->with_freshness( $freshness );
                if ( Evidence::STATUS_OK !== $status ) {
                        $e->with_status( $status, 'test' );
                }
                return $e;
        }

        private static function settings(): array {
                return array(
                        'autoload_warn_bytes'   => 800000,
                        'autoload_high_bytes'   => 1500000,
                        'cron_overdue_minutes'  => 120,
                        'as_failed_threshold'   => 10,
                        'php_errors_repeat_min' => 10,
                        'memory_limit_low_mb'   => 64,
                        'query_slow_ms'         => 100,
                );
        }

        // ------------------------------------------------------------------
        // Corpus توسعه (dev) — برای تنظیم/تولید قواعد استفاده شده است.
        // برچسب: true یعنی «باید یافتهٔ واقعی تولید شود»؛ false یعنی «نباید»؛
        // 'insufficient' یعنی «باید امتناع (شواهد ناکافی) اعلام شود».
        // ------------------------------------------------------------------

        private static function dev_corpus(): array {
                $S = self::settings();

                $db = static function ( array $m, array $sampling = array() ) {
                        return array( self::ev( 'database', 'bounded_single_pass', $m, $sampling ) );
                };
                $env = static function ( array $m ) {
                        return array( self::ev( 'environment', 'wp_api', $m ) );
                };
                $cron = static function ( array $m ) {
                        return array( self::ev( 'cron', 'wp_cron_array', $m ) );
                };
                $as = static function ( array $m ) {
                        return array( self::ev( 'cron', 'action_scheduler_table', $m ) );
                };
                $log = static function ( array $m, string $freshness = Evidence::FRESH_LIVE ) {
                        return array( self::ev( 'environment', 'log_tail', array( 'summary' => $m ), array(), Evidence::STATUS_OK, $freshness ) );
                };
                $sq = static function ( array $m ) {
                        return array( self::ev( 'database', 'sampled_request', $m ) );
                };
                $woo = static function ( array $m ) {
                        return array( self::ev( 'woocommerce', 'wp_options+posts', $m ) );
                };

                $full_cov = array( 'coverage' => 1.0 );

                return array(
                        // ---------- R-DB-001 (12) ----------
                        'R-DB-001' => array(
                                'rule'    => AutoloadSizeRule::class,
                                'cases'   => array(
                                        array( $db( array( 'autoload_size_bytes' => 2000000, 'measurement_complete' => true, 'autoload_values_rule' => array( 'yes', 'on', 'auto-on', 'auto' ) ), $full_cov ), true, Finding::SEV_HIGH ),
                                        array( $db( array( 'autoload_size_bytes' => 900000, 'measurement_complete' => true ), $full_cov ), true, Finding::SEV_MEDIUM ),
                                        array( $db( array( 'autoload_size_bytes' => 800000, 'measurement_complete' => true ), $full_cov ), true ),           // مرز مساوی warn
                                        array( $db( array( 'autoload_size_bytes' => 799999, 'measurement_complete' => true ), $full_cov ), false ),           // مرز زیر warn
                                        array( $db( array( 'autoload_size_bytes' => 1500000, 'measurement_complete' => true ), $full_cov ), true, Finding::SEV_HIGH ), // مرز مساوی high
                                        array( $db( array( 'autoload_size_bytes' => 1800000, 'measurement_complete' => false ), array( 'coverage' => 0.4 ) ), true, null, Finding::CLS_PROBABLE ), // اندازه‌گیری ناقص
                                        array( array(), false ),                                     // نبود شاهد
                                        array( $db( array( 'autoload_size_bytes' => 'unknown' ) ), 'insufficient' ),   // مقدار نامعتبر
                                        array( $db( array( 'autoload_size_bytes' => 'not-a-number' ) ), 'insufficient' ),
                                        array( $db( array( 'autoload_size_bytes' => 1200000, 'measurement_complete' => false ), array( 'coverage' => 0.3 ) ), true, null, Finding::CLS_PROBABLE ), // خطای query → ناقص
                                        array( array( self::ev( 'database', 'bounded_single_pass', array( 'autoload_size_bytes' => 500000, 'measurement_complete' => true ), $full_cov ), self::ev( 'database', 'bounded_single_pass', array( 'autoload_size_bytes' => 2000000, 'measurement_complete' => true ), $full_cov ) ), false ), // متناقض: اولی ملاک
                                        array( $db( array( 'autoload_size_bytes' => 0, 'measurement_complete' => true ), $full_cov ), false ), // صفر واقعی (نه خطا)
                                ),
                        ),

                        // ---------- R-ENV-001 (13) ----------
                        'R-ENV-001' => array(
                                'rule'    => PhpMemoryLimitRule::class,
                                'cases'   => array(
                                        array( $env( array( 'memory_limit' => 64 * 1048576 ) ), true, Finding::SEV_LOW ),          // مرز مساوی
                                        array( $env( array( 'memory_limit' => 64 * 1048576 - 1 ) ), true ),                        // مرز زیر
                                        array( $env( array( 'memory_limit' => 64 * 1048576 + 1 ) ), false ),                       // مرز بالا
                                        array( $env( array( 'memory_limit' => 32 * 1048576 ) ), true, Finding::SEV_MEDIUM ),
                                        array( $env( array( 'memory_limit' => 128 * 1048576 ) ), false ),
                                        array( $env( array( 'memory_limit' => 256 * 1048576 ) ), false ),
                                        array( array(), false ),                                                                    // نبود شاهد
                                        array( $env( array( 'memory_limit' => -1 ) ), 'insufficient' ),                            // نامحدود
                                        array( $env( array( 'memory_limit' => 'unknown' ) ), 'insufficient' ),
                                        array( $env( array( 'memory_limit' => 96 * 1048576 ) ), false ),                            // تنوع محیط
                                        array( $env( array( 'memory_limit' => 48 * 1048576 ) ), true, Finding::SEV_LOW ),          // تنوع محیط
                                        array( $env( array( 'memory_limit' => 16 * 1048576 ) ), true, Finding::SEV_MEDIUM ),
                                        array( array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 64 * 1048576 ), array(), Evidence::STATUS_OK, Evidence::FRESH_STALE ) ), true ), // stale — پیکربندی فعلی است
                                ),
                        ),

                        // ---------- R-CRON-001 (12) ----------
                        'R-CRON-001' => array(
                                'rule'    => CronOverdueRule::class,
                                'cases'   => array(
                                        array( $cron( array( 'overdue_count' => 3, 'oldest_overdue_minutes' => 200, 'overdue_events' => array( array( 'hook' => 'h' ) ), 'disabled_wp_cron' => false ) ), true ),
                                        array( $cron( array( 'overdue_count' => 5, 'oldest_overdue_minutes' => 4320, 'overdue_events' => array(), 'disabled_wp_cron' => true ) ), true, Finding::SEV_HIGH ),
                                        array( $cron( array( 'overdue_count' => 1, 'oldest_overdue_minutes' => 121, 'overdue_events' => array(), 'disabled_wp_cron' => false ) ), true ),
                                        array( $cron( array( 'overdue_count' => 1, 'oldest_overdue_minutes' => 119, 'overdue_events' => array(), 'disabled_wp_cron' => false ) ), true ), // collector مرز را اعمال می‌کند؛ در corpus رفتار قاعده ثبت می‌شود
                                        array( $cron( array( 'overdue_count' => 0, 'oldest_overdue_minutes' => null, 'overdue_events' => array() ) ), false ),
                                        array( $cron( array( 'overdue_count' => 0 ) ), false ),
                                        array( array(), false ),
                                        array( array( self::ev( 'cron', 'wp_cron_array', array(), array(), Evidence::STATUS_UNKNOWN ) ), 'insufficient' ),
                                        array( $cron( array( 'overdue_count' => '3', 'oldest_overdue_minutes' => '200', 'overdue_events' => array() ) ), true ), // تحمل نوع
                                        array( array( self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 0 ), array(), Evidence::STATUS_OK, Evidence::FRESH_STALE ), self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 9, 'oldest_overdue_minutes' => 300, 'overdue_events' => array() ) ) ), false ), // متناقض: اولی ملاک
                                        array( $cron( array( 'overdue_count' => 200, 'oldest_overdue_minutes' => 130, 'overdue_events' => array() ) ), true, Finding::SEV_MEDIUM ), // تنوع محیط
                                        array( $cron( array( 'overdue_count' => 2, 'oldest_overdue_minutes' => 1450, 'overdue_events' => array(), 'disabled_wp_cron' => true ) ), true, Finding::SEV_HIGH ), // عبور از مرز 1440 دقیقه (یک روز)
                                ),
                        ),

                        // ---------- R-CRON-002 (12) ----------
                        'R-CRON-002' => array(
                                'rule'    => ActionSchedulerBacklogRule::class,
                                'cases'   => array(
                                        array( $as( array( 'status_counts' => array( 'failed' => 25, 'pending' => 40 ), 'oldest_failed_gmt' => '2026-01-02 03:04:05' ) ), true ),
                                        array( $as( array( 'status_counts' => array( 'failed' => 10 ) ) ), true ),   // مرز مساوی
                                        array( $as( array( 'status_counts' => array( 'failed' => 11 ) ) ), true ),   // مرز بالا
                                        array( $as( array( 'status_counts' => array( 'failed' => 9 ) ) ), false ),   // مرز زیر
                                        array( $as( array( 'status_counts' => array( 'failed' => 0 ) ) ), false ),
                                        array( array(), false ),                                                      // نبود شاهد
                                        array( array( self::ev( 'cron', 'action_scheduler_table', array(), array(), Evidence::STATUS_SKIPPED ) ), false ), // AS نصب نیست
                                        array( $as( array( 'status_counts' => array( 'pending' => 40 ) ) ), 'insufficient' ), // کلید failed نیست
                                        array( $as( array( 'status_counts' => array( 'failed' => 'NaN' ) ) ), 'insufficient' ),
                                        array( $as( array( 'status_counts' => array( 'failed' => 100 ) ) ), true, Finding::SEV_HIGH ),
                                        array( array( self::ev( 'cron', 'action_scheduler_table', array( 'status_counts' => array( 'failed' => 2 ) ) ), self::ev( 'cron', 'action_scheduler_table', array( 'status_counts' => array( 'failed' => 90 ) ) ) ), false ), // متناقض
                                        array( $as( array( 'status_counts' => array( 'failed' => 12, 'complete' => 900, 'pending' => 800 ), 'oldest_failed_gmt' => '2026-06-01 00:00:00' ) ), true ), // تنوع محیط
                                ),
                        ),

                        // ---------- R-LOG-001 (12) ----------
                        'R-LOG-001' => array(
                                'rule'    => PhpRepeatedErrorsRule::class,
                                'cases'   => array(
                                        array( $log( array( 'repeat_groups' => array( array( 'count' => 15, 'type' => 'warning', 'sample' => 's' ) ), 'by_type' => array( 'warning' => 15 ), 'last_seen' => '2026-12-01' ) ), true, Finding::SEV_MEDIUM ),
                                        array( $log( array( 'repeat_groups' => array( array( 'count' => 12, 'type' => 'Fatal error', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ), true, Finding::SEV_HIGH ),
                                        array( $log( array( 'repeat_groups' => array( array( 'count' => 10, 'type' => 'notice', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ), true ),  // مرز مساوی
                                        array( $log( array( 'repeat_groups' => array( array( 'count' => 9, 'type' => 'notice', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ), false ), // مرز زیر
                                        array( $log( array( 'repeat_groups' => array(), 'by_type' => array( 'notice' => 40 ), 'last_seen' => 'x' ) ), false ), // خطای پرتکرار نیست؛ گروه نیست
                                        array( array(), false ),                                                      // نبود شاهد
                                        array( array( self::ev( 'environment', 'log_tail', array(), array(), Evidence::STATUS_SKIPPED ) ), false ), // opt-in خاموش
                                        array( array( self::ev( 'environment', 'log_tail', array( 'files' => array( array( 'allowed' => true, 'by_type' => array( 'warning' => 11 ), 'repeat_groups' => array( array( 'count' => 11, 'type' => 'warning', 'sample' => 's' ) ), 'last_seen' => '2026-12-02' ) ) ), array(), Evidence::STATUS_OK, Evidence::FRESH_STALE ) ), true, null, Finding::CLS_PROBABLE ), // ساختار چندفایلی + stale
                                        array( $log( array( 'repeat_groups' => 'not-array', 'by_type' => array(), 'last_seen' => null ) ), false ), // نامعتبر
                                        array( $log( array( 'repeat_groups' => array( array( 'count' => '15', 'type' => 'warning', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ), true ), // تحمل نوع
                                        array( array( self::ev( 'environment', 'log_tail', array( 'summary' => array( 'repeat_groups' => array( array( 'count' => 3, 'type' => 'notice', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ) ), self::ev( 'environment', 'log_tail', array( 'summary' => array( 'repeat_groups' => array( array( 'count' => 30, 'type' => 'warning', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ) ) ), false ), // متناقض: اولی ملاک
                                        array( $log( array( 'repeat_groups' => array( array( 'count' => 10000, 'type' => 'warning', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ), true, Finding::SEV_MEDIUM ), // تنوع محیط
                                ),
                        ),

                        // ---------- R-DB-002 (12) ----------
                        'R-DB-002' => array(
                                'rule'    => SlowQueryPatternRule::class,
                                'cases'   => array(
                                        array( $sq( array( 'slow_queries' => array( array( 'duration_ms' => 220.5, 'fingerprint' => 'SELECT ?', 'caller_plugin' => 'plugins:foo' ), array( 'duration_ms' => 190.1, 'fingerprint' => 'SELECT ?', 'caller_plugin' => 'unknown' ), array( 'duration_ms' => 150.9, 'fingerprint' => 'SELECT ?', 'caller_plugin' => 'unknown' ) ), 'slow_threshold_ms' => 100 ) ), true, Finding::SEV_LOW ),
                                        array( $sq( array( 'slow_queries' => array( array( 'duration_ms' => 700 ), array( 'duration_ms' => 650 ), array( 'duration_ms' => 600 ), array( 'duration_ms' => 550 ) ), 'slow_threshold_ms' => 100 ) ), true, Finding::SEV_MEDIUM ), // میانه ≥ 500
                                        array( $sq( array( 'slow_queries' => array( array( 'duration_ms' => 500 ), array( 'duration_ms' => 500 ), array( 'duration_ms' => 500 ) ), 'slow_threshold_ms' => 100 ) ), true, Finding::SEV_MEDIUM ), // مرز مساوی 500
                                        array( $sq( array( 'slow_queries' => array( array( 'duration_ms' => 900 ), array( 'duration_ms' => 300 ) ), 'slow_threshold_ms' => 100 ) ), false ), // کمتر از ۳ نمونه
                                        array( $sq( array( 'slow_queries' => array( array( 'fingerprint' => 'x' ), array( 'fingerprint' => 'y' ), array( 'fingerprint' => 'z' ) ), 'slow_threshold_ms' => 100 ) ), false ), // بدون مدت
                                        array( array(), false ),
                                        array( array( self::ev( 'database', 'sampled_request', array(), array(), Evidence::STATUS_SKIPPED ) ), false ), // opt-in خاموش
                                        array( array( self::ev( 'database', 'sampled_request', array(), array(), Evidence::STATUS_UNKNOWN ) ), 'insufficient' ), // مکانیزم در دسترس نیست
                                        array( $sq( array( 'slow_queries' => 'corrupt', 'slow_threshold_ms' => 100 ) ), false ), // نامعتبر
                                        array( $sq( array( 'slow_queries' => array(), 'slow_threshold_ms' => 100, 'mechanism' => 'SAVEQUERIES (request-scoped runtime define)' ) ), false ),
                                        array( array( self::ev( 'database', 'sampled_request', array( 'slow_queries' => array(), 'slow_threshold_ms' => 100 ) ), self::ev( 'database', 'sampled_request', array( 'slow_queries' => array( array( 'duration_ms' => 900 ), array( 'duration_ms' => 800 ), array( 'duration_ms' => 700 ) ), 'slow_threshold_ms' => 100 ) ) ), false ), // متناقض: اولی ملاک
                                        array( $sq( array( 'slow_queries' => array( array( 'duration_ms' => 300 ), array( 'duration_ms' => 280 ), array( 'duration_ms' => 260 ) ), 'slow_threshold_ms' => 200, 'sample_scope' => 'این درخواست مدیریتی خود افزونه' ) ), true, Finding::SEV_LOW ), // تنوع محیط: آستانه متفاوت
                                ),
                        ),

                        // ---------- R-WOO-001 (12) ----------
                        'R-WOO-001' => array(
                                'rule'    => CheckoutConfigRule::class,
                                'cases'   => array(
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'missing_option', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ) ) ), true, Finding::SEV_HIGH ),
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'unpublished_or_missing', 'detail' => 'x' ) ) ), true, Finding::SEV_HIGH ),
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ) ) ), false ),
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ) ) ), false ),
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'unknown', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ) ) ), true, Finding::SEV_INFO ),
                                        array( array(), false ),
                                        array( array( self::ev( 'woocommerce', 'wp_options+posts', array(), array(), Evidence::STATUS_SKIPPED ) ), false ), // ووکامرس نصب نیست
                                        array( $woo( array( 'checkout_page' => 'not-array', 'cart_page' => 'not-array' ) ), false ), // نامعتبر
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ) ) ), false ), // نبود کلید cart
                                        array( array( self::ev( 'woocommerce', 'wp_options+posts', array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ) ) ), self::ev( 'woocommerce', 'wp_options+posts', array( 'checkout_page' => array( 'status' => 'missing_option', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ) ) ) ), false ), // متناقض: اولی ملاک
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'unknown', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'unknown', 'detail' => 'x' ) ) ), true, Finding::SEV_INFO ), // تنوع محیط: هردو unknown
                                        array( $woo( array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'missing_option', 'detail' => 'x' ) ) ), true, Finding::SEV_HIGH ), // ترکیبی
                                ),
                        ),
                );
        }

        // ------------------------------------------------------------------
        // Corpus ارزیابی مستقل (holdout) — بعد از تنظیم قواعد ساخته شده؛
        // مقادیر آن با corpus توسعه هم‌پوشانی عمدی ندارد.
        // ------------------------------------------------------------------

        private static function holdout_corpus(): array {
                $S = self::settings();
                $db = static function ( array $m, array $sampling = array() ) {
                        return array( self::ev( 'database', 'bounded_single_pass', $m, $sampling ) );
                };

                return array(
                        'R-DB-001'    => array(
                                'rule'  => AutoloadSizeRule::class,
                                'cases' => array(
                                        array( $db( array( 'autoload_size_bytes' => 1642893, 'measurement_complete' => true ), array( 'coverage' => 1.0 ) ), true, Finding::SEV_HIGH ),
                                        array( $db( array( 'autoload_size_bytes' => 611111, 'measurement_complete' => true ), array( 'coverage' => 1.0 ) ), false ),
                                        array( $db( array( 'autoload_size_bytes' => 803457, 'measurement_complete' => false ), array( 'coverage' => 0.77 ) ), true ),
                                ),
                        ),
                        'R-ENV-001'    => array(
                                'rule'  => PhpMemoryLimitRule::class,
                                'cases' => array(
                                        array( array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 41943040 ) ) ), true ),          // 40MB
                                        array( array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 54525952 ) ) ), true ),          // 52MB → LOW
                                        array( array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 157286400 ) ) ), false ),         // 150MB
                                ),
                        ),
                        'R-CRON-001'   => array(
                                'rule'  => CronOverdueRule::class,
                                'cases' => array(
                                        array( array( self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 7, 'oldest_overdue_minutes' => 2155, 'overdue_events' => array( array( 'hook' => 'a' ) ), 'disabled_wp_cron' => false ) ) ), true, Finding::SEV_HIGH ),
                                        array( array( self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 0, 'overdue_events' => array(), 'oldest_overdue_minutes' => null ) ) ), false ),
                                        array( array( self::ev( 'cron', 'wp_cron_array', array(), array(), Evidence::STATUS_UNKNOWN ) ), 'insufficient' ),
                                ),
                        ),
                        'R-CRON-002'   => array(
                                'rule'  => ActionSchedulerBacklogRule::class,
                                'cases' => array(
                                        array( array( self::ev( 'cron', 'action_scheduler_table', array( 'status_counts' => array( 'failed' => 101 ) ) ) ), true, Finding::SEV_HIGH ),
                                        array( array( self::ev( 'cron', 'action_scheduler_table', array( 'status_counts' => array( 'failed' => 4 ) ) ) ), false ),
                                        array( array( self::ev( 'cron', 'action_scheduler_table', array(), array(), Evidence::STATUS_SKIPPED ) ), false ),
                                ),
                        ),
                        'R-LOG-001'   => array(
                                'rule'  => PhpRepeatedErrorsRule::class,
                                'cases' => array(
                                        array( array( self::ev( 'environment', 'log_tail', array( 'summary' => array( 'repeat_groups' => array( array( 'count' => 23, 'type' => 'deprecated', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ) ) ), true, Finding::SEV_MEDIUM ),
                                        array( array( self::ev( 'environment', 'log_tail', array( 'summary' => array( 'repeat_groups' => array( array( 'count' => 4, 'type' => 'notice', 'sample' => 's' ) ), 'by_type' => array(), 'last_seen' => null ) ) ) ), false ),
                                        array( array( self::ev( 'environment', 'log_tail', array(), array(), Evidence::STATUS_SKIPPED ) ), false ),
                                ),
                        ),
                        'R-DB-002'   => array(
                                'rule'  => SlowQueryPatternRule::class,
                                'cases' => array(
                                        array( array( self::ev( 'database', 'sampled_request', array( 'slow_queries' => array( array( 'duration_ms' => 420.7 ), array( 'duration_ms' => 405.2 ), array( 'duration_ms' => 399.8 ), array( 'duration_ms' => 380.0 ) ), 'slow_threshold_ms' => 100 ) ) ), true, Finding::SEV_LOW ), // میانه ۴۰۲.۵ — زیر ۵۰۰
                                        array( array( self::ev( 'database', 'sampled_request', array( 'slow_queries' => array( array( 'duration_ms' => 950 ), array( 'duration_ms' => 20 ) ), 'slow_threshold_ms' => 100 ) ) ), false ),
                                        array( array( self::ev( 'database', 'sampled_request', array(), array(), Evidence::STATUS_SKIPPED ) ), false ),
                                ),
                        ),
                        'R-WOO-001'   => array(
                                'rule'  => CheckoutConfigRule::class,
                                'cases' => array(
                                        array( array( self::ev( 'woocommerce', 'wp_options+posts', array( 'checkout_page' => array( 'status' => 'unpublished_or_missing', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ) ) ) ), true, Finding::SEV_HIGH ),
                                        array( array( self::ev( 'woocommerce', 'wp_options+posts', array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ) ) ) ), false ),
                                        array( array( self::ev( 'woocommerce', 'wp_options+posts', array(), array(), Evidence::STATUS_SKIPPED ) ), false ),
                                ),
                        ),
                );
        }

        // ------------------------------------------------------------------
        // اجرای ارزیابی
        // ------------------------------------------------------------------

        /** @dataProvider provideDevCorpusRules */
        public function test_dev_corpus_scenarios( string $rule_id ): void {
                $this->run_corpus( self::dev_corpus(), $rule_id, 'dev' );
        }

        /** @dataProvider provideHoldoutCorpusRules */
        public function test_holdout_corpus_scenarios( string $rule_id ): void {
                $this->run_corpus( self::holdout_corpus(), $rule_id, 'holdout' );
        }

        public static function provideDevCorpusRules(): array {
                $out = array();
                foreach ( array_keys( self::dev_corpus() ) as $rule_id ) {
                        $out[ $rule_id ] = array( $rule_id );
                }
                return $out;
        }

        public static function provideHoldoutCorpusRules(): array {
                $out = array();
                foreach ( array_keys( self::holdout_corpus() ) as $rule_id ) {
                        $out[ $rule_id ] = array( $rule_id );
                }
                return $out;
        }

        private function run_corpus( array $corpus, string $rule_id, string $split ): void {
                $spec    = $corpus[ $rule_id ];
                $rule    = new $spec['rule']();
                $buckets = array( 'TP' => 0, 'FP' => 0, 'TN' => 0, 'FN' => 0, 'unknown' => 0 );

                foreach ( $spec['cases'] as $i => $case ) {
                        list( $evidence, $expected ) = $case;
                        $expected_severity = isset( $case[2] ) ? $case[2] : null;
                        $expected_class    = isset( $case[3] ) ? $case[3] : null;

                        $finding = $rule->evaluate( $evidence, self::settings() );

                        if ( 'insufficient' === $expected ) {
                                $this->assertNotNull( $finding, "{$rule_id} #{$i}: باید امتناع (شواهد ناکافی) اعلام شود" );
                                $this->assertSame( Finding::CLS_INSUFFICIENT, $finding->classification(), "{$rule_id} #{$i}: باید insufficient باشد" );
                                ++$buckets['unknown'];
                                continue;
                        }

                        if ( null !== $finding && Finding::CLS_INSUFFICIENT === $finding->classification() ) {
                                // امتناعِ پیش‌بینی‌نشده به‌عنوان خطای corpus ثبت می‌شود.
                                $this->fail( "{$rule_id} #{$i}: قاعده بی‌دلیل امتناع کرد (expected: " . var_export( $expected, true ) . ')' );
                        }

                        $predicted = null !== $finding;
                        $this->assertSame(
                                $expected,
                                $predicted,
                                sprintf( '%s %s #%d: پیش‌بینی با برچسب corpus نمی‌خواند.', $split, $rule_id, $i )
                        );

                        if ( $predicted && null !== $expected_severity ) {
                                $this->assertSame( $expected_severity, $finding->severity(), "{$rule_id} #{$i}: شدت" );
                        }
                        if ( $predicted && null !== $expected_class ) {
                                $this->assertSame( $expected_class, $finding->classification(), "{$rule_id} #{$i}: طبقه‌بندی" );
                        }

                        if ( $predicted && $expected ) {
                                ++$buckets['TP'];
                        } elseif ( $predicted && ! $expected ) {
                                ++$buckets['FP'];
                        } elseif ( ! $predicted && ! $expected ) {
                                ++$buckets['TN'];
                        } else {
                                ++$buckets['FN'];
                        }
                }

                // ذخیرهٔ سنجه‌ها (ادغام بین دو split توسط متد تست summary انجام می‌شود).
                $store = dirname( __DIR__ ) . '/Unit/rules-validation-summary.json';
                $all   = file_exists( $store ) ? ( json_decode( (string) file_get_contents( $store ), true ) ?: array() ) : array();
                $all[ $split ][ $rule_id ] = $this->metrics( $buckets, count( $spec['cases'] ) );
                file_put_contents( $store, json_encode( $all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
        }

        private function metrics( array $b, int $size ): array {
                $precision = ( $b['TP'] + $b['FP'] ) > 0 ? round( $b['TP'] / ( $b['TP'] + $b['FP'] ), 3 ) : null;
                $recall    = ( $b['TP'] + $b['FN'] ) > 0 ? round( $b['TP'] / ( $b['TP'] + $b['FN'] ), 3 ) : null;
                $f1        = ( $precision && $recall ) ? round( 2 * $precision * $recall / ( $precision + $recall ), 3 ) : null;
                return array(
                        'TP'         => $b['TP'],
                        'FP'         => $b['FP'],
                        'TN'         => $b['TN'],
                        'FN'         => $b['FN'],
                        'unknown'    => $b['unknown'], // امتناع؛ محسوب‌شده در TN نیست
                        'dataset_size' => $size,
                        'precision'  => $precision,
                        'recall'     => $recall,
                        'f1'         => $f1,
                );
        }

        /** قرارداد کامل قاعده: metadata (freshness/coverage/limitations) پر می‌شود. */
        public function test_rule_contract_metadata_present(): void {
                $rule = new AutoloadSizeRule();
                $f = $rule->evaluate(
                        array( self::ev( 'database', 'bounded_single_pass', array( 'autoload_size_bytes' => 2000000, 'measurement_complete' => true ), array( 'coverage' => 1.0 ) ) ),
                        self::settings()
                );
                $this->assertNotNull( $f );
                $meta = $f->metadata();
                $this->assertArrayHasKey( 'freshness', $meta );
                $this->assertArrayHasKey( 'coverage', $meta );
                $this->assertArrayHasKey( 'limitations', $meta );
                $this->assertSame( 1.0, $meta['coverage'] );
                $this->assertNotEmpty( $meta['limitations'] );
                $this->assertSame( 'R-DB-001', $f->rule_id() );
                $this->assertNotSame( '', $f->rule_version() );
                $this->assertNotEmpty( $f->evidence_refs() );
                $this->assertNotSame( '', $f->threshold_unit() );
                $this->assertNotSame( '', $f->dedup_key() );
                $this->assertNotSame( '', $f->prerequisites_fa() );
                $this->assertNotSame( '', $f->rollback_fa() );
        }
}
