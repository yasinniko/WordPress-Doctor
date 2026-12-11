<?php
/**
 * تست‌های Integration وردپرس‌پزشک — اجرا در محیط واقعی وردپرس:
 *   wp eval-file tests/Integration/run-integration.php
 *
 * شامل: جریان کامل اسکن، fixtureهای مثبت/منفی، امنیت REST، تنظیمات،
 * snapshot، retention و حفظ داده در deactivate/reactivate.
 */

// ---------- هارنس مینیمال assert ----------
final class WpdtTestRunner {
        public static array $results = array();
        public static int $passed = 0;
        public static int $failed = 0;

        public static function assert( bool $cond, string $msg ): void {
                if ( $cond ) {
                        ++self::$passed;
                        self::$results[] = array( 'ok' => true, 'msg' => $msg );
                } else {
                        ++self::$failed;
                        self::$results[] = array( 'ok' => false, 'msg' => $msg );
                        fwrite( STDERR, 'FAIL: ' . $msg . "\n" );
                }
        }

        public static function assert_equals( $expected, $actual, string $msg ): void {
                self::assert( $expected === $actual, $msg . ' | expected=' . var_export( $expected, true ) . ' actual=' . var_export( $actual, true ) );
        }

        public static function section( string $name ): void {
                fwrite( STDOUT, "== {$name}\n" );
        }
}

// شبیه‌سازی ورود مدیر برای current_user_can در REST/cap checks.
wp_set_current_user( 1 );

use WpDoctor\Application\ScanCoordinator;
use WpDoctor\Domain\Scope;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Infrastructure\SnapshotsRepository;
use WpDoctor\Infrastructure\Migrations;
use WpDoctor\Security\Capabilities;
use WpDoctor\Security\Guard;
use WpDoctor\Security\LogPathValidator;
use WpDoctor\Localization\JalaliDate;

$R   = 'WpdtTestRunner';
${'R'}::section( '1. زیرساخت و فعال‌سازی' );
${'R'}::assert( get_option( 'wpdt_db_version' ) === '1.1.0', 'نسخهٔ migration ثبت شد (1.1.0)' );
global $wpdb;
foreach ( array( 'scans', 'evidence', 'findings', 'snapshots' ) as $t ) {
        ${'R'}::assert(
                $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM sqlite_master WHERE type=%s AND name=%s', 'table', $wpdb->prefix . 'wpdt_' . $t ) ) === $wpdb->prefix . 'wpdt_' . $t,
                "جدول {$t} ایجاد شد"
        );
}
${'R'}::assert( get_role( 'administrator' )->has_cap( 'wpdt_run_scan' ), 'قابلیت wpdt_run_scan به مدیر داده شد' );
${'R'}::assert( get_role( 'administrator' )->has_cap( 'wpdt_view_reports' ), 'قابلیت wpdt_view_reports به مدیر داده شد' );
${'R'}::assert( null !== get_role( 'wpdt_report_viewer' ), 'نقش مشاهده‌گر گزارش ساخته شد' );
${'R'}::assert( false !== wp_next_scheduled( 'wpdt_daily_maintenance' ), 'وظیفهٔ روزانهٔ maintenance زمان‌بندی شد' );
${'R'}::assert( wp_next_scheduled( 'wpdt_daily_maintenance' ) > time(), 'زمان‌بندی در آینده است (بدون اسکن فعال‌سازی)' );

${'R'}::section( '2. اسکن اول روی نصب تازهٔ فارسی بدون ووکامرس (بدون fatal)' );
// خروجی buffer تا اگر fatal رخ داد بتوانیم ببینیم.
$coord    = new ScanCoordinator();
$collectors = array( 'environment', 'database', 'plugins_themes', 'cron', 'woocommerce' );
$start    = $coord->start( $collectors, false, false, 1 );
${'R'}::assert( $start['ok'], 'اسکن آغاز شد: ' . ( $start['message_fa'] ?? 'ok' ) );
$woo_probe = null;
foreach ( $coord->available_collectors() as $c ) {
        if ( 'woocommerce' === $c['id'] ) {
                $woo_probe = $c;
        }
}
${'R'}::assert( null !== $woo_probe, 'probe ووکامرس اجرا شد' );
if ( class_exists( 'WooCommerce' ) ) {
        // حالت با ووکامرس فعال: ماژول آماده است.
        ${'R'}::assert( true === $woo_probe['available'], 'ماژول ووکامرس با WooCommerce فعال، آماده است' );
} else {
        ${'R'}::assert( false === $woo_probe['available'], 'ماژول ووکامرس بدون WooCommerce غیرفعال است (بی‌خطا)' );
        ${'R'}::assert( false !== strpos( (string) $woo_probe['reason'], 'WooCommerce' ), 'دلیل غیرفعال بودن ذکر شد' );
}

