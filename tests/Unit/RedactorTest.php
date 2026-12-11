<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Security\Redactor;

/**
 * تست Redactor — WPD-SEC-001 (R004).
 * پوشش: Authorization/Bearer/Basic/JWT، کوکی چندمقداری، session id،
 * رمز با فاصله/کوتیشن/escaped، OAuth، JSON تو‌در‌تو، کلید حساس آرایه،
 * IPv4/IPv6 فشرده، UTF-8 نامعتبر، ورودی بسیار بزرگ، multiline،
 * نام‌فایل حساس، عدم over-redaction، و «شکار نشت» با fixture ردیابی‌شده.
 */
final class RedactorTest extends TestCase {

        /** شناسهٔ ردیابی fixture — خودش داده حساس نیست. */
        private const TRACKER = 'WPDSEC-FIXTURE';

        /** مقدار رمز مصنوعی برای شکار نشت. */
        private const SECRET_VALUE = 'LeakMe-9f1c7a4b2e8d5a6f';

        // ---------------- مسیر ----------------

        public function test_path_redaction_inside_abspath(): void {
                $out = Redactor::redact_path( '/tmp/wp-fake-ABSPATH/wp-content/debug.log', '/tmp/wp-fake-ABSPATH/' );
                $this->assertSame( '/wp-content/debug.log', $out );
        }

