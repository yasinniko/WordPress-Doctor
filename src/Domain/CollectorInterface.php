<?php
/**
 * قرارداد Collector — هر بازرس محیطی اینترفیس را پیاده می‌کند.
 *
 * اصول: فقط خواندن، بودجهٔ زمان/حجم محدود، probe قابلیت‌ها پیش از اجرا،
 * و اعلام صریح unknown در نبود داده.
 */

namespace WpDoctor\Domain;

defined( 'ABSPATH' ) || exit;

interface CollectorInterface {

	/** شناسهٔ یکتا — یکی از ثابت‌های Scope. */
	public function id(): string;

	/** عنوان فارسی بازرس. */
	public function title_fa(): string;

	/**
	 * بررسی قابلیت اجرا در این محیط (سبک، بدون پرس‌وجوی سنگین).
	 *
	 * @return array { available: bool, reason: string|null }
	 */
	public function capability_probe(): array;

	/**
	 * اجرای گردآوری شواهد. باید سریع باشد (سقف زمان را BaseCollector کنترل می‌کند)
	 * و هیچ تغییری در دادهٔ سایت ایجاد نکند.
	 *
	 * @param Scope $scope
	 * @return Evidence[]
	 */
	public function collect( Scope $scope ): array;

	/** سقف زمان مجاز برای این collector بر حسب ثانیه. */
	public function time_budget(): float;
}
