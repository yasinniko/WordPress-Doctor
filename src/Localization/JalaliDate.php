<?php
/**
 * تقویم جلالی (شمسی) — پورت دقیق الگوریتم jalaali (چرخهٔ ۳۳ ساله با آرایهٔ breaks؛
 * هم‌ارز jalaali-js مبتنی بر الگوریتم Kazimierz M. Borkowski).
 *
 * منبع الگوریتم: jalaali-js (MIT, jalaali.org) — پورت بایت‌به‌بایت با div() = truncate
 * و mod() = باقی‌ماندهٔ با علامت مقتسم (معادل JS).
 *
 * اصول:
 *  - ذخیره‌سازی رویدادها همیشه UTC timestamp است؛ تبدیل به تاریخ شمسی
 *    فقط هنگام «نمایش» و با timezone مشخص انجام می‌شود.
 *  - تاریخ تقویمی صرف (بدون ساعت) هرگز با timestamp جابه‌جا نمی‌شود.
 *  - سال کبیسه: jalCal(jy).leap === 0 (اسفند ۳۰ روزه).
 *  - درستی با تست‌های مرزی (کبیسه، اسفند/فروردین، نیمه‌شب) در
 *    tests/Unit/JalaliDateTest.php پوشش داده شده است.
 */

namespace WpDoctor\Localization;

defined( 'ABSPATH' ) || exit;

final class JalaliDate {

	/** بریک‌های چرخهٔ جلالی (الگوریتم مرجع jalaali). */
	private const BREAKS = array(
		-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181,
		1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178,
	);

	public const MONTHS_FA = array(
		1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
		7 => 'مهر', 8 => 'آبان', 9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
	);

	/** div الگوریتم مرجع: تقسیم truncate (معادل ~~(a/b) در JS). */
	private static function div( int $a, int $b ): int {
		return ( int ) ( $a / $b );
	}

	/**
	 * محاسبهٔ jalCal: march = روز میلادیِ ۱ فروردین، leap = وضعیت کبیسه.
	 *
	 * @return array{leap:int, gy:int, march:int}
	 */
	private static function jal_cal( int $jy ): array {
		$breaks = self::BREAKS;
		$bl     = count( $breaks );
		$gy     = $jy + 621;
		$leap_j = -14;
		$jp     = $breaks[0];
		$jump   = 0;

		if ( $jy < $jp || $jy >= $breaks[ $bl - 1 ] ) {
			// خارج از بازهٔ الگوریتم؛ سال‌های معتبر پشتیبانی می‌شوند.
			$jy = max( 1, min( $jy, 3177 ) );
			$gy = $jy + 621;
		}

		for ( $i = 1; $i < $bl; $i += 1 ) {
			$jm   = $breaks[ $i ];
			$jump = $jm - $jp;
			if ( $jy < $jm ) {
				break;
			}
			$leap_j += self::div( $jump, 33 ) * 8 + self::div( $jump % 33, 4 );
			$jp = $jm;
		}
		$n = $jy - $jp;

		$leap_j += self::div( $n, 33 ) * 8 + self::div( ( $n % 33 ) + 3, 4 );
		if ( $jump % 33 === 4 && $jump - $n === 4 ) {
			$leap_j += 1;
		}

		$leap_g = self::div( $gy, 4 ) - self::div( ( self::div( $gy, 100 ) + 1 ) * 3, 4 ) - 150;
		$march  = 20 + $leap_j - $leap_g;

		if ( $jump - $n < 6 ) {
			$n = $n - $jump + self::div( $jump + 4, 33 ) * 33;
		}
		$leap = ( ( ( $n + 1 ) % 33 ) - 1 ) % 4;
		if ( -1 === $leap ) {
			$leap = 4;
		}

		return array(
			'leap' => $leap,
			'gy'   => $gy,
			'march' => $march,
		);
	}

	/** گاه‌شمار ژولینی از تاریخ میلادی (الگوریتم مرجع g2d). */
	private static function g2d( int $gy, int $gm, int $gd ): int {
		$d = self::div( ( $gy + self::div( $gm - 8, 6 ) + 100100 ) * 1461, 4 )
			+ self::div( 153 * ( ( $gm + 9 ) % 12 ) + 2, 5 )
			+ $gd - 34840408;
		$d = $d - self::div( self::div( $gy + 100100 + self::div( $gm - 8, 6 ), 100 ) * 3, 4 ) + 752;
		return $d;
	}

