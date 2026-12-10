<?php
/**
 * قالب تنظیمات
 *
 * @var array $settings
 * @var array $bounds
 * @var array $allowlist_status
 */

use WpDoctor\Admin\Ui;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap" dir="rtl">
	<h1 class="wpdt-h1">تنظیمات</h1>

	<form method="post">
		<?php wp_nonce_field( 'wpdt_settings_action', 'wpdt_settings_nonce' ); ?>

		<section class="wpdt-card">
			<h2 class="wpdt-card-title">تحلیل لاگ PHP (اختیاری، opt-in)</h2>
			<p class="wpdt-muted">برای تحلیل، مسیر فایل لاگ (مثلاً error_log سرور یا فایل debug.log داخل wp-content) را به‌صورت مطلق وارد کنید. فقط انتهای فایل (حداکثر تعداد خط تعیین‌شده، سقف ۸ مگابایت) خوانده می‌شود؛ پیوندهای نمادین و پیمایش مسیر مجاز نیست و محتوای نمایشی پاک‌سازی می‌شود. اگر لاگ در دسترس نیست، وضعیت «نامعلوم» گزارش می‌شود.</p>
			<label class="wpdt-check">
				<input type="checkbox" name="log_analysis_enabled" <?php checked( ! empty( $settings['log_analysis_enabled'] ) ); ?>>
				<span>فعال‌سازی تحلیل لاگ</span>
			</label>
			<div id="wpdt-allowlist">
				<label for="log_allowlist_0">مسیرهای مجاز (هر خط یک مسیر مطلق):</label>
				<?php $paths = is_array( $settings['log_allowlist'] ) ? $settings['log_allowlist'] : array(); ?>
				<?php if ( array() === $paths ) { $paths = array( '' ); } ?>
				<?php foreach ( $paths as $i => $p ) : ?>
				<input type="text" dir="ltr" name="log_allowlist[]" id="log_allowlist_<?php echo esc_attr( $i ); ?>" value="<?php echo esc_attr( $p ); ?>" placeholder="/home/username/logs/error_log" class="wpdt-allowlist-input">
				<?php endforeach; ?>
				<button type="button" class="button button-small" id="wpdt-add-path">افزودن مسیر</button>
			</div>
			<?php if ( array() !== $allowlist_status ) : ?>
			<table class="wpdt-table">
				<thead><tr><th scope="col">مسیر</th><th scope="col">وضعیت فعلی</th></tr></thead>
				<tbody>
					<?php foreach ( $allowlist_status as $st ) : ?>
					<tr>
						<td dir="ltr"><?php echo esc_html( $st['path'] ); ?></td>
						<td><?php echo $st['allowed'] ? '<span class="wpdt-badge wpdt-status-ok">قابل خواندن</span>' : '<span class="wpdt-badge wpdt-status-error">مشکل: ' . esc_html( $st['reason'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
			<label>حداکثر خطوط انتهای لاگ:
				<input type="number" name="log_tail_lines" min="50" max="500" value="<?php echo esc_attr( (int) $settings['log_tail_lines'] ); ?>">
			</label>
		</section>

		<section class="wpdt-card">
			<h2 class="wpdt-card-title">نمونه‌گیری کوئری کند (اختیاری، opt-in)</h2>
			<label class="wpdt-check">
				<input type="checkbox" name="query_sampling_enabled" <?php checked( ! empty( $settings['query_sampling_enabled'] ) ); ?>>
				<span>فعال‌سازی نمونه‌گیری (فقط در درخواست‌های مدیریتی خود افزونه؛ SAVEQUERIES سراسری فعال نمی‌شود)</span>
			</label>
			<label>آستانهٔ کندی (میلی‌ثانیه):
				<input type="number" name="query_slow_ms" min="20" max="5000" value="<?php echo esc_attr( (int) $settings['query_slow_ms'] ); ?>">
			</label>
		</section>

		<section class="wpdt-card">
			<h2 class="wpdt-card-title">آستانه‌های قواعد تشخیصی (فقط در بازهٔ امن قابل تنظیم)</h2>
			<div class="wpdt-grid wpdt-grid-2">
				<label>آستانهٔ هشدار حجم autoload (بایت، <?php echo esc_html( Ui::num( $bounds['autoload_warn_bytes'][0] ) ); ?> تا <?php echo esc_html( Ui::num( $bounds['autoload_warn_bytes'][1] ) ); ?>):
					<input type="number" name="autoload_warn_bytes" value="<?php echo esc_attr( (int) $settings['autoload_warn_bytes'] ); ?>">
				</label>
				<label>آستانهٔ شدید حجم autoload (بایت، <?php echo esc_html( Ui::num( $bounds['autoload_high_bytes'][0] ) ); ?> تا <?php echo esc_html( Ui::num( $bounds['autoload_high_bytes'][1] ) ); ?>):
					<input type="number" name="autoload_high_bytes" value="<?php echo esc_attr( (int) $settings['autoload_high_bytes'] ); ?>">
				</label>
				<label>دیرکرد مجاز کرون (دقیقه، <?php echo esc_html( Ui::num( $bounds['cron_overdue_minutes'][0] ) ); ?> تا <?php echo esc_html( Ui::num( $bounds['cron_overdue_minutes'][1] ) ); ?>):
					<input type="number" name="cron_overdue_minutes" value="<?php echo esc_attr( (int) $settings['cron_overdue_minutes'] ); ?>">
				</label>
				<label>آستانهٔ شکست Action Scheduler (<?php echo esc_html( Ui::num( $bounds['as_failed_threshold'][0] ) ); ?> تا <?php echo esc_html( Ui::num( $bounds['as_failed_threshold'][1] ) ); ?> مورد):
					<input type="number" name="as_failed_threshold" value="<?php echo esc_attr( (int) $settings['as_failed_threshold'] ); ?>">
				</label>
				<label>حداقل تکرار خطای PHP (<?php echo esc_html( Ui::num( $bounds['php_errors_repeat_min'][0] ) ); ?> تا <?php echo esc_html( Ui::num( $bounds['php_errors_repeat_min'][1] ) ); ?>):
					<input type="number" name="php_errors_repeat_min" value="<?php echo esc_attr( (int) $settings['php_errors_repeat_min'] ); ?>">
				</label>
				<label>آستانهٔ حافظهٔ پایین (مگابایت، <?php echo esc_html( Ui::num( $bounds['memory_limit_low_mb'][0] ) ); ?> تا <?php echo esc_html( Ui::num( $bounds['memory_limit_low_mb'][1] ) ); ?>):
					<input type="number" name="memory_limit_low_mb" value="<?php echo esc_attr( (int) $settings['memory_limit_low_mb'] ); ?>">
				</label>
			</div>
		</section>

		<section class="wpdt-card">
			<h2 class="wpdt-card-title">نگهداری داده و نمایش</h2>
			<div class="wpdt-grid wpdt-grid-2">
				<label>حداکثر تعداد اسکن نگهداری‌شده (<?php echo esc_html( Ui::num( 5 ) ); ?> تا <?php echo esc_html( Ui::num( 500 ) ); ?>):
					<input type="number" name="retention_scans" value="<?php echo esc_attr( (int) $settings['retention_scans'] ); ?>">
				</label>
				<label>حداکثر روز نگهداری (۷ تا ۳۶۵۰):
					<input type="number" name="retention_days" value="<?php echo esc_attr( (int) $settings['retention_days'] ); ?>">
				</label>
				<label>ارقام نمایش:
					<select name="display_digits">
						<option value="fa-ir" <?php selected( 'fa-ir', $settings['display_digits'] ); ?>>فارسی (۱۲۳)</option>
						<option value="latin" <?php selected( 'latin', $settings['display_digits'] ); ?>>لاتین (123)</option>
					</select>
				</label>
				<label>برند گزارش (اختیاری؛ در سرصفحهٔ گزارش نمایش داده می‌شود):
					<input type="text" name="report_brand" maxlength="100" value="<?php echo esc_attr( $settings['report_brand'] ); ?>">
				</label>
			</div>
			<p class="wpdt-muted">پاک‌سازی داده‌ها به‌صورت روزانه و دسته‌ای انجام می‌شود. حذف کامل همهٔ داده‌ها فقط هنگام حذف کامل افزونه و با انتخاب گزینهٔ مربوط در صفحهٔ حذف انجام می‌شود.</p>
		</section>

		<p><button type="submit" name="wpdt_save_settings" value="1" class="button button-primary">ذخیرهٔ تنظیمات</button></p>
	</form>
</div>
