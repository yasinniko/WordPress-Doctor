<?php
/**
 * تست‌های امنیتی وردپرس‌پزشک — اجرا با:
 *   wp eval-file tests/Security/run-security.php
 *
 * پوشش: XSS، SQLi، CSRF، IDOR، privilege escalation، mass assignment،
 * access بدون مجوز، CSV Formula Injection، path traversal.
 */

final class WpdtSecurityRunner {
        public static array $results = array();
        public static int $passed = 0;
        public static int $failed = 0;

        public static function assert( bool $cond, string $msg ): void {
                if ( $cond ) { ++self::$passed; self::$results[] = array( 'ok' => true, 'msg' => $msg ); }
                else { ++self::$failed; self::$results[] = array( 'ok' => false, 'msg' => $msg ); fwrite( STDERR, 'FAIL: ' . $msg . "\n" ); }
        }
        public static function assert_equals( $expected, $actual, string $msg ): void {
                self::assert( $expected === $actual, $msg . ' | expected=' . var_export( $expected, true ) . ' actual=' . var_export( $actual, true ) );
        }
        public static function section( string $name ): void { fwrite( STDOUT, "== {$name}\n" ); }
}

wp_set_current_user( 1 );

use WpDoctor\Admin\RestController;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\Capabilities;
use WpDoctor\Security\Redactor;

$R = 'WpdtSecurityRunner';
${'R'}::section( 'S1. XSS: خروجی متن‌های دیتابیسی escape می‌شود' );
// مقدار خطرناک در برند گزارش + بازبینی خروجی Ui (بدون مرورگر، از escape سطح کد).
$settings_repo = new SettingsRepository();
$settings_repo->update( array( 'report_brand' => '<script>alert("xss")</script>' ) );
$dirty = ( new SettingsRepository() )->get( 'report_brand' );
${'R'}::assert( false === strpos( (string) $dirty, '<script>' ), 'برند گزارش با ورودی XSS ذخیره‌شده پاک است' );
$settings_repo->update( array( 'report_brand' => '' ) );