        public function test_path_redaction_outside_abspath(): void {
                $out = Redactor::redact_path( '/var/www/mysite/wp-content/debug.log', '/tmp/wp-fake-ABSPATH/' );
                $this->assertStringNotContainsString( '/var/www/mysite', $out );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_PATH, $out );
        }

        /** نام فایل حساس (کلید/پیکربندی) هرگز افشا نمی‌شود — حتی خارج از ریشه. */
        public function test_sensitive_filenames_never_revealed(): void {
                foreach ( array( '/etc/ssh/id_rsa', '/var/www/site/.env', '/srv/wp-config.php', '/keys/cert.pem', '/home/x/backup.p12' ) as $path ) {
                        $out = Redactor::redact_path( $path, '/tmp/wp-fake-ABSPATH/' );
                        $this->assertSame( Redactor::PLACEHOLDER_PATH, $out, "path {$path} leaked: {$out}" );
                }
        }

        // ---------------- هدر Authorization ----------------

        public function test_authorization_bearer_redacted(): void {
                // توکن کوتاه که pass عمومی base64 آن را نمی‌گیرد.
                $out = Redactor::text( 'Authorization: Bearer YWRtaW46cGFzcw==' );
                $this->assertStringNotContainsString( 'YWRtaW46cGFzcw==', $out );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_SECRET, $out );
        }

        public function test_authorization_basic_redacted(): void {
                $out = Redactor::text( "Authorization: Basic dXNlcjpwYXNzd29yZA==\r\nHost: example.test" );
                $this->assertStringNotContainsString( 'dXNlcjpwYXNzd29yZA==', $out );
                $this->assertStringContainsString( 'Host: example.test', $out );
        }

        public function test_proxy_authorization_redacted(): void {
                $out = Redactor::text( 'Proxy-Authorization: Bearer abc123' );
                $this->assertStringNotContainsString( 'abc123', $out );
        }

        public function test_jwt_token_redacted(): void {
                $jwt = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.SflKxwRJSMeKKF2QT4fwpMeJf36POk6yJVadQssw5c';
                $out = Redactor::text( 'مقدار توکن: ' . $jwt );
                $this->assertStringNotContainsString( $jwt, $out );
                $this->assertStringNotContainsString( 'eyJhbGciOiJIUzI1NiI', $out );
        }

        // ---------------- رمزها ----------------

        public function test_password_assignment_redacted(): void {
                $out = Redactor::text( "define('DB_PASSWORD', 'MyS3cretPa55');" );
                $this->assertStringNotContainsString( 'MyS3cretPa55', $out );
        }

        public function test_password_with_spaces_and_quotes_redacted(): void {
                $out = Redactor::text( "password = 'my secret pass word'" );
                $this->assertStringNotContainsString( 'my secret pass word', $out );
                $this->assertStringNotContainsString( 'secret pass', $out );
        }

        public function test_password_with_spaces_double_quotes_redacted(): void {
                $out = Redactor::text( 'db_password: "P@ss w0rd with spaces"' );
                $this->assertStringNotContainsString( 'P@ss w0rd', $out );
        }

        public function test_escaped_password_in_json_redacted(): void {
                $json = '{"user":"admin","password":"pa\\"ss\\u0041word"}';
                $out  = Redactor::text( $json );
                $this->assertStringNotContainsString( 'pa\"ss', $out );
        }

        public function test_oauth_credentials_redacted(): void {
                $out = Redactor::text( 'client_secret=ovXYZ987654321&oauth_token=short' );
                $this->assertStringNotContainsString( 'ovXYZ987654321', $out );
        }

        public function test_secret_in_pretty_json_redacted(): void {
                $json = "{\n  \"api_key\": \"WpdFixtureSecretAlpha12345678901234\",\n  \"plan\": \"pro\"\n}";
                $out  = Redactor::text( $json );
                $this->assertStringNotContainsString( 'WpdFixtureSecret', $out );
                $this->assertStringContainsString( 'pro', $out );
        }

        public function test_truncated_secret_value_still_redacted(): void {
                // مقدار ناقص/بریده‌شده هم پاک‌سازی می‌شود.
                $out = Redactor::text( 'api_key=Ab3dF6gH9jK' );
                $this->assertStringNotContainsString( 'Ab3dF6gH9jK', $out );
        }

        // ---------------- کوکی و نشست ----------------

        public function test_cookie_multi_value_redacted(): void {
                $out = Redactor::text( 'Cookie: wp_settings=1; wordpress_test_cookie=Cookie%20Value; PHPSESSID=abc123def456' );
                $this->assertStringNotContainsString( 'abc123def456', $out );
                $this->assertStringNotContainsString( 'Cookie%20Value', $out );
                $this->assertStringNotContainsString( 'wp_settings=1', $out );
        }

        public function test_set_cookie_line_redacted(): void {
                $out = Redactor::text( 'Set-Cookie: wordpress_logged_in_a1b2c3=admin%7Csession; Path=/' );
                $this->assertStringNotContainsString( 'admin%7Csession', $out );
        }

        public function test_session_identifier_redacted(): void {
                $out = Redactor::text( 'session_id: 4f8a9b2c7d1e6f3a' );
                $this->assertStringNotContainsString( '4f8a9b2c7d1e6f3a', $out );
        }

        // ---------------- توکن‌ها، ایمیل، IP ----------------

        public function test_long_hex_token_redacted(): void {
                $token = str_repeat( 'a1', 16 );
                $out   = Redactor::text( 'token=' . $token );
                $this->assertStringNotContainsString( $token, $out );
        }

        public function test_base64ish_token_redacted(): void {
                $token = base64_encode( 'secret-value-here-123456' );
                $out   = Redactor::text( 'Authorization: Bearer ' . $token );
                $this->assertStringNotContainsString( $token, $out );
        }

        public function test_email_redacted(): void {
                $this->assertStringNotContainsString( 'user@example.com', Redactor::text( 'خطای کاربر user@example.com ثبت شد' ) );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_EMAIL, Redactor::text( 'user@example.com' ) );
        }

        public function test_ipv4_redacted(): void {
                $out = Redactor::text( 'درخواست از 192.168.1.44 دریافت شد' );
                $this->assertStringNotContainsString( '192.168.1.44', $out );
        }

        public function test_ipv6_full_form_redacted(): void {
                $out = Redactor::text( 'اتصال از 2001:0db8:85a3:0000:0000:8a2e:0370:7334 انجام شد' );
                $this->assertStringNotContainsString( '2001', $out );
        }

        public function test_ipv6_compressed_forms_redacted(): void {
                $this->assertStringNotContainsString( '::1', Redactor::text( 'loopback از ::1 آمد' ) );
                $this->assertStringNotContainsString( '2001:db8::1', Redactor::text( '2001:db8::1 شناسایی شد' ) );
        }

        public function test_time_like_pattern_not_redacted_as_ip(): void {
                // ساعت شبیه IP/IPv6 نیست — نباید <ip> شود (عدم over-redaction).
                $out = Redactor::text( 'اجرای کار در ساعت 12:34:56 انجام شد' );
                $this->assertStringNotContainsString( Redactor::PLACEHOLDER_IP, $out );
        }

        // ---------------- متن فارسی و URL ----------------

        public function test_iranian_mobile_redacted(): void {
                $out = Redactor::text( 'تماس: 09121234567' );
                $this->assertStringNotContainsString( '09121234567', $out );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_PHONE, $out );
        }

        public function test_url_sensitive_params_redacted(): void {
                $out = Redactor::text( 'https://example.test/reset?token=abc123def&user=5' );
                $this->assertStringNotContainsString( 'abc123def', $out );
        }

        /** رشته‌های معمولی دست‌نخورده می‌مانند (بدون over-redaction). */
        public function test_normal_text_untouched(): void {
                $this->assertSame( 'خطای معمولی در wp-includes', Redactor::text( 'خطای معمولی در wp-includes' ) );
        }

        public function test_normal_multi_word_text_untouched(): void {
                $this->assertSame( 'وضعیت php در 2026-12-11 بررسی شد', Redactor::text( 'وضعیت php در 2026-12-11 بررسی شد' ) );
        }

        // ---------------- آرایه‌ها ----------------

        public function test_array_walk_redacts_recursively(): void {
                $in = array(
                        'msg'     => 'کاربر admin@example.com خطا داد',
                        'nested'  => array( 'token' => 'abcdef0123456789abcdef' ),
                        'count'   => 42,
                        'flag'    => true,
                );
                $out = Redactor::array_walk( $in );
                $this->assertStringNotContainsString( 'admin@example.com', (string) $out['msg'] );
                $this->assertStringNotContainsString( 'abcdef0123456789', (string) wp_json_encode( $out['nested'] ) );
                $this->assertSame( 42, $out['count'] );
                $this->assertTrue( $out['flag'] );
        }

        /** کلید حساس آرایه → مقدار کامل ساختاری redact می‌شود (نه regex). */
        public function test_sensitive_array_keys_fully_redacted(): void {
                $in = array(
                        'password'        => 'plain text without any pattern',
                        'user_pass'       => 12345,
                        'nested'          => array(
                                'api_key'   => 'not so random value',
                                'sessionid' => array( 'deep' => 'still secret' ),
                        ),
                        'regular_key'     => 'این متن معمولی است',
                );
                $out = Redactor::array_walk( $in );
                $this->assertSame( Redactor::PLACEHOLDER_SECRET, $out['password'] );
                $this->assertSame( Redactor::PLACEHOLDER_SECRET, $out['user_pass'] );
                $this->assertSame( Redactor::PLACEHOLDER_SECRET, $out['nested']['api_key'] );
                $this->assertSame( array( Redactor::PLACEHOLDER_SECRET ), $out['nested']['sessionid'] );
                $this->assertSame( 'این متن معمولی است', $out['regular_key'] );
        }

        public function test_deeply_nested_array_bounded(): void {
                $deep = 'seed';
                for ( $i = 0; $i < 60; $i++ ) {
                        $deep = array( 'level' => $deep );
                }
                $out = Redactor::array_walk( $deep );
                // عمق بیش از سقف → placeholder خطا، نه حلقه بی‌نهایت/حافظهٔ بی‌سقف.
                $this->assertIsArray( $out );
        }

        public function test_oversized_string_rejected_not_truncated_raw(): void {
                $huge = str_repeat( 'a', 2 * 1024 * 1024 + 11 );
                $this->assertSame( Redactor::PLACEHOLDER_FAILED, Redactor::text( $huge ) );
        }

        // ---------------- UTF-8 نامعتبر ----------------

        public function test_invalid_utf8_sanitized_and_secret_redacted(): void {
                // بایت‌های UTF-8 نامعتبر + یک رمز معتبر در همان رشته.
                $raw = "bad \xB1\x31 password=S3cr3tW0rd here";
                $out = Redactor::text( $raw );
                $this->assertStringNotContainsString( 'S3cr3tW0rd', $out );
                $this->assertSame( 1, preg_match( '~^~u', $out ) ); // خروجی UTF-8 معتبر است.
        }

        public function test_valid_utf8_persian_survives_scrub_check(): void {
                $out = Redactor::text( 'پیام فارسی سالم ۱۲۳' );
                $this->assertSame( 'پیام فارسی سالم ۱۲۳', $out );
        }

        // ---------------- چندخطی ----------------

        public function test_multiline_log_with_secrets(): void {
                $log = "[10-Dec-2026] PHP Warning: something in /var/www/html/wp-admin/includes/file.php\n"
                     . "Authorization: Bearer abcdef1234567890abcdef\n"
                     . "Cookie: first=1; second=2\n"
                     . "user=test@example.com from 10.0.0.7\n";
                $out = Redactor::text( $log );
                $this->assertStringNotContainsString( 'abcdef1234567890abcdef', $out );
                $this->assertStringNotContainsString( 'first=1; second=2', $out );
                $this->assertStringNotContainsString( 'test@example.com', $out );
                $this->assertStringNotContainsString( '10.0.0.7', $out );
                $this->assertStringContainsString( 'PHP Warning', $out );
        }

        // ---------------- سایز/نمونه ----------------

        public function test_sample_truncates(): void {
                $long = str_repeat( 'آ', 500 );
                $this->assertSame( 300 + mb_strlen( '…' ), mb_strlen( Redactor::sample( $long, 300 ) ) );
        }

        /** نمونهٔ واقعی خطای PHP — مسیر حساس و ایمیل حذف می‌شود. */
        public function test_realistic_log_line(): void {
                $line = '[20-Mar-2025 10:00:00 UTC] PHP Fatal error:  Uncaught Error in ' . ABSPATH . 'wp-content/plugins/bad-plugin/init.php on line 42';
                $out  = Redactor::text( $line );
                $this->assertStringNotContainsString( '/tmp/wp-fake-ABSPATH', $out );
                $this->assertStringContainsString( 'wp-content/plugins/bad-plugin/init.php', $out );
        }

        // ---------------- ساختاریافته (allowlist) ----------------

        public function test_structured_allowlist_keeps_only_known_keys(): void {
                $measurement = array(
                        'rows'          => 150,
                        'total_bytes'   => '98765',
                        'note'          => 'note with user@example.com',
                        'password'      => 'should vanish',
                        'unknown_extra' => 'dropped',
                );
                $out = Redactor::structured(
                        $measurement,
                        array( 'rows' => 'int', 'total_bytes' => 'int', 'note' => 'string' )
                );
                $this->assertSame( array( 'rows' => 150, 'total_bytes' => 98765, 'note' => 'note with <email>' ), $out );
        }

        // ---------------- شکار نشت (leak hunt) ----------------

        /**
         * fixture ردیابی‌شده از همهٔ مسیرهای اصلی عبور می‌کند؛ هیچ مقدار
         * حساس نباید در هیچ خروجی (متن، آرایه، JSON) باقی بماند.
         */
        public function test_leak_hunt_fixture_not_present_in_any_output(): void {
                $secret = self::SECRET_VALUE;
                $cases  = array(
                        "Authorization: Bearer {$secret}",
                        "password = \"{$secret}\"",
                        "api_key={$secret}",
                        "Cookie: sid={$secret}",
                        "https://x.test/?token={$secret}",
                        "user: admin | {$secret} | 09121234567",
                        "[error] {$secret} در /var/www/x/y.php",
                        "session_id: {$secret}",
                        "client_secret={$secret}",
                );
                foreach ( $cases as $case ) {
                        $out = Redactor::text( $case );
                        $this->assertStringNotContainsString( $secret, $out, "LEAK in: {$case}" );
                        $this->assertStringNotContainsString( self::TRACKER, $out );
                }

                $arr = Redactor::array_walk( array(
                        'password'      => $secret,
                        'nested'       => array( 'bearer' => 'Bearer ' . $secret ),
                        'plain'        => $secret,
                ) );
                $json = (string) wp_json_encode( $arr );
                $this->assertStringNotContainsString( $secret, $json );
                $this->assertStringNotContainsString( self::TRACKER, $json );
        }
}
