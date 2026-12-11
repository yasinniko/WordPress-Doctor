<?php
/**
 * اعتبارسنجی مسیر لاگ — فقط مسیرهایی که مدیر صریحاً allowlist کرده و
 * PHP اجازهٔ خواندن دارد. (WPD-SEC-002/003, R004)
 *
 * دفاع:
 *  - فقط مسیر مطلق فایل/پوشهٔ محلی؛ URL و stream wrapper و مسیر شبکه رد می‌شوند.
 *  - حذف بایت NUL، رد traversal، resolve کامل با realpath، رد symlink.
 *  - فهرست سیاه نام‌فایل حساس (کلید/پیکربندی/رمز) حتی با allowlist مدیر.
 *  - بازرگانی هویت فایل پس از fopen (dev/ino در حد توان محیط — کاهش TOCTOU،
 *    نه حذف قطعی آن؛ ادعای حذف کامل race سیستم‌فایل نمی‌کنیم).
 *
 * الگوریتم tail (اصلاح WPD-SEC-002):
 *  خواندن معکوس قطعه‌قطعه + شمارش newline تا max_lines+1؛ سپس explode.
 *  - نیازمندی «۲ خط آخرِ فایل چهارخطی = خط ۳ و ۴» دقیقاً assert می‌شود.
 *  - newline پایانی خط خالی ساختگی تولید نمی‌کند.
 *  - CRLF نرمال می‌شود (\r انتهای خط حذف).
 *  - خط بلندتر از chunk بدون خطا و بدون بارگذاری کل فایل در RAM پشتیبانی می‌شود.
 *  - فایل بدون newline: فقط دنبالهٔ انتهایی محدود (سقف) برگردانده می‌شود.
 *  - خطای fread/fseek و تغییر/چرخش فایل حین خواندن → خروجی جزئیِ امن.
 *  - کل I/O در سقف MAX_FILE_SIZE و حداکثر MAX_TAIL_LINES خط محدود است.
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class LogPathValidator {

        /** حداکثر اندازهٔ خواندنی (بایت) — سقف I/O، نه الزام وجود فایل کوچک. */
        public const MAX_FILE_SIZE = 8388608; // 8 MiB

        /** حداکثر تعداد خطوط tail. */
        public const MAX_TAIL_LINES = 500;

        /** حداکثر طول «یک خط» برگردانده‌شده (بایت) — خط بلندتر از انتها کوتاه می‌شود. */
        public const MAX_LINE_BYTES = 8192;

        /** اندازهٔ قطعهٔ خواندن معکوس. */
        private const CHUNK_SIZE = 65536;

        /** نام‌های فایل حساس — هرگز خوانده نمی‌شوند حتی اگر allowlist شوند. */
        private const SENSITIVE_BASENAMES = array(
                'wp-config.php', '.htaccess', '.htpasswd', '.env',
                'id_rsa', 'id_dsa', 'id_ecdsa', 'id_ed25519', 'shadow',
        );

        /**
         * مسیرهای allowlist را از ورودی کاربر پاکسازی می‌کند.
         * فقط مسیر مطلق محلی؛ URL/wrapper/NUL رد می‌شود.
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
                        // NUL و کاراکترهای کنترلی مطلقاً مردود.
                        if ( false !== strpos( $raw, "\0" ) || preg_match( '~[\x01-\x08\x0B\x0C\x0E-\x1F]~', $raw ) ) {
                                $rejected[] = $raw;
                                continue;
                        }
                        // URL / stream wrapper / مسیر شبکه مردود (فقط مسیر مطلق محلی).
                        if ( preg_match( '~^[a-z][a-z0-9+.\-]*://~i', $raw ) || 0 === strpos( $raw, '\\\\' ) ) {
                                $rejected[] = $raw;
                                continue;
                        }
                        // مسیر باید مطلق باشد.
                        if ( ! preg_match( '#^(/|[A-Za-z]:[\\\\/])#', $raw ) ) {
                                $rejected[] = $raw;
                                continue;
                        }
                        // نرمال‌سازی جداکننده‌ها و حذف پیمایش نسبی.
                        $raw   = str_replace( '\\', '/', $raw );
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

                if ( false !== strpos( $requested_path, "\0" ) ) {
                        $result['reason'] = 'کاراکتر نامعتبر در مسیر.';
                        return $result;
                }

                if ( ! is_array( $allowlist ) || array() === $allowlist ) {
                        $result['reason'] = 'هیچ مسیری در فهرست مجاز ثبت نشده است.';
                        return $result;
                }

                // resolve کامل (اجزای symlink شفاف می‌شوند).
                $real = realpath( $requested_path );
                if ( false === $real ) {
                        $result['reason'] = 'مسیر وجود ندارد یا در دسترس نیست.';
                        return $result;
                }

                if ( ! is_file( $real ) ) {
                        $result['reason'] = 'مسیر به یک فایل معمولی اشاره نمی‌کند.';
                        return $result;
                }

                // فایل ورودی نباید خودش symlink باشد.
                if ( is_link( $requested_path ) ) {
                        $result['reason'] = 'پیوند نمادین (symlink) مجاز نیست.';
                        return $result;
                }

                // اجزای والد مسیر هم نباید symlink باشند: مسیر نرمال‌شدهٔ ورودی
                // باید با canonical (realpath) یکی باشد، وگرنه لینک در کار است.
                $normalized_input = rtrim( str_replace( '\\', '/', $requested_path ), '/' );
                $normalized_real  = str_replace( '\\', '/', $real );
                if ( $normalized_input !== $normalized_real && ! self::same_canonical( $requested_path, $real ) ) {
                        $result['reason'] = 'پیوند نمادین (symlink) در مسیر مجاز نیست.';
                        return $result;
                }

                // فایل‌های پیکربندی/کلید هرگز خوانده نمی‌شوند (حتی با allowlist).
                if ( self::is_sensitive_basename( basename( $real ) ) ) {
                        $result['reason'] = 'خواندن فایل‌های پیکربندی و کلید ممنوع است.';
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
                                        // مجاز فقط اگر فایل مستقیماً داخل پوشهٔ مجاز باشد — سیاست محافظه‌کارانه.
                                        $rel     = substr( $real, strlen( $dir ) );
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
                        // مجاز است ولی فقط انتهای فایل خوانده می‌شود (سقف I/O).
                        $result['reason'] = 'حجم فایل از سقف مجاز (۸ مگابایت) بیشتر است؛ فقط انتهای فایل خوانده می‌شود.';
                }
                $result['size']    = $size;
                $result['allowed'] = true;
                $result['path']    = $real;
                return $result;
        }

        /**
         * خواندن انتهای فایل بدون بارگذاری کل آن در حافظه (اصلاح WPD-SEC-002).
         *
         * خروجی: «آخرین» max_lines خط کامل، به‌ترتیب اصلی. نیازمندی مرجع:
         * فایل ۴خطی و درخواست ۲ خط آخر → دقیقاً [line-3, line-4].
         *
         * @return string[] خطوط (حداکثر MAX_TAIL_LINES)
         */
        public static function tail( string $real_path, int $max_lines = self::MAX_TAIL_LINES ): array {
                $max_lines = max( 1, min( $max_lines, self::MAX_TAIL_LINES ) );

                $fp = @fopen( $real_path, 'rb' );
                if ( false === $fp ) {
                        return array(); // permission denied / حذف‌شده.
                }

                try {
                        // هویت فایل برای کاهش TOCTOU (در حد توان محیط).
                        $pre_stat = @stat( $real_path );
                        $fstat    = @fstat( $fp );
                        if ( false !== $pre_stat && false !== $fstat ) {
                                $pre_dev = $pre_stat['dev'] ?? -1;
                                $pre_ino = $pre_stat['ino'] ?? -1;
                                if ( $pre_dev !== $fstat['dev'] || $pre_ino !== $fstat['ino'] ) {
                                        return array(); // فایل بین اعتبارسنجی و باز شدن جایگزین شده.
                                }
                        }

                        // اندازه از طریق seek (مقاوم‌تر از کش filesize).
                        if ( -1 === @fseek( $fp, 0, SEEK_END ) ) {
                                return array();
                        }
                        $end = @ftell( $fp );
                        if ( false === $end || $end <= 0 ) {
                                return array(); // خالی یا نامشخص.
                        }

                        $read_limit = min( (int) $end, self::MAX_FILE_SIZE );
                        $pos        = (int) $end;
                        $bytes_read = 0;
                        $newlines   = 0;
                        $chunks     = array();

                        while ( $pos > 0 && $bytes_read < $read_limit && $newlines <= $max_lines ) {
                                $read_len = (int) min( self::CHUNK_SIZE, $pos, $read_limit - $bytes_read );
                                $seek_to  = $pos - $read_len;
                                if ( -1 === @fseek( $fp, $seek_to ) ) {
                                        break; // fseek failure → خروجی جزئی امن.
                                }
                                $chunk = (string) @fread( $fp, $read_len );
                                if ( '' === $chunk ) {
                                        break; // fread failure یا فایل کوچک‌شده حین خواندن.
                                }
                                $chunks[] = $chunk;
                                $bytes_read += strlen( $chunk );
                                $pos        -= strlen( $chunk );
                                $newlines   += substr_count( $chunk, "\n" );
                        }

                        $data = implode( '', array_reverse( $chunks ) );
                        if ( '' === $data ) {
                                return array();
                        }

                        $lines = explode( "\n", $data );
                        // newline پایانی → عنصر تهی ساختگی را حذف کن.
                        if ( '' === end( $lines ) ) {
                                array_pop( $lines );
                        }
                        // شروع پنجره وسط خط؟ عنصر ابتدایی ناقص است.
                        $started_mid_line = ( $pos > 0 );
                        if ( $started_mid_line && ! empty( $lines ) ) {
                                if ( 1 === count( $lines ) ) {
                                        // فقط یک «خط» ناقص داریم (فایل بدون newline): دنبالهٔ انتهایی محدود.
                                        $partial = (string) $lines[0];
                                        if ( strlen( $partial ) > self::MAX_LINE_BYTES ) {
                                                $partial = substr( $partial, -self::MAX_LINE_BYTES );
                                        }
                                        $lines = array( $partial );
                                } else {
                                        array_shift( $lines ); // خط ناقص ابتدای پنجره دور ریخته می‌شود.
                                }
                        }
                        if ( count( $lines ) > $max_lines ) {
                                $lines = array_slice( $lines, -$max_lines );
                        }

                        // نرمال‌سازی CRLF + سقف طول هر خط.
                        foreach ( $lines as $i => $line ) {
                                $line = rtrim( $line, "\r" );
                                if ( strlen( $line ) > self::MAX_LINE_BYTES ) {
                                        $line = substr( $line, -self::MAX_LINE_BYTES );
                                }
                                $lines[ $i ] = $line;
                        }
                        return $lines;
                } finally {
                        @fclose( $fp );
                }
        }

        // ------------------------------------------------------------------

        /** آیا نام‌فایل در فهرست سیاه حساس است؟ */
        private static function is_sensitive_basename( string $basename ): bool {
                $lower = strtolower( $basename );
                foreach ( self::SENSITIVE_BASENAMES as $sensitive ) {
                        if ( $lower === $sensitive || 0 === strpos( $lower, $sensitive . '.' ) ) {
                                return true;
                        }
                }
                return (bool) preg_match( '~\.(?:pem|key|p12|pfx|ppk|crt|sqlite|db)$~i', $lower );
        }

        /**
         * برخی مسیرهای نرمال‌شدهٔ معادل canonical هستند (کوچک/بزرگ حروف ویندوز
         * یا 8.3). فقط وقتی اجازهٔ عبور می‌دهیم که فایل سیستم مسیرها را
         * واقعاً همسان بداند (هاردلینک مجاز نیست چون is_link فقط symlink را می‌گیرد؛
         * به‌جای ادعا، مقایسهٔ دقیق رشته انجام می‌شود).
         */
        private static function same_canonical( string $requested, string $real ): bool {
                $a = strtolower( rtrim( str_replace( '\\', '/', $requested ), '/' ) );
                $b = strtolower( str_replace( '\\', '/', $real ) );
                return $a === $b;
        }
}