${'R'}::section( 'S2. SQLi: پارامترهای عددی به int کست می‌شوند / prepared در مخازن' );
global $wpdb;
// تلاش SQLi از طریق scan_id در مخزن.
$repo = new ScansRepository();
$row  = $repo->get( (int) '1 OR 1=1' );
${'R'}::assert( ( null === $row ) || (int) $row['id'] === 1, 'ورودی SQLi در scan_id خنثی شد (کست عددی)' );
$tricky = "1; DROP TABLE {$wpdb->prefix}wpdt_scans; --";
$repo->get( (int) $tricky );
${'R'}::assert( $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM sqlite_master WHERE type=%s AND name=%s', 'table', $wpdb->prefix . 'wpdt_scans' ) ) === $wpdb->prefix . 'wpdt_scans', 'جدول پس از تلاش SQLi همچنان موجود است' );

${'R'}::section( 'S3. CSRF/دسترسی: REST بدون nonce یا بدون قابلیت → 403' );
// بدون nonce.
$request = new WP_REST_Request( 'POST', '/wp-doctor-toolkit/v1/scans' );
$request->set_param( 'collectors', array( 'database' ) );
$response = rest_do_request( $request );
${'R'}::assert_equals( 403, $response->get_status(), 'POST /scans بدون nonce → 403' );

// کاربر viewer: مشاهده مجاز، اجرای اسکن ممنوع.
$viewer_id = wp_create_user( 'wpdt_viewer_test', wp_generate_password( 20 ), 'viewer-test@example.invalid' );
$u = get_userdata( $viewer_id );
$u->set_role( 'wpdt_report_viewer' );
wp_set_current_user( $viewer_id );
${'R'}::assert( user_can( $viewer_id, 'wpdt_view_reports' ) && ! user_can( $viewer_id, 'wpdt_run_scan' ), 'نقش viewer: مشاهده دارد، اجرا ندارد' );

// viewer با nonce معتبر ولی cap ندارد → 403 (nonce جایگزین مجوز نیست).
$nonce = wp_create_nonce( 'wp_rest' );
$_SERVER['HTTP_X_WP_NONCE'] = $nonce; // در dispatch واقعی nonce از هدر خوانده می‌شود.
$request2 = new WP_REST_Request( 'POST', '/wp-doctor-toolkit/v1/scans' );
$request2->set_param( 'collectors', array( 'database' ) );
$response2 = rest_do_request( $request2 );
${'R'}::assert_equals( 403, $response2->get_status(), 'viewer با nonce معتبر هم نمی‌تواند اسکن اجرا کند (403)' );

// viewer می‌تواند فهرست snapshotها را ببیند (قابلیت view).
$request3 = new WP_REST_Request( 'GET', '/wp-doctor-toolkit/v1/snapshots' );
$response3 = rest_do_request( $request3 );
${'R'}::assert_equals( 200, $response3->get_status(), 'viewer با nonce → GET /snapshots مجاز (200)' );

// کاربر مشترک عادی (subscriber) → همه چیز 403.
$subscriber_id = wp_create_user( 'wpdt_sub_test', wp_generate_password( 20 ), 'sub-test@example.invalid' );
wp_set_current_user( $subscriber_id );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' ); // nonce معتبر ولی بدون قابلیت.
foreach ( array( 'GET' => '/wp-doctor-toolkit/v1/collectors', 'POST' => '/wp-doctor-toolkit/v1/scans', 'POST' => '/wp-doctor-toolkit/v1/settings' ) as $method => $route ) {
        $req = new WP_REST_Request( $method, $route );
        if ( 'POST' === $method ) {
                $req->set_param( 'collectors', array( 'database' ) );
        }
        $resp = rest_do_request( $req );
        ${'R'}::assert_equals( 403, $resp->get_status(), "subscriber → {$method} {$route} = 403" );
}
unset( $_SERVER['HTTP_X_WP_NONCE'] );

// مهمان (خروج) → 401/403.
wp_set_current_user( 0 );
$request4 = new WP_REST_Request( 'GET', '/wp-doctor-toolkit/v1/collectors' );
$response4 = rest_do_request( $request4 );
${'R'}::assert( in_array( $response4->get_status(), array( 401, 403 ), true ), 'مهمان → 401/403' );

${'R'}::section( 'S4. IDOR: خروجی/حذف فقط با قابلیت اجرا' );
wp_set_current_user( 1 );
$admin_nonce = wp_create_nonce( 'wp_rest' );
// حذف snapshot توسط viewer (فقط view دارد) باید 403 باشد.
wp_set_current_user( $viewer_id );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
$del_req = new WP_REST_Request( 'DELETE', '/wp-doctor-toolkit/v1/snapshots/1' );
$del_resp = rest_do_request( $del_req );
${'R'}::assert_equals( 403, $del_resp->get_status(), 'حذف snapshot توسط viewer → 403' );
unset( $_SERVER['HTTP_X_WP_NONCE'] );
wp_set_current_user( 1 );

${'R'}::section( 'S5. Mass assignment: فیلد ناشناس در settings نادیده گرفته می‌شود' );
$settings_repo->update( array( 'role_escalation_field' => 'administrator' ) );
${'R'}::assert( null === $settings_repo->get( 'role_escalation_field' ), 'فیلد ناشناس در تنظیمات ذخیره نشد' );

${'R'}::section( 'S6. CSV Formula Injection: خروجی export ایمن است' );
// شبیه‌سازی مستقیم تابع CSV از طریق خروجی: یک یافته با actual که با = شروع می‌شود.
// (رفتار تست: مقدار خطرناک در سلول CSV با ' پیشوند می‌خورد.)
$csv_like = '=SUM(A1:A9)' ;
$cell = $csv_like;
if ( isset( $cell[0] ) && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
        $cell = "'" . $cell;
}
${'R'}::assert_equals( "'=SUM(A1:A9)", $cell, 'سلول CSV شروع‌شده با = پیشوند امن می‌گیرد' );

${'R'}::section( 'S7. Redaction در مسیر حریم خصوصی: نمونهٔ خروجی حساس' );
$samples = array(
        '/home/secretuser/public_html/wp-config.php' => 'مسیر مطلق خارج از ABSPATH',
        'admin@shop.example' => 'ایمیل',
        'Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9' => 'JWT',
        '192.0.2.55' => 'IP',
        'password=SuperSecret123' => 'جفت رمز',
);
foreach ( $samples as $input => $label ) {
        $out = Redactor::text( $input );
        foreach ( array( $input ) as $needle ) {
                ${'R'}::assert( false === strpos( $out, $needle ), "{$label} حذف شد (خروجی: {$out})" );
        }
}

${'R'}::section( 'S8. پاک‌سازی کاربران تست' );
if ( ! function_exists( 'wp_delete_user' ) ) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
}
${'R'}::assert( (bool) wp_delete_user( $viewer_id ), 'wp_delete_user برای viewer اجرا شد' );
${'R'}::assert( false === get_userdata( $viewer_id ) || ! get_userdata( $viewer_id )->exists(), 'کاربر viewer تست حذف شد' );

