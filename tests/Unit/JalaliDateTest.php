<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Localization\JalaliDate;

/**
 * تست تقویم جلالی — مرزهای واقعی: سال کبیسه، اسفند/فروردین، نیمه‌شب،
 * رفت‌وبرگشت (round-trip) و سال‌های مرجع.
 */
final class JalaliDateTest extends TestCase {

	/** تاریخ‌های مرجع تبدیل (مبدأ تقویم رسمی ایران). */
	public function test_reference_conversions(): void {
		// ۱ فروردین سال‌های مختلف.
		$this->assertSame( array( 1403, 1, 1 ), JalaliDate::gregorian_to_jalali( 2024, 3, 20 ) );
		$this->assertSame( array( 1404, 1, 1 ), JalaliDate::gregorian_to_jalali( 2025, 3, 21 ) );
		$this->assertSame( array( 1402, 1, 1 ), JalaliDate::gregorian_to_jalali( 2023, 3, 21 ) );
		$this->assertSame( array( 1401, 1, 1 ), JalaliDate::gregorian_to_jalali( 2022, 3, 21 ) );

		// برعکس.
		$this->assertSame( array( 2024, 3, 20 ), JalaliDate::jalali_to_gregorian( 1403, 1, 1 ) );
		$this->assertSame( array( 2025, 3, 21 ), JalaliDate::jalali_to_gregorian( 1404, 1, 1 ) );
		$this->assertSame( array( 2023, 3, 21 ), JalaliDate::jalali_to_gregorian( 1402, 1, 1 ) );
	}

	/** سال کبیسه: ۱۴۰۳ کبیسه است (اسفند ۳۰ روزه)؛ ۱۴۰۲ و ۱۴۰۴ نیستند. */
	public function test_leap_years(): void {
		$this->assertTrue( JalaliDate::is_jalali_leap( 1403 ) );
		$this->assertTrue( JalaliDate::is_jalali_leap( 1399 ) );
		$this->assertTrue( JalaliDate::is_jalali_leap( 1408 ) );
		$this->assertFalse( JalaliDate::is_jalali_leap( 1402 ) );
		$this->assertFalse( JalaliDate::is_jalali_leap( 1404 ) );
		$this->assertFalse( JalaliDate::is_jalali_leap( 1405 ) );
	}

	/** مرز اسفند/فروردین در سال کبیسه و غیرکبیسه. */
	public function test_esfand_farvardin_boundary(): void {
		// ۱۴۰۳ کبیسه: ۳۰ اسفند ۱۴۰۳ = ۲۰ مارس ۲۰۲۵ و ۳۱ اسفند نامعتبر.
		$this->assertSame( array( 2025, 3, 20 ), JalaliDate::jalali_to_gregorian( 1403, 12, 30 ) );
		$this->assertFalse( JalaliDate::is_valid_jalali( 1403, 12, 31 ) );
		$this->assertSame( 30, JalaliDate::jalali_month_length( 1403, 12 ) );
		$this->assertSame( 29, JalaliDate::jalali_month_length( 1402, 12 ) );

		// ۱۴۰۲ غیرکبیسه: ۲۹ اسفند ۱۴۰۲ = ۲۰ مارس ۲۰۲۴.
		$this->assertSame( array( 2024, 3, 19 ), JalaliDate::jalali_to_gregorian( 1402, 12, 29 ) );
		$this->assertFalse( JalaliDate::is_valid_jalali( 1402, 12, 30 ) );
	}

