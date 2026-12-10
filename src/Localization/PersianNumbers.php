<?php
/**
 * اعداد فارسی/عربی/لاتین — نرمال‌سازی ورودی و قالب‌بندی خروجی.
 *
 * اصول:
 *  - ورودی کاربر با ارقام فارسی/عربی پذیرفته و نرمال می‌شود.
 *  - اعداد نمایشی بر اساس تنظیم «display_digits» فارسی یا لاتین می‌شوند.
 *  - شناسه‌ها/شماره‌های پیگیری با حفظ صفر ابتدایی و بدون حذف رقم نگه داشته
 *    می‌شوند (تبدیل رقم، تعداد رقم را تغییر نمی‌دهد).
 *  - واحد پول: نمایش تنها با واحد صریح؛ تومان/ریال تبدیل صحیح با int/رشتهٔ رقم‌ی
 *    (بدون float برای عملیات مالی).
 */

namespace WpDoctor\Localization;

defined( 'ABSPATH' ) || exit;

final class PersianNumbers {

        public const FA_DIGITS = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
        public const AR_DIGITS = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );

        /** نرمال‌سازی ارقام فارسی/عربی به لاتین (ورودی). */
        public static function normalize( string $value ): string {
                return str_replace( self::AR_DIGITS, self::fa_to_latin_table(), str_replace( self::FA_DIGITS, self::fa_to_latin_table(), $value ) );
        }

        /** تبدیل ارقام لاتین به فارسی (نمایش). */
        public static function latin_to_fa( string $value ): string {
                return str_replace( self::fa_to_latin_table(), self::FA_DIGITS, $value );
        }

        /** آیا رشته حاوی رقم فارسی/عربی است؟ */
        public static function has_fa_digits( string $value ): bool {
                foreach ( self::FA_DIGITS as $d ) {
                        if ( false !== strpos( $value, $d ) ) {
                                return true;
                        }
                }
                foreach ( self::AR_DIGITS as $d ) {
                        if ( false !== strpos( $value, $d ) ) {
                                return true;
                        }
                }
                return false;
        }

        /**
         * قالب‌بندی عدد برای نمایش.
         *
         * @param int|float|string $number
         * @param string           $mode fa-ir|latin
         * @param bool             $thousands جداکنندهٔ هزارگان
         */
        public static function format( $number, string $mode = 'fa-ir', bool $thousands = true ): string {
                if ( is_string( $number ) ) {
                        $number = self::normalize( $number );
                }
                // اعداد صحیح رشته‌ای بزرگ را بدون تبدیل به float قالب می‌کنیم.
                if ( is_int( $number ) ) {
                        $out = number_format( $number, 0, '', $thousands ? ',' : '' );
                } elseif ( is_float( $number ) ) {
                        $out = number_format( $number, 2, '.', $thousands ? ',' : '' );
                } else {
                        $out = (string) $number;
                }
                return 'fa-ir' === $mode
                        ? str_replace( ',', '٬', self::latin_to_fa( $out ) )
                        : $out;
        }

        /** قالب‌بندی حجم بایت (باینری ۱۰۲۴) با واحد فارسی. */
        public static function format_bytes( $bytes, string $mode = 'fa-ir', int $precision = 1 ): string {
                $bytes = (int) $bytes;
                $units = array( 'بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت', 'ترابایت' );
                $i     = 0;
                while ( $bytes >= 1024 && $i < count( $units ) - 1 ) {
                        $bytes /= 1024;
                        ++$i;
                }
                if ( 0 === $i ) {
                        return self::format( (string) (int) $bytes, $mode ) . ' ' . $units[0];
                }
                $out = round( $bytes, $precision );
                $str = number_format( $out, $precision, '.', '' );
                if ( 'fa-ir' === $mode ) {
                        $str = rtrim( rtrim( self::latin_to_fa( $str ), '۰' ), '٫' );
                } else {
                        $str = rtrim( rtrim( $str, '0' ), '.' );
                }
                return $str . ' ' . $units[ $i ];
        }

        /**
         * تبدیل ریال ↔ تومان با محاسبهٔ دقیق بر مبنای رشتهٔ رقم (بدون float).
         * ۱ تومان = ۱۰ ریال. تبدیل فقط مضرب ۱۰ (بدون گردایش).
         *
         * @param string $amount رشتهٔ رقم صحیح (بدون علامت)
         * @param string $from   IRR|Toman
         * @param string $to     IRR|Toman
         * @return array {ok: bool, result: string|null, error: string|null}
         */
        public static function convert_currency_units( string $amount, string $from, string $to ): array {
                $amount = self::normalize( $amount );
                if ( ! preg_match( '/^\d+$/', $amount ) ) {
                        return array( 'ok' => false, 'result' => null, 'error' => 'مقدار ورودی عدد صحیح مثبت نیست.' );
                }
                $from = strtoupper( $from );
                $to   = strtoupper( $to );
                if ( ! in_array( $from, array( 'IRR', 'TOMAN' ), true ) || ! in_array( $to, array( 'IRR', 'TOMAN' ), true ) ) {
                        return array( 'ok' => false, 'result' => null, 'error' => 'واحد پول پشتیبانی نمی‌شود.' );
                }
                if ( $from === $to ) {
                        return array( 'ok' => true, 'result' => $amount, 'error' => null );
                }
                if ( 'IRR' === $from && 'TOMAN' === $to ) {
                        if ( '' === $amount ) {
                                return array( 'ok' => false, 'result' => null, 'error' => 'مقدار خالی است.' );
                        }
                        // تقسیم دقیق بر ۱۰ با رشته — اگر باقیمانده بود خطا (ریال مضرب ۱۰ است).
                        if ( '0' !== substr( $amount, -1 ) ) {
                                return array( 'ok' => false, 'result' => null, 'error' => 'مقدار ریال باید مضرب ۱۰ باشد تا تبدیل بدون کسری به تومان ممکن شود.' );
                        }
                        $div = substr( $amount, 0, -1 );
                        $trimmed = ltrim( $div, '0' );
                        return array( 'ok' => true, 'result' => '' !== $trimmed ? $trimmed : '0', 'error' => null );
                }
                // Toman → IRR: ×۱۰
                return array( 'ok' => true, 'result' => $amount . '0', 'error' => null );
        }

        private static function fa_to_latin_table(): array {
                return array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
        }
}
