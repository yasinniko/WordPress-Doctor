<?php
/**
 * R-LOG-001 — خطاهای تکراری PHP در لاگ (بر پایهٔ تحلیل opt-in لاگ).
 *
 * نکته: خطای ثبت‌شده در لاگ واقعی است، اما ممکن است قدیمی باشد؛
 * برای همین طبقه‌بندی probable است و freshness ذکر می‌شود.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class PhpRepeatedErrorsRule extends AbstractRule {

        public function id(): string { return 'R-LOG-001'; }
        public function version(): string { return '1.0.0'; }
        public function title_fa(): string { return 'خطاهای تکراری PHP در فایل لاگ'; }

        public function evaluate( array $evidence, array $settings ): ?Finding {
                $ev = $this->first_ok( $evidence, 'environment', 'log_tail' );

                if ( null === $ev ) {
                        $any = $this->evidence_from( $evidence, 'environment' );
                        $skipped_or_unknown = false;
                        foreach ( $any as $e ) {
                                if ( $e instanceof Evidence && Evidence::STATUS_SKIPPED === $e->status() ) {
                                        $skipped_or_unknown = true;
                                }
                        }
                        if ( array() === $any || $skipped_or_unknown ) {
                                return null; // تحلیل لاگ درخواست نشده → سکوت (not insufficient finding).
                        }
                        return $this->insufficient( array( 'environment/log_tail' ), 'تحلیل لاگ انجام نشد.' );
                }

                $summary = (array) $ev->measurement( 'summary', array() );
                if ( array() === $summary ) {
                        // ساختار files: هر فایل یک summary دارد؛ از files خوانده می‌شود.
                        $files = (array) $ev->measurement( 'files', array() );
                        $by_type = array();
                        $groups  = array();
                        $last_seen = null;
                        foreach ( $files as $file ) {
                                if ( ! is_array( $file ) || empty( $file['allowed'] ) ) {
                                        continue;
                                }
                                foreach ( (array) ( $file['by_type'] ?? array() ) as $type => $c ) {
                                        $by_type[ $type ] = ( $by_type[ $type ] ?? 0 ) + (int) $c;
                                }
                                foreach ( (array) ( $file['repeat_groups'] ?? array() ) as $g ) {
                                        $groups[] = $g;
                                }
                                if ( isset( $file['last_seen'] ) ) {
                                        $last_seen = $file['last_seen'];
                                }
                        }
                        $summary = array(
                                'by_type'      => $by_type,
                                'repeat_groups' => $groups,
                                'last_seen'    => $last_seen,
                        );
                }

                $min_repeat = (int) ( $settings['php_errors_repeat_min'] ?? 10 );
                $groups     = (array) ( $summary['repeat_groups'] ?? array() );
                $worst      = null;
                foreach ( $groups as $g ) {
                        if ( is_array( $g ) && isset( $g['count'] ) && (int) $g['count'] >= $min_repeat ) {
                                if ( null === $worst || (int) $g['count'] > (int) $worst['count'] ) {
                                        $worst = $g;
                                }
                        }
                }

                if ( null === $worst ) {
                        return null;
                }

                $is_fatal = isset( $worst['type'] ) && 'fatal error' === strtolower( (string) $worst['type'] );
                $severity = $is_fatal ? Finding::SEV_HIGH : Finding::SEV_MEDIUM;

                $sample = isset( $worst['sample'] ) ? (string) $worst['sample'] : '';
                $last_seen = isset( $summary['last_seen'] ) ? (string) $summary['last_seen'] : 'نامشخص';

                return new Finding(
                        $this->id(),
                        $this->version(),
                        $severity,
                        Finding::CLS_PROBABLE,
                        Finding::CONF_MEDIUM,
                        array( 'environment/log_tail' ),
                        sprintf( '%d تکرار (نوع: %s)', (int) $worst['count'], isset( $worst['type'] ) ? $worst['type'] : 'unknown' ),
                        (string) $min_repeat . ' تکرار',
                        'تکرار',
                        $this->title_fa(),
                        sprintf(
                                "یک الگوی خطای PHP دست‌کم %d بار تکرار شده است.%s آخرین زمان ثبت‌شده در بخش خوانده‌شدهٔ لاگ: %s. توجه: این الگو از انتهای لاگ خوانده شده و نمونهٔ کامل تاریخچه نیست.",
                                (int) $worst['count'],
                                $sample !== '' ? "\nنمونهٔ redact‌شده: " . $sample : '',
                                $last_seen
                        ),
                        'خطاهای تکراری معمولاً به افزونه/قالب ناسازگار با نسخهٔ PHP اشاره دارند و می‌توانند کارکرد بخشی از سایت را مختل کنند و لاگ را بزرگ کنند.',
                        "راهکار کم‌خطر:\n1) از «منبع» در نمونهٔ خطا مشخص کنید کدام افزونه/قالب خطا را تولید می‌کند.\n2) افزونهٔ مربوط را به آخرین نسخه به‌روزرسانی کنید.\n3) در staging نسخهٔ PHP را تست کنید؛ اگر خطا از deprecation/notice است و افزونهٔ مسئول بروزرسانی ندارد، تا حذف خطا فعال بودن WP_DEBUG_DISPLAY را توصیه نمی‌کنیم.\n4) برای کاهش نویز می‌توانید WP_DEBUG_LOG را موقتاً خاموش کنید (خاموش کردن debug مجاز است، فعال کردن نه).\n\nتوجه: این ابزار هیچ‌وقت خودکار debug را تغییر نمی‌دهد.",
                        'دسترسی به فایل‌های افزونه/قالب یا هماهنگی با توسعه‌دهنده؛ فعال بودن تحلیل لاگ در تنظیمات این افزونه.',
                        'تغییری توسط این ابزار اعمال نشده است؛ اگر WP_DEBUG را برای بررسی خاموش کرده‌اید، مقدار قبلی را بازگردانید.',
                        $this->id() . '|' . ( $is_fatal ? 'fatal' : 'regular' )
                );
        }
}