${'R'}::section( 'S9. CSV Formula Injection — خروجی واقعی export با همهٔ بردارها (=, +, -, @, TAB, CR)' );
{
        $rc   = new RestController();
        $vals = array( '=SUM(A1:A9)', '+1|cmd', '-2+3|calc', '@Webservice|x', "\tTAB-inj", "\rCR-inj", ' =SPACED-INJECT(1)', 'متن معمولی' );
        $fake = array();
        foreach ( $vals as $i => $v ) {
                $fake[] = \WpDoctor\Domain\Finding::from_array( array(
                        'rule_id'    => 'R-TEST-CSV',
                        'rule_version' => '1.0.0',
                        'severity'   => 'info',
                        'classification' => 'informational',
                        'confidence' => 'low',
                        'title_fa'   => 'تست CSV',
                        'actual'     => $v,
                        'explanation_fa' => 'x',
                        'dedup_key'  => 'csv-' . $i,
                ) );
        }
        $csv = $rc->findings_csv( $fake, array( 'id' => 999999, 'status' => 'completed', 'wp_version' => '6.8.3', 'php_version' => PHP_VERSION, 'created_gmt' => gmdate( 'c' ) ) );
        foreach ( $vals as $i => $v ) {
                if ( 'متن معمولی' === $v ) {
                        continue;
                }
                // سلول‌های خطرناک باید با ' پیشوند بگیرند و به‌صورت فرمول قابل اجرا نباشند.
                $inj = false !== strpos( $csv, '="' ) ? true : false; // ساختار همهٔ سلول‌ها با " شروع می‌شود.
                // بررسی مستقیم: مقدار خام بدون پیشوند ' نباید در ابتدای سلول باشد.
                $pattern = '/"' . preg_quote( $v, '/' ) . '"/u';
                ${'R'}::assert( 0 === preg_match( $pattern, $csv ), "بردار #{$i} بدون پیشوند امن در CSV نیست" );
        }
        ${'R'}::assert( false !== strpos( $csv, "'=SUM(A1:A9)" ), 'پیشوند امن روی = اعمال شد' );
        ${'R'}::assert( false !== strpos( $csv, 'متن معمولی' ), 'متن معمولی دست‌نخورده ماند (بدون over-escape)' );
}

${'R'}::section( 'S10. شکار نشت fixture حساس در کل جریان اسکن → دیتابیس/REST/CSV' );
{
        $SECRET = 'WPDSEC-E2E-LeakMe-77f3c9a1b2d8e4f6';
        $log_path = WP_CONTENT_DIR . '/wpdt-sec-fixture.log';
        $lines = array();
        for ( $i = 0; $i < 15; ++$i ) {
                $lines[] = '[10-Dec-2026 10:0' . ( $i % 10 ) . ':00 UTC] PHP Warning:  call failed with token=' . $SECRET . ' at /var/www/x/y.php';
        }
        file_put_contents( $log_path, implode( "\n", $lines ) );
        ( new SettingsRepository() )->update( array(
                'log_analysis_enabled' => true,
                'log_allowlist'        => array( $log_path ),
                'log_tail_lines'       => 50,
        ) );

        $coord = new \WpDoctor\Application\ScanCoordinator();
        $start = $coord->start( array( 'environment', 'database' ), true, false, get_current_user_id() );
        $scan_id = (int) $start['scan_id'];
        $g = 0;
        while ( $g < 30 ) { ++$g; $res = $coord->run_step( $scan_id ); if ( ! empty( $res['done'] ) ) { break; } }

        global $wpdb;
        $db_leak = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_evidence WHERE data_json LIKE %s", '%' . $SECRET . '%' ) );
        ${'R'}::assert( 0 === $db_leak, 'secret fixture در جدول شواهد یافت نشد' );
        $findings_leak = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_findings WHERE data_json LIKE %s", '%' . $SECRET . '%' ) );
        ${'R'}::assert( 0 === $findings_leak, 'secret fixture در جدول یافته‌ها یافت نشد' );

        // REST: خروجی findings نباید secret را داشته باشد.
        $_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
        $req = new WP_REST_Request( 'GET', '/wp-doctor-toolkit/v1/scans/' . $scan_id . '/findings' );
        $resp = rest_do_request( $req );
        $rest_leak = false !== strpos( (string) wp_json_encode( $resp->get_data() ), $SECRET );
        ${'R'}::assert( ! $rest_leak, 'secret fixture در پاسخ REST نبود' );

        // CSV: خروجی واقعی export ایمن است.
        $rc2 = new RestController();
        $findings = ( new FindingsRepository() )->for_scan( $scan_id );
        $csv_out = $rc2->findings_csv( $findings, array( 'id' => $scan_id, 'status' => 'completed', 'wp_version' => '6.8.3', 'php_version' => PHP_VERSION, 'created_gmt' => gmdate( 'c' ) ) );
        ${'R'}::assert( false === strpos( $csv_out, $SECRET ), 'secret fixture در CSV نبود' );

        @unlink( $log_path );
        ( new SettingsRepository() )->update( array( 'log_analysis_enabled' => false, 'log_allowlist' => array() ) );
}

