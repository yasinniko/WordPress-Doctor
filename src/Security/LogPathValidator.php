<?php
/**
 * اعتبارسنجی مسیر لاگ — فقط مسیرهایی که مدیر صریحاً allowlist کرده و
 * PHP اجازهٔ خواندن دارد. دفاع: path traversal، symlink، اندازه و نوع فایل.
 *
 * تصمیم طراحی: allowlist فقط مسیر مطلق فایل یا پوشه است؛ اگر پوشه باشد،
 * فایل‌های مستقیم داخل آن (بدون پیمایش عمیق) مجازند. مسیر پس از resolve
 * با realpath دوباره در برابر allowlist اعتبارسنجی می‌شود (TOCTOU کاهش یافته).
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class LogPathValidator {

	/** حداکثر اندازهٔ فایل لاگ قابل خواندن (بایت). */
	public const MAX_FILE_SIZE = 8388608; // 8 MiB

	/** حداکثر تعداد خطوط tail. */
	public const MAX_TAIL_LINES = 500;

	/**
	 * مسیرهای allowlist را از ورودی کاربر پاکسازی می‌کند.
	 * فقط مسیر مطلق؛ کاراکترهای خطرناک حذف؛ نتیجه ذخیره‌شده است.
	 *
	 * @return array {clean: string[], rejected: string[]}
	 */
	public static function sanitize_allowlist( array $raw_paths ): array {
		$clean    = array();
		$rejected = array();
		foreach ( $raw_paths as $raw ) {
			if ( ! is_string( $raw ) ) {
				continue;
			}
			$raw = trim( $raw );
			if ( '' === $raw ) {
				continue;
			}
			// مسیر باید مطلق باشد.
			if ( ! preg_match( '#^(/|\\\\|[A-Za-z]:[\\\\/])#', $raw ) ) {
				$rejected[] = $raw;
				continue;
			}
			// نرمال‌سازی جداکننده‌ها و حذف پیمایش.
			$raw = str_replace( '\\', '/', $raw );
			// حذف اجزای نسبی.
			$parts = array();
			foreach ( explode( '/', $raw ) as $seg ) {
				if ( '' === $seg || '.' === $seg ) {
					continue;
				}
				if ( '..' === $seg ) {
					array_pop( $parts );
					continue;
				}
				$parts[] = $seg;
			}
			$normalized = '/' . implode( '/', $parts );
			if ( preg_match( '#/\.\.(/|$)#', $normalized ) ) {
				$rejected[] = $raw;
				continue;
			}
			$clean[] = rtrim( $normalized, '/' );
		}
		return array(
			'clean'    => array_values( array_unique( $clean ) ),
			'rejected' => $rejected,
		);
	}

	/**
	 * آیا مسیر درخواستی مجاز و قابل خواندن است؟
	 *
	 * @param string $requested_path مسیر درخواستی (پس از sanitize)
	 * @param array  $allowlist     مسیرهای مجاز مدیر
	 * @return array {allowed: bool, path: string|false, reason: string|null, size: int|null}
	 */
	public static function validate( string $requested_path, array $allowlist ): array {
		$result = array(
			'allowed' => false,
			'path'    => false,
			'reason'  => null,
			'size'    => null,
		);

		if ( '' === $requested_path ) {
			$result['reason'] = 'مسیر خالی است.';
			return $result;
		}

		if ( ! is_array( $allowlist ) || array() === $allowlist ) {
			$result['reason'] = 'هیچ مسیری در فهرست مجاز ثبت نشده است.';
			return $result;
		}

		// resolve کامل (symlinkها شفاف می‌شوند).
		$real = realpath( $requested_path );
		if ( false === $real ) {
			$result['reason'] = 'مسیر وجود ندارد یا در دسترس نیست.';
			return $result;
		}

		if ( ! is_file( $real ) ) {
			$result['reason'] = 'مسیر به یک فایل معمولی اشاره نمی‌کند.';
			return $result;
		}

		// بررسی symlink در مسیر: مسیر ورودی نباید خودش لینک نمادین باشد.
		if ( is_link( $requested_path ) ) {
			$result['reason'] = 'پیوند نمادین (symlink) مجاز نیست.';
			return $result;
		}

		$allowed = false;
		foreach ( $allowlist as $entry ) {
			$entry = (string) $entry;
			if ( '' === $entry ) {
				continue;
			}
			$real_entry = realpath( $entry );
			if ( false === $real_entry ) {
				continue;
			}
			if ( $real_entry === $real ) {
				$allowed = true;
				break;
			}
			if ( is_dir( $real_entry ) ) {
				$dir = rtrim( $real_entry, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
				if ( 0 === strpos( $real, $dir ) ) {
					// مجاز فقط اگر فایل مستقیماً داخل پوشهٔ مجاز باشد (بدون زیرپوشه) — سیاست محافظه‌کارانه.
					$rel = substr( $real, strlen( $dir ) );
					$allowed = ( false === strpos( $rel, DIRECTORY_SEPARATOR ) );
					if ( $allowed ) {
						break;
					}
				}
			}
		}

		if ( ! $allowed ) {
			$result['reason'] = 'مسیر خارج از فهرست مجاز است.';
			return $result;
		}

		if ( ! is_readable( $real ) ) {
			$result['reason'] = 'فایل برای PHP قابل خواندن نیست.';
			return $result;
		}

		clearstatcache( true, $real );
		$size = (int) filesize( $real );
		if ( $size > self::MAX_FILE_SIZE ) {
			$result['reason'] = 'حجم فایل از سقف مجاز (۸ مگابایت) بیشتر است؛ فقط انتهای فایل خوانده می‌شود.';
			// مجاز؛ ولی خواندن tail انجام می‌شود — reason اطلاع‌رسانی است.
		}
		$result['size']    = $size;
		$result['allowed'] = true;
		$result['path']    = $real;
		return $result;
	}

	/**
	 * خواندن انتهای فایل بدون بارگذاری کل آن در حافظه.
	 *
	 * @return string[] خطوط (حداکثر MAX_TAIL_LINES) — آخرین خطوط.
	 */
	public static function tail( string $real_path, int $max_lines = self::MAX_TAIL_LINES ): array {
		$lines = array();
		if ( ! is_readable( $real_path ) ) {
			return $lines;
		}

		$chunk_size = 65536; // 64 KiB
		$fp         = @fopen( $real_path, 'rb' );
		if ( false === $fp ) {
			return $lines;
		}

		$remaining = (int) filesize( $real_path );
		$buffer    = '';
		$read_limit = self::MAX_FILE_SIZE; // هرگز بیش از سقف نمی‌خوانیم.

		while ( $remaining > 0 && count( $lines ) <= $max_lines && $read_limit > 0 ) {
			$seek  = max( 0, $remaining - $chunk_size );
			fseek( $fp, $seek );
			$chunk  = (string) fread( $fp, (int) min( $chunk_size, $remaining) );
			$read_limit -= strlen( $chunk );
			$buffer = $chunk . $buffer;
			$parts  = explode( "\n", $buffer );
			// آخرین عنصر ممکن است ناقص است (باید در chunk بعدی ادامه پیدا کند).
			$buffer = array_pop( $parts );
			while ( count( $parts ) > 0 ) {
				array_unshift( $lines, (string) array_pop( $parts ) );
				if ( count( $lines ) > $max_lines ) {
					array_pop( $lines );
					fclose( $fp );
					return array_values( $lines );
				}
			}
			$remaining -= strlen( $chunk );
		}
		if ( '' !== (string) $buffer ) {
			array_unshift( $lines, (string) $buffer );
			if ( count( $lines ) > $max_lines ) {
				array_pop( $lines );
			}
		}
		fclose( $fp );
		return array_values( $lines );
	}
}
