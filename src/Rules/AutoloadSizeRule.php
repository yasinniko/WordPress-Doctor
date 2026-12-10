<?php
/**
 * R-DB-001 — حجم autoload گزینه‌های دیتابیس.
 *
 * شواهد لازم: evidence(source=database, method=bounded_batch).
 * شدت بر اساس حجم تقریبی autoload؛ اطمینان بر اساس coverage اندازه‌گیری.
 * توجه: اگر coverage ناقص باشد، عدد کمتر از واقع است (lower bound) — در
 * طبقه‌بندی لحاظ می‌شود (probable نه confirmed).
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class AutoloadSizeRule extends AbstractRule {

	public function id(): string { return 'R-DB-001'; }
	public function version(): string { return '1.0.0'; }
	public function title_fa(): string { return 'حجم بالای داده‌های autoload دیتابیس'; }

	public function evaluate( array $evidence, array $settings ): ?Finding {
		$ev = $this->first_ok( $evidence, 'database', 'bounded_batch' );

		// شواهد ناکافی: اگر بازرس دیتابیس اجرا نشده یا unknown باشد.
		if ( null === $ev ) {
			$any = $this->evidence_from( $evidence, 'database' );
			if ( array() === $any ) {
				return null; // بازرس دیتابیس در scope نبوده؛ یافتهٔ شواهد ناکافی ثبت نمی‌شود.
			}
			return $this->insufficient( array( 'database/bounded_batch' ), 'اندازه‌گیری حجم autoload در این اسکن موفق نبود.' );
		}

		$size = $ev->measurement( 'autoload_size_approx' );
		if ( ! is_numeric( $size ) || 'unknown' === $size ) {
			return $this->insufficient( array( 'database/bounded_batch' ), 'حجم autoload قابل اندازه‌گیری نبود (unknown).' );
		}
		$size      = (int) $size;
		$warn      = (int) ( $settings['autoload_warn_bytes'] ?? 800000 );
		$high      = (int) ( $settings['autoload_high_bytes'] ?? 1500000 );
		$coverage  = (float) ( isset( $ev->sampling()['coverage'] ) ? $ev->sampling()['coverage'] : 0.0 );
		$complete  = (bool) $ev->measurement( 'measurement_complete', false );
		$big_opts  = (array) $ev->measurement( 'big_options', array() );

		// زیر آستانه: بدون یافته.
		if ( $size < $warn ) {
			return null;
		}

		$severity = $size >= $high ? Finding::SEV_HIGH : Finding::SEV_MEDIUM;

		// اطمینان: کامل + پوشش بالا => confirmed؛ در غیر این صورت probable (عدد lower-bound است).
		$confidence      = $complete && $coverage >= 0.98 ? Finding::CONF_HIGH : Finding::CONF_MEDIUM;
		$classification  = $complete && $coverage >= 0.98 ? Finding::CLS_CONFIRMED : Finding::CLS_PROBABLE;

		// توضیح گزینه‌های حجیم (بدون مقدار).
		$big_list = '';
		$auto_big = array();
		foreach ( $big_opts as $opt ) {
			if ( is_array( $opt ) && in_array( $opt['autoload'] ?? '', array( 'yes', 'on', 'auto' ), true ) ) {
				$auto_big[] = $opt['option_name'];
			}
		}
		if ( count( $auto_big ) > 0 ) {
			$big_list = ' گزینه‌های autoload حجیم شناسایی‌شده: ' . implode( '، ', array_slice( $auto_big, 0, 5 ) ) . ( count( $auto_big ) > 5 ? ' و…' : '' );
		}

		$size_human = $this->human_bytes( $size );

		return new Finding(
			$this->id(),
			$this->version(),
			$severity,
			$classification,
			$confidence,
			array( 'database/bounded_batch' ),
			$size_human,
			$this->human_bytes( $warn ) . ' (هشدار) / ' . $this->human_bytes( $high ) . ' (بالا)',
			'بایت (تقریبی)',
			$this->title_fa(),
			sprintf(
				'حجم تقریبی گزینه‌های autoload دیتابیس %s است (آستانهٔ هشدار: %s).%s داده‌های autoload در هر بارگذاری صفحه از دیتابیس خوانده و در حافظه نگه داشته می‌شوند.',
				$size_human,
				$this->human_bytes( $warn ),
				$big_list
			),
			'افزایش مصرف حافظه و زمان پاسخ صفحه؛ در هاست‌های اشتراکی با memory_limit محدود می‌تواند به خطایهای حافظه منجر شود.',
			"راهکار کم‌خطر:\n1) ابتدا یک تهیهٔ پشتیبان (backup) از دیتابیس بگیرید.\n2) گزینه‌های حجیم شناسایی‌شده را بررسی کنید؛ گزینه‌های تعطیل‌شدهٔ افزونه‌های حذف‌شده اغلب قابل حذف‌اند (افزونهٔ مربوط را شناسایی و پس از تأیید عدم استفاده، گزینه را حذف کنید).\n3) گزینه‌های مربوط به transients قدیمی معمولاً بی‌خطر حذف می‌شوند.\n4) برای ارزیابی تاثیر، پس از هر تغییر، اسکن را تکرار و snapshotها را مقایسه کنید (با workload یکسان).",
			"دسترسی مدیرکل دیتابیس، پشتیبان معتبر قبل از هر تغییری، و اطلاع از افزونهٔ مالک هر گزینه.",
			"در صورت بروز مشکل پس از حذف هر گزینه، آن را از پشتیبان بازگردانی کنید. بهتر است تغییرات را یک‌به‌یک و با فاصله اعمال کنید.",
			$this->id() . '|' . ( $size >= $high ? 'high' : 'warn' )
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
