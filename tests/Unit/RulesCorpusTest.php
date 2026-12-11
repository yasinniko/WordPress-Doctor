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
 * Corpus برچسب‌خوردهٔ قواعد — برای هر قاعده: مثبت، منفی، مرزی، نبود داده.
 * جدول TP/FP/FN/TN به تفکیک قاعده در این تست تولید و در
 * tests/Unit/rules-corpus-summary.php چاپ می‌شود.
 */
final class RulesCorpusTest extends TestCase {

        /** تولید Evidence با اندازه‌گیری‌های دلخواه. */
        private static function ev( string $source, string $method, array $measurements, array $sampling = array(), string $status = Evidence::STATUS_OK ): Evidence {
                $e = Evidence::make( $source, $method, $measurements, $sampling );
                if ( Evidence::STATUS_OK !== $status ) {
                        $e->with_status( $status, 'test' );
                }
                return $e;
        }

        private static function settings(): array {
                return array(
                        'autoload_warn_bytes'  => 800000,
                        'autoload_high_bytes'  => 1500000,
                        'cron_overdue_minutes' => 120,
                        'as_failed_threshold' => 10,
                        'php_errors_repeat_min' => 10,
                        'memory_limit_low_mb'  => 64,
                        'query_slow_ms'        => 100,
                );
        }

        /* ---------- R-DB-001 AutoloadSizeRule ---------- */

