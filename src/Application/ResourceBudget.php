<?php
/**
 * ResourceBudget — کنترل بودجهٔ تجمعی منابع در طول یک اسکن. (Phase 6.1, R004)
 *
 * بودجه‌ها «تجمعی» هستند (در کل اسکن، نه صرفاً هر Collector):
 *  - wall_time_total_s : سقف زمان کل گام‌های اسکن
 *  - memory_headroom_mb: حداقل حافظهٔ آزاد پیش از آغاز گام سنگین
 *  - evidence_rows_total / findings_total: سقف ردیف‌های ذخیره‌شده
 *  - log_bytes_total   : سقف بایت خوانده‌شده از فایل‌های لاگ
 *
 * رفتار در نزدیکی سقف: آغاز گام سنگین جدید متوقف می‌شود، وضعیت partial
 * با reason معتبر ثبت می‌شود و داده‌های قبلی حفظ می‌شوند.
 *
 * محدودیت صادقانه: در PHP جلوگیری «قطعی» از OOM ممکن نیست؛ این کنترل‌ها
 * احتمال مواجهه با سقف حافظه را به‌شدت کم می‌کنند (docs/RESOURCE-BUDGET.md).
 */

namespace WpDoctor\Application;

defined( 'ABSPATH' ) || exit;

final class ResourceBudget {

        /** سقف‌های پیش‌فرض پروفایل هاست اشتراکی ۱۲۸MiB. */
        public const DEFAULTS = array(
                'wall_time_total_s'  => 120.0,  // ۲ دقیقه مجموع اجرای collectorها
                'memory_headroom_mb' => 16.0,   // پیش از شروع گام، این مقدار باید آزاد بماند
                'evidence_rows_total' => 400,   // مجموع ردیف‌های شواهد
                'findings_total'      => 200,   // سقف یافته‌های یک اسکن
                'log_bytes_total'     => 16777216, // 16 MiB مجموع بایت خوانده‌شدهٔ لاگ
        );

        /** @var array سقف‌ها */
        private $limits;

        /** @var array مصرف تجمعی */
        private $used;

        public function __construct( array $limits = array(), array $used = array() ) {
                $this->limits = array_merge( self::DEFAULTS, $limits );
                $this->used   = array_merge(
                        array(
                                'wall_time_s'  => 0.0,
                                'evidence_rows' => 0,
                                'findings'     => 0,
                                'log_bytes'    => 0,
                        ),
                        $used
                );
        }

        public static function from_settings(): self {
                // سقف‌ها فعلاً ثابتِ امن هستند؛ تنظیم‌پذیری در بازهٔ امن فاز آتی است.
                return new self();
        }

        /** ساخت از مقدار ذخیره‌شده در رکورد اسکن. */
        public static function from_usage( array $used ): self {
                return new self( array(), $used );
        }

        public function used(): array {
                return $this->used;
        }

        /** ثبت مصرف یک گام. */
        public function consume( string $key, $amount ): void {
                if ( ! isset( $this->used[ $key ] ) ) {
                        $this->used[ $key ] = 0;
                }
                $this->used[ $key ] = $this->used[ $key ] + $amount;
        }

        /**
         * آیا گام سنگین جدید قابل شروع است؟
         *
         * @return array {ok: bool, reason_fa: string|null}
		 */
        public function can_start_step(): array {
                // ۱) زمان تجمعی.
                if ( (float) $this->used['wall_time_s'] >= (float) $this->limits['wall_time_total_s'] ) {
                        return array(
                                'ok'        => false,
                                'reason_fa' => sprintf(
                                        'سقف زمان تجمعی اسکن (%d ثانیه) پر شده؛ برای محافظت از منابع هاست، گام سنگین جدید آغاز نشد.',
                                        (int) $this->limits['wall_time_total_s']
                                ),
                        );
                }

                // ۲) حافظهٔ آزاد (در حد قابلیت‌های PHP).
                $headroom = self::memory_headroom_bytes();
                if ( false !== $headroom && $headroom < ( (float) $this->limits['memory_headroom_mb'] ) * 1048576 ) {
                        return array(
                                'ok'        => false,
                                'reason_fa' => 'حافظهٔ آزاد PHP به حد سررسید رسیده؛ برای جلوگیری از خطای حافظه، گام سنگین جدید آغاز نشد.',
                        );
                }

                // ۳) سقف ردیف‌های شواهد.
                if ( (int) $this->used['evidence_rows'] >= (int) $this->limits['evidence_rows_total'] ) {
                        return array(
                                'ok'        => false,
                                'reason_fa' => 'سقف تعداد ردیف‌های شواهد این اسکن پر شده است.',
                        );
                }

                // ۴) سقف بایت لاگ.
                if ( (int) $this->used['log_bytes'] >= (int) $this->limits['log_bytes_total'] ) {
                        return array(
                                'ok'        => false,
                                'reason_fa' => 'سقف حجم خواندن فایل‌های لاگ در این اسکن پر شده است.',
                        );
                }

                return array( 'ok' => true, 'reason_fa' => null );
        }

        /**
         * بایت حافظهٔ آزاد تا سقف memory_limit (یا false اگر نامشخص/بدون سقف).
		 */
        public static function memory_headroom_bytes() {
                $limit = ini_get( 'memory_limit' );
                if ( false === $limit || '-1' === $limit ) {
                        return false; // بدون سقف — کنترل حافظهٔ هارد معنا ندارد.
                }
                $limit_bytes = self::parse_bytes( (string) $limit );
                if ( $limit_bytes <= 0 ) {
                        return false;
                }
                return max( 0, $limit_bytes - memory_get_usage( true ) );
        }

        /** پارس مقدار memory_limit (128M / 1G / 268435456). */
        public static function parse_bytes( string $value ): int {
                $value = trim( $value );
                if ( ctype_digit( $value ) ) {
                        return (int) $value;
                }
                $unit = strtolower( substr( $value, -1 ) );
                $num  = (int) $value;
                switch ( $unit ) {
                        case 'g': return $num * 1073741824;
                        case 'm': return $num * 1048576;
                        case 'k': return $num * 1024;
                        default:  return $num;
                }
        }
}