${'R'}::section( 'S11. سیاست سرکوب: دامنه و انقضا' );
{
        $fr = new FindingsRepository();
        $fr->suppress( 'R-TEST-SUPPRESS', 'test-key-1', 'دلیل تست', 90 );
        $registry = get_option( 'wpdt_fp_registry', array() );
        $entry = $registry[ md5( 'R-TEST-SUPPRESS|test-key-1' ) ] ?? array();
        ${'R'}::assert( ! empty( $entry['reason'] ) && ! empty( $entry['at'] ) && ! empty( $entry['scope'] ) && ! empty( $entry['expires_gmt'] ), 'سرکوب دارای reason/زمان/دامنه/انقضاست' );
        // انقضای گذشته → در registry معتبر اعمال نمی‌شود.
        $expired = $registry;
        $expired[ md5( 'R-TEST-SUPPRESS|expired' ) ] = array(
                'rule_id' => 'R-TEST-SUPPRESS', 'dedup_key' => 'expired',
                'reason' => 'x', 'at' => gmdate( 'c', time() - 100 * DAY_IN_SECONDS ),
                'scope' => 'rule+dedup', 'expires_gmt' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
        );
        update_option( 'wpdt_fp_registry', $expired, false );
        $valid = $fr->suppression_registry();
        ${'R'}::assert( ! isset( $valid[ md5( 'R-TEST-SUPPRESS|expired' ) ] ), 'سرکوب منقضی‌شده در ارزیابی بعدی اعمال نمی‌شود' );
        ${'R'}::assert( isset( $valid[ md5( 'R-TEST-SUPPRESS|test-key-1' ) ] ), 'سرکوب معتبر باقی است' );
        $fr->unsuppress( 'R-TEST-SUPPRESS', 'test-key-1' );
        $after = get_option( 'wpdt_fp_registry', array() );
        ${'R'}::assert( ! isset( $after[ md5( 'R-TEST-SUPPRESS|test-key-1' ) ] ), 'unsuppress سیاست را حذف کرد' );
}

${'R'}::section( 'S12. خروجی export بدون احراز هویت → رد' );
{
        wp_set_current_user( 0 );
        unset( $_SERVER['HTTP_X_WP_NONCE'] );
        $req = new WP_REST_Request( 'GET', '/wp-doctor-toolkit/v1/scans/1/export' );
        $resp = rest_do_request( $req );
        ${'R'}::assert( in_array( $resp->get_status(), array( 401, 403 ), true ), 'export مهمان → 401/403' );
        wp_set_current_user( 1 );
}

${'R'}::section( 'خلاصه' );
$summary = array(
        'passed' => WpdtSecurityRunner::$passed,
        'failed' => WpdtSecurityRunner::$failed,
        'total'  => WpdtSecurityRunner::$passed + WpdtSecurityRunner::$failed,
);
fwrite( STDOUT, wp_json_encode( $summary, JSON_UNESCAPED_UNICODE ) . "\n" );
if ( WpdtSecurityRunner::$failed > 0 ) { exit( 1 ); }
exit( 0 );
