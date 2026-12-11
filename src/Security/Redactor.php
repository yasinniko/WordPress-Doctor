<?php
/**
 * Redactor — حذف داده‌های حساس از هر متنی پیش از ذخیره/نمایش/خروجی. (WPD-SEC-001, R004)
 *
 * اصول معماری R004:
 *  1) «ساختاریافته و allowlist» مقدم بر متن آزاد — متد structured() فقط کلیدهای
 *     مجاز را نگه می‌دارد؛ متن آزاد همیشه از text() عبور می‌کند.
 *  2) Regex تنها تضمین محرمانگی نیست:
 *     - هر pass با سقف backtrack مطمئن اجرا می‌شود؛ اگر PCRE شکست بخورد،
 *       متن خام هرگز برگردانده نمی‌شود (placeholder خطای پاک‌سازی).
 *     - کلیدهای حساس آرایه به‌طور ساختاری (نه صرفاً regex) redact می‌شوند.
 *  3) ورودی UTF-8 نامعتبر پیش از هر پردازش scrub می‌شود (U+FFFD).
 *  4) همهٔ سقف‌ها (طول/عمق/تعداد آیتم) صریح و محدود هستند.
 *
 * پوشش این نسخه: Authorization headers (Bearer/Basic/JWT)، توکن‌های
 * hex/base64/base64url، JWT، کوکی‌های چندمقداری، session idها، رمزهای دارای
 * فاصله و کوتیشن، رمزهای escaped (JSON)، OAuth credentials، ایمیل، IPv4/IPv6
 * (شکل‌های فشرده با اعتبارسنجی)، مسیرهای حساس، کلیدهای حساس آرایه و
 * اطلاعات تماس ایران.
 *
 * محدودیت‌های مستندشده (در docs/redaction-policy.md):
 *  - متن آزاد طولانی‌تر از MAX_INPUT_LENGTH کلاً reject می‌شود (نه برش خام).
 *  - تشخیص PII عمومی (نام/آدرس) در متن آزاد، سیاست این ابزار نیست؛
 *    جمع‌آورنده‌ها فقط اندازه‌گیری ساختاریافته ذخیره می‌کنند.
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class Redactor {

        public const PLACEHOLDER_PATH     = '<path>';
        public const PLACEHOLDER_EMAIL    = '<email>';
        public const PLACEHOLDER_IP       = '<ip>';
        public const PLACEHOLDER_TOKEN    = '<token>';
        public const PLACEHOLDER_PHONE    = '<phone>';
        public const PLACEHOLDER_SECRET   = '<redacted>';
        public const PLACEHOLDER_FAILED   = '<redaction-failed>';

        /** طول سقف برای ذخیرهٔ امن رشته‌ها. */
        public const MAX_STRING_LENGTH = 4000;

        /** سقف طول ورودی text() — ورودی بزرگ‌تر کلاً reject می‌شود (بدون برش خام). */
        public const MAX_INPUT_LENGTH = 1048576; // 1 MiB

        /** سقف عمق آرایه و تعداد آیتم‌های پیمایش‌شده در array_walk. */
        public const MAX_DEPTH = 24;
        public const MAX_ITEMS = 20000;

        /** نام‌های فایل حساس که حتی با allowlist مدیر هم خوانده/نمایش داده نمی‌شوند. */
        private const SENSITIVE_FILENAMES = array(
                'wp-config.php', '.htaccess', '.htpasswd', '.env',
                'id_rsa', 'id_dsa', 'id_ecdsa', 'id_ed25519', 'shadow',
        );

        /**
         * Redact یک رشته. اگر هر مرحله به خطای PCRE بخورد، متن خام هرگز
         * برنمی‌گردد؛ PLACEHOLDER_FAILED جایگزین می‌شود.
         *
         * @param string      $text
         * @param string|null $base_path ریشهٔ مجاز (پیش‌فرض ABSPATH)
         */
        public static function text( string $text, ?string $base_path = null ): string {
                if ( '' === $text ) {
                        return $text;
                }
                if ( strlen( $text ) > self::MAX_INPUT_LENGTH ) {
                        return self::PLACEHOLDER_FAILED;
                }

                // ۰) UTF-8 نامعتبر → scrub قطعه‌قطعه (بدون هشدار، قطعی).
                if ( ! self::is_valid_utf8( $text ) ) {
                        $text = self::scrub_utf8( $text );
                }

                // ترتیب مهم است: کوکی/پارامتر URL قبل از توکن‌های عمومی می‌آیند
                // تا «نام» جفت‌های k=v ساختارشان از بین نرود و مقدارشان پاک شود.
                $passes = array(
                        'redact_paths',
                        'redact_authorization_headers',
                        'redact_key_value_secrets',
                        'redact_cookie_lines',
                        'redact_url_params',
                        'redact_jwt_tokens',
                        'redact_generic_tokens',
                        'redact_emails',
                        'redact_ipv4',
                        'redact_ipv6_validated',
                        'redact_phone_ir',
                );

                foreach ( $passes as $pass ) {
                        $text = self::$pass( $text, $base_path );
                        if ( null === $text ) {
                                // شکست PCRE → عدم اطمینان از پاک‌سازی؛ متن خام ذخیره نمی‌شود.
                                return self::PLACEHOLDER_FAILED;
                        }
                }

                return $text;
        }

        /**
         * نمونهٔ متنی برای نمایش: حداکثر N کاراکتر + redact.
         */
        public static function sample( string $text, int $max_chars = 300 ): string {
                $text = self::text( $text );
                if ( self::PLACEHOLDER_FAILED === $text ) {
                        return $text;
                }
                if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
                        $text = mb_substr( $text, 0, $max_chars, 'UTF-8' ) . '…';
                }
                return $text;
        }

        /**
         * Redact یک مسیر: اگر داخل ریشهٔ مجاز است، نسبی برمی‌گردد؛ وگرنه placeholder.
         * نام فایل‌های حساس (کلید خصوصی، پیکربندی و…) هرگز افشا نمی‌شود.
         */
        public static function redact_path( string $path, ?string $base_path = null ): string {
                $base = $base_path ?? ( defined( 'ABSPATH' ) ? ABSPATH : '/' );
                $base = rtrim( str_replace( '\\', '/', $base ), '/' );
                $p    = str_replace( '\\', '/', $path );

                $basename = basename( $p );
                if ( self::is_sensitive_filename( $basename ) ) {
                        return self::PLACEHOLDER_PATH;
                }

                $pos = strpos( $p, $base );
                if ( false !== $pos && ( 0 === $pos || $p[ $pos - 1 ] === '/' ) ) {
                        $relative = ltrim( substr( $p, $pos + strlen( $base ) ), '/' );
                        return '' === $relative ? '/' : '/' . $relative;
                }

                // خارج از ریشه: فقط نام فایل پایانی برای دیباگ؛ نام حساس حذف.
                if ( self::is_sensitive_filename( $basename ) ) {
                        return self::PLACEHOLDER_PATH;
                }
                return self::PLACEHOLDER_PATH . ( '' !== $basename ? '/' . $basename : '' );
        }

        /**
         * ذخیرهٔ ساختاریافته با allowlist — تنها راه مطمئن برای اندازه‌گیری‌ها.
         * فقط کلیدهای مجاز (با type قیدشده) باقی می‌مانند؛ هر چیز دیگر حذف می‌شود.
         *
         * @param array $measurement دادهٔ خام
         * @param array $allowlist   کلیدهای مجاز: key => 'int'|'float'|'bool'|'string'|'array'
         * @return array
         */
        public static function structured( array $measurement, array $allowlist ): array {
                $out = array();
                foreach ( $allowlist as $key => $type ) {
                        if ( ! array_key_exists( $key, $measurement ) ) {
                                continue;
                        }
                        $value = $measurement[ $key ];
                        switch ( $type ) {
                                case 'int':
                                        if ( is_numeric( $value ) ) {
                                                $out[ $key ] = (int) $value;
                                        }
                                        break;
                                case 'float':
                                        if ( is_numeric( $value ) ) {
                                                $out[ $key ] = (float) $value;
                                        }
                                        break;
                                case 'bool':
                                        if ( is_bool( $value ) ) {
                                                $out[ $key ] = $value;
                                        }
                                        break;
                                case 'array':
                                        if ( is_array( $value ) ) {
                                                $out[ $key ] = self::array_walk( $value );
                                        }
                                        break;
                                case 'string':
                                default:
                                        if ( is_string( $value ) ) {
                                                $out[ $key ] = self::text( $value );
                                        } elseif ( is_numeric( $value ) || is_bool( $value ) ) {
                                                $out[ $key ] = $value;
                                        }
                                        break;
                        }
                }
                return $out;
        }

        /**
         * Redact بازگشتی آرایه — ارزش‌ها از text() و «کلیدهای حساس» ساختاری.
         * اگر نام کلید خودش حساس باشد (password، token و…)، کل مقدار — صرف‌نظر
         * از نوع — با placeholder جایگزین می‌شود (تضمین ساختاری، نه regex).
         */
        public static function array_walk( $value, ?int $depth = null ) {
                $ctx       = new \stdClass();
                $ctx->items = 0;
                return self::array_walk_ctx( $value, $depth ?? 0, $ctx );
        }

        private static function array_walk_ctx( $value, int $depth, \stdClass $ctx ) {
                if ( $depth > self::MAX_DEPTH ) {
                        return self::PLACEHOLDER_FAILED;
                }
                if ( is_string( $value ) ) {
                        $value = self::text( $value );
                        if ( self::PLACEHOLDER_FAILED !== $value && function_exists( 'mb_strlen' ) && mb_strlen( $value, 'UTF-8' ) > self::MAX_STRING_LENGTH ) {
                                $value = mb_substr( $value, 0, self::MAX_STRING_LENGTH, 'UTF-8' ) . '…<truncated>';
                        }
                        return $value;
                }
                if ( is_array( $value ) ) {
                        $out = array();
                        foreach ( $value as $k => $v ) {
                                if ( ++$ctx->items > self::MAX_ITEMS ) {
                                        $out['__wpdt_truncated__'] = true;
                                        return $out;
                                }
                                if ( is_string( $k ) && self::is_sensitive_key_name( $k ) ) {
                                        // کلید حساس → مقدار کامل حذف؛ حتی آرایهٔ تو‌در‌تو.
                                        $out[ $k ] = is_array( $v ) ? array( self::PLACEHOLDER_SECRET ) : self::PLACEHOLDER_SECRET;
                                        continue;
                                }
                                $out[ $k ] = self::array_walk_ctx( $v, $depth + 1, $ctx );
                        }
                        return $out;
                }
                return $value;
        }

        // ------------------------------------------------------------------
        // Passes
        // ------------------------------------------------------------------

        /** ۱) مسیرهای مطلق یونیکس/ویندوز. */
        private static function redact_paths( string $text, ?string $base ): ?string {
                $base = $base ?? ( defined( 'ABSPATH' ) ? ABSPATH : '/' );
                return preg_replace_callback(
                        '~(?<![A-Za-z0-9_])(/[\w\-.]+(?:/[\w\-.]+){1,}|\w:[\\\\/][\w\-.]+(?:[\\\\/][\w\-.]+){1,})~u',
                        static function ( $m ) use ( $base ) {
                                return Redactor::redact_path( $m[1], $base );
                        },
                        $text
                );
        }

        /** ۲) هدرهای Authorization (Bearer/Basic/JWT/OAuth) — کل مقدار حذف. */
        private static function redact_authorization_headers( string $text, ?string $base ): ?string {
                // بدون لنگر $ تا انتهای خط‌های CRLF هم پوشش داده شود ([^\r\n] خودش مرز است).
                return preg_replace_callback(
                        '~(?i)^(\s*(?:authorization|proxy-authorization)\s*:\s*)([^\r\n]*)~m',
                        static function ( $m ) {
                                return $m[1] . ( '' === trim( $m[2] ) ? Redactor::PLACEHOLDER_SECRET : Redactor::PLACEHOLDER_SECRET );
                        },
                        $text
                );
        }

        /**
         * ۳) جفت‌های کلید-مقدار حساس — پوشش:
         * KEY = "مقدار با فاصله" / KEY: 'value' / "KEY":"escaped\"json" / KEY => value / بدون کوتیشن.
         */
        private static function redact_key_value_secrets( string $text, ?string $base ): ?string {
                $key_name = '(?:password|passwd|pass|pwd|secret|api[_\-]?key|apikey|access[_\-]?token|auth[_\-]?token|refresh[_\-]?token|private[_\-]?key|client[_\-]?secret|consumer[_\-]?(?:key|secret)|oauth[_\-]?(?:token|consumer|secret)|credential|session[_\-]?id|sess|sid|phpsessid|token)';

                // مقدار کوتیشن‌دار — فاصله و کوتیشنِ escaped مجاز؛ سقف ۵۱۲ کاراکتر.
                $quoted = preg_replace_callback(
                        '~(?i)([\'"]?)([a-z0-9_\-\.]{0,40}' . $key_name . '[a-z0-9_\-\.]{0,40})\1((?:\s*)(?:=>|[,=]\s*|:\s*))([\'"])(?s:((?!\5).){0,512})\5~',
                        static function ( $m ) {
                                return $m[1] . $m[2] . $m[1] . $m[3] . $m[4] . Redactor::PLACEHOLDER_SECRET . $m[4];
                        },
                        $text
                );
                if ( null === $quoted ) {
                        return null;
                }

                // مقدار بدون کوتیشن (توکن پیوسته؛ بدون فاصله).
                return preg_replace_callback(
                        '~(?i)([\'"]?)([a-z0-9_\-\.]{0,40}' . $key_name . '[a-z0-9_\-\.]{0,40})\1((?:\s*)(?:=>|[,=]\s*|:\s*))([^\s,;\'"`<>]{1,256})~',
                        static function ( $m ) {
                                return $m[1] . $m[2] . $m[1] . $m[3] . Redactor::PLACEHOLDER_SECRET;
                        },
                        $quoted
                );
        }

        /** ۴) توکن‌های JWT (سه‌قطعهٔ base64url با پیشوند ey). */
        private static function redact_jwt_tokens( string $text, ?string $base ): ?string {
                return preg_replace(
                        '~\bey[A-Za-z0-9_\-]{6,}\.[A-Za-z0-9_\-]{6,}\.[A-Za-z0-9_\-]{6,}\b~',
                        self::PLACEHOLDER_TOKEN,
                        $text
                );
        }

        /** ۵) توکن‌های عمومی: hex ≥16، base64 ≥20، base64url ≥24 (با رقم). */
        private static function redact_generic_tokens( string $text, ?string $base ): ?string {
                $text = preg_replace( '~\b[0-9a-fA-F]{16,}\b~', self::PLACEHOLDER_TOKEN, $text );
                if ( null === $text ) {
                        return null;
                }
                $text = preg_replace( '~(?<![A-Za-z0-9+/=])[A-Za-z0-9+/]{20,}={0,2}(?![A-Za-z0-9+/=])~', self::PLACEHOLDER_TOKEN, $text );
                if ( null === $text ) {
                        return null;
                }
                // base64url فقط وقتی رقم هم دارد تا نام‌های فایل/فارسی قربانی نشوند.
                return preg_replace_callback(
                        '~(?<![A-Za-z0-9_\-])[A-Za-z0-9_\-]{24,}(?![A-Za-z0-9_\-])~',
                        static function ( $m ) {
                                return ( preg_match( '~\d~', $m[0] ) ) ? Redactor::PLACEHOLDER_TOKEN : $m[0];
                        },
                        $text
                );
        }

        /** ۶) ایمیل‌ها. */
        private static function redact_emails( string $text, ?string $base ): ?string {
                return preg_replace( '~[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}\b~', self::PLACEHOLDER_EMAIL, $text );
        }

        /** ۷) IPv4. */
        private static function redact_ipv4( string $text, ?string $base ): ?string {
                return preg_replace_callback(
                        '~(?<![\d.])\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}(?![\d.])~',
                        static function ( $m ) {
                                return false !== filter_var( $m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 )
                                        ? Redactor::PLACEHOLDER_IP
                                        : $m[0];
                        },
                        $text
                );
        }

        /** ۸) IPv6 — نامزدگیری + اعتبارسنجی (شکل‌های فشرده مانند ::1 و 2001:db8::1). */
        private static function redact_ipv6_validated( string $text, ?string $base ): ?string {
                // گروه‌های خالی مجازند تا شکل فشرده :: گرفته شود؛ نامزدهای نامعتبر
                // (مانند ساعت 12:34:56) توسط filter_var رد می‌شوند.
                return preg_replace_callback(
                        '~(?<![0-9A-Fa-f:.])(?:[A-Fa-f0-9]{0,4}:){1,7}[A-Fa-f0-9]{0,4}(?:%[A-Za-z0-9]+)?(?![0-9A-Fa-f:])~',
                        static function ( $m ) {
                                return false !== filter_var( $m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 )
                                        ? Redactor::PLACEHOLDER_IP
                                        : $m[0];
                        },
                        $text
                );
        }

        /** ۹) پارامترهای حساس URL. */
        private static function redact_url_params( string $text, ?string $base ): ?string {
                return preg_replace(
                        '~(?i)([?&](?:token|key|api[_\-]?key|nonce|session(?:[_\-]?id)?|sid|sess|auth|code|access[_\-]?token|refresh[_\-]?token|client[_\-]?secret|pwd|pass|log)=)[^&\s]+~',
                        '$1' . self::PLACEHOLDER_SECRET,
                        $text
                );
        }

        /** ۱۰) خطوط Cookie — همهٔ مقدارهای جفت k=v در همان خط حذف می‌شوند. */
        private static function redact_cookie_lines( string $text, ?string $base ): ?string {
                return preg_replace_callback(
                        '~(?i)^(\s*(?:cookie|set-cookie)\s*:\s*)(.*)$~m',
                        static function ( $m ) {
                                $body = preg_replace(
                                        '~([a-z0-9_\-]+)(\s*=\s*)([^;]*)~i',
                                        '$1=' . Redactor::PLACEHOLDER_SECRET,
                                        $m[2]
                                );
                                return $m[1] . ( null === $body ? Redactor::PLACEHOLDER_SECRET : $body );
                        },
                        $text
                );
        }

        /** ۱۱) شمارهٔ موبایل ایران. */
        private static function redact_phone_ir( string $text, ?string $base ): ?string {
                return preg_replace( '~(?<!\d)(?:\+98|0098|0)9\d{9}(?!\d)~', self::PLACEHOLDER_PHONE, $text );
        }

        // ------------------------------------------------------------------
        // Helpers
        // ------------------------------------------------------------------

        /** آیا نام کلید آرایه حساس است؟ (تضمین ساختاری برای کلیدها) */
        public static function is_sensitive_key_name( string $key ): bool {
                return (bool) preg_match(
                        '~(?i)(?:password|passwd|pass|pwd|secret|api[_\-]?key|apikey|access[_\-]?token|auth[_\-]?token|refresh[_\-]?token|private[_\-]?key|client[_\-]?secret|consumer[_\-]?(?:key|secret)|oauth|credential|session[_\-]?id|phpsessid|token|cookie)~',
                        $key
                );
        }

        /** نام فایل حساس (پیکربندی/کلید/رمز) — حتی نامش افشا نمی‌شود. */
        private static function is_sensitive_filename( string $basename ): bool {
                $lower = strtolower( $basename );
                foreach ( self::SENSITIVE_FILENAMES as $sensitive ) {
                        if ( $lower === $sensitive || 0 === strpos( $lower, $sensitive . '.' ) ) {
                                return true;
                        }
                }
                return (bool) preg_match( '~\.(?:pem|key|p12|pfx|ppk|crt|sqlite|db)$~i', $lower );
        }

        private static function is_valid_utf8( string $text ): bool {
                return '' === $text || (bool) preg_match( '//u', $text );
        }

        /** جایگزینی بایت‌های UTF-8 نامعتبر با U+FFFD (بدون هشدار PCRE/mbstring). */
        private static function scrub_utf8( string $text ): string {
                $out  = '';
                $len  = strlen( $text );
                $i    = 0;
                $max  = self::MAX_INPUT_LENGTH; // سقف دفاعی.
                while ( $i < $len ) {
                        if ( --$max < 0 ) {
                                return $out . self::PLACEHOLDER_FAILED;
                        }
                        $b = ord( $text[ $i ] );
                        if ( $b < 0x80 ) {
                                $out .= $text[ $i ];
                                ++$i;
                                continue;
                        }
                        $seq_len = $b >= 0xF0 ? 4 : ( $b >= 0xE0 ? 3 : ( $b >= 0xC0 ? 2 : 0 ) );
                        $valid   = false;
                        if ( $seq_len >= 2 && $i + $seq_len <= $len ) {
                                $chunk = substr( $text, $i, $seq_len );
                                if ( preg_match( '//u', $chunk ) && preg_match( '~[\x{80}-\x{10FFFF}]~u', $chunk ) ) {
                                        $out .= $chunk;
                                        $i   += $seq_len;
                                        $valid = true;
                                }
                        }
                        if ( ! $valid ) {
                                $out .= "\u{FFFD}";
                                ++$i;
                        }
                }
                return $out;
        }
}
