<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Security\SqlFingerprint;

/** تست SQL fingerprint — literal حذف، IN فشرده، سقف طول، امن بودن خروجی. */
final class SqlFingerprintTest extends TestCase {

        public function test_string_literals_removed(): void {
                $this->assertSame(
                        "SELECT * FROM wp_options WHERE option_name = ?",
                        SqlFingerprint::fingerprint( "SELECT * FROM wp_options WHERE option_name = 'admin_email'" )
                );
        }

        public function test_numbers_removed(): void {
                $fp = SqlFingerprint::fingerprint( 'SELECT * FROM wp_posts WHERE ID = 123 AND post_author = 9' );
                $this->assertSame( 'SELECT * FROM wp_posts WHERE ID = ? AND post_author = ?', $fp );
        }

        public function test_in_list_compacted(): void {
                $fp = SqlFingerprint::fingerprint( "SELECT * FROM t WHERE id IN (1, 2, 3, 4, 5, 6, 7)" );
                $this->assertSame( 'SELECT * FROM t WHERE id IN (?…)', $fp );
        }

        public function test_sensitive_values_never_kept(): void {
                $fp = SqlFingerprint::fingerprint( "UPDATE wp_users SET user_pass = 'hashvalue123456' WHERE ID = 7" );
                $this->assertStringNotContainsString( 'hashvalue123456', $fp );
                $this->assertStringNotContainsString( '7', str_replace( '?', '', $fp ) === $fp ? $fp : $fp ) ;
        }

        public function test_whitespace_normalized(): void {
                $a = SqlFingerprint::fingerprint( "SELECT *\n  FROM    t\n WHERE x = 1" );
                $this->assertSame( 'SELECT * FROM t WHERE x = ?', $a );
        }

        public function test_long_query_truncated(): void {
                $fp = SqlFingerprint::fingerprint( 'SELECT ' . str_repeat( 'x', 1000 ) . ' FROM t' );
                $this->assertLessThanOrEqual( 301, mb_strlen( $fp ) ); // سقف ۳۰۰ کاراکتر + بیضی.
                $this->assertStringContainsString( '…', $fp );
        }

        public function test_safe_returns_flag(): void {
                list( $fp, $safe ) = SqlFingerprint::safe( "SELECT * FROM t WHERE a = 'b'" );
                $this->assertTrue( $safe );
                $this->assertStringNotContainsString( "'b'", $fp );
        }

        public function test_empty_and_weird_input(): void {
                $this->assertSame( '', SqlFingerprint::fingerprint( '' ) );
                $this->assertSame( 'SET NAMES ?', SqlFingerprint::fingerprint( "SET NAMES 'utf8mb4'" ) );
        }
}
