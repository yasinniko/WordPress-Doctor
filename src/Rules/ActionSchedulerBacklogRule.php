<?php
/**
 * R-CRON-002 — backlog شکست‌خورده در Action Scheduler.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class ActionSchedulerBacklogRule extends AbstractRule {

	public function id(): string { return 'R-CRON-002'; }
	public function version(): string { return '1.0.0'; }
	public function title_fa(): string { return 'شکست‌های انباشته در Action Scheduler'; }

	public function evaluate( array $evidence, array $settings ): ?Finding {
		$ev = $this->first_ok( $evidence, 'cron', 'action_scheduler_table' );

		if ( null === $ev ) {
			$any = $this->evidence_from( $evidence, 'cron' );
			if ( array() === $any ) {
				return null;
			}
			// اگر AS نصب نباشد، شواهد skipped است — یافته لازم نیست.
			foreach ( $any as $e ) {
				if ( Evidence::STATUS_SKIPPED === $e->status() ) {
					return null;
				}
			}
			return $this->insufficient( array( 'cron/action_scheduler_table' ), 'وضعیت Action Scheduler قابل تعیین نبود.' );
		}

		$counts = (array) $ev->measurement( 'status_counts', array() );
		$failed = isset( $counts['failed'] ) && is_numeric( $counts['failed'] ) ? (int) $counts['failed'] : null;

		if ( null === $failed ) {
			return $this->insufficient( array( 'cron/action_scheduler_table' ), 'شمارش وضعیت failed خوانده نشد.' );
		}

		$threshold = (int) ( $settings['as_failed_threshold'] ?? 10 );
		if ( $failed < $threshold ) {
			return null;
		}

		$oldest_failed = $ev->measurement( 'oldest_failed_gmt' );
		$severity      = $failed >= $threshold * 10 ? Finding::SEV_HIGH : Finding::SEV_MEDIUM;

		$explanation = sprintf(
			'%d اقدام ناموفق در جدول Action Scheduler ثبت شده است (آستانه: %d).',
			$failed,
			$threshold
		);
		if ( is_string( $oldest_failed ) && '' !== $oldest_failed ) {
			$explanation .= ' قدیمی‌ترین اقدام ناموفق به تاریخ ' . $oldest_failed . ' (GMT) برمی‌گردد.';
		}

		return new Finding(
			$this->id(),
			$this->version(),
			$severity,
			Finding::CLS_CONFIRMED, // وجود رکوردهای failed واقعی و ثبت‌شده است.
			Finding::CONF_HIGH,
			array( 'cron/action_scheduler_table' ),
			sprintf( '%d ناموفق', $failed ),
			(string) $threshold,
			'مورد',
			$this->title_fa(),
			$explanation . ' ناموفق‌ها معمولاً به خطای کد افزونه یا مشکل سرویس بیرونی (مثلاً ایمیل/درگاه) برمی‌گردند و retry خودکار برای همهٔ آن‌ها وجود ندارد.',
			'وظایف زمان‌بندی‌شدهٔ ووکامرس و افزونه‌های وابسته (مثل ارسال ایمیل سفارش یا sync) ممکن است اجرا نشده باقی بمانند.',
			"راهکار کم‌خطر:\n1) در پیشخوان وردپرس بخش Tools → Scheduled Actions وضعیت ناموفق‌ها را ببینید و پیام خطای هر نمونه را بررسی کنید.\n2) تعداد کمی از اقدامات نمونه را «retry» کنید تا علت واقعی مشخص شود (این اقدام از رابط رسمی AS انجام می‌شود).\n3) اگر خطا مربوط به افزونهٔ خاصی است، مشکل را در staging بازتولید کنید.\n\nتوجه: خود این افزونه هیچ job اجرا یا پاک‌سازی نمی‌کند.",
			'دسترسی مدیرکل؛ در صورت استفاده از retry، محدود و نمونه‌ای عمل کنید.',
			'نیازی به rollback نیست؛ این قاعده فقط گزارش می‌دهد. برای retryهای انجام‌شده از خود رابط AS می‌توانید وضعیت را پیگیری کنید.',
			$this->id() . '|' . ( $severity === Finding::SEV_HIGH ? 'high' : 'mid' )
		);
	}
}
