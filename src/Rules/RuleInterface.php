<?php
/**
 * قرارداد قاعدهٔ تشخیصی.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

interface RuleInterface {

	/** شناسهٔ پایدار قاعده (مثلاً R-DB-001). */
	public function id(): string;

	/** نسخهٔ قاعده (تغییر منطق => افزایش نسخه). */
	public function version(): string;

	/** عنوان فارسی قاعده. */
	public function title_fa(): string;

	/**
	 * ارزیابی قاعده بر اساس شواهد موجود.
	 *
	 * @param Evidence[] $evidence   شواهد اسکن
	 * @param array      $settings   تنظیمات (شامل آستانه‌ها)
	 * @return Finding|null در نبود شواهد کافی باید Finding با classification=insufficient_evidence
	 *                     یا null (بدون داده‌ای برای گزارش) برگرداند؛ هرگز حدس نزند.
	 */
	public function evaluate( array $evidence, array $settings ): ?Finding;
}
