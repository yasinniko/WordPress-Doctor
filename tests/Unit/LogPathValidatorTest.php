<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Security\LogPathValidator;

/**
 * تست LogPathValidator — WPD-SEC-002/003 (R004).
 *
 * معیار پذیرش: «تعداد خط» به‌تنهایی معیار نیست؛ محتوای دقیق و ترتیب
 * خطوط در همهٔ حالت‌ها assert می‌شود (نیازمندی مرجع بازبین مستقل).
 */
final class LogPathValidatorTest extends TestCase {

        private $tmp_dir = '';

        protected function setUp(): void {
                $this->tmp_dir = sys_get_temp_dir() . '/wpdt-logval-' . uniqid( '', true );
                mkdir( $this->tmp_dir, 0777, true );
        }

        protected function tearDown(): void {
                if ( is_dir( $this->tmp_dir ) ) {
                        foreach ( (array) glob( $this->tmp_dir . '/*' ) as $f ) {
                                if ( is_file( (string) $f ) ) {
                                        @chmod( (string) $f, 0644 );
                                        @unlink( (string) $f );
                                }
                        }
                        @rmdir( $this->tmp_dir );
                }
        }

        private function make_file( string $name, string $content ): string {
                $path = $this->tmp_dir . '/' . $name;
                file_put_contents( $path, $content );
                return $path;
        }

        // ---------------- نیازمندی مرجع بازبین (خط ۳ و ۴) ----------------

        public function test_reference_case_four_lines_tail_two_returns_line3_and_line4(): void {
                $path = $this->make_file( 'reference.log', "line-1\nline-2\nline-3\nline-4" );
                $out  = LogPathValidator::tail( $path, 2 );
                $this->assertSame( array( 'line-3', 'line-4' ), $out, 'ref: بازبین مستقل این مورد را گزارش کرده بود' );
        }

        // ---------------- حالت‌های پایه ----------------

        public function test_empty_file_returns_empty_array(): void {
                $path = $this->make_file( 'empty.log', '' );
                $this->assertSame( array(), LogPathValidator::tail( $path, 10 ) );
        }

        public function test_single_line_file_without_newline(): void {
                $path = $this->make_file( 'one.log', 'only-line' );
                $this->assertSame( array( 'only-line' ), LogPathValidator::tail( $path, 10 ) );
        }

        public function test_single_line_file_with_trailing_newline(): void {
                $path = $this->make_file( 'one-nl.log', "only-line\n" );
                $this->assertSame( array( 'only-line' ), LogPathValidator::tail( $path, 10 ) );
        }

        public function test_four_distinct_lines_tail_all(): void {
                $path = $this->make_file( 'four.log', "alpha\nbeta\ngamma\ndelta" );
                $this->assertSame( array( 'alpha', 'beta', 'gamma', 'delta' ), LogPathValidator::tail( $path, 10 ) );
        }

        public function test_trailing_newline_produces_no_phantom_empty_line(): void {
                $path = $this->make_file( 'trailing.log', "a\nb\nc\nd\n" );
                $this->assertSame( array( 'c', 'd' ), LogPathValidator::tail( $path, 2 ) );
        }

        public function test_distinct_content_exact_order_asserted(): void {
                // محتوای متمایز برای جلوگیری از موفقیت تصادفی (فراخوانی مجدد با مقادیر متفاوت).
                $path = $this->make_file( 'distinct.log', "error-A\nerror-B\nerror-C\nerror-D\nerror-E" );
                $this->assertSame( array( 'error-D', 'error-E' ), LogPathValidator::tail( $path, 2 ) );
                $this->assertSame( array( 'error-B', 'error-C', 'error-D', 'error-E' ), LogPathValidator::tail( $path, 4 ) );
                $this->assertSame( array( 'error-E' ), LogPathValidator::tail( $path, 1 ) );
        }

        // ---------------- CRLF / LF ----------------

        public function test_crlf_file_tail_exact(): void {
                $path = $this->make_file( 'crlf.log', "one\r\ntwo\r\nthree\r\nfour" );
                $this->assertSame( array( 'three', 'four' ), LogPathValidator::tail( $path, 2 ) );
        }

        public function test_mixed_lf_crlf_file_tail_exact(): void {
                $path = $this->make_file( 'mixed.log', "one\ntwo\r\nthree\nfour\r\n" );
                $this->assertSame( array( 'three', 'four' ), LogPathValidator::tail( $path, 2 ) );
        }

        // ---------------- مرز chunk و خطوط بزرگ ----------------