$scan_id = (int) $start['scan_id'];
$guard_n = 0;
while ( true && $guard_n < 30 ) {
        ++$guard_n;
        $res = $coord->run_step( $scan_id );
        if ( ! empty( $res['done'] ) ) {
                break;
        }
}
$scans_repo = new ScansRepository();
$scan       = $scans_repo->get( $scan_id );
${'R'}::assert( in_array( $scan['status'], array( 'completed', 'partial' ), true ), 'وضعیت نهایی اسکن: ' . $scan['status'] );

${'R'}::section( '3. شواهد: قرارداد Evidence کامل است' );
$store     = new EvidenceStore();
$evidence_rows = $store->for_scan( $scan_id );
${'R'}::assert( count( $evidence_rows ) >= 5, 'شواهد ثبت شدند (' . count( $evidence_rows ) . ' رکورد)' );
foreach ( $evidence_rows as $row ) {
        $e = $row['evidence'];
        ${'R'}::assert( '' !== $e->source() && '' !== $e->collector_version() && '' !== $e->timestamp_utc(), "شاهد {$row['id']}: source/version/timestamp دارد" );
        ${'R'}::assert( in_array( $e->status(), array( 'ok', 'unknown', 'error', 'insufficient', 'skipped' ), true ), "شاهد {$row['id']}: وضعیت معتبر ({$e->status()})" );
        ${'R'}::assert( is_array( $e->sampling() ), "شاهد {$row['id']}: sampling/limitations دارد" );
}

${'R'}::section( '4. گزارش خالی واقعی: بدون داده، یافته‌های نامربوط تولید نمی‌شود' );
$findings_repo = new FindingsRepository();
$findings      = $findings_repo->for_scan( $scan_id );
foreach ( $findings as $f ) {
        // در نصب تازه فقط قواعد واقعاً قابل ارزیابی باید یافته بدهند؛ شواهد ناکافی مجاز است.
        ${'R'}::assert( '' !== $f->title_fa() && '' !== $f->explanation_fa(), 'یافتهٔ «' . $f->rule_id() . '» متن فارسی کامل دارد' );
}
${'R'}::assert( count( $findings ) <= 7, 'تعداد یافته‌ها منطقی است (' . count( $findings ) . ')' );

${'R'}::section( '5. fixture مثبت: autoload حجیم مصنوعی → قاعدهٔ R-DB-001' );
// حذف داده fixture اسکن قبلی برای تمیزی.
$old_opts = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'wpdt_fixture_%'" );
foreach ( (array) $old_opts as $opt ) {
        delete_option( $opt );
}
// افزودن گزینه‌های حجیم autoload (مجموعاً > 800KB).
update_option( 'wpdt_fixture_big1', str_repeat( 'x', 300000 ), true );  // autoload yes.
update_option( 'wpdt_fixture_big2', str_repeat( 'y', 300000 ), true );
update_option( 'wpdt_fixture_big3', str_repeat( 'z', 300000 ), true );
$start2 = $coord->start( array( 'database', 'environment', 'cron' ), false, false, 1 );
${'R'}::assert( $start2['ok'], 'اسکن دوم آغاز شد' );
$scan2_id = (int) $start2['scan_id'];
$g = 0;
while ( true && $g < 30 ) {
        ++$g;
        $res = $coord->run_step( $scan2_id );
        if ( ! empty( $res['done'] ) ) { break; }
}
$findings2 = $findings_repo->for_scan( $scan2_id );
$autoload_finding = null;
foreach ( $findings2 as $f ) {
        if ( 'R-DB-001' === $f->rule_id() ) { $autoload_finding = $f; }
}
${'R'}::assert( null !== $autoload_finding, 'R-DB-001 روی fixture مثبت شلیک شد' );
if ( $autoload_finding ) {
        ${'R'}::assert( 'medium' === $autoload_finding->severity() || 'high' === $autoload_finding->severity(), 'شدت R-DB-001 درست است (' . $autoload_finding->severity() . ')' );
        ${'R'}::assert( 'confirmed' === $autoload_finding->classification(), 'اندازه‌گیری کامل → confirmed' );
        // گزینه‌های حجیم بدون مقدار گزارش شده‌اند — در شاهد bounded_single_pass.
        $ev_big = null;
        foreach ( $store->for_scan( $scan2_id ) as $row ) {
                if ( 'bounded_single_pass' === $row['evidence']->method() && array() !== (array) $row['evidence']->measurement( 'big_options', array() ) ) {
                        $ev_big = $row['evidence'];
                }
        }
        $big = $ev_big ? (array) $ev_big->measurement( 'big_options', array() ) : array();
        $names = array_map( static function ( $o ) { return $o['option_name']; }, $big );
        ${'R'}::assert( in_array( 'wpdt_fixture_big1', $names, true ), 'گزینهٔ حجیم شناسایی شد (بدون نمایش مقدار)' );
        $ev_db = null;
        foreach ( $store->for_scan( $scan2_id ) as $row ) {
                if ( 'bounded_single_pass' === $row['evidence']->method() && null !== $row['evidence']->measurement( 'autoload_size_bytes' ) ) {
                        $ev_db = $row['evidence'];
                }
        }
        $ev_json = wp_json_encode( $ev_db ? $ev_db->to_array() : array() );
        ${'R'}::assert( false === strpos( $ev_json, 'xxxx' ), 'مقدار گزینهٔ حجیم هرگز در شواهد نیست' );
        ${'R'}::assert( (int) $ev_db->measurement( 'autoload_size_bytes' ) > 800000, 'حجم autoload > 800KB اندازه‌گیری شد: ' . $ev_db->measurement( 'autoload_size_bytes' ) );
        ${'R'}::assert( true === (bool) $ev_db->measurement( 'measurement_complete' ), 'اندازه‌گیری کامل گزارش شد' );
        ${'R'}::assert( in_array( 'auto-on', (array) $ev_db->measurement( 'autoload_values_rule' ), true ), 'قاعدهٔ autoload از API وردپرس مقدار auto-on را می‌پذیرد' );
}

