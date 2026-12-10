<?php
/**
 * R-CRON-001 — رویدادهای کرون عقب‌افتاده.
 *
 * نکتهٔ مهم: عقب‌افتادگی به‌تنهایی خرابی cron را اثبات نمی‌کند
 * (کرون وردپرس lazy است)؛ طبقه‌بندی پیش‌فرض probable است، مگر آنکه
 * DISABLE_WP_CRON فعال باشد و شواهد اجرای سیستم بیرونی موجود نباشد.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class CronOverdueRule extends AbstractRule {

        public function id(): string { return 'R-CRON-001'; }
        public function version(): string { return '1.0.0'; }
        public function title_fa(): string { return 'عقب‌افتادگی رویدادهای زمان‌بندی‌شده (کرون)'; }

        public function evaluate( array $evidence, array $settings ): ?Finding {
                $ev = $this->first_ok( $evidence, 'cron', 'wp_cron_array' );

                if ( null === $ev ) {
                        $any = $this->evidence_from( $evidence, 'cron' );
                        if ( array() === $any ) {
                                return null;
                        }
                        return $this->insufficient( array( 'cron/wp_cron_array' ), 'آرایهٔ کرون قابل خواندن نبود.' );
                }

                $overdue_count = (int) $ev->measurement( 'overdue_count', 0 );
                if ( $overdue_count <= 0 ) {
                        return null;
                }

                $oldest_minutes   = $ev->measurement( 'oldest_overdue_minutes' );
                $oldest_minutes   = is_numeric( $oldest_minutes ) ? (int) $oldest_minutes : null;
                $disabled         = (bool) $ev->measurement( 'disabled_wp_cron', false );
                $overdue_events   = (array) $ev->measurement( 'overdue_events', array() );

                $threshold_minutes = (int) ( $settings['cron_overdue_minutes'] ?? 120 );

                // شدت بر اساس دیرکرد قدیمی‌ترین رویداد.
                $severity = Finding::SEV_MEDIUM;
                if ( null !== $oldest_minutes && $oldest_minutes >= 1440 ) {
                        $severity = Finding::SEV_HIGH;
                }

                $hooks = array();
                foreach ( array_slice( $overdue_events, 0, 5 ) as $evt ) {
                        if ( is_array( $evt ) && isset( $evt['hook'] ) ) {
                                $hooks[] = (string) $evt['hook'];
                        }
                }

                // طبقه‌بندی: عقب‌افتادگی واقعیِ ثبت‌شده قطعی است؛ اما «خرابی» probable.
                $classification = Finding::CLS_PROBABLE;
                $confidence     = Finding::CONF_MEDIUM;

                $explanation = sprintf(
                        '%d رویداد زمان‌بندی‌شده بیش از %d دقیقه از زمان مقرر گذشته‌اند%s. قدیمی‌ترین مورد %s دیر دارد.%s',
                        $overdue_count,
                        $threshold_minutes,
                        $hooks ? ' (نمونه hookها: ' . implode( '، ', $hooks ) . ')' : '',
                        null !== $oldest_minutes ? $this->human_minutes( $oldest_minutes ) : 'نامشخص',
                        $disabled ? ' توجه: DISABLE_WP_CRON فعال است و اجرا به سیستم بیرونی (مثلاً crontab میزبان) واگذار شده است.' : ''
                );

                return new Finding(
                        $this->id(),
                        $this->version(),
                        $severity,
                        $classification,
                        $confidence,
                        array( 'cron/wp_cron_array' ),
                        sprintf( '%d رویداد، قدیمی‌ترین: %s', $overdue_count, null !== $oldest_minutes ? $this->human_minutes( $oldest_minutes ) : 'نامشخص' ),
                        sprintf( 'بیش از %d دقیقه دیرکرد', $threshold_minutes ),
                        'رویداد',
                        $this->title_fa(),
                        $explanation . ' کرون وردپرس وابسته به بازدید صفحات است؛ عقب‌افتادگی به‌تنهایی خرابی مکانیزم را اثبات نمی‌کند اما ترافیک کم یا مشکل اجرای wp-cron.php آن را توضیح می‌دهد.',
                        'وظایف زمان‌بندی‌شده (انتشار نوشته‌ها، پشتیبان‌گیری، ایمیلها، به‌روزرسانی) ممکن است با تأخیر یا اصلاً اجرا نشوند.',
                        "راهکار کم‌خطر:\n1) وضعیت اجرای wp-cron را بررسی کنید: اگر DISABLE_WP_CRON فعال است، مطمئن شوید میزبان یک crontab واقعی (مثلاً هر ۵ دقیقه: curl -s " . '"آدرس‌سایت/wp-cron.php?doing_wp_cron"' . ") تنظیم کرده است.\n2) اگر DISABLE_WP_CRON فعال نیست، بازدید کم سایت ممکن است علت باشد؛ راهکار استاندارد، انتقال اجرای کرون به crontab میزبان است.\n3) افزونه‌های دارای رویدادهای عقب‌افتادهٔ زیاد را بررسی کنید (نمونهٔ hookها در شواهد)؛ شاید یک افزونه رویداد تکراری ثبت می‌کند.",
                        'دسترسی به تنظیمات میزبان برای crontab، یا بررسی با پشتیبانی هاست.',
                        'این قاعده هیچ تغییری اعمال نمی‌کند. در صورت تنظیم crontab، با حذف آن، رفتار پیش‌فرض وردپرس برمی‌گردد.',
                        $this->id() . '|' . ( null !== $oldest_minutes ? ( $oldest_minutes >= 1440 ? 'old' : 'recent' ) : 'unknown' )
                );
        }

        private function human_minutes( int $minutes ): string {
                if ( $minutes < 60 ) {
                        return $minutes . ' دقیقه';
                }
                if ( $minutes < 1440 ) {
                        return round( $minutes / 60 ) . ' ساعت';
                }
                return round( $minutes / 1440, 1 ) . ' روز';
        }
}