	/** تاریخ میلادی از گاه‌شمار ژولینی (الگوریتم مرجع d2g). */
	private static function d2g( int $jdn ): array {
		$j = 4 * $jdn + 139361631;
		$j = $j + self::div( self::div( 4 * $jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;
		$i = self::div( $j % 1461, 4 ) * 5 + 308;
		$gd = self::div( $i % 153, 5 ) + 1;
		$gm = ( self::div( $i, 153 ) % 12 ) + 1;
		$gy = self::div( $j, 1461 ) - 100100 + self::div( 8 - $gm, 6 );
		return array( (int) $gy, (int) $gm, (int) $gd );
	}

	/** تبدیل جلالی → میلادی (پورت دقیق jalaaliToGregorian). */
	public static function jalali_to_gregorian( int $jy, int $jm, int $jd ): array {
		$r = self::jal_cal( $jy );
		return self::d2g( self::g2d( $r['gy'], 3, $r['march'] ) + ( $jm - 1 ) * 31 - self::div( $jm, 7 ) * ( $jm - 7 ) + $jd - 1 );
	}

	/** تبدیل میلادی → جلالی (پورت دقیق gregorianToJalaali). */
	public static function gregorian_to_jalali( int $gy, int $gm, int $gd ): array {
		$jdn = self::g2d( $gy, $gm, $gd );
		$g   = self::d2g( $jdn );
		$jy  = $g[0] - 621;
		$r   = self::jal_cal( $jy );
		$jdn1f = self::g2d( $r['gy'], 3, $r['march'] );

		$k = $jdn - $jdn1f;
		if ( $k >= 0 ) {
			if ( $k <= 185 ) {
				$jm = 1 + self::div( $k, 31 );
				$jd = ( $k % 31 ) + 1;
				return array( $jy, $jm, $jd );
			}
			$k -= 186;
		} else {
			$jy -= 1;
			$k += 179;
			if ( 1 === $r['leap'] ) {
				$k += 1;
			}
		}
		$jm = 7 + self::div( $k, 30 );
		$jd = ( $k % 30 ) + 1;
		return array( $jy, $jm, $jd );
	}

	/** آیا سال جلالی کبیسه است؟ (اسفند ۳۰ روزه) — leap === 0 در الگوریتم مرجع. */
	public static function is_jalali_leap( int $jy ): bool {
		return 0 === self::jal_cal( $jy )['leap'];
	}

	/** طول سال جلالی. */
	public static function jalali_year_length( int $jy ): int {
		return self::is_jalali_leap( $jy ) ? 366 : 365;
	}

	/** تعداد روزهای ماه جلالی (پورت jalaaliMonthLength). */
	public static function jalali_month_length( int $jy, int $jm ): int {
		if ( $jm < 1 || $jm > 12 ) {
			return 0;
		}
		if ( $jm <= 6 ) {
			return 31;
		}
		if ( $jm <= 11 ) {
			return 30;
		}
		return self::is_jalali_leap( $jy ) ? 30 : 29;
	}

	/**
	 * نمایش تاریخ شمسی از timestamp با timezone.
	 *
	 * @param int|null $timestamp UTC timestamp (پیش‌فرض: اکنون)
	 * @param string   $tz        نام timezone معتبر (پیش‌فرض: UTC)
	 * @param bool     $with_time همراه با ساعت
	 */
	public static function format( ?int $timestamp = null, string $tz = 'UTC', bool $with_time = false ): string {
		$ts = $timestamp ?? time();
		try {
			$dt = new \DateTimeImmutable( '@' . $ts );
			$dt = $dt->setTimezone( new \DateTimeZone( $tz ) );
		} catch ( \Exception $e ) {
			$dt = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( new \DateTimeZone( 'UTC' ) );
		}
		list( $jy, $jm, $jd ) = self::gregorian_to_jalali( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
		$out = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
		if ( $with_time ) {
			$out .= ' - ' . $dt->format( 'H:i' ) . ' (UTC' . $dt->format( 'P' ) . ')';
		}
		return $out;
	}

	/** تاریخ شمسی با نام ماه (مثلاً «۱۵ مهر ۱۴۰۳») — با ارقام فارسی. */
	public static function format_long( ?int $timestamp = null, string $tz = 'UTC' ): string {
		$ts = $timestamp ?? time();
		try {
			$dt = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( new \DateTimeZone( $tz ) );
		} catch ( \Exception $e ) {
			$dt = new \DateTimeImmutable( '@' . $ts );
		}
		list( $jy, $jm, $jd ) = self::gregorian_to_jalali( (int) $dt->format( 'Y' ), (int) $dt->format( 'n' ), (int) $dt->format( 'j' ) );
		$fa = PersianNumbers::latin_to_fa( (string) $jd );
		return $fa . ' ' . self::MONTHS_FA[ $jm ] . ' ' . PersianNumbers::latin_to_fa( (string) $jy );
	}

	/** تاریخ شمسی امروز در یک timezone بدون درگیر شدن با ساعت. */
	public static function today( string $tz = 'UTC' ): string {
		return self::format( time(), $tz, false );
	}

	/** اعتبارسنجی تاریخ جلالی. */
	public static function is_valid_jalali( int $jy, int $jm, int $jd ): bool {
		if ( $jy < 1 || $jm < 1 || $jm > 12 || $jd < 1 ) {
			return false;
		}
		return $jd <= self::jalali_month_length( $jy, $jm );
	}

	/** فاصلهٔ روز بین دو تاریخ میلادی (هر دو ظهر UTC). */
	public static function days_between( array $g1, array $g2 ): int {
		$d1 = new \DateTimeImmutable( sprintf( '%04d-%02d-%02d 12:00:00', $g1[0], $g1[1], $g1[2] ), new \DateTimeZone( 'UTC' ) );
		$d2 = new \DateTimeImmutable( sprintf( '%04d-%02d-%02d 12:00:00', $g2[0], $g2[1], $g2[2] ), new \DateTimeZone( 'UTC' ) );
		return ( int ) round( ( $d2->getTimestamp() - $d1->getTimestamp() ) / 86400 );
	}
}