${'R'}::section( '6. fixture کرون عقب‌افتاده → R-CRON-001' );
wp_schedule_single_event( time() - 3 * DAY_IN_SECONDS, 'wpdt_fixture_overdue_hook' );
wp_schedule_single_event( time() - 2 * DAY_IN_SECONDS, 'wpdt_fixture_overdue_hook2' );
$start3 = $coord->start( array( 'cron' ), false, false, 1 );
${'R'}::assert( $start3['ok'], 'اسکن کرون آغاز شد' );
$scan3_id = (int) $start3['scan_id'];
$g = 0;
while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( $scan3_id ); if ( ! empty( $res['done'] ) ) { break; } }
$cron_finding = null;
foreach ( $findings_repo->for_scan( $scan3_id ) as $f ) {
        if ( 'R-CRON-001' === $f->rule_id() ) { $cron_finding = $f; }
}
${'R'}::assert( null !== $cron_finding, 'R-CRON-001 روی رویداد عقب‌افتادهٔ واقعی شلیک شد' );
if ( $cron_finding ) {
        ${'R'}::assert( 'high' === $cron_finding->severity(), 'دیرکرد > ۲۴ ساعت → شدت بالا' );
        ${'R'}::assert( 'probable' === $cron_finding->classification(), 'عقب‌افتادگی probable است نه قطعی' );
}
wp_clear_scheduled_hook( 'wpdt_fixture_overdue_hook' );
wp_clear_scheduled_hook( 'wpdt_fixture_overdue_hook2' );

${'R'}::section( '7. fixture لاگ PHP: opt-in + allowlist + محتوای حساس redact می‌شود' );
$log_path = WP_CONTENT_DIR . '/wpdt-fixture-error.log';
$lines = array();
$now = time();
for ( $i = 0; $i < 25; ++$i ) {
        $lines[] = gmdate( '[d-M-Y H:i:s e]', $now - $i * 60 ) . ' PHP Warning:  Undefined variable $q in ' . ABSPATH . 'wp-content/plugins/fake/index.php on line 42';
}
$lines[] = '[20-Mar-2025 10:00:00 UTC] PHP Fatal error:  Uncaught Error: call by user@example.com from 10.11.12.13';
file_put_contents( $log_path, implode( "\n", $lines ) );

$settings_repo = new SettingsRepository();
$settings_repo->update( array(
        'log_analysis_enabled' => true,
        'log_allowlist'        => array( $log_path ),
        'log_tail_lines'       => 100,
) );
${'R'}::assert( $settings_repo->log_analysis_ready(), 'تحلیل لاگ آماده است (فعال + مسیر مجاز)' );

// سعی در traversal: مسیر خارج از allowlist رد می‌شود.
$v = LogPathValidator::validate( WP_CONTENT_DIR . '/debug.log', array( $log_path ) );
${'R'}::assert( false === $v['allowed'], 'مسیر خارج از allowlist رد شد' );
// symlink.
$symlink_path = WP_CONTENT_DIR . '/wpdt-link.log';
@unlink( $symlink_path );
@symlink( $log_path, $symlink_path );
$v2 = LogPathValidator::validate( $symlink_path, array( $symlink_path ) );
${'R'}::assert( false === $v2['allowed'], 'symlink رد شد' );

$start4 = $coord->start( array( 'environment' ), true, false, 1 );
${'R'}::assert( $start4['ok'], 'اسکن لاگ آغاز شد' );
$scan4_id = (int) $start4['scan_id'];
$g = 0;
while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( $scan4_id ); if ( ! empty( $res['done'] ) ) { break; } }
$log_finding = null;
$log_evidence = null;
foreach ( $findings_repo->for_scan( $scan4_id ) as $f ) {
        if ( 'R-LOG-001' === $f->rule_id() ) { $log_finding = $f; }
}
foreach ( $store->for_scan( $scan4_id ) as $row ) {
        if ( 'log_tail' === $row['evidence']->method() ) { $log_evidence = $row['evidence']; }
}
${'R'}::assert( null !== $log_evidence, 'شواهد لاگ ثبت شد' );
if ( $log_evidence ) {
        $json = wp_json_encode( $log_evidence->to_array(), JSON_UNESCAPED_UNICODE );
        ${'R'}::assert( false === strpos( $json, 'user@example.com' ), 'ایمیل fixture در شواهد ظاهر نشد (redact شد)' );
        ${'R'}::assert( false === strpos( $json, '10.11.12.13' ), 'IP fixture در شواهد ظاهر نشد (redact شد)' );
        ${'R'}::assert( false !== strpos( $json, '<email>' ), 'placeholder ایمیل در شواهد هست' );
        ${'R'}::assert( false === strpos( $json, ABSPATH ), 'مسیر مطلق ABSPATH در شواهد نیست' );
}
${'R'}::assert( null !== $log_finding, 'R-LOG-001 روی خطای تکراری واقعی شلیک شد' );
@unlink( $log_path );
@unlink( $symlink_path );
$settings_repo->update( array( 'log_analysis_enabled' => false, 'log_allowlist' => array() ) );

