<?php
/**
 * قالب شواهد
 *
 * @var array|null $scan
 * @var array $rows [{id, evidence}]
 * @var array $scans
 */

use WpDoctor\Admin\Ui;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap" dir="rtl">
	<h1 class="wpdt-h1">شواهد</h1>

	<?php if ( ! $scan ) : ?>
	<section class="wpdt-card wpdt-empty-card">
		<p class="wpdt-empty">هنوز اسکنی اجرا نشده است.</p>
	</section>
	<?php else : ?>

	<form method="get" class="wpdt-filter" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="wp-doctor-toolkit-evidence">
		<label>اسکن:
			<select name="scan_id">
				<?php foreach ( $scans as $s ) : ?>
				<option value="<?php echo esc_attr( $s['id'] ); ?>" <?php selected( (int) $scan['id'], (int) $s['id'] ); ?>>
					#<?php echo esc_html( Ui::num( $s['id'] ) ); ?> — <?php echo esc_html( Ui::jalali( $s['created_at_gmt'] ) ); ?> (<?php echo esc_html( Ui::scan_status_fa( $s['status'] ) ); ?>)
				</option>
				<?php endforeach; ?>
			</select>
		</label>
		<button class="button" type="submit">نمایش</button>
	</form>

	<p class="wpdt-muted">هر رکورد شامل منبع، نسخهٔ بازرس، زمان ثبت (UTC)، روش گردآوری، اندازه‌گیری‌های پاک‌سازی‌شده، محدودیت‌های نمونه‌گیری، تازگی و وضعیت است. مقادیر حساس (مسیر، ایمیل، token، IP و محتوای شخصی) مطابق سیاست redaction حذف شده‌اند.</p>

	<?php if ( array() === $rows ) : ?>
	<section class="wpdt-card wpdt-empty-card"><p class="wpdt-empty">شواهدی برای این اسکن ثبت نشده است.</p></section>
	<?php else : ?>
	<?php foreach ( $rows as $row ) : $e = $row['evidence']; ?>
	<article class="wpdt-card wpdt-evidence">
		<header class="wpdt-finding-head">
			<h2 class="wpdt-finding-title">
				<?php echo Ui::status_badge( $e->status() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php echo esc_html( Ui::collector_title( $e->source() ) ); ?>
				<span class="wpdt-muted">— روش: <code dir="ltr"><?php echo esc_html( $e->method() ); ?></code></span>
			</h2>
			<p class="wpdt-finding-meta">
				<span class="wpdt-badge">شناسه: <?php echo esc_html( Ui::num( $row['id'] ) ); ?></span>
				<span class="wpdt-badge">بازرس نسخهٔ <?php echo esc_html( Ui::num( $e->collector_version() ) ); ?></span>
				<span class="wpdt-badge">ثبت: <?php echo esc_html( Ui::jalali( str_replace( '+00:00', '', $e->timestamp_utc() ) ) ); ?></span>
				<span class="wpdt-badge">تازگی: <?php echo 'live' === $e->freshness() ? 'زنده' : 'کهنه'; ?></span>
			</p>
		</header>

		<?php if ( $e->error() ) : ?>
		<p class="wpdt-error-text"><?php echo esc_html( $e->error() ); ?></p>
		<?php endif; ?>

		<details open class="wpdt-details">
			<summary>اندازه‌گیری‌ها (پاک‌سازی‌شده)</summary>
			<pre dir="ltr" class="wpdt-json"><?php echo esc_html( wp_json_encode( $e->measurements(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ); ?></pre>
		</details>

		<details class="wpdt-details">
			<summary>نمونه‌گیری و محدودیت‌ها</summary>
			<pre dir="ltr" class="wpdt-json"><?php echo esc_html( wp_json_encode( $e->sampling(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ); ?></pre>
		</details>
	</article>
	<?php endforeach; ?>
	<?php endif; ?>
	<?php endif; ?>
</div>
