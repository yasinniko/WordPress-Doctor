<?php
/**
 * قالب داشبورد + wizard
 *
 * @var array $env       اطلاعات محیط سبک
 * @var array|null $last_scan آخرین اسکن
 * @var \WpDoctor\Domain\Finding[] $findings یافته‌های برتر
 * @var array $counts    شمارش شدت‌ها
 * @var bool  $wizard_done
 * @var array $collectors وضعیت قابلیت collectorها
 */

use WpDoctor\Admin\Ui;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap wpdt-wrap" dir="rtl">

        <?php if ( ! $wizard_done ) : ?>
        <section class="wpdt-card wpdt-wizard" aria-labelledby="wpdt-wizard-title">
                <h2 id="wpdt-wizard-title" class="wpdt-card-title">خوش آمدید؛ راه‌اندازی سریع وردپرس‌پزشک</h2>
                <p class="wpdt-muted">این ابزار فقط «تشخیص» می‌دهد: مشکل را با شواهد، شدت، میزان اطمینان و راهکار کم‌خطر توضیح می‌دهد. هیچ تغییری خودکار روی سایت شما اعمال نمی‌کند و هیچ داده‌ای به بیرون ارسال نمی‌شود.</p>
                <ol class="wpdt-steps">
                        <li><strong>مرحلهٔ ۱ — بررسی محیط:</strong> وضعیت قابلیت‌های سایت شما در جدول زیر بررسی شد.</li>
                        <li><strong>مرحلهٔ ۲ — اسکن اول:</strong> از صفحهٔ «اسکن و تشخیص» یک اسکن کامل اجرا کنید (چند ثانیه طول می‌کشد).</li>
                        <li><strong>مرحلهٔ ۳ — تنظیم اختیاری لاگ:</strong> برای تحلیل خطاهای PHP، در تنظیمات مسیر لاگ را در فهرست مجاز قرار دهید (کاملاً اختیاری).</li>
                </ol>
                <table class="wpdt-table" aria-describedby="wpdt-wizard-title">
                        <thead>
                                <tr><th scope="col">بخش تشخیصی</th><th scope="col">وضعیت در این محیط</th><th scope="col">توضیح</th></tr>
                        </thead>
                        <tbody>
                                <?php foreach ( $collectors as $c ) : ?>
                                <tr>
                                        <td><?php echo esc_html( Ui::collector_title( $c['id'] ) ); ?></td>
                                        <td><?php echo $c['available'] ? '<span class="wpdt-badge wpdt-status-ok">آماده</span>' : '<span class="wpdt-badge wpdt-status-skipped">غیرفعال</span>'; ?></td>
                                        <td class="wpdt-muted"><?php echo esc_html( $c['reason'] ?: 'قابل اجراست.' ); ?></td>
                                </tr>
                                <?php endforeach; ?>
                        </tbody>
                </table>
                <p>
                        <a class="button button-primary" href="<?php echo esc_url( Ui::admin_url( 'scan' ) ); ?>">شروع اولین اسکن</a>
                        <button type="button" class="button" id="wpdt-dismiss-wizard">دیگر نمایش نده</button>
                </p>
        </section>
        <?php endif; ?>

        <h1 class="wpdt-h1">داشبورد وردپرس‌پزشک</h1>

        <section class="wpdt-grid wpdt-grid-4" aria-label="وضعیت محیط">
                <div class="wpdt-card wpdt-stat">
                        <span class="wpdt-stat-label">PHP</span>
                        <strong class="wpdt-stat-value"><?php echo esc_html( Ui::num( $env['php'] ) ); ?></strong>
                        <span class="wpdt-muted">memory_limit: <?php echo esc_html( $env['limit'] ); ?></span>
                </div>
                <div class="wpdt-card wpdt-stat">
                        <span class="wpdt-stat-label">وردپرس</span>
                        <strong class="wpdt-stat-value"><?php echo esc_html( Ui::num( $env['wp'] ) ); ?></strong>
                        <span class="wpdt-muted"><?php echo esc_html( $env['cache'] ); ?></span>
                </div>
                <div class="wpdt-card wpdt-stat">
                        <span class="wpdt-stat-label">ووکامرس</span>
                        <strong class="wpdt-stat-value"><?php echo null === $env['woo'] ? 'نصب نیست' : esc_html( Ui::num( $env['woo'] ) ); ?></strong>
                        <span class="wpdt-muted">ماژول ووکامرس خودکار فعال/غیرفعال می‌شود</span>
                </div>
                <div class="wpdt-card wpdt-stat">
                        <span class="wpdt-stat-label">آخرین تشخیص</span>
                        <strong class="wpdt-stat-value"><?php echo $last_scan ? esc_html( Ui::jalali( $last_scan['created_at_gmt'] ) ) : 'هنوز اسکنی اجرا نشده'; ?></strong>
                        <span class="wpdt-muted"><?php echo $last_scan ? esc_html( Ui::scan_status_fa( $last_scan['status'] ) ) : ''; ?></span>
                </div>
        </section>

        <?php if ( $last_scan ) : ?>
        <section class="wpdt-card wpdt-scan-summary" aria-labelledby="wpdt-last-scan">
                <div class="wpdt-scan-summary-head">
                        <h2 class="wpdt-card-title" id="wpdt-last-scan">خلاصهٔ آخرین اسکن (شناسهٔ <?php echo esc_html( Ui::num( $last_scan['id'] ) ); ?>)</h2>
                        <span class="wpdt-badge wpdt-scan-state-<?php echo esc_attr( $last_scan['status'] ); ?>"><?php echo esc_html( Ui::scan_status_fa( $last_scan['status'] ) ); ?></span>
                </div>
                <?php if ( ! empty( $last_scan['reason'] ) ) : ?>
                        <p class="wpdt-muted wpdt-scan-reason">توضیح وضعیت: <?php echo esc_html( $last_scan['reason'] ); ?></p>
                <?php endif; ?>
                <div class="wpdt-sevbar" role="list">
                        <span role="listitem" class="wpdt-sev-item wpdt-sev-critical">بحرانی: <?php echo esc_html( Ui::num( $counts['critical'] ) ); ?></span>
                        <span role="listitem" class="wpdt-sev-item wpdt-sev-high">بالا: <?php echo esc_html( Ui::num( $counts['high'] ) ); ?></span>
                        <span role="listitem" class="wpdt-sev-item wpdt-sev-medium">متوسط: <?php echo esc_html( Ui::num( $counts['medium'] ) ); ?></span>
                        <span role="listitem" class="wpdt-sev-item wpdt-sev-low">کم: <?php echo esc_html( Ui::num( $counts['low'] ) ); ?></span>
                        <span role="listitem" class="wpdt-sev-item wpdt-sev-info">اطلاعاتی: <?php echo esc_html( Ui::num( $counts['info'] ) ); ?></span>
                </div>
                <?php if ( array() !== $findings ) : ?>
                <div class="wpdt-empty-card-note">
                        <?php
                        $insufficient = 0;
                        foreach ( $findings as $f ) {
                                if ( \WpDoctor\Domain\Finding::CLS_INSUFFICIENT === $f->classification() ) { ++$insufficient; }
                        }
                        ?>
                        <?php if ( $insufficient > 0 ) : ?>
                        <p class="wpdt-muted">در <?php echo esc_html( Ui::num( $insufficient ) ); ?> مورد شواهد کافی برای قضاوت وجود ندارد؛ این موارد به معنای سلامت نیستند و در صفحهٔ یافته‌ها با برچسب «شواهد ناکافی» مشخص شده‌اند.</p>
                        <?php endif; ?>
                </div>
                <?php endif; ?>
                <p>
                        <a class="button button-primary" href="<?php echo esc_url( Ui::admin_url( 'findings' ) ); ?>">یافته‌ها</a>
                        <a class="button" href="<?php echo esc_url( Ui::admin_url( 'report' ) ); ?>">گزارش کامل</a>
                        <?php if ( current_user_can( 'wpdt_run_scan' ) ) : ?>
                        <a class="button" href="<?php echo esc_url( Ui::admin_url( 'scan' ) ); ?>">اسکن جدید</a>
                        <?php endif; ?>
                </p>
        </section>

        <section class="wpdt-card wpdt-coverage" aria-labelledby="wpdt-coverage-title">
                <h2 class="wpdt-card-title" id="wpdt-coverage-title">پوشش تشخیصی این اسکن</h2>
                <p class="wpdt-muted">کدام بخش‌ها بررسی شدند و وضعیت هر کدام چه بود؟ نبودِ مشکل در بخش بررسی‌نشده به معنای سلامت آن نیست.</p>
                <ul class="wpdt-coverage-list">
                        <?php foreach ( $last_scan['steps'] as $step ) : ?>
                                <?php
                                $step_states = array(
                                        'done'    => array( 'wpdt-cov-done', 'بررسی شد' ),
                                        'failed'  => array( 'wpdt-cov-failed', 'با خطا مواجه شد' ),
                                        'skipped' => array( 'wpdt-cov-skipped', 'در این محیط در دسترس نبود' ),
                                        'running' => array( 'wpdt-cov-running', 'در حال اجرا' ),
                                        'pending' => array( 'wpdt-cov-pending', 'در صف' ),
                                );
                                $state = $step_states[ $step['status'] ] ?? array( 'wpdt-cov-pending', $step['status'] );
                                ?>
                                <li class="wpdt-coverage-item <?php echo esc_attr( $state[0] ); ?>">
                                        <span class="wpdt-cov-dot" aria-hidden="true"></span>
                                        <span class="wpdt-cov-name"><?php echo esc_html( Ui::collector_title( $step['id'] ) ); ?></span>
                                        <span class="wpdt-cov-state"><?php echo esc_html( $state[1] ); ?></span>
                                        <?php if ( ! empty( $step['note'] ) ) : ?>
                                                <span class="wpdt-cov-note"><?php echo esc_html( $step['note'] ); ?></span>
                                        <?php endif; ?>
                                </li>
                        <?php endforeach; ?>
                </ul>
        </section>

        <section class="wpdt-card" aria-labelledby="wpdt-top-findings">
                <h2 class="wpdt-card-title" id="wpdt-top-findings">یافته‌های اولویت‌دار</h2>
                <?php if ( array() === $findings ) : ?>
                        <p class="wpdt-empty">یافته‌ای برای نمایش نیست. اگر اولین اسکن است، از صفحهٔ اسکن شروع کنید. گزارش خالی در این ابزار یک نتیجهٔ واقعی است، نه نشانهٔ خطا.</p>
                <?php else : ?>
                <table class="wpdt-table">
                        <thead>
                                <tr><th scope="col">شدت</th><th scope="col">عنوان</th><th scope="col">اطمینان</th><th scope="col">جزئیات</th></tr>
                        </thead>
                        <tbody>
                                <?php foreach ( $findings as $f ) : ?>
                                <tr>
                                        <td><?php echo Ui::severity_badge( $f->severity() ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                                        <td><?php echo esc_html( $f->title_fa() ); ?></td>
                                        <td><?php echo esc_html( \WpDoctor\Domain\Finding::confidence_label( $f->confidence() ) ); ?></td>
                                        <td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wp-doctor-toolkit-findings' ), admin_url( 'admin.php' ) ) ); ?>">مشاهده</a></td>
                                </tr>
                                <?php endforeach; ?>
                        </tbody>
                </table>
                <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ( ! $last_scan ) : ?>
        <section class="wpdt-card wpdt-empty-card">
                <h2 class="wpdt-card-title">هنوز اسکنی اجرا نشده است</h2>
                <p class="wpdt-empty">برای شروع، از منوی «اسکن و تشخیص» یک اسکن با محدودهٔ دلخواه اجرا کنید. اسکن‌ها فقط با درخواست شما اجرا می‌شوند و روی صفحات عمومی سایت هیچ بار اضافه‌ای ایجاد نمی‌کنند.</p>
        </section>
        <?php endif; ?>
</div>