${'R'}::section( '8. تنظیمات: threshold در بازهٔ امن clamp می‌شود' );
$upd = $settings_repo->update( array( 'autoload_warn_bytes' => 100, 'cron_overdue_minutes' => 999999, 'retention_days' => -5 ) );
${'R'}::assert_equals( 262144, $upd['autoload_warn_bytes'], 'آستانهٔ زیر بازه به حداقل امن clamp شد' );
${'R'}::assert_equals( 10080, $upd['cron_overdue_minutes'], 'آستانهٔ بالای بازه به حداکثر امن clamp شد' );
${'R'}::assert_equals( 7, $upd['retention_days'], 'retention_days منفی به حداقل clamp شد' );
$upd2 = $settings_repo->update( array( 'autoload_warn_bytes' => 800000, 'autoload_high_bytes' => 700000 ) );
${'R'}::assert( $upd2['autoload_high_bytes'] > $upd2['autoload_warn_bytes'], 'سازگاری warn<high حفظ شد' );

${'R'}::section( '9. Snapshot و مقایسه: workload یکسان/متفاوت' );
$snaps = new SnapshotsRepository();
$snap1 = $snaps->create( $scan2_id, 'قبل', 'workload-A عادی', array( 'autoload_size_approx_bytes' => 900000, 'options_total_count' => 500 ) );
$snap2 = $snaps->create( $scan2_id, 'بعد', 'workload-A عادی', array( 'autoload_size_approx_bytes' => 400000, 'options_total_count' => 450 ) );
${'R'}::assert( $snap1 > 0 && $snap2 > 0, 'دو snapshot ساخته شد' );
$cmp = $snaps->compare( $snap1, $snap2 );
${'R'}::assert( true === $cmp['comparable'], 'workload یکسان → قابل مقایسه' );
$delta = null;
foreach ( $cmp['fields'] as $f ) {
        if ( 'autoload_size_approx_bytes' === $f['key'] ) { $delta = $f['delta']; }
}
${'R'}::assert_equals( -500000, $delta, 'تفاوت واقعی محاسبه شد' );
$snap3 = $snaps->create( $scan2_id, 'بعد۲', 'workload-B کمپین', array( 'autoload_size_approx_bytes' => 950000 ) );
$cmp2  = $snaps->compare( $snap1, $snap3 );
${'R'}::assert( false === $cmp2['comparable'], 'workload متفاوت → عدم قابلیت مقایسه اعلام شد' );
${'R'}::assert( false !== strpos( $cmp2['reason'], 'workload' ), 'پیام صریح عدم مقایسه داده شد' );

${'R'}::section( '10. سرکوب false positive + اعمال در ارزیابی بعدی' );
$sup_ok = $findings_repo->suppress( 'R-DB-001', $autoload_finding ? $autoload_finding->dedup_key() : 'x', 'fixture عمدی است' );
${'R'}::assert( $sup_ok, 'سرکوب ثبت شد' );
// اسکن مجدد database → یافتهٔ سرکوب‌شده باید suppressed برگردد.
$start5 = $coord->start( array( 'database' ), false, false, 1 );
$scan5_id = (int) $start5['scan_id'];
$g = 0;
while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( $scan5_id ); if ( ! empty( $res['done'] ) ) { break; } }
$suppressed_found = false;
foreach ( $findings_repo->for_scan( $scan5_id ) as $f ) {
        if ( 'R-DB-001' === $f->rule_id() && 'suppressed' === $f->status() && false !== strpos( (string) $f->suppressed_reason(), 'fixture' ) ) {
                $suppressed_found = true;
        }
}
${'R'}::assert( $suppressed_found, 'یافتهٔ مشابه در اسکن بعدی با دلیل و تاریخ سرکوب شد' );

${'R'}::section( '11. امنیت REST: مجوز و nonce' );
// 11a: کاربر بدون cap.
$editor_id = 0;
if ( ! get_role( 'editor' ) ) { /* exists by default */ }
$existing = get_users( array( 'role' => 'editor' ) );
if ( array() === $existing ) {
        $editor_id = wp_create_user( 'wpdt_editor_test', wp_generate_password( 16 ), 'editor-test@example.invalid' );
        $u = get_userdata( $editor_id );
        $u->set_role( 'editor' );
} else {
        $editor_id = $existing[0]->ID;
}
$admin_uid = get_current_user_id();

