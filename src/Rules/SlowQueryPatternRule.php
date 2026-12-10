<?php
/**
 * R-DB-002 — الگوی کوئری کند «اندازه‌گیری‌شده» (نمونه‌گیری opt-in).
 *
 * فقط بر پایهٔ measurement واقعی (sampled_request)؛ هیچ حدسی بر اساس
 * نام جدول یا هم‌زمانی زده نمی‌شود. اطمینان محدود است چون نمونه فقط
 * درخواست مدیریتی خود ابزار را پوشش می‌دهد.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class SlowQueryPatternRule extends AbstractRule {

	public function id(): string { return 'R-DB-002'; }
	public function version(): string { return '1.0.0'; }
	public function title_fa(): string { return 'الگوی کوئری کند (اندازه‌گیری‌شده)'; }

	public function evaluate( array $evidence, array $settings ): ?Finding {
		$ev = $this->first_ok( $evidence, 'database', 'sampled_request' );

		if ( null === $ev ) {
			$any = $this->evidence_from( $evidence, 'database' );
			$skipped = false;
			foreach ( $any as $e ) {
				if ( $e instanceof Evidence && Evidence::STATUS_SKIPPED === $e->status() ) {
					$skipped = true;
				}
			}
			if ( array() === $any || $skipped ) {
				return null; // نمونه‌گیری فعال نبود؛ سکوت.
			}
			return $this->insufficient( array( 'database/sampled_request' ), 'نمونه‌گیری کوئری انجام نشد.' );
		}

		$slow_queries = (array) $ev->measurement( 'slow_queries', array() );
		$threshold_ms = (int) $ev->measurement( 'slow_threshold_ms', 100 );

		if ( count( $slow_queries ) < 3 ) {
			return null; // تک‌کوئری کند الگو نیست.
		}

		// میانگین/بیشینهٔ مدت نمونه‌ها.
		$durations = array();
		$plugins   = array();
		foreach ( $slow_queries as $q ) {
			if ( is_array( $q ) && isset( $q['duration_ms'] ) ) {
				$durations[] = (float) $q['duration_ms'];
				if ( isset( $q['caller_plugin'] ) && 'unknown' !== $q['caller_plugin'] ) {
					$plugins[ (string) $q['caller_plugin'] ] = true;
				}
			}
		}
		if ( count( $durations ) < 3 ) {
			return null;
		}
		$median = $this->median( $durations );

		$severity = $median >= 500 ? Finding::SEV_MEDIUM : Finding::SEV_LOW;

		$attribution = '';
		$plugin_list = array_keys( $plugins );
		if ( count( $plugin_list ) > 0 ) {
			$attribution = ' بر اساس call-site معتبر، افزونه/مولفه‌های مرتبط: ' . implode( '، ', array_slice( $plugin_list, 0, 3 ) ) . '.';
		}

		return new Finding(
			$this->id(),
			$this->version(),
			$severity,
			Finding::CLS_PROBABLE,
			Finding::CONF_LOW, // نمونه محدود؛ اطمینان کم.
			array( 'database/sampled_request' ),
			sprintf( '%d کوئری کند، میانه %s میلی‌ثانیه', count( $durations ), round( $median, 1 ) ),
			(string) $threshold_ms . ' میلی‌ثانیه (آستانهٔ نمونه‌برداری) در حداقل ۳ کوئری',
			'میلی‌ثانیه',
			$this->title_fa(),
			sprintf(
				'در نمونه‌برداری محدود این درخواست مدیریتی، %d کوئری کندتر از %d میلی‌ثانیه ثبت شد (میانه: %s).%s توجه: این اندازه‌گیری فقط همین درخواست را پوشش می‌دهد و نمایندهٔ صفحات عمومی نیست.',
				count( $durations ),
				$threshold_ms,
				round( $median, 1 ),
				$attribution
			),
			'کوئریهای کندِ تکرارشونده می‌توانند در ترافیک بالا صف دیتابیس را شلوغ کنند؛ اما تا اندازه‌گیری روی صفحات عمومی انجام نشود، اثر واقعی نامشخص است.',
			"راهکار کم‌خطر:\n1) برای اندازه‌گیری واقعی صفحات عمومی، از ابزار پروفایلینگ اختصاصی (مثلاً Query Monitor در محیط staging) استفاده کنید.\n2) کوئریهای ناشی از افزونهٔ مشخص را با توسعه‌دهنده یا جایگزین بررسی کنید.\n3) اگر الگوی کش مشترک (missing index) مشکوک است، با DBA در staging بررسی کنید (EXPLAIN فقط در staging و روی SELECT).\n\nتوجه: این ابزار EXPLAIN اجرا نمی‌کند و هیچ تغییری در دیتابیس نمی‌دهد.",
			'محیط staging برای تحلیل عمیق‌تر؛ در محیط production فقط گزارش.',
			'—',
			$this->id() . '|' . ( $median >= 500 ? 'high' : 'low' )
		);
	}

	private function median( array $values ): float {
		sort( $values );
		$n = count( $values );
		if ( 0 === $n ) {
			return 0.0;
		}
		$mid = (int) floor( $n / 2 );
		return 0 === $n % 2 ? $values[ $mid ] : ( $values[ $mid - 1 ] + $values[ $mid ] ) / 2;
	}
}