	/** رفت‌وبرگشت روی بازهٔ گسترده (هر روز چند سال). */
	public function test_round_trip_years(): void {
		foreach ( array( 1398, 1399, 1400, 1401, 1402, 1403, 1404, 1405, 1408, 1410 ) as $jy ) {
			$g1 = JalaliDate::jalali_to_gregorian( $jy, 1, 1 );
			$g2 = JalaliDate::jalali_to_gregorian( $jy + 1, 1, 1 );
			$expected_days = JalaliDate::is_jalali_leap( $jy ) ? 366 : 365;
			$this->assertSame(
				$expected_days,
				JalaliDate::days_between( $g1, $g2 ),
				"طول سال {$jy} باید {$expected_days} روز باشد."
			);
			// رفت‌وبرگشت نقطهٔ شروع سال.
			$this->assertSame( array( $jy, 1, 1 ), JalaliDate::gregorian_to_jalali( $g1[0], $g1[1], $g1[2] ) );
		}
	}

	/** هر روز سال ۱۴۰۳ و ۱۴۰۴ رفت‌وبرگشت می‌شود. */
	public function test_round_trip_every_day(): void {
		foreach ( array( 1403, 1404 ) as $jy ) {
			for ( $m = 1; $m <= 12; ++$m ) {
				$len = JalaliDate::jalali_month_length( $jy, $m );
				for ( $d = 1; $d <= $len; ++$d ) {
					$g = JalaliDate::jalali_to_gregorian( $jy, $m, $d );
					$this->assertSame(
						array( $jy, $m, $d ),
						JalaliDate::gregorian_to_jalali( $g[0], $g[1], $g[2] ),
						"round-trip خطا در {$jy}/{$m}/{$d}"
					);
				}
			}
		}
	}

	/** مرز نیمه‌شب: نیمه‌شب تهران همان روز تقویمی می‌ماند (سال تحویل). */
	public function test_midnight_boundary_tehran(): void {
		// 2024-03-19 22:00 UTC = 2025-03-20 01:30 Tehran نیست؛ این تست دو نقطهٔ مشخص:
		// a) 2024-03-19 20:30 UTC = 1403-01-01 00:00 Tehran
		$ts_a = ( new \DateTimeImmutable( '2024-03-19 20:30:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$this->assertSame( '1403/01/01', JalaliDate::format( $ts_a, 'Asia/Tehran' ) );
		// یک ثانیه قبل = 1402/12/29
		$this->assertSame( '1402/12/29', JalaliDate::format( $ts_a - 1, 'Asia/Tehran' ) );

		// b) سال ۱۴۰۴: تحویل 2025-03-20 20:30:00 UTC (فاصلهٔ ساعت تابستانی؟ ایران ساعت تابستانی ندارد؛ UTC+3:30)
		$ts_b = ( new \DateTimeImmutable( '2025-03-20 20:30:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$this->assertSame( '1404/01/01', JalaliDate::format( $ts_b, 'Asia/Tehran' ) );
		$this->assertSame( '1403/12/30', JalaliDate::format( $ts_b - 1, 'Asia/Tehran' ) );
	}

	/** تاریخ نامعتبر رد می‌شود. */
	public function test_invalid_dates(): void {
		$this->assertFalse( JalaliDate::is_valid_jalali( 1403, 13, 1 ) );
		$this->assertFalse( JalaliDate::is_valid_jalali( 1403, 0, 1 ) );
		$this->assertFalse( JalaliDate::is_valid_jalali( 1403, 1, 0 ) );
		$this->assertFalse( JalaliDate::is_valid_jalali( 1403, 1, 32 ) );
		$this->assertFalse( JalaliDate::is_valid_jalali( 1403, 7, 31 ) ); // مهر ۳۰ روزه.
		$this->assertTrue( JalaliDate::is_valid_jalali( 1403, 6, 31 ) ); // شهریور ۳۱ روزه.
	}

	/** timezone نامعتبر به UTC برمی‌گردد (نه خطا). */
	public function test_invalid_timezone_falls_back(): void {
		$this->assertNotSame( '', JalaliDate::format( time(), 'Not/AZone' ) );
	}

	public function test_format_long_month_name(): void {
		$ts = ( new \DateTimeImmutable( '2024-10-06 12:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$this->assertSame( '۱۵ مهر ۱۴۰۳', JalaliDate::format_long( $ts ) );
	}
}
