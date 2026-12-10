<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Security\LogPathValidator;

/** تست LogPathValidator — traversal، symlink، allowlist، اندازه و tail. */
final class LogPathValidatorTest extends TestCase {

        private $tmp_dir;

        protected function setUp(): void {
                $this->tmp_dir = sys_get_temp_dir() . '/wpdt-log-test-' . uniqid();
                mkdir( $this->tmp_dir . '/sub', 0777, true );
                file_put_contents( $this->tmp_dir . '/app.log', str_repeat( "[date] PHP Warning: test\n", 400 ) );
                file_put_contents( $this->tmp_dir . '/huge.log', str_repeat( 'x', 100 ) );
                // فایل بزرگتر از سقف (۸MB) — با تولید کم‌هزینه.
                $fp = fopen( $this->tmp_dir . '/huge.log', 'wb' );
                fseek( $fp, LogPathValidator::MAX_FILE_SIZE + 1024 );
                fwrite( $fp, 'x' );
                fclose( $fp );
        }

        protected function tearDown(): void {
                @unlink( $this->tmp_dir . '/app.log' );
                @unlink( $this->tmp_dir . '/huge.log' );
                @unlink( $this->tmp_dir . '/link.log' );
                @unlink( $this->tmp_dir . '/sub/deep.log' );
                @rmdir( $this->tmp_dir . '/sub' );
                @rmdir( $this->tmp_dir );
        }

        public function test_sanitize_allowlist_rejects_relative_paths(): void {
                $result = LogPathValidator::sanitize_allowlist( array( 'wp-content/debug.log', '/abs/path/log.log', '' ) );
                $this->assertSame( array( '/abs/path/log.log' ), $result['clean'] );
                $this->assertContains( 'wp-content/debug.log', $result['rejected'] );
        }

        public function test_sanitize_resolves_traversal(): void {
                // '..' یک پوشه حذف می‌کند: /var/www/../../etc/passwd → /etc/passwd
                $result = LogPathValidator::sanitize_allowlist( array( '/var/www/../../etc/passwd' ) );
                $this->assertSame( array( '/etc/passwd' ), $result['clean'] );
        }

        public function test_validate_allowed_path(): void {
                $allow = array( $this->tmp_dir . '/app.log' );
                $v = LogPathValidator::validate( $this->tmp_dir . '/app.log', $allow );
                $this->assertTrue( $v['allowed'] );
                $this->assertSame( realpath( $this->tmp_dir . '/app.log' ), $v['path'] );
        }

        public function test_validate_rejects_path_outside_allowlist(): void {
                $allow = array( $this->tmp_dir . '/app.log' );
                $v = LogPathValidator::validate( $this->tmp_dir . '/sub/other.log', $allow );
                $this->assertFalse( $v['allowed'] );
                $this->assertNotNull( $v['reason'] );
        }

        public function test_validate_rejects_nonexistent(): void {
                $v = LogPathValidator::validate( $this->tmp_dir . '/nope.log', array( $this->tmp_dir . '/nope.log' ) );
                $this->assertFalse( $v['allowed'] );
        }

        public function test_validate_rejects_directory(): void {
                $v = LogPathValidator::validate( $this->tmp_dir, array( $this->tmp_dir ) );
                $this->assertFalse( $v['allowed'] );
        }

        public function test_validate_rejects_symlink(): void {
                symlink( $this->tmp_dir . '/app.log', $this->tmp_dir . '/link.log' );
                $v = LogPathValidator::validate( $this->tmp_dir . '/link.log', array( $this->tmp_dir . '/app.log' ) );
                $this->assertFalse( $v['allowed'] );
        }

        public function test_validate_empty_allowlist_rejects(): void {
                $v = LogPathValidator::validate( $this->tmp_dir . '/app.log', array() );
                $this->assertFalse( $v['allowed'] );
        }

        /** traversal: مسیر داخل allowlist ولی با پیمایش به بیرون. */
        public function test_traversal_attempt_rejected(): void {
                $allow = LogPathValidator::sanitize_allowlist( array( $this->tmp_dir . '/app.log' ) );
                $v = LogPathValidator::validate( $this->tmp_dir . '/sub/../app.log', $allow['clean'] );
                // پس از realpath به فایل مجاز resolve می‌شود و مجاز است (رفتار درست).
                $this->assertTrue( $v['allowed'] );
                // ولی پیمایش به فایل غیرمجاز رد می‌شود:
                file_put_contents( $this->tmp_dir . '/sub/deep.log', 'x' );
                $v2 = LogPathValidator::validate( $this->tmp_dir . '/sub/deep.log', $allow['clean'] );
                $this->assertFalse( $v2['allowed'] );
        }

        public function test_huge_file_reports_size_but_allows_tail(): void {
                $allow = array( $this->tmp_dir . '/huge.log' );
                $v = LogPathValidator::validate( $this->tmp_dir . '/huge.log', $allow );
                $this->assertTrue( $v['allowed'] );
                $this->assertGreaterThan( LogPathValidator::MAX_FILE_SIZE, $v['size'] );
        }

        public function test_tail_returns_last_lines_only(): void {
                $lines = LogPathValidator::tail( $this->tmp_dir . '/app.log', 10 );
                $this->assertCount( 10, $lines );
                // آخرین خط همان است که نوشتیم (چون همه یکسان‌اند فقط تعداد معتبر است).
        }

        public function test_tail_unreadable_returns_empty(): void {
                $this->assertSame( array(), LogPathValidator::tail( $this->tmp_dir . '/missing.log' ) );
        }

        /** فایل بدون newline (یک خط بلند). */
        public function test_tail_single_line_no_newline(): void {
                $file = $this->tmp_dir . '/oneline.log';
                file_put_contents( $file, 'single line without newline' );
                $lines = LogPathValidator::tail( $file, 10 );
                $this->assertSame( array( 'single line without newline' ), $lines );
                @unlink( $file );
        }
}