        public function test_chunk_boundary_exact_lines(): void {
                // فایل بزرگ‌تر از چند chunk (۶۴ KiB) با خطوط شماره‌دار.
                $lines = array();
                for ( $i = 1; $i <= 10000; $i++ ) {
                        $lines[] = sprintf( 'log-entry-%05d', $i );
                }
                $path = $this->make_file( 'big.log', implode( "\n", $lines ) );
                $out  = LogPathValidator::tail( $path, 500 );
                $this->assertCount( 500, $out );
                $this->assertSame( 'log-entry-09501', $out[0] );
                $this->assertSame( 'log-entry-10000', $out[499] );
        }

        public function test_line_larger_than_chunk(): void {
                // یک خط ۲۰۰KB + دو خط عادی بعد از آن؛ آخرین ۲ خط دقیق.
                $huge_line = str_repeat( 'X', 200000 );
                $content   = "start\n" . $huge_line . "\nfinal-1\nfinal-2\n";
                $path      = $this->make_file( 'hugeline.log', $content );
                $out       = LogPathValidator::tail( $path, 2 );
                $this->assertSame( array( 'final-1', 'final-2' ), $out );

                // خط حجیم خودش هم با سقف طول در خروجی می‌آید (آخرین ۳ خط).
                $out3 = LogPathValidator::tail( $path, 3 );
                $this->assertCount( 3, $out3 );
                $this->assertSame( 'final-1', $out3[1] );
                $this->assertSame( 'final-2', $out3[2] );
                $this->assertLessThanOrEqual( 8192, strlen( $out3[0] ) );
                $this->assertStringEndsWith( 'XXXX', $out3[0] );
        }

        public function test_only_one_huge_line_returns_bounded_tail(): void {
                // فایل تک‌خطی حجیم: فقط دنبالهٔ انتهایی محدود برگردانده می‌شود (سقف ۸KB).
                $content = str_repeat( 'Z', 400000 );
                $path    = $this->make_file( 'onehuge.log', $content );
                $out     = LogPathValidator::tail( $path, 10 );
                $this->assertCount( 1, $out );
                $this->assertLessThanOrEqual( 8192, strlen( $out[0] ) );
                $this->assertStringEndsWith( 'ZZZZ', $out[0] );
        }

        public function test_file_larger_than_read_budget_no_newline(): void {
                // فایل ۹MB بدون newline: سقف I/O ۸MB اعمال می‌شود؛ خروجی محدود است.
                $content = str_repeat( 'Q', 9 * 1024 * 1024 );
                $path    = $this->make_file( 'huge-nonl.log', $content );
                $out     = LogPathValidator::tail( $path, 500 );
                $this->assertCount( 1, $out );
                $this->assertLessThanOrEqual( 8192, strlen( $out[0] ) );
                $this->assertStringEndsWith( 'QQQQ', $out[0] );
                unset( $content );
        }

        public function test_memory_stays_bounded_for_large_file(): void {
                $lines = array();
                for ( $i = 1; $i <= 20000; $i++ ) {
                        $lines[] = 'padding-' . str_repeat( 'p', 100 ) . '-' . $i;
                        if ( $i % 500 === 0 ) {
                                $lines[] = '';
                        }
                }
                $path   = $this->make_file( 'mem.log', implode( "\n", $lines ) );
                $before = memory_get_usage( true );
                $out    = LogPathValidator::tail( $path, 100 );
                $after  = memory_get_usage( true );
                $this->assertCount( 100, $out );
                // حافظهٔ اضافی نباید از مرتبهٔ چند برابر خروجی باشد (نه کل فایل).
                $this->assertLessThan( 48 * 1048576, $after - $before );
                unset( $lines );
        }

        // ---------------- encoding و محتوای باینری ----------------

        public function test_invalid_encoding_bytes_returned_without_crash(): void {
                $path = $this->make_file( 'binary.log', "good-1\n\xB1\x31\xB2\x32\ngood-2" );
                $out  = LogPathValidator::tail( $path, 5 );
                $this->assertCount( 3, $out );
                $this->assertSame( "good-1", $out[0] );
                $this->assertSame( "\xB1\x31\xB2\x32", $out[1] );
                $this->assertSame( "good-2", $out[2] );
        }

        // ---------------- خطای I/O و تغییر فایل ----------------

        public function test_missing_file_returns_empty(): void {
                $this->assertSame( array(), LogPathValidator::tail( $this->tmp_dir . '/nope.log', 10 ) );
        }

