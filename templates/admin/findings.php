<?php
/**
 * قالب یافته‌ها
 *
 * @var array|null $scan
 * @var \WpDoctor\Domain\Finding[] $findings
 * @var array $evidence_by_ref
 * @var array $scans
 */

use WpDoctor\Admin\Ui;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap" dir="rtl">
        <h1 class="wpdt-h1">یافته‌ها</h1>

        <?php if ( ! $scan ) : ?>
        <section class="wpdt-card wpdt-empty-card">
                <p class="wpdt-empty">هنوز اسکنی کامل نشده است. از صفحهٔ «اسکن و تشخیص» شروع کنید.</p>
        </section>
        <?php else : ?>

        <form method="get" class="wpdt-filter" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                <input type="hidden" name="page" value="wp-doctor-toolkit-findings">
                <label>اسکن:
                        <select name="scan_id">
                                <?php foreach ( $scans as $s ) : ?>
                                <option value="<?php echo esc_attr( $s['id'] ); ?>" <?php selected( (int) $scan['id'], (int) $s['id'] ); ?>>
                                        #<?php echo esc_html( Ui::num( $s['id'] ) ); ?> — <?php echo esc_html( Ui::jalali( $s['created_at_gmt'] ) ); ?> (<?php echo esc_html( Ui::scan_status_fa( $s['status'] ) ); ?>)
                                </option>
                                <?php endforeach; ?>
                        </select>
                </label>
                <label>شدت:
                        <select name="severity">
                                <option value="">همه</option>
                                <?php foreach ( array( 'critical' => 'بحرانی', 'high' => 'بالا', 'medium' => 'متوسط', 'low' => 'کم', 'info' => 'اطلاعاتی' ) as $k => $v ) : ?>
                                <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>><?php echo esc_html( $v ); ?></option>
                                <?php endforeach; ?>
                        </select>
                </label>
                <label>طبقه‌بندی:
                        <select name="classification">
                                <option value="">همه</option>
                                <?php foreach ( array( 'confirmed' => 'قطعی', 'probable' => 'احتمالی', 'informational' => 'اطلاعاتی', 'insufficient_evidence' => 'شواهد ناکافی' ) as $k => $v ) : ?>
                                <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, isset( $_GET['classification'] ) ? sanitize_key( wp_unslash( $_GET['classification'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>><?php echo esc_html( $v ); ?></option>
                                <?php endforeach; ?>
                        </select>
                </label>
                <button class="button" type="submit">اعمال فیلتر</button>
        </form>

        <?php if ( array() === $findings ) : ?>
        <section class="wpdt-card wpdt-empty-card">
                <p class="wpdt-empty">یافته‌ای با این فیلترها وجود ندارد. «گزارش خالی» در این ابزار نتیجهٔ واقعی اندازه‌گیری است.</p>
        </section>
        <?php else : ?>

        <?php foreach ( $findings as $db_id => $f ) : ?>
        <article class="wpdt-card wpdt-finding" id="finding-<?php echo esc_attr( $db_id ); ?>">
                <header class="wpdt-finding-head">
                        <h2 class="wpdt-finding-title">
                                <?php echo Ui::severity_badge( $f->severity() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                                <?php echo esc_html( $f->title_fa() ); ?>
                        </h2>
                        <p class="wpdt-finding-meta">
                                <?php echo Ui::classification_badge( $f->classification() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                                <span class="wpdt-badge">اطمینان: <?php echo esc_html( Finding::confidence_label( $f->confidence() ) ); ?></span>
                                <?php if ( 'suppressed' === $f->status() ) : ?>
                                        <span class="wpdt-badge wpdt-status-skipped">مثبت کاذب — سرکوب شده</span>
                                        <span class="wpdt-muted"><?php echo esc_html( (string) $f->suppressed_reason() ); ?></span>
                                <?php endif; ?>
                                <span class="wpdt-muted">قاعدهٔ <?php echo esc_html( $f->rule_id() ); ?> نسخهٔ <?php echo esc_html( $f->rule_version() ); ?></span>
                        </p>
                </header>

                <dl class="wpdt-dl">
                        <div class="wpdt-dl-row"><dt>مقدار واقعی</dt><dd><?php echo esc_html( is_scalar( $f->actual() ) ? (string) $f->actual() : '—' ); ?></dd></div>
                        <div class="wpdt-dl-row"><dt>آستانهٔ به‌کاررفته</dt><dd><?php echo esc_html( is_scalar( $f->threshold() ) ? (string) $f->threshold() : '—' ); ?></dd></div>
                        <div class="wpdt-dl-row"><dt>شواهد پشتیبان</dt><dd class="wpdt-refs">
                                <?php foreach ( $f->evidence_refs() as $ref ) : ?>
                                        <span class="wpdt-ref" data-ref="<?php echo esc_attr( $ref ); ?>"><?php echo esc_html( $ref ); ?></span>
                                <?php endforeach; ?>
                        </dd></div>
                </dl>

                <div class="wpdt-finding-body">
                        <h3>توضیح</h3>
                        <p><?php echo Ui::esc_multiline( $f->explanation_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
                        <h3>اثر احتمالی</h3>
                        <p><?php echo Ui::esc_multiline( $f->impact_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
                        <h3>راهکار کم‌خطر</h3>
                        <p><?php echo Ui::esc_multiline( $f->recommendation_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
                        <div class="wpdt-columns-2">
                                <div><h3>پیش‌نیازها</h3><p><?php echo Ui::esc_multiline( $f->prerequisites_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p></div>
                                <div><h3>بازگشت (Rollback)</h3><p><?php echo Ui::esc_multiline( $f->rollback_fa() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p></div>
                        </div>
                </div>

                <?php if ( current_user_can( 'wpdt_run_scan' ) && 'active' === $f->status() ) : ?>
                <details class="wpdt-fp-box">
                        <summary>علامت‌گذاری به‌عنوان مثبت کاذب</summary>
                        <form class="wpdt-fp-form" data-finding-id="<?php echo esc_attr( $db_id ); ?>">
                                <label for="fp-reason-<?php echo esc_attr( $db_id ); ?>">دلیل (الزامی):</label>
                                <textarea id="fp-reason-<?php echo esc_attr( $db_id ); ?>" rows="2" required placeholder="مثلاً: این جدول عمداً همین‌قدر بزرگ است و مشکل عملکردی نداریم."></textarea>
                                <button type="submit" class="button">ثبت و سرکوب در اسکن‌های بعدی</button>
                                <span class="wpdt-fp-msg" role="status"></span>
                        </form>
                </details>
                <?php endif; ?>
        </article>
        <?php endforeach; ?>

        <?php endif; ?>
        <?php endif; ?>
</div>
