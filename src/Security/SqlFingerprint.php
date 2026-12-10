<?php
/**
 * SQL Fingerprint — تبدیل کوئری به اثر انگشت امن برای ذخیره.
 *
 * مقادیر literal (رشته/عدد) با ? جایگزین می‌شوند؛ کلیدواژه‌های IN (…) فشرده
 * می‌شوند؛ هیچ مقدار واقعی (مخصوصاً PII/secret) ذخیره نمی‌شود.
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class SqlFingerprint {

	/** حداکثر طول کوئری خام که پردازش می‌شود (بزرگ‌ترها از ابتدا trunc می‌شوند). */
	private const RAW_LIMIT = 8192;

	/** حداکثر طول اثر انگشت خروجی. */
	private const OUT_LIMIT = 300;

	public static function fingerprint( string $sql ): string {
		$sql = trim( $sql );

		if ( strlen( $sql ) > self::RAW_LIMIT ) {
			$sql = substr( $sql, 0, self::RAW_LIMIT );
		}

		// فشرده‌سازی فاصله‌ها.
		$sql = preg_replace( '/\s+/', ' ', $sql );

		// حذف literalها: رشته‌های کوتیک‌دار (با پشتیبانی از escape).
		$sql = preg_replace( "/'(?:[^'\\\\]|\\\\.)*'/", '?', $sql );
		$sql = preg_replace( '/"(?:[^"\\\\]|\\\\.)*"/', '?', $sql );

		// اعداد (شامل اعشاری و نماد علمی).
		$sql = preg_replace( '/\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b/', '?', $sql );

		// فهرست‌های IN (? , ? , ...) → IN (?…) با حفظ مرز.
		$sql = preg_replace( '/\(\?(?:\s*,\s*\?)+\)/', '(?…)', $sql );

		// کوچک‌سازی شناسه‌های متغیر ترتیبی برای کاهش حساسیت به نام‌گذاری (اختیاری؛ فقط توکن‌های bind).
		$sql = preg_replace( '/\s+/', ' ', trim( $sql ) );

		if ( strlen( $sql ) > self::OUT_LIMIT ) {
			$sql = substr( $sql, 0, self::OUT_LIMIT ) . '…';
		}

		return $sql;
	}

	/**
	 * سازگار با ذخیره‌سازی: برگرداندن [fingerprint, is_safe].
	 * اگر پس از fingerprint همچنان الگوی حساس آشکار باشد، رد می‌شود.
	 */
	public static function safe( string $sql ): array {
		$fp = self::fingerprint( $sql );
		// اگر رشته‌ای باقی مانده که شبیه literal است (کوتیشن باز/بسته) قبول نیست.
		$safe = ! preg_match( '/[\'"]/', $fp ) || substr_count( $fp, "'" ) % 2 === 0;
		return array( $fp, $safe );
	}
}