        public function test_unreadable_file_returns_empty(): void {
                if ( is_windows_like() ) {
                        $this->markTestSkipped( 'permission bits on non-posix fs' );
                }
                $path = $this->make_file( 'perm.log', "a\nb\nc" );
                chmod( $path, 0000 );
                $this->assertSame( array(), LogPathValidator::tail( $path, 10 ) );
                chmod( $path, 0644 ); // برای tearDown.
        }

        public function test_directory_path_returns_empty(): void {
                $this->assertSame( array(), LogPathValidator::tail( $this->tmp_dir, 10 ) );
        }

        // ---------------- validate() — امنیت مسیر (WPD-SEC-003) ----------------

        public function test_validate_allows_exact_allowlisted_file(): void {
                $path = $this->make_file( 'app.log', "l1\nl2" );
                $out  = LogPathValidator::validate( $path, array( $path ) );
                $this->assertTrue( $out['allowed'] );
                $this->assertSame( $path, $out['path'] );
        }

        public function test_validate_allows_direct_child_of_allowlisted_dir(): void {
                $path = $this->make_file( 'app.log', "l1" );
                $out  = LogPathValidator::validate( $path, array( $this->tmp_dir ) );
                $this->assertTrue( $out['allowed'] );
        }

        public function test_validate_rejects_subdirectory_child(): void {
                $path = $this->make_file( 'app.log', "l1" );
                $sub  = $this->tmp_dir . '/sub';
                mkdir( $sub );
                file_put_contents( $sub . '/deep.log', "x" );
                $out = LogPathValidator::validate( $sub . '/deep.log', array( $this->tmp_dir ) );
                $this->assertFalse( $out['allowed'] );
                @unlink( $sub . '/deep.log' );
                @rmdir( $sub );
        }

        public function test_validate_rejects_path_outside_allowlist(): void {
                $path = $this->make_file( 'app.log', "l1" );
                $out  = LogPathValidator::validate( $path, array( $this->tmp_dir . '-other' ) );
                $this->assertFalse( $out['allowed'] );
        }

        public function test_validate_rejects_nul_byte(): void {
                $out = LogPathValidator::validate( "/etc/pass\0wd", array( '/etc' ) );
                $this->assertFalse( $out['allowed'] );
        }

        public function test_sanitize_rejects_urls_and_wrappers(): void {
                $raw   = array( 'http://evil/x.log', 'file:///etc/passwd', 'php://input', '\\\\smb\\share\\a.log', '../relative.log' );
                $out   = LogPathValidator::sanitize_allowlist( $raw );
                $this->assertSame( array(), $out['clean'] );
                $this->assertCount( 5, $out['rejected'] );
        }

        public function test_sanitize_collapses_traversal(): void {
                $out = LogPathValidator::sanitize_allowlist( array( '/var/log/../log/./app.log' ) );
                $this->assertSame( array( '/var/log/app.log' ), $out['clean'] );
        }

        public function test_validate_rejects_symlinked_file(): void {
                $target   = $this->make_file( 'target.log', "l1" );
                $link     = $this->tmp_dir . '/link.log';
                if ( ! @symlink( $target, $link ) ) {
                        $this->markTestSkipped( 'symlink not supported' );
                }
                $out = LogPathValidator::validate( $link, array( $link ) );
                $this->assertFalse( $out['allowed'] );
        }

        public function test_validate_rejects_sensitive_filenames_even_if_allowlisted(): void {
                foreach ( array( 'wp-config.php', '.env', 'id_rsa', 'server.key', 'cert.pem', 'backup.p12' ) as $name ) {
                        $path = $this->make_file( $name, 'x' );
                        $out  = LogPathValidator::validate( $path, array( $this->tmp_dir ) );
                        $this->assertFalse( $out['allowed'], "{$name} must never be readable" );
                }
        }

        public function test_validate_rejects_empty_allowlist_and_empty_path(): void {
                $this->assertFalse( LogPathValidator::validate( '/var/log/x.log', array() )['allowed'] );
                $this->assertFalse( LogPathValidator::validate( '', array( '/var/log' ) )['allowed'] );
        }

        public function test_validate_missing_path_rejected(): void {
                $this->assertFalse( LogPathValidator::validate( '/definitely/not/here.log', array( '/definitely' ) )['allowed'] );
        }
}

/** هلپر کوچک محیط. */
function is_windows_like(): bool {
        return '\\' === DIRECTORY_SEPARATOR;
}
