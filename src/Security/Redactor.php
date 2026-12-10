<?php
/**
 * Redactor — حذف داده‌های حساس از هر متنی پیش از ذخیره/نمایش/خروجی.
 *
 * سیاست‌ها:
 *  - مسیر مطلق سرور: فقط بخش نسبی درون ABSPATH حفظ می‌شود (برای دیباگ لازم است)،
 *    بقیه با <path> جایگزین می‌شود. مسیر خارج از ABSPATH کامل redact می‌شود.
 *  - ایمیل → <email>
 *  - IP (v4/v6) → <ip>
 *  - token/کلید/هش‌های بلند (hex/base64 ≥ 16 کاراکتر) → <token>
 *  - الگوهای «password|secret|key|token|auth» با مقدار → نام + <redacted>
 *  - کوکی/سشن و پارامترهای حساس URL → حذف مقدار
 *  - شمارهٔ تلفن ایرانی (09xxxxxxxxx / 0098...) → <phone>
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class Redactor {

        public const PLACEHOLDER_PATH  = '<path>';
        public const PLACEHOLDER_EMAIL = '<email>';
        public const PLACEHOLDER_IP    = '<ip>';
        public const PLACEHOLDER_TOKEN = '<token>';
        public const PLACEHOLDER_PHONE = '<phone>';
        public const PLACEHOLDER_SECRET = '<redacted>';

        /** طول سقف برای ذخیرهٔ امن رشته‌ها. */
        public const MAX_STRING_LENGTH = 4000;

        /**
         * Redact یک رشته.
         *
         * @param string $text
         * @param string|null $base_path ریشهٔ مجاز (پیش‌فرض ABSPATH)
         */
        public static function text( string $text, ?string $base_path = null ): string {
                $base = $base_path ?? ( defined( 'ABSPATH' ) ? ABSPATH : '/' );

                // 1) مسیرهای مطلق یونیکس/ویندوز: /var/www/site/wp-content/... یا C:\www\...
                $text = preg_replace_callback(
                        '~(?<![A-Za-z0-9_])(/[\w\-.]+(?:/[\w\-.]+){1,}|\w:[\\\\/][\w\-.]+(?:[\\\\/][\w\-.]+){1,})~u',
                        static function ( $m ) use ( $base ) {
                                return self::redact_path( $m[1], $base );
                        },
                        $text
                );

                // 2) توکن‌های بلند: hex >=16 یا base64ish >=20 (پیش از سایر الگوها تا دامنهٔ وسیع باشد).
                $text = preg_replace( '~\b[0-9a-fA-F]{16,}\b~', self::PLACEHOLDER_TOKEN, $text );
                $text = preg_replace( '~(?<![A-Za-z0-9+/])[A-Za-z0-9+/]{20,}={0,2}(?![A-Za-z0-9+/])~', self::PLACEHOLDER_TOKEN, $text );

                // 3) ایمیل‌ها.
                $text = preg_replace( '~[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}\b~', self::PLACEHOLDER_EMAIL, $text );

                // 4) IPv4 / IPv6 (فرم‌های رایج).
                $text = preg_replace( '~\b(?:\d{1,3}\.){3}\d{1,3}\b~', self::PLACEHOLDER_IP, $text );
                $text = preg_replace( '~\b(?:[A-Fa-f0-9]{1,4}:){4,7}[A-Fa-f0-9]{1,4}\b~', self::PLACEHOLDER_IP, $text );

                // 5) جفت‌های کلید-مقدار حساس (شکل‌های KEY=value، KEY: value، 'KEY', 'VALUE').
                $text = preg_replace_callback(
                        '~(?i)([\'"]?)([a-z0-9_\-]*(?:password|passwd|secret|api[_-]?key|access[_-]?token|auth[_-]?token|private[_-]?key|client[_-]?secret)[a-z0-9_\-]*)\1((?:\s*)(?:[=:]\s*|,\s*))([\'"]?)[^\'"\s,;]+([\'"]?)~',
                        static function ( $m ) {
                                return $m[1] . $m[2] . $m[1] . $m[3] . $m[4] . self::PLACEHOLDER_SECRET . $m[5];
                        },
                        $text
                );

                // 6) پارامترهای حساس در URL (query string).
                $text = preg_replace(
                        '~(?i)([?&](?:token|key|nonce|session|sid|sess|auth|code)=)[^&\s]+~',
                        '$1' . self::PLACEHOLDER_SECRET,
                        $text
                );

                // 7) کوکی‌ها (Cookie: name=value) — نام می‌ماند، مقدار حذف می‌شود.
                $text = preg_replace( '~(?i)(cookie\s*:\s*[^\r\n=]+)=([^\r\n;]+)~', '$1=' . self::PLACEHOLDER_SECRET, $text );

                // 8) شمارهٔ موبایل ایران (پس از redact مسیر/IP، تقلب کم است).
                $text = preg_replace( '~(?<!\d)(?:\+98|0098|0)9\d{9}(?!\d)~', self::PLACEHOLDER_PHONE, $text );

                return $text;
        }

        /**
         * Redact یک مسیر: اگر داخل ریشهٔ مجاز است، نسبی برمی‌گردد؛ وگرنه placeholder.
         * Symlinkها از پیش resolve شده باشند بهتر است (LogPathValidator انجام می‌دهد).
         */
        public static function redact_path( string $path, ?string $base_path = null ): string {
                $base = $base_path ?? ( defined( 'ABSPATH' ) ? ABSPATH : '/' );
                $base = rtrim( str_replace( '\\', '/', $base ), '/' );
                $p    = str_replace( '\\', '/', $path );

                $pos = strpos( $p, $base );
                if ( false !== $pos && ( 0 === $pos || $p[ $pos - 1 ] === '/' ) ) {
                        $relative = ltrim( substr( $p, $pos + strlen( $base ) ), '/' );
                        return $relative === '' ? '/' : '/' . $relative;
                }

                // خارج از ریشه: فقط نام فایل پایانی برای دیباگ نگه داشته می‌شود.
                $basename = basename( $p );
                return self::PLACEHOLDER_PATH . ( $basename !== '' ? '/' . $basename : '' );
        }

        /**
         * Redact بازگشتی آرایه (مقادیر رشته redact، کلیدها حفظ می‌شوند).
         * مقدارهای عددی/بول بدون تغییر می‌مانند؛ رشتهٔ بلند کوتاه می‌شود.
         */
        public static function array_walk( $value ) {
                if ( is_string( $value ) ) {
                        $value = self::text( $value );
                        if ( function_exists( 'mb_strlen' ) && mb_strlen( $value, 'UTF-8' ) > self::MAX_STRING_LENGTH ) {
                                $value = mb_substr( $value, 0, self::MAX_STRING_LENGTH, 'UTF-8' ) . '…<truncated>';
                        }
                        return $value;
                }
                if ( is_array( $value ) ) {
                        $out = array();
                        foreach ( $value as $k => $v ) {
                                $out[ $k ] = self::array_walk( $v );
                        }
                        return $out;
                }
                return $value;
        }

        /**
         * نمونهٔ متنی برای نمایش: حداکثر N کاراکتر + redact.
         */
        public static function sample( string $text, int $max_chars = 300 ): string {
                $text = self::text( $text );
                if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
                        $text = mb_substr( $text, 0, $max_chars, 'UTF-8' ) . '…';
                }
                return $text;
        }
}