        public function test_autoload_positive_high(): void {
                $rule = new AutoloadSizeRule();
                $ev   = array( self::ev( 'database', 'bounded_batch', array(
                        'autoload_size_approx' => 2000000,
                        'measurement_complete' => true,
                        'big_options' => array( array( 'option_name' => 'big_opt', 'autoload' => 'yes' ) ),
                ), array( 'coverage' => 1.0 ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::SEV_HIGH, $f->severity() );
                $this->assertSame( Finding::CLS_CONFIRMED, $f->classification() );
                $this->assertSame( Finding::CONF_HIGH, $f->confidence() );
        }

        public function test_autoload_positive_medium(): void {
                $rule = new AutoloadSizeRule();
                $ev   = array( self::ev( 'database', 'bounded_batch', array(
                        'autoload_size_approx' => 900000,
                        'measurement_complete' => true,
                ), array( 'coverage' => 1.0 ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::SEV_MEDIUM, $f->severity() );
        }

        /** مرزی: دقیقاً روی آستانه (>= warn). */
        public function test_autoload_boundary_at_threshold(): void {
                $rule = new AutoloadSizeRule();
                $ev   = array( self::ev( 'database', 'bounded_batch', array(
                        'autoload_size_approx' => 800000,
                        'measurement_complete' => true,
                ), array( 'coverage' => 1.0 ) ) );
                $this->assertNotNull( $rule->evaluate( $ev, self::settings() ) );
                // یک بایت کمتر: منفی.
                $ev[0] = self::ev( 'database', 'bounded_batch', array(
                        'autoload_size_approx' => 799999,
                        'measurement_complete' => true,
                ), array( 'coverage' => 1.0 ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        /** اندازه‌گیری ناقص: lower-bound → probable نه confirmed. */
        public function test_autoload_incomplete_measurement_is_probable(): void {
                $rule = new AutoloadSizeRule();
                $ev   = array( self::ev( 'database', 'bounded_single_pass', array(
                        'autoload_size_bytes' => 1800000,
                        'measurement_complete' => false,
                ), array( 'coverage' => 0.4 ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::CLS_PROBABLE, $f->classification() );
                // اندازه‌گیری ناقص باید در metadata محدودیت‌ها ثبت شود (lower bound).
                $this->assertNotEmpty( $f->limitations() );
                $this->assertContains( 'اندازه‌گیری ناقص است؛ عدد گزارش‌شده lower bound است.', $f->limitations() );
        }

        public function test_autoload_unknown_is_insufficient(): void {
                $rule = new AutoloadSizeRule();
                $ev   = array( self::ev( 'database', 'bounded_batch', array( 'autoload_size_approx' => 'unknown' ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::CLS_INSUFFICIENT, $f->classification() );
        }

        public function test_autoload_no_evidence_returns_null_or_insufficient(): void {
                $rule = new AutoloadSizeRule();
                // بازرس دیتابیس اصلا اجرا نشده → null (سکوت).
                $this->assertNull( $rule->evaluate( array(), self::settings() ) );
                // اجرا شده ولی error → insufficient.
                $ev = array( self::ev( 'database', 'bounded_batch', array(), array(), Evidence::STATUS_ERROR ) );
                $f  = $rule->evaluate( $ev, self::settings() );
                $this->assertSame( Finding::CLS_INSUFFICIENT, $f->classification() );
        }

        /* ---------- R-CRON-001 CronOverdueRule ---------- */

        public function test_cron_positive_overdue(): void {
                $rule = new CronOverdueRule();
                $ev   = array( self::ev( 'cron', 'wp_cron_array', array(
                        'overdue_count' => 3,
                        'oldest_overdue_minutes' => 200,
                        'overdue_events' => array( array( 'hook' => 'my_hook' ) ),
                        'disabled_wp_cron' => false,
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::CLS_PROBABLE, $f->classification() ); // عقب‌افتادگی != خرابی قطعی.
                $this->assertStringContainsString( 'کرون وردپرس وابسته به بازدید صفحات است', $f->explanation_fa() );
                $this->assertStringContainsString( 'اثبات نمی‌کند', $f->explanation_fa() ); // عقب‌افتادگی ≠ اثبات خرابی.
        }

        public function test_cron_very_old_is_high(): void {
                $rule = new CronOverdueRule();
                $ev   = array( self::ev( 'cron', 'wp_cron_array', array(
                        'overdue_count' => 5,
                        'oldest_overdue_minutes' => 60 * 24 * 3,
                        'overdue_events' => array(),
                        'disabled_wp_cron' => true,
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertSame( Finding::SEV_HIGH, $f->severity() );
        }

        public function test_cron_negative_no_overdue(): void {
                $rule = new CronOverdueRule();
                $ev   = array( self::ev( 'cron', 'wp_cron_array', array(
                        'overdue_count' => 0,
                        'overdue_events' => array(),
                        'oldest_overdue_minutes' => null,
                ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_cron_no_data_is_insufficient(): void {
                $rule = new CronOverdueRule();
                $ev   = array( self::ev( 'cron', 'wp_cron_array', array(), array(), Evidence::STATUS_UNKNOWN ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertSame( Finding::CLS_INSUFFICIENT, $f->classification() );
        }

        /* ---------- R-CRON-002 ActionSchedulerBacklogRule ---------- */

        public function test_as_positive(): void {
                $rule = new ActionSchedulerBacklogRule();
                $ev   = array( self::ev( 'cron', 'action_scheduler_table', array(
                        'status_counts' => array( 'failed' => 25, 'pending' => 40 ),
                        'oldest_failed_gmt' => '2025-01-01 00:00:00',
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::CLS_CONFIRMED, $f->classification() );
        }

        public function test_as_boundary_at_threshold(): void {
                $rule = new ActionSchedulerBacklogRule();
                $ev   = array( self::ev( 'cron', 'action_scheduler_table', array(
                        'status_counts' => array( 'failed' => 10 ),
                ) ) );
                $this->assertNotNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_as_negative_below_threshold(): void {
                $rule = new ActionSchedulerBacklogRule();
                $ev   = array( self::ev( 'cron', 'action_scheduler_table', array(
                        'status_counts' => array( 'failed' => 9 ),
                ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_as_skipped_when_not_installed(): void {
                $rule = new ActionSchedulerBacklogRule();
                $ev   = array( self::ev( 'cron', 'action_scheduler_table', array(), array(), Evidence::STATUS_SKIPPED ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        /* ---------- R-ENV-001 PhpMemoryLimitRule ---------- */

        public function test_memory_positive_low(): void {
                $rule = new PhpMemoryLimitRule();
                $ev   = array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 64 * 1048576 ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( '۶۴ مگابایت', $f->actual() );
                $this->assertSame( Finding::CLS_CONFIRMED, $f->classification() );
        }

        public function test_memory_boundary(): void {
                $rule = new PhpMemoryLimitRule();
                // دقیقاً 64MB = آستانه؛ «بالاتر از آستانه» شرط است پس 64 مثبت نیست.
                $ev = array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 64 * 1048576 + 1 ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
                $ev = array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 64 * 1048576 - 1 ) ) );
                $this->assertNotNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_memory_negative_128mb(): void {
                $rule = new PhpMemoryLimitRule();
                $ev   = array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 128 * 1048576 ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_memory_unlimited_is_insufficient(): void {
                $rule = new PhpMemoryLimitRule();
                $ev   = array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => -1 ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertSame( Finding::CLS_INSUFFICIENT, $f->classification() );
        }

        /* ---------- R-LOG-001 PhpRepeatedErrorsRule ---------- */

        public function test_log_positive(): void {
                $rule = new PhpRepeatedErrorsRule();
                $ev   = array( self::ev( 'environment', 'log_tail', array(
                        'summary' => array(
                                'repeat_groups' => array(
                                        array( 'count' => 15, 'type' => 'warning', 'sample' => 'PHP Warning: sample' ),
                                ),
                                'by_type' => array( 'warning' => 15 ),
                                'last_seen' => '20-Mar-2025 10:00:00',
                        ),
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::CLS_PROBABLE, $f->classification() );
        }

        public function test_log_fatal_is_high(): void {
                $rule = new PhpRepeatedErrorsRule();
                $ev   = array( self::ev( 'environment', 'log_tail', array(
                        'summary' => array(
                                'repeat_groups' => array( array( 'count' => 12, 'type' => 'Fatal error', 'sample' => 'x' ) ),
                                'by_type' => array(),
                                'last_seen' => null,
                        ),
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertSame( Finding::SEV_HIGH, $f->severity() );
        }

        public function test_log_boundary_and_negative(): void {
                $rule = new PhpRepeatedErrorsRule();
                $ev   = array( self::ev( 'environment', 'log_tail', array(
                        'summary' => array(
                                'repeat_groups' => array( array( 'count' => 9, 'type' => 'notice', 'sample' => 'x' ) ),
                                'by_type' => array(), 'last_seen' => null,
                        ),
                ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
                $ev2  = array( self::ev( 'environment', 'log_tail', array(
                        'summary' => array( 'repeat_groups' => array( array( 'count' => 3, 'type' => 'notice', 'sample' => 'x' ) ), 'by_type' => array(), 'last_seen' => null ),
                ) ) );
                $this->assertNull( $rule->evaluate( $ev2, self::settings() ) );
        }

        public function test_log_skipped_when_optin_off(): void {
                $rule = new PhpRepeatedErrorsRule();
                $ev   = array( self::ev( 'environment', 'log_tail', array(), array(), Evidence::STATUS_SKIPPED ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        /* ---------- R-DB-002 SlowQueryPatternRule ---------- */

        public function test_slow_query_positive(): void {
                $rule = new SlowQueryPatternRule();
                $ev   = array( self::ev( 'database', 'sampled_request', array(
                        'slow_queries' => array(
                                array( 'duration_ms' => 220.5, 'fingerprint' => 'SELECT ?', 'caller_plugin' => 'plugins:foo' ),
                                array( 'duration_ms' => 190.1, 'fingerprint' => 'SELECT ?', 'caller_plugin' => 'unknown' ),
                                array( 'duration_ms' => 150.9, 'fingerprint' => 'UPDATE ?', 'caller_plugin' => 'plugins:bar' ),
                        ),
                        'slow_threshold_ms' => 100,
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::CLS_PROBABLE, $f->classification() );
                $this->assertStringContainsString( 'نمایندهٔ صفحات عمومی نیست', $f->explanation_fa() );
        }

        public function test_slow_query_negative_below_three(): void {
                $rule = new SlowQueryPatternRule();
                $ev   = array( self::ev( 'database', 'sampled_request', array(
                        'slow_queries' => array( array( 'duration_ms' => 900, 'fingerprint' => 'SELECT ?' ) ),
                        'slow_threshold_ms' => 100,
                ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_slow_query_skipped_when_optin_off(): void {
                $rule = new SlowQueryPatternRule();
                $ev   = array( self::ev( 'database', 'sampled_request', array(), array(), Evidence::STATUS_SKIPPED ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        /* ---------- R-WOO-001 CheckoutConfigRule ---------- */

        public function test_woo_positive_missing_page(): void {
                $rule = new CheckoutConfigRule();
                $ev   = array( self::ev( 'woocommerce', 'wp_options+posts', array(
                        'checkout_page' => array( 'status' => 'missing_option', 'detail' => 'ثبت نشده' ),
                        'cart_page'     => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'منتشر شده' ),
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::SEV_HIGH, $f->severity() );
                $this->assertSame( Finding::CLS_CONFIRMED, $f->classification() );
        }

        public function test_woo_informational_unknown_mode(): void {
                $rule = new CheckoutConfigRule();
                $ev   = array( self::ev( 'woocommerce', 'wp_options+posts', array(
                        'checkout_page' => array( 'status' => 'published', 'mode' => 'unknown', 'detail' => 'بدون بلوک/شرت‌کد' ),
                        'cart_page'     => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'منتشر شده' ),
                ) ) );
                $f = $rule->evaluate( $ev, self::settings() );
                $this->assertNotNull( $f );
                $this->assertSame( Finding::SEV_INFO, $f->severity() );
                $this->assertSame( Finding::CLS_INFORMATIONAL, $f->classification() );
        }

        public function test_woo_negative(): void {
                $rule = new CheckoutConfigRule();
                $ev   = array( self::ev( 'woocommerce', 'wp_options+posts', array(
                        'checkout_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'بلوک' ),
                        'cart_page'     => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'شرت‌کد' ),
                ) ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        public function test_woo_skipped_when_no_woocommerce(): void {
                $rule = new CheckoutConfigRule();
                $ev   = array( self::ev( 'woocommerce', 'wp_options+posts', array(), array(), Evidence::STATUS_SKIPPED ) );
                $this->assertNull( $rule->evaluate( $ev, self::settings() ) );
        }

        /* ---------- جدول TP/FP/FN/TN ---------- */

        /** محاسبهٔ TP/FP/FN/TN روی corpus برچسب‌خورده — برای گزارش precision/recall. */
        public function test_corpus_confusion_matrix(): void {
                $cases = array(
                        // [rule class, evidence, label] — label: آیا باید یافته تولید شود؟
                        array( AutoloadSizeRule::class, array( self::ev( 'database', 'bounded_batch', array( 'autoload_size_approx' => 2000000, 'measurement_complete' => true ), array( 'coverage' => 1.0 ) ) ), true ),
                        array( AutoloadSizeRule::class, array( self::ev( 'database', 'bounded_batch', array( 'autoload_size_approx' => 500000, 'measurement_complete' => true ), array( 'coverage' => 1.0 ) ) ), false ),
                        array( AutoloadSizeRule::class, array( self::ev( 'database', 'bounded_batch', array( 'autoload_size_approx' => 800000, 'measurement_complete' => true ), array( 'coverage' => 1.0 ) ) ), true ),
                        array( AutoloadSizeRule::class, array( self::ev( 'database', 'bounded_batch', array( 'autoload_size_approx' => 700000, 'measurement_complete' => false ), array( 'coverage' => 0.3 ) ) ), false ),
                        array( AutoloadSizeRule::class, array(), false ),
                        array( CronOverdueRule::class, array( self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 4, 'oldest_overdue_minutes' => 300, 'overdue_events' => array() ) ) ), true ),
                        array( CronOverdueRule::class, array( self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 0 ) ) ), false ),
                        array( CronOverdueRule::class, array( self::ev( 'cron', 'wp_cron_array', array( 'overdue_count' => 1, 'oldest_overdue_minutes' => 1, 'overdue_events' => array() ) ) ), true ),
                        array( ActionSchedulerBacklogRule::class, array( self::ev( 'cron', 'action_scheduler_table', array( 'status_counts' => array( 'failed' => 15 ) ) ) ), true ),
                        array( ActionSchedulerBacklogRule::class, array( self::ev( 'cron', 'action_scheduler_table', array( 'status_counts' => array( 'failed' => 2 ) ) ) ), false ),
                        array( PhpMemoryLimitRule::class, array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 33554432 ) ) ), true ),
                        array( PhpMemoryLimitRule::class, array( self::ev( 'environment', 'wp_api', array( 'memory_limit' => 268435456 ) ) ), false ),
                        array( PhpRepeatedErrorsRule::class, array( self::ev( 'environment', 'log_tail', array( 'summary' => array( 'repeat_groups' => array( array( 'count' => 20, 'type' => 'warning', 'sample' => 'x' ) ), 'by_type' => array(), 'last_seen' => null ) ) ) ), true ),
                        array( PhpRepeatedErrorsRule::class, array( self::ev( 'environment', 'log_tail', array( 'summary' => array( 'repeat_groups' => array( array( 'count' => 2, 'type' => 'warning', 'sample' => 'x' ) ), 'by_type' => array(), 'last_seen' => null ) ) ) ), false ),
                        array( SlowQueryPatternRule::class, array( self::ev( 'database', 'sampled_request', array( 'slow_queries' => array( array( 'duration_ms' => 300 ), array( 'duration_ms' => 250 ), array( 'duration_ms' => 200 ) ), 'slow_threshold_ms' => 100 ) ) ), true ),
                        array( SlowQueryPatternRule::class, array( self::ev( 'database', 'sampled_request', array( 'slow_queries' => array(), 'slow_threshold_ms' => 100 ) ) ), false ),
                        array( CheckoutConfigRule::class, array( self::ev( 'woocommerce', 'wp_options+posts', array( 'checkout_page' => array( 'status' => 'unpublished_or_missing', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'classic', 'detail' => 'x' ) ) ) ), true ),
                        array( CheckoutConfigRule::class, array( self::ev( 'woocommerce', 'wp_options+posts', array( 'checkout_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ), 'cart_page' => array( 'status' => 'published', 'mode' => 'block', 'detail' => 'x' ) ) ) ), false ),
                );

                $matrix = array();
                foreach ( $cases as $i => $case ) {
                        list( $rule_class, $evidence, $expected_finding ) = $case;
                        $rule    = new $rule_class();
                        $finding = $rule->evaluate( $evidence, self::settings() );
                        $predicted = null !== $finding;

                        $tp = ( $predicted && $expected_finding );
                        $fp = ( $predicted && ! $expected_finding );
                        $fn = ( ! $predicted && $expected_finding );
                        $tn = ( ! $predicted && ! $expected_finding );
                        $bucket = $tp ? 'TP' : ( $fp ? 'FP' : ( $fn ? 'FN' : 'TN' ) );

                        $matrix[ $rule_class ][ $bucket ] = ( $matrix[ $rule_class ][ $bucket ] ?? 0 ) + 1;

                        // هر مورد corpus باید مطابق برچسب باشد (این assert خود چک درستی است).
                        $this->assertSame(
                                $expected_finding,
                                $predicted,
                                sprintf( 'مورد #%d از %s: پیش‌بینی با برچسب corpus نمی‌خواند.', $i, $rule_class )
                        );
                }

                // محاسبهٔ precision/recall — تنها معیار گزارش‌شده.
                $summary = array();
                foreach ( $matrix as $rule_class => $counts ) {
                        $tp = $counts['TP'] ?? 0;
                        $fp = $counts['FP'] ?? 0;
                        $fn = $counts['FN'] ?? 0;
                        $tn = $counts['TN'] ?? 0;
                        $precision = ( $tp + $fp ) > 0 ? $tp / ( $tp + $fp ) : null;
                        $recall    = ( $tp + $fn ) > 0 ? $tp / ( $tp + $fn ) : null;
                        $summary[ $rule_class ] = compact( 'tp', 'fp', 'fn', 'tn', 'precision', 'recall' );
                }
                file_put_contents(
                        dirname( __DIR__ ) . '/Unit/rules-corpus-summary.json',
                        json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE )
                );
                $this->assertFileExists( dirname( __DIR__ ) . '/Unit/rules-corpus-summary.json' );
        }
}
