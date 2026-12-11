<?php
/**
 * R-DB-001 — حجم autoload گزینه‌های دیتابیس. (نسخهٔ 1.1.0 — WPD-DB-001)
 *
 * شواهد لازم: evidence(source=database, method=bounded_single_pass) —
 * گذر واحد محدود (keyset). سازگار با ساختار قدیمی bounded_batch.
 *
 * قرارداد:
 *  - شدت بر اساس حجم «دقیق در ردیف‌های اندازه‌گیری‌شده» (LENGTH واقعی)؛
 *  - اطمینان/طبقه‌بندی بر اساس measurement_complete + coverage:
 *    کامل + پوشش بالا => confirmed؛ در غیر این صورت probable (عدد lower bound است).
 *  - تفکیک «صفر واقعی» از «unknown» صریح است؛ اندازه‌گیری ناقص هرگز به‌عنوان
 *    سلامت گزارش نمی‌شود.
 *  - مقادیر autoload فقط با قاعدهٔ نسخهٔ وردپرس (API رسمی در collector)؛
 *    مقدار auto-off به‌درستی خارج از شمارش است.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class AutoloadSizeRule extends AbstractRule {

        public function id(): string { return 'R-DB-001'; }
        public function version(): string { return '1.1.0'; }
        public function title_fa(): string { return 'حجم بالای داده‌های autoload دیتابیس'; }

        public function evaluate( array $evidence, array $settings ): ?Finding {
                $ev = $this->first_ok( $evidence, 'database', 'bounded_single_pass' );
                if ( null === $ev ) {
                        // سازگاری با شواهد نسخهٔ ۱.۰.۰ (bounded_batch).
                        $ev = $this->first_ok( $evidence, 'database', 'bounded_batch' );
                }

                // شواهد ناکافی: اگر بازرس دیتابیس اجرا نشده یا unknown باشد.
                if ( null === $ev ) {
                        $any = $this->evidence_from( $evidence, 'database' );
                        if ( array() === $any ) {
                                return null; // بازرس دیتابیس در scope نبوده؛ سکوت.
                        }
                        return $this->insufficient( array( 'database/bounded_single_pass' ), 'اندازه‌گیری حجم autoload در این اسکن موفق نبود.' );
                }

                // اندازه: ساختار جدید (دقیق) یا قدیمی (تقریبی).
                $size = $ev->measurement( 'autoload_size_bytes' );
                if ( ! is_numeric( $size ) ) {
                        $size = $ev->measurement( 'autoload_size_approx' );
                }
                if ( ! is_numeric( $size ) || 'unknown' === $size ) {
                        return $this->insufficient( array( 'database/bounded_single_pass' ), 'حجم autoload قابل اندازه‌گیری نبود (unknown).' );
                }
                $size     = (int) $size;
                $warn     = (int) ( $settings['autoload_warn_bytes'] ?? 800000 );
                $high     = (int) ( $settings['autoload_high_bytes'] ?? 1500000 );
                $coverage = (float) ( isset( $ev->sampling()['coverage'] ) ? $ev->sampling()['coverage'] : 0.0 );
                $complete = (bool) $ev->measurement( 'measurement_complete', false );

                // گزینه‌های حجیم: در ساختار جدید در شاهد جداگانه می‌آیند.
                $big_opts = (array) $ev->measurement( 'big_options', array() );
                if ( array() === $big_opts ) {
                        foreach ( $this->evidence_from( $evidence, 'database', 'bounded_single_pass' ) as $other ) {
                                $maybe = $other->measurement( 'big_options' );
                                if ( is_array( $maybe ) && array() !== $maybe ) {
                                        $big_opts = $maybe;
                                        break;
                                }
                        }
                }

                // زیر آستانه: بدون یافته — اما «اندازه‌گیری ناقص» سلامت نیست؛ فقط عدد است که پایین است.
                if ( $size < $warn ) {
                        return null;
                }

                $severity = $size >= $high ? Finding::SEV_HIGH : Finding::SEV_MEDIUM;

                // اطمینان: کامل + پوشش بالا => confirmed؛ در غیر این صورت probable (عدد lower-bound است).
                $is_reliable = $complete && $coverage >= 0.98;
                $confidence     = $is_reliable ? Finding::CONF_HIGH : Finding::CONF_MEDIUM;
                $classification = $is_reliable ? Finding::CLS_CONFIRMED : Finding::CLS_PROBABLE;

                // مقادیر autoload معتبر (قاعدهٔ نسخهٔ وردپرس) — از شاهد، یا استاندارد WP 6.6+.
                $valid_autoload = $ev->measurement( 'autoload_values_rule' );
                $valid_autoload = is_array( $valid_autoload ) && array() !== $valid_autoload
                        ? $valid_autoload
                        : array( 'yes', 'on', 'auto-on', 'auto' );

                // توضیح گزینه‌های حجیم (بدون مقدار).
                $big_list = '';
                $auto_big = array();
                foreach ( $big_opts as $opt ) {
                        if ( is_array( $opt ) && in_array( $opt['autoload'] ?? '', $valid_autoload, true ) ) {
                                $auto_big[] = (string) ( $opt['option_name'] ?? '' );
                        }
                }
                $auto_big = array_filter( $auto_big, static function ( $name ) {
                        return '' !== $name;
                } );
                if ( count( $auto_big ) > 0 ) {
                        $big_list = ' گزینه‌های autoload حجیم شناسایی‌شده: ' . implode( '، ', array_slice( $auto_big, 0, 5 ) ) . ( count( $auto_big ) > 5 ? ' و…' : '' );
                }

                $size_human = $this->human_bytes( $size );

                $limitations = array( 'LENGTH بایت‌های ذخیره‌سازی است؛ فشرده‌سازی سطح جدول لحاظ نشده است.' );
                if ( ! $is_reliable ) {
                        $limitations[] = 'اندازه‌گیری ناقص است؛ عدد گزارش‌شده lower bound است.';
                }

                return new Finding(
                        $this->id(),
                        $this->version(),
                        $severity,
                        $classification,
                        $confidence,
                        array( 'database/bounded_single_pass' ),
                        $size_human,
                        $this->human_bytes( $warn ) . ' (هشدار) / ' . $this->human_bytes( $high ) . ' (بالا)',
                        'بایت (اندازه‌گیری واقعی LENGTH در ردیف‌های پیموده‌شده)',
                        $this->title_fa(),
                        sprintf(
                                'حجم گزینه‌های autoload دیتابیس %s است (آستانهٔ هشدار: %s).%s داده‌های autoload در هر بارگذاری صفحه از دیتابیس خوانده و در حافظه نگه داشته می‌شوند.',
                                $size_human,
                                $this->human_bytes( $warn ),
                                $big_list
                        ),
                        'افزایش مصرف حافظه و زمان پاسخ صفحه؛ در هاست‌های اشتراکی با memory_limit محدود می‌تواند به خطایهای حافظه منجر شود.',
                        "راهکار کم‌خطر:\n1) ابتدا یک تهیهٔ پشتیبان (backup) از دیتابیس بگیرید.\n2) گزینه‌های حجیم شناسایی‌شده را بررسی کنید؛ گزینه‌های تعطیل‌شدهٔ افزونه‌های حذف‌شده اغلب قابل حذف‌اند (افزونهٔ مربوط را شناسایی و پس از تأیید عدم استفاده، گزینه را حذف کنید).\n3) گزینه‌های مربوط به transients قدیمی معمولاً بی‌خطر حذف می‌شوند.\n4) برای ارزیابی تاثیر، پس از هر تغییر، اسکن را تکرار و snapshotها را مقایسه کنید (با workload یکسان).",
                        "دسترسی مدیرکل دیتابیس، پشتیبان معتبر قبل از هر تغییری، و اطلاع از افزونهٔ مالک هر گزینه.",
                        "در صورت بروز مشکل پس از حذف هر گزینه، آن را از پشتیبان بازگردانی کنید. بهتر است تغییرات را یک‌به‌یک و با فاصله اعمال کنید.",
                        $this->id() . '|' . ( $size >= $high ? 'high' : 'warn' ),
                        array(
                                'freshness'   => $ev->freshness(),
                                'coverage'    => round( $coverage, 3 ),
                                'limitations' => $limitations,
                        )
                );
        }

        private function human_bytes( $bytes ): string {
                $bytes = (int) $bytes;
                $units = array( 'بایت', 'کیلوبایت', 'مگابایت' );
                $i = 0;
                $v = $bytes;
                while ( $v >= 1024 && $i < 2 ) {
                        $v /= 1024;
                        ++$i;
                }
                return $i === 0 ? ( $bytes . ' بایت' ) : ( round( $v, 1 ) . ' ' . $units[ $i ] );
        }
}
