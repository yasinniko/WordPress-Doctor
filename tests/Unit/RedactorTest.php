<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Security\Redactor;

/** تست Redactor — مسیر، ایمیل، IP، token، secret، کوکی، تلفن و آرایه. */
final class RedactorTest extends TestCase {

        public function test_path_redaction_inside_abspath(): void {
                // ABSPATH در bootstrap = /tmp/wp-fake-ABSPATH/
                $out = Redactor::redact_path( '/tmp/wp-fake-ABSPATH/wp-content/debug.log', '/tmp/wp-fake-ABSPATH/' );
                $this->assertSame( '/wp-content/debug.log', $out );
        }

        public function test_path_redaction_outside_abspath(): void {
                $out = Redactor::redact_path( '/var/www/mysite/wp-config.php', '/tmp/wp-fake-ABSPATH/' );
                $this->assertStringNotContainsString( '/var/www/mysite', $out );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_PATH, $out );
        }

        public function test_email_redacted(): void {
                $this->assertStringNotContainsString( 'user@example.com', Redactor::text( 'خطای کاربر user@example.com ثبت شد' ) );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_EMAIL, Redactor::text( 'user@example.com' ) );
        }

        public function test_ipv4_redacted(): void {
                $out = Redactor::text( 'درخواست از 192.168.1.44 دریافت شد' );
                $this->assertStringNotContainsString( '192.168.1.44', $out );
        }

        public function test_ipv6_redacted(): void {
                $out = Redactor::text( 'اتصال از 2001:0db8:85a3:0000:0000:8a2e:0370:7334 انجام شد' );
                $this->assertStringNotContainsString( '2001', $out );
        }

        public function test_long_hex_token_redacted(): void {
                $token = str_repeat( 'a1', 16 ); // 32 کاراکتر hex.
                $out   = Redactor::text( 'token=' . $token );
                $this->assertStringNotContainsString( $token, $out );
        }

        public function test_base64ish_token_redacted(): void {
                $token = base64_encode( 'secret-value-here-123456' );
                $out   = Redactor::text( 'Authorization: Bearer ' . $token );
                $this->assertStringNotContainsString( $token, $out );
        }

        public function test_password_assignment_redacted(): void {
                $out = Redactor::text( "define('DB_PASSWORD', 'MyS3cretPa55');" );
                $this->assertStringNotContainsString( 'MyS3cretPa55', $out );
        }

        public function test_secret_key_patterns_redacted(): void {
                $this->assertStringNotContainsString( 'xyz123', Redactor::text( 'api_key=xyz123abc' ) );
                $this->assertStringNotContainsString( 'val123', Redactor::text( 'secret: val123' ) );
        }

        public function test_url_sensitive_params_redacted(): void {
                $out = Redactor::text( 'https://example.test/reset?token=abc123def&user=5' );
                $this->assertStringNotContainsString( 'abc123def', $out );
        }

        public function test_cookie_value_redacted(): void {
                $out = Redactor::text( 'Cookie: wordpress_logged_in=admin|abc' );
                $this->assertStringNotContainsString( 'admin|abc', $out );
        }

        public function test_iranian_mobile_redacted(): void {
                $out = Redactor::text( 'تماس: 09121234567' );
                $this->assertStringNotContainsString( '09121234567', $out );
                $this->assertStringContainsString( Redactor::PLACEHOLDER_PHONE, $out );
        }

        /** رشته‌های معمولی دست‌نخورده می‌مانند (بدون over-redaction). */
        public function test_normal_text_untouched(): void {
                $this->assertSame( 'خطای معمولی در wp-includes', Redactor::text( 'خطای معمولی در wp-includes' ) );
        }

        public function test_array_walk_redacts_recursively(): void {
                $in = array(
                        'msg'  => 'کاربر admin@example.com خطا داد',
                        'nested' => array( 'token' => 'abcdef0123456789abcdef' ),
                        'count' => 42,
                        'flag'  => true,
                );
                $out = Redactor::array_walk( $in );
                $this->assertStringNotContainsString( 'admin@example.com', $out['msg'] );
                $this->assertStringNotContainsString( 'abcdef0123456789', $out['nested']['token'] );
                $this->assertSame( 42, $out['count'] );
                $this->assertTrue( $out['flag'] );
        }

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
}
