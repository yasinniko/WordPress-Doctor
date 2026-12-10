<?php
/**
 * قالب اسکن — انتخاب scope، progress واقعی، لغو
 *
 * @var array $collectors
 * @var array $all (settings)
 */

use WpDoctor\Admin\Ui;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap" dir="rtl">
	<h1 class="wpdt-h1">اسکن و تشخیص</h1>

	<section class="wpdt-card" aria-labelledby="wpdt-scan-title">
		<h2 class="wpdt-card-title" id="wpdt-scan-title">انتخاب محدودهٔ اسکن</h2>
		<p class="wpdt-muted">اسکن فقط با دکمهٔ شما اجرا می‌شود؛ همهٔ پرس‌وجوها فقط خواندنی‌اند و هیچ داده یا تنظیمی از سایت تغییر نمی‌کند. اجرا مرحله‌به‌مرحله است تا روی هاست اشتراکی بار اضافی نیفتد.</p>

		<form id="wpdt-scan-form" aria-describedby="wpdt-scan-title">
			<fieldset class="wpdt-fieldset">
				<legend class="wpdt-legend">بخش‌های مورد بررسی</legend>
				<?php foreach ( $collectors as $c ) : ?>
				<label class="wpdt-check <?php echo $c['available'] ? '' : 'wpdt-disabled'; ?>">
					<input type="checkbox" name="wpdt-collector" value="<?php echo esc_attr( $c['id'] ); ?>" <?php checked( $c['available'] ); ?> <?php disabled( ! $c['available'] ); ?>>
					<span>
						<strong><?php echo esc_html( Ui::collector_title( $c['id'] ) ); ?></strong>
						<?php if ( ! $c['available'] ) : ?><span class="wpdt-muted"> — <?php echo esc_html( $c['reason'] ); ?></span><?php endif; ?>
					</span>
				</label>
				<?php endforeach; ?>
			</fieldset>

			<fieldset class="wpdt-fieldset">
				<legend class="wpdt-legend">گزینه‌های پیشرفته (opt-in)</legend>
				<label class="wpdt-check">
					<input type="checkbox" id="wpdt-opt-log" <?php disabled( empty( $all['log_analysis_enabled'] ) ); ?>>
					<span>تحلیل لاگ PHP (در تنظیمات فعال شده: <?php echo empty( $all['log_analysis_enabled'] ) ? 'خاموش' : 'روشن'; ?>؛ بدون مسیر مجاز ثبت‌شده کار نمی‌کند)</span>
				</label>
				<label class="wpdt-check">
					<input type="checkbox" id="wpdt-opt-sample" <?php disabled( empty( $all['query_sampling_enabled'] ) ); ?>>
					<span>نمونه‌گیری کوئری کند در همین درخواست مدیریتی (در تنظیمات فعال شده: <?php echo empty( $all['query_sampling_enabled'] ) ? 'خاموش' : 'روشن'; ?>)</span>
				</label>
			</fieldset>

			<p>
				<button type="submit" class="button button-primary" id="wpdt-start">شروع اسکن</button>
				<button type="button" class="button" id="wpdt-cancel" hidden>لغو اسکن</button>
			</p>
		</form>
	</section>

	<section class="wpdt-card wpdt-progress-card" id="wpdt-progress-card" hidden aria-live="polite">
		<h2 class="wpdt-card-title">وضعیت اجرا</h2>
		<div class="wpdt-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
			<div class="wpdt-progress-bar"></div>
		</div>
		<p class="wpdt-progress-text">در انتظار شروع…</p>
		<ul class="wpdt-log" id="wpdt-scan-log"></ul>
		<p class="wpdt-muted">لغو اسکن بین مراحل و به‌صورت امن انجام می‌شود؛ گام در حال اجرا برای یکپارچگی داده‌ها به پایان می‌رسد.</p>
	</section>

	<section class="wpdt-card" id="wpdt-scan-result" hidden>
		<h2 class="wpdt-card-title">نتیجه</h2>
		<p id="wpdt-result-text"></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( Ui::admin_url( 'findings' ) ); ?>">مشاهدهٔ یافته‌ها</a>
			<a class="button" href="<?php echo esc_url( Ui::admin_url( 'report' ) ); ?>">گزارش فارسی</a>
		</p>
	</section>
</div>
