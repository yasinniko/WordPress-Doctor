<?php
/**
 * قالب گزارش فارسی — نسخهٔ چاپی + خروجی
 *
 * @var array|null $scan
 * @var \WpDoctor\Domain\Finding[] $findings
 * @var array $counts
 * @var array $evidence_rows
 * @var string $brand
 * @var array $scans
 */

use WpDoctor\Admin\Ui;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap wpdt-report-wrap" dir="rtl">
	<div class="wpdt-report-toolbar no-print">
		<h1 class="wpdt-h1">گزارش تشخیصی</h1>
		<form method="get" class="wpdt-filter" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="wp-doctor-toolkit-report">
			<label>اسکن:
				<select name="scan_id">
					<?php foreach ( $scans as $s ) : ?>
					<option value="<?php echo esc_attr( $s['id'] ); ?>" <?php selected( (int) ( $scan['id'] ?? 0 ), (int) $s['id'] ); ?>>
						#<?php echo esc_html( Ui::num( $s['id'] ) ); ?> — <?php echo esc_html( Ui::jalali( $s['created_at_gmt'] ) ); ?>
					</option>
					<?php endforeach; ?>
				</select>
			</label>
			<button class="button" type="submit">نمایش</button>
		</form>
		<p>
			<button type="button" class="button" onclick="window.print()">چاپ / ذخیرهٔ PDF</button>
			<?php if ( $scan ) : ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( rest_url( 'wp-doctor-toolkit/v1/scans/' . (int) $scan['id'] . '/export?format=json&_wpnonce=' . wp_create_nonce( 'wp_rest' ) ), 'wp_rest' ) ); ?>">خروجی JSON</a>
			<a class="button" href="<?php echo esc_url( rest_url( 'wp-doctor-toolkit/v1/scans/' . (int) $scan['id'] . '/export?format=csv&_wpnonce=' . wp_create_nonce( 'wp_rest' ) ) ); ?>">خروجی CSV</a>
			<?php endif; ?>
		</p>
	</div>

	<?php if ( ! $scan ) : ?>
	<section class="wpdt-card wpdt-empty-card"><p class="wpdt-empty">هنوز اسکنی برای گزارش‌گیری وجود ندارد.</p></section>
	<?php else : ?>

	<article class="wpdt-report" aria-labelledby="wpdt-report-title">
		<header class="wpdt-report-header">
			<h1 id="wpdt-report-title"><?php echo '' !== $brand ? esc_html( $brand ) . ' — ' : ''; ?>گزارش تشخیصی وردپرس‌پزشک</h1>
			<p class="wpdt-report-meta">
				شناسهٔ اسکن: <?php echo esc_html( Ui::num( $scan['id'] ) ); ?><br>
				تاریخ گزارش (شمسی): <?php echo esc_html( Ui::jalali( $scan['created_at_gmt'] ) ); ?><br>
				وضعیت اسکن: <?php echo esc_html( Ui::scan_status_fa( $scan['status'] ) ); ?><?php echo $scan['reason'] ? ' — ' . esc_html( $scan['reason'] ) : ''; ?><br>
				محیط: وردپرس <?php echo esc_html( Ui::num( $scan['wp_version'] ) ); ?> / PHP <?php echo esc_html( Ui::num( $scan['php_version'] ) ); ?>
			</p>
		</header>

		<section class="wpdt-report-section">
			<h2>خلاصهٔ مدیریتی</h2>
			<p>در این اسکن <?php echo esc_html( Ui::num( array_sum( $counts ) ) ); ?> یافتهٔ فعال ثبت شد:
				<?php echo esc_html( Ui::num( $counts['critical'] ) ); ?> بحرانی،
				<?php echo esc_html( Ui::num( $counts['high'] ) ); ?> بالا،
				<?php echo esc_html( Ui::num( $counts['medium'] ) ); ?> متوسط،
				<?php echo esc_html( Ui::num( $counts['low'] ) ); ?> کم و
				<?php echo esc_html( Ui::num( $counts['info'] ) ); ?> اطلاعاتی.
				طبقه‌بندی هر یافته (قطعی/احتمالی/اطلاعاتی) در جزئیات آمده است؛ موارد «شواهد ناکافی» جداگانه گزارش شده‌اند و تفسیر قطعی برای آن‌ها پیشنهاد نمی‌شود.
				این گزارش فقط تشخیص است و هیچ تغییری روی سایت اعمال نشده است.
			</p>
		</section>

		<section class="wpdt-report-section">
			<h2>یافته‌ها (به تفکیک شدت)</h2>
			<?php if ( array() === $findings ) : ?>
			<p>هیچ یافته‌ای ثبت نشد. در صورت نیاز به بررسی عمیق‌تر، گزینه‌های تحلیل لاگ/نمونه‌گیری کوئری را در تنظیمات فعال و اسکن را تکرار کنید.</p>
			<?php else : foreach ( $findings as $f ) : ?>
			<div class="wpdt-report-finding">
				<h3><?php echo Ui::severity_badge( $f->severity() ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( $f->title_fa() ); ?></h3>
				<p><strong>قاعده:</strong> <?php echo esc_html( $f->rule_id() ); ?> (نسخهٔ <?php echo esc_html( $f->rule_version() ) ; ?>) —
				<strong>طبقه‌بندی:</strong> <?php echo esc_html( Finding::classification_label( $f->classification() ) ); ?> —
				<strong>اطمینان:</strong> <?php echo esc_html( Finding::confidence_label( $f->confidence() ) ); ?></p>
				<?php if ( 'suppressed' === $f->status() ) : ?><p class="wpdt-muted">این یافته به‌عنوان مثبت کاذب سرکوب شده است: <?php echo esc_html( (string) $f->suppressed_reason() ); ?></p><?php endif; ?>
				<p><strong>توضیح:</strong> <?php echo Ui::esc_multiline( $f->explanation_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				<p><strong>اثر احتمالی:</strong> <?php echo Ui::esc_multiline( $f->impact_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				<p><strong>راهکار کم‌خطر:</strong> <?php echo Ui::esc_multiline( $f->recommendation_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				<p><strong>پیش‌نیازها:</strong> <?php echo Ui::esc_multiline( $f->prerequisites_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
				<p><strong>بازگشت:</strong> <?php echo Ui::esc_multiline( $f->rollback_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			</div>
			<?php endforeach; endif; ?>
		</section>

		<section class="wpdt-report-section">
			<h2>موارد نامعلوم و محدودیت‌ها</h2>
			<ul>
				<li>هر شاهد ممکن است وضعیت «نامعلوم» یا «شواهد ناکافی» داشته باشد؛ در این حالت تفسیر قطعی ارائه نمی‌شود.</li>
				<li>اندازه‌گیری حجم autoload تقریبی است (پیمایش دسته‌ای با سقف زمان)؛ اگر ناقص مانده باشد، مقدار گزارش‌شده حداقلِ واقعی است.</li>
				<li>عقب‌افتادگی کرون به‌تنهایی خرابی مکانیزم زمان‌بندی را اثبات نمی‌کند.</li>
				<li>نمونه‌گیری کوئری فقط درخواست مدیریتیِ خود ابزار را پوشش می‌دهد و نمایندهٔ صفحات عمومی نیست.</li>
				<li>هیچ فید آسیب‌پذیری آنلاینی بررسی نمی‌شود؛ «نسخهٔ قدیمی» به معنی آسیب‌پذیری نیست.</li>
				<li>مقایسهٔ تصاویر لحظه‌ای فقط با شرایط workload یکسان معتبر است.</li>
			</ul>
			<p class="wpdt-muted">شماره‌های این گزارش با ارقام فارسی نمایش داده می‌شوند و تاریخ‌ها بر مبنای تقویم شمسی و منطقهٔ زمانی سایت است. رویدادها در دیتابیس به‌صورت UTC ذخیره می‌شوند.</p>
		</section>

		<section class="wpdt-report-section">
			<h2>پیوست: فهرست شواهد</h2>
			<table class="wpdt-table wpdt-print-table">
				<thead><tr><th scope="col">شناسه</th><th scope="col">منبع</th><th scope="col">روش</th><th scope="col">وضعیت</th></tr></thead>
				<tbody>
					<?php foreach ( $evidence_rows as $row ) : $e = $row['evidence']; ?>
					<tr>
						<td>ev-<?php echo esc_html( Ui::num( $row['id'] ) ); ?></td>
						<td><?php echo esc_html( Ui::collector_title( $e->source() ) ); ?></td>
						<td dir="ltr"><?php echo esc_html( $e->method() ); ?></td>
						<td><?php echo Ui::status_badge( $e->status() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>

		<footer class="wpdt-report-footer">
			<p>این گزارش توسط افزونهٔ وردپرس‌پزشک تولید شده است. خروجی‌های CSV/JSON بر اساس سیاست پاک‌سازی دادهٔ حساس تولید می‌شوند.</p>
		</footer>
	</article>
	<?php endif; ?>
</div>
