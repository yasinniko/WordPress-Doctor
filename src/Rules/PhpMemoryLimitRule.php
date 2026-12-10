<?php
/**
 * R-ENV-001 — محدودیت حافظهٔ PHP پایین.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;
use WpDoctor\Localization\PersianNumbers;

defined( 'ABSPATH' ) || exit;

final class PhpMemoryLimitRule extends AbstractRule {

        public function id(): string { return 'R-ENV-001'; }
        public function version(): string { return '1.0.0'; }
        public function title_fa(): string { return 'محدودیت حافظهٔ PHP پایین برای وردپرس'; }

        public function evaluate( array $evidence, array $settings ): ?Finding {
                $ev = $this->first_ok( $evidence, 'environment', 'wp_api' );

                if ( null === $ev ) {
                        $any = $this->evidence_from( $evidence, 'environment' );
                        if ( array() === $any ) {
                                return null;
                        }
                        return $this->insufficient( array( 'environment/wp_api' ), 'اطلاعات محیط در این اسکن موجود نیست.' );
                }

                $limit = $ev->measurement( 'memory_limit' );
                if ( ! is_numeric( $limit ) || -1 === (int) $limit ) {
                        return $this->insufficient( array( 'environment/wp_api' ), 'مقدار memory_limit نامحدود یا نامشخص است (-1/unknown)؛ ارزیابی ممکن نیست.' );
                }

                $limit_bytes = (int) $limit;
                $low_mb      = (int) ( $settings['memory_limit_low_mb'] ?? 64 );
                $low_bytes   = $low_mb * 1048576;
                $recommended = 128 * 1048576;

                if ( $limit_bytes > $low_bytes ) {
                        return null; // بالاتر از آستانهٔ «پایین».
                }

                // بین آستانهٔ پایین و 96MB => low؛ زیر آستانه => medium.
                $severity = $limit_bytes <= $low_bytes / 2 ? Finding::SEV_MEDIUM : Finding::SEV_LOW;

                $mb = (string) round( $limit_bytes / 1048576 );
                $mb_fa = PersianNumbers::latin_to_fa( $mb );

                return new Finding(
                        $this->id(),
                        $this->version(),
                        $severity,
                        Finding::CLS_CONFIRMED,
                        Finding::CONF_HIGH,
                        array( 'environment/wp_api' ),
                        $mb_fa . ' مگابایت',
                        sprintf( 'پایین‌تر از %s مگابایت (پیشنهاد عمومی هاست اشتراکی: ۱۲۸ مگابایت)', PersianNumbers::latin_to_fa( (string) $low_mb ) ),
                        'مگابایت',
                        $this->title_fa(),
                        sprintf( 'مقدار memory_limit این محیط %s است (WP_MEMORY_LIMIT وردپرس جداگانه است). برای سایت‌های فارسی با افزونه‌های متعدد و ووکامرس معمولاً حداقل ۱۲۸ مگابایت توصیه می‌شود.', $mb_fa . ' مگابایت' ),
                        'در بارگذاری صفحات یا اجرای عملیات‌های سنگین (خروجی گزارش، آپدیت، پردازش سفارش) ممکن است خطای «Allowed memory size exhausted» رخ دهد.',
                        "راهکار کم‌خطر:\n1) ابتدا بررسی کنید واقعاً خطای حافظه رخ داده است یا نه (بازرس لاگ را با opt-in فعال کنید).\n2) در صورت نیاز، از میزبان بخواهید memory_limit را به ۱۲۸M ارتقا دهد؛ یا در فایل wp-config.php مقدار WP_MEMORY_LIMIT را تعیین کنید (define('WP_MEMORY_LIMIT', '128M')).\n3) ارتقای مقدار به‌تنینه سایت را سریع‌تر نمی‌کند؛ فقط سقف حافظه را بالا می‌برد.",
                        'دسترسی به wp-config.php یا پشتیبانی میزبان.',
                        'مقدار قبلی را در wp-config.php ثبت کرده و در صورت بروز مشکل بازگردانی کنید. تغییر این مقدار ریسک دیتا ندارد.',
                        $this->id() . '|' . $mb_fa
                );
        }
}