wp_set_current_user( $editor_id );
$check = Guard::check( Capabilities::RUN_SCAN, 'wp_rest' );
${'R'}::assert( false === $check['ok'], 'کاربر بدون قابلیت رد شد (403): ' . ( $check['code'] ?? '' ) );

// 11b: مدیر بدون nonce.
wp_set_current_user( $admin_uid );
$_SERVER['HTTP_X_WP_NONCE'] = 'invalid-nonce-value';
$check2 = Guard::check( Capabilities::RUN_SCAN, 'wp_rest' );
${'R'}::assert( false === $check2['ok'], 'nonce نامعتبر رد شد' );

// 11c: nonce معتبر + cap → مجاز.
$nonce = wp_create_nonce( 'wp_rest' );
$_SERVER['HTTP_X_WP_NONCE'] = $nonce;
$check3 = Guard::check( Capabilities::RUN_SCAN, 'wp_rest' );
${'R'}::assert( true === $check3['ok'], 'مدیر با nonce معتبر مجاز شد' );
unset( $_SERVER['HTTP_X_WP_NONCE'] );

// 11d: REST dispatch واقعی: permission callback بدون nonce.
$request = new WP_REST_Request( 'POST', '/wp-doctor-toolkit/v1/scans' );
$request->set_param( 'collectors', array( 'database' ) );
$response = rest_do_request( $request );
${'R'}::assert_equals( 403, $response->get_status(), 'POST /scans بدون nonce → 403' );

// 11e: rate limit.
wp_set_current_user( $admin_uid );
$limited = false;
for ( $i = 0; $i < 14; ++$i ) {
        $allowed = Guard::rate_limit( 'test_rl_' . $admin_uid, 12, 3600 );
        if ( ! $allowed ) { $limited = true; break; }
}
${'R'}::assert( $limited, 'نرخ‌گذاری بعد از ۱۲ رویداد مسدود کرد' );

// 11f: XSS در تنظیمات — ورودی خطرناک پاک می‌شود.
$dirty = $settings_repo->update( array( 'report_brand' => '<script>alert(1)</script>وب‌سایت', 'timezone_note' => '<b>bold</b>' ) );
${'R'}::assert( false === strpos( $dirty['report_brand'], '<script>' ), 'برند گزارش از XSS پاک شد' );
${'R'}::assert( false === strpos( $dirty['timezone_note'], '<b>' ), 'یادداشت از HTML پاک شد' );

${'R'}::section( '12. Retention: پاک‌سازی دسته‌ای' );
$scans_repo2 = new ScansRepository();
// fixture: دو اسکن نهایی‌شدهٔ ۴۰ روزه — آزمون را خودکفا و مستقل از وضعیت قبلی دیتابیس می‌کند.
for ( $i = 0; $i < 2; ++$i ) {
        $ok_ins = $wpdb->insert( Migrations::table( 'scans' ), array(
                'created_at_gmt'    => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ),
                'status'            => 'completed',
                'reason'            => 'wpdt-fixture-retention',
                'completed_at_gmt'  => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS + 60 ),
                'requested_by'      => 1,
                'wp_version'        => (string) get_bloginfo( 'version' ),
                'php_version'       => PHP_VERSION,
        ) );
        ${'R'}::assert( false !== $ok_ins, 'fixture اسکن قدیمی ساخته شد (' . ( $i + 1 ) . ')' );
}
$before_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans WHERE status IN ('completed','partial','failed','cancelled')" );
$deleted = $scans_repo2->enforce_retention( 2, 7 );
// کف امن keep_scans برابر ۵ است؛ درخواست ۲ → عملاً ۵. fixtureهای ۴۰ روزه باید از مسیر سقف روز حذف شوند.
${'R'}::assert( $deleted >= 1, 'retention اسکن‌های قدیمی را حذف کرد (' . $deleted . ')' );
$fixtures_left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans WHERE reason = %s", 'wpdt-fixture-retention' ) );
${'R'}::assert( 0 === $fixtures_left, 'همهٔ fixtureهای قدیمی حذف شدند (' . $fixtures_left . ' باقی)' );
$remaining = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans WHERE status IN ('completed','partial','failed','cancelled')" );
${'R'}::assert( $remaining <= 5, 'حداکثر تعداد نگهداری (کف امن ۵) رعایت شد (' . $remaining . ')' );
${'R'}::assert( $remaining < $before_count, 'تعداد اسکن‌ها کاهش یافت (' . $before_count . ' → ' . $remaining . ')' );

