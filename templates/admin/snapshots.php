<?php
/**
 * قالب تصاویر لحظه‌ای و مقایسه
 *
 * @var array $snapshots
 * @var array $completed_scans
 * @var array|null $comparison
 * @var array|null $notice
 */

use WpDoctor\Admin\Ui;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap" dir="rtl">
	<h1 class="wpdt-h1">تصاویر لحظه‌ای و مقایسه</h1>

	<?php if ( $notice ) : ?>
	<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> inline"><p><?php echo esc_html( $notice['text'] ); ?></p></div>
	<?php endif; ?>

	<section class="wpdt-card">
		<h2 class="wpdt-card-title">ساخت تصویر لحظه‌ای از یک اسکن کامل</h2>
		<form method="post">
			<?php wp_nonce_field( 'wpdt_snapshot_action', 'wpdt_snapshot_nonce' ); ?>
			<label>اسکن مبنّا:
				<select name="scan_id" required>
					<?php foreach ( $completed_scans as $s ) : ?>
					<option value="<?php echo esc_attr( $s['id'] ); ?>">#<?php echo esc_html( Ui::num( $s['id'] ) ); ?> — <?php echo esc_html( Ui::jalali( $s['created_at_gmt'] ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>برچسب:
				<input type="text" name="label" maxlength="100" placeholder="مثلاً: قبل از به‌روزرسانی افزونهٔ X">
			</label>
			<label>شرایط workload (برای مقایسهٔ معتبر، متن یکسان بدهید):
				<input type="text" name="workload_note" maxlength="100" placeholder="مثلاً: عصر شنبه، ترافیک عادی، بدون کمپین">
			</label>
			<button class="button button-primary" type="submit" name="wpdt_create_snapshot" value="1" <?php disabled( array() === $completed_scans ); ?>>ساخت تصویر</button>
		</form>
	</section>

	<section class="wpdt-card">
		<h2 class="wpdt-card-title">فهرست تصاویر</h2>
		<?php if ( array() === $snapshots ) : ?>
		<p class="wpdt-empty">هنوز تصویری ساخته نشده است.</p>
		<?php else : ?>
		<table class="wpdt-table">
			<thead>
				<tr><th scope="col">شناسه</th><th scope="col">برچسب</th><th scope="col">workload</th><th scope="col">تاریخ (شمسی)</th><th scope="col">مقایسه</th></tr>
			</thead>
			<tbody>
				<?php foreach ( $snapshots as $s ) : ?>
				<tr>
					<td><?php echo esc_html( Ui::num( $s['id'] ) ); ?></td>
					<td><?php echo esc_html( $s['label'] ?: '—' ); ?></td>
					<td class="wpdt-muted"><?php echo esc_html( $s['workload_note'] ?: 'ثبت نشده' ); ?></td>
					<td><?php echo esc_html( Ui::jalali( $s['created_at_gmt'] ) ); ?></td>
					<td>
						<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wpdt-inline-form">
							<input type="hidden" name="page" value="wp-doctor-toolkit-snapshots">
							<input type="hidden" name="cmp_a" value="<?php echo esc_attr( $s['id'] ); ?>">
							<select name="cmp_b">
								<?php foreach ( $snapshots as $o ) : if ( (int) $o['id'] === (int) $s['id'] ) continue; ?>
								<option value="<?php echo esc_attr( $o['id'] ); ?>">با #<?php echo esc_html( Ui::num( $o['id'] ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<button class="button button-small" type="submit">مقایسه</button>
						</form>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</section>

	<?php if ( $comparison ) : ?>
	<section class="wpdt-card">
		<h2 class="wpdt-card-title">نتیجهٔ مقایسه</h2>
		<?php if ( ! $comparison['comparable'] ) : ?>
		<div class="notice notice-warning inline"><p><strong>قابلیت مقایسه ندارد:</strong> <?php echo esc_html( $comparison['reason'] ); ?></p></div>
		<p class="wpdt-muted">ارقام زیر صرفاً نمایشی است و «تفاوت» آن‌ها لزوماً نتیجهٔ تغییر نیست. برای مقایسهٔ معتبر، دو تصویر را با متن workload یکسان بسازید.</p>
		<?php endif; ?>

		<table class="wpdt-table">
			<thead>
				<tr><th scope="col">شاخص</th><th scope="col">تصویر اول</th><th scope="col">تصویر دوم</th><th scope="col">تفاوت</th></tr>
			</thead>
			<tbody>
				<?php foreach ( $comparison['fields'] as $f ) : ?>
				<tr>
					<td><?php echo esc_html( $f['label'] ); ?></td>
					<td><?php echo esc_html( null === $f['a'] ? 'نامعلوم' : ( is_numeric( $f['a'] ) ? Ui::num( $f['a'] ) : (string) $f['a'] ) ); ?></td>
					<td><?php echo esc_html( null === $f['b'] ? 'نامعلوم' : ( is_numeric( $f['b'] ) ? Ui::num( $f['b'] ) : (string) $f['b'] ) ); ?></td>
					<td><?php echo esc_html( null === $f['delta'] ? '—' : ( $f['delta'] > 0 ? '+' : '' ) . Ui::num( $f['delta'] ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="wpdt-muted">توجه: همبستگی ≠ علیت؛ تفسیر تفاوت‌ها باید همراه بررسی شرایط واقعی انجام شود.</p>
	</section>
	<?php endif; ?>
</div>