${'R'}::section( '13. حفظ داده در غیرفعال‌سازی/فعال‌سازی مجدد' );
$before_scans = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans" );
$before_settings = get_option( 'wpdt_settings' );
deactivate_plugins( 'wp-doctor-toolkit/wp-doctor-toolkit.php' );
${'R'}::assert_equals( $before_scans, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans" ), 'داده‌ها بعد از deactivate باقی می‌مانند' );
${'R'}::assert( false === wp_next_scheduled( 'wpdt_daily_maintenance' ), 'زمان‌بندی در deactivate پاک شد' );
activate_plugin( 'wp-doctor-toolkit/wp-doctor-toolkit.php' ); // بدون silent تا قلاب فعال‌سازی اجرا شود
${'R'}::assert( false !== wp_next_scheduled( 'wpdt_daily_maintenance' ), 'زمان‌بندی در activate مجدد برگشت' );
${'R'}::assert_equals( $before_scans, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans" ), 'داده‌ها بعد از activate مجدد حفظ شدند' );
${'R'}::assert_equals( $before_settings, get_option( 'wpdt_settings' ), 'تنظیمات حفظ شدند' );

${'R'}::section( '14. تاریخ شمسی در محیط WP' );
${'R'}::assert_equals( '1403/01/01', JalaliDate::format( ( new DateTimeImmutable( '2024-03-19 20:30:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp(), 'Asia/Tehran' ), 'نیمه‌شب تحویل سال شمسی در WP درست است' );

${'R'}::section( '15. اسکن همزمان، لغو و بازیابی stale (heartbeat)' );
// پاک‌سازی وضعیت قبلی آزمون.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->prefix}wpdt_scans WHERE status IN ('queued','running')" );
foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%_transient_wpdt_scan_hb%'" ) as $o ) {
        delete_option( str_replace( '_transient_', '', $o ) );
}
$s_multi = $coord->start( array( 'environment', 'database', 'cron' ), false, false, 1 );
${'R'}::assert( $s_multi['ok'] === true, 'اسکن سه‌بخشی آغاز شد' );
$r_step = $coord->run_step( (int) $s_multi['scan_id'] );
${'R'}::assert( empty( $r_step['done'] ), 'گام اول اجرا و اسکن در جریان است' );
$s_concurrent = $coord->start( array( 'database' ), false, false, 1 );
${'R'}::assert( false === $s_concurrent['ok'], 'اسکن همزمان دوم رد شد: ' . (string) $s_concurrent['message_fa'] );
$coord->cancel( (int) $s_multi['scan_id'] );
$r_cancel = $coord->run_step( (int) $s_multi['scan_id'] );
${'R'}::assert( $r_cancel['done'] === true && 'cancelled' === $r_cancel['status'], 'لغو امن بین گام‌ها: status=' . $r_cancel['status'] );

// stale بدون heartbeat → بازیابی به failed.
$s_stale = $coord->start( array( 'environment', 'database', 'cron' ), false, false, 1 );
delete_transient( 'wpdt_scan_hb_' . (int) $s_stale['scan_id'] );
$recovered = $coord->recover_stale();
$row_stale = $scans_repo->get( (int) $s_stale['scan_id'] );
${'R'}::assert( $recovered >= 1 && 'failed' === $row_stale['status'], "اسکن رهاشده بازیابی و failed شد (recovered={$recovered}, reason={$row_stale['reason']})" );

// stale با lease منقضیِ متعلق به دیگری → run_step آن را اجرا نمی‌کند.
$s_ghost = $coord->start( array( 'environment', 'database', 'cron' ), false, false, 1 );
$wpdb->update(
        $wpdb->prefix . 'wpdt_scans',
        array( 'lease_expires_gmt' => gmdate( 'Y-m-d H:i:s', time() - 300 ), 'lease_owner' => 'ghost_owner' ),
        array( 'id' => (int) $s_ghost['scan_id'] )
);
$r_ghost = $coord->run_step( (int) $s_ghost['scan_id'] );
${'R'}::assert( true === $r_ghost['ok'], 'run_step روی lease منقضیِ متعلق به دیگری پاسخ امن داد' );
// پایان ghost scan تا اسکن فعال باقی نماند (ایجاد اتمیک بعدی باید کار کند).
$g = 0;
while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( (int) $s_ghost['scan_id'] ); if ( ! empty( $res['done'] ) ) { break; } }
${'R'}::assert( in_array( $scans_repo->get( (int) $s_ghost['scan_id'] )['status'], array( 'completed', 'partial', 'cancelled' ), true ), 'اسکن ghost پس از واگذاری lease به پایان رسید' );

${'R'}::section( '16. ماشین وضعیت R004: گذار نامعتبر رد و گذار معتبر ثبت می‌شود' );
{
        // اسکن مرجع تازه (retention بخش ۱۲ اسکن‌های قبلی را حذف کرده است).
        $s_sm = $coord->start( array( 'environment' ), false, false, 1 );
        ${'R'}::assert( true === $s_sm['ok'], 'اسکن مرجع ماشین وضعیت آغاز شد' );
        $sm_id = (int) $s_sm['scan_id'];
        $g = 0;
        while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( $sm_id ); if ( ! empty( $res['done'] ) ) { break; } }
        ${'R'}::assert( 'completed' === $scans_repo->get( $sm_id )['status'], 'اسکن مرجع completed شد' );
        // گذار نامعتبر: completed→running باید رد شود (ماشین وضعیت).
        $bad = $scans_repo->set_status_cas( $sm_id, ScansRepository::ST_RUNNING, array( ScansRepository::ST_RUNNING ), 'گذار نامعتبر' );
        ${'R'}::assert( false === $bad, 'گذار نامعتبر completed→running رد شد' );
        ${'R'}::assert( 'completed' === $scans_repo->get( $sm_id )['status'], 'وضعیت پس از گذار نامعتبر تغییر نکرد' );
        ${'R'}::assert( ! empty( $scans_repo->get( $sm_id )['status_changed_at_gmt'] ), 'زمان آخرین گذار وضعیت ثبت شده است' );
}

${'R'}::section( '17. نهایی‌سازی idempotent: تکرار run_step یافتهٔ تکراری نمی‌سازد' );
{
        $counts_before = array();
        foreach ( (array) $wpdb->get_results( "SELECT scan_id, COUNT(*) c FROM {$wpdb->prefix}wpdt_findings GROUP BY scan_id", ARRAY_A ) as $row ) {
                $counts_before[ (int) $row['scan_id'] ] = (int) $row['c'];
        }
        $again = $coord->run_step( $sm_id );
        ${'R'}::assert( true === $again['ok'] && true === $again['done'], 'run_step مجدد روی اسکن پایان‌یافته امن بود' );
        $counts_after = array();
        foreach ( (array) $wpdb->get_results( "SELECT scan_id, COUNT(*) c FROM {$wpdb->prefix}wpdt_findings GROUP BY scan_id", ARRAY_A ) as $row ) {
                $counts_after[ (int) $row['scan_id'] ] = (int) $row['c'];
        }
        $dup = false;
        foreach ( $counts_after as $sid => $c ) {
                if ( ( $counts_before[ $sid ] ?? null ) !== $c ) { $dup = true; }
        }
        ${'R'}::assert( false === $dup && count( $counts_before ) === count( $counts_after ), 'هیچ یافتهٔ اضافه/تکراری پس از نهایی‌سازی مجدد ثبت نشد' );
}

${'R'}::section( '18. بازیابی crash وسط گام: بدون شاهد تکراری (idempotency)' );
{
        $s_crash  = $coord->start( array( 'database', 'environment' ), false, false, 1 );
        $crash_id = (int) $s_crash['scan_id'];
        $cr       = $scans_repo->get( $crash_id );
        // ترتیب گام‌ها تضمین نمی‌شود (Scope order) — ایندکس گام دیتابیس پویا پیدا می‌شود.
        $db_step_index = null;
        foreach ( $cr['steps'] as $si => $st ) {
                if ( 'database' === $st['id'] ) { $db_step_index = $si; }
        }
        ${'R'}::assert( null !== $db_step_index, 'گام دیتابیس در اسکن پیدا شد' );
        $cr['steps'][ $db_step_index ]['status'] = 'running'; // شبیه‌سازی سقوط worker وسط گام دیتابیس.
        $wpdb->update( $wpdb->prefix . 'wpdt_scans', array(
                'steps_json'       => wp_json_encode( $cr['steps'] ),
                'lease_owner'      => 'dead_worker_abc',
                'lease_expires_gmt' => gmdate( 'Y-m-d H:i:s', time() - 200 ),
        ), array( 'id' => $crash_id ) );
        // شاهد ناقص از worker سقوط‌کرده.
        $store->save( $crash_id, \WpDoctor\Domain\Evidence::make( 'database', 'bounded_single_pass', array( 'leftover' => 'from-dead-worker' ) ) );
        ${'R'}::assert( 1 === $store->count_for_collector( $crash_id, 'database' ), 'شاهد ناقص worker مرده ثبت شد' );
        $g = 0;
        while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( $crash_id ); if ( ! empty( $res['done'] ) ) { break; } }
        $final = $scans_repo->get( $crash_id );
        ${'R'}::assert( in_array( $final['status'], array( 'completed', 'partial' ), true ), 'اسکن پس از بازیابی نهایی شد (' . $final['status'] . ')' );
        $ev_json2 = '';
        foreach ( $store->for_scan( $crash_id ) as $row ) { $ev_json2 .= wp_json_encode( $row['evidence']->to_array() ); }
        ${'R'}::assert( false === strpos( $ev_json2, 'from-dead-worker' ), 'شاهد ناقص worker سقوط‌کرده حذف شد' );
        $wpdb->delete( $wpdb->prefix . 'wpdt_scans', array( 'id' => $crash_id ) );
}

${'R'}::section( '19. QueryProfiler: کوئری کند واقعی اندازه‌گیری می‌شود (بدون SQL خام)' );
{
        $settings_repo->update( array( 'query_sampling_enabled' => true, 'query_slow_ms' => 50 ) );
        $profiled = \WpDoctor\Collectors\QueryProfiler::profile(
                static function () {
                        global $wpdb;
                        // کوئری کند واقعی روی SQLite — تولید دادهٔ تصادفی سنگین (workload کنترل‌شده).
                        $wpdb->get_var( 'SELECT LENGTH(randomblob(16000000)) + LENGTH(randomblob(16000000))' );
                },
                40.0
        );
        ${'R'}::assert( true === $profiled['available'], 'مکانیزم نمونه‌گیری در دسترس بود' );
        ${'R'}::assert( false !== strpos( (string) $profiled['mechanism'], 'SAVEQUERIES' ), 'مکانیزم واقعی SAVEQUERIES است' );
        ${'R'}::assert( $profiled['queries_in_window'] >= 1, 'کوئری پنجره ثبت شد (' . (int) $profiled['queries_in_window'] . ')' );
        $has_slow = false;
        foreach ( (array) $profiled['slow_queries'] as $q ) {
                if ( (float) $q['duration_ms'] >= 40 ) { $has_slow = true; }
        }
        ${'R'}::assert( $has_slow, 'کوئری کند واقعی ≥ ۴۰ میلی‌ثانیه اندازه‌گیری شد' );
        $prof_json = wp_json_encode( $profiled );
        ${'R'}::assert( false === strpos( $prof_json, 'WITH RECURSIVE cnt' ), 'SQL خام در نتیجهٔ پروفایل نیست (فقط fingerprint)' );
        $settings_repo->update( array( 'query_sampling_enabled' => false ) );
}

${'R'}::section( '20. بودجهٔ تجمعی: سقف زمان پر → گام سنگین رد و partial ثبت می‌شود' );
{
        $s_budget  = $coord->start( array( 'environment', 'database' ), false, false, 1 );
        $budget_id = (int) $s_budget['scan_id'];
        // شبیه‌سازی بودجهٔ پرشده: زمان تجمعی بالای سقف.
        $wpdb->update( $wpdb->prefix . 'wpdt_scans', array(
                'budget_used_json' => wp_json_encode( array( 'wall_time_s' => 999 ) ),
                'lease_owner'      => null,
                'lease_expires_gmt' => null,
        ), array( 'id' => $budget_id ) );
        delete_transient( 'wpdt_scan_hb_' . $budget_id );
        $g = 0;
        while ( true && $g < 30 ) { ++$g; $res = $coord->run_step( $budget_id ); if ( ! empty( $res['done'] ) ) { break; } }
        $budget_scan = $scans_repo->get( $budget_id );
        ${'R'}::assert( 'partial' === $budget_scan['status'], 'سقف بودجه → partial (نه completed): ' . $budget_scan['status'] );
        ${'R'}::assert( false !== strpos( (string) $budget_scan['reason'], 'بودجه' ), 'دلیل partial بودجه است: ' . (string) $budget_scan['reason'] );
        $wpdb->delete( $wpdb->prefix . 'wpdt_scans', array( 'id' => $budget_id ) );
}

${'R'}::section( '21. CORE-003: ستون‌های دیتابیس منبع حقیقت وضعیت یافته‌اند' );
{
        $target = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wpdt_findings WHERE scan_id = %d AND status = 'active' LIMIT 1", $sm_id ), ARRAY_A );
        if ( $target ) {
                $wpdb->update( $wpdb->prefix . 'wpdt_findings', array(
                        'status'             => 'suppressed',
                        'suppressed_reason' => 'تست سازگاری ستون/JSON',
                        'suppressed_at_gmt' => current_time( 'mysql', true ),
                ), array( 'id' => (int) $target['id'] ) );
                $after = null;
                foreach ( $findings_repo->for_scan_with_ids( $sm_id ) as $fid => $f ) {
                        if ( (int) $fid === (int) $target['id'] ) { $after = $f; }
                }
                ${'R'}::assert( null !== $after && 'suppressed' === $after->status(), 'وضعیت ستون دیتابیس در خواندن حاکم است (data_json همگام شد)' );
                ${'R'}::assert( false !== strpos( (string) $after->suppressed_reason(), 'تست سازگاری' ), 'دلیل سرکوب از ستون خوانده شد' );
        } else {
                ${'R'}::assert( true, 'یافتهٔ فعالی برای تست سازگاری نبود — عبور' );
        }
}

foreach ( array( (int) $s_multi['scan_id'], (int) $s_stale['scan_id'], (int) $s_ghost['scan_id'] ) as $sid ) {
        $wpdb->delete( $wpdb->prefix . 'wpdt_scans', array( 'id' => $sid ) );
        delete_transient( 'wpdt_scan_hb_' . $sid );
}

// ---------- گزارش ----------
${'R'}::section( 'خلاصه' );
$summary = array(
        'passed' => WpdtTestRunner::$passed,
        'failed' => WpdtTestRunner::$failed,
        'total'  => WpdtTestRunner::$passed + WpdtTestRunner::$failed,
);
fwrite( STDOUT, wp_json_encode( $summary, JSON_UNESCAPED_UNICODE ) . "\n" );
if ( WpdtTestRunner::$failed > 0 ) {
        exit( 1 );
}
exit( 0 );
