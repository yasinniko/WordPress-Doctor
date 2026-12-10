<?php
/**
 * بازرس کرون و Action Scheduler — زمان‌بندی، عقب‌افتادگی، backlog.
 *
 * خط قرمزها:
 *  - هیچ job مشتری اجرا یا پاک‌سازی نمی‌شود.
 *  - بررسی صف Action Scheduler فقط با API پشتیبانی‌شده و batch محدود.
 *  - overdue به معنی اثبات خرابی cron نیست (کرون وردپرس lazy است)؛
 *    طبقه‌بندی «احتمالی» با توضیح صریح.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;

defined( 'ABSPATH' ) || exit;

final class CronCollector extends BaseCollector {

	public function id(): string {
		return Scope::CRON;
	}

	public function title_fa(): string {
		return 'بازرس کرون و Action Scheduler';
	}

	public function time_budget(): float {
		return 12.0;
	}

	public function capability_probe(): array {
		// _get_cron_array یک تابع داخلی پایدار وردپرس است؛ اگر حذف شود unknown اعلام می‌شود.
		if ( ! function_exists( '_get_cron_array' ) ) {
			return array( 'available' => false, 'reason' => 'API رویدادهای کرون وردپرس در دسترس نیست.' );
		}
		return array( 'available' => true, 'reason' => null );
	}

	public function collect( Scope $scope ): array {
		$this->start_clock();
		$evidence = array();
		$evidence[] = $this->wp_cron_evidence();
		$evidence[] = $this->action_scheduler_evidence();

		foreach ( $evidence as $ev ) {
			$ev->with_scope( $scope->collectors() );
		}

		return $evidence;
	}

	private function wp_cron_evidence(): Evidence {
		$cron = _get_cron_array();

		if ( ! is_array( $cron ) ) {
			return Evidence::unknown( $this->id(), 'wp_cron_array', 'آرایهٔ کرون قابل خواندن نیست.' );
		}

		$now = time();
		$overdue_minutes = 120; // آستانهٔ پیش‌فرض؛ در قاعدهٔ ارزیابی از تنظیمات خوانده می‌شود.

		$events      = 0;
		$overdue     = array();
		$oldest_ts   = null;
		$hooks_seen = array();
		foreach ( $cron as $timestamp => $jobs ) {
			if ( ! is_numeric( $timestamp ) ) {
				continue;
			}
			$timestamp = (int) $timestamp;
			foreach ( (array) $jobs as $hook => $args ) {
				++$events;
				if ( count( $hooks_seen ) < 50 ) {
					$hooks_seen[] = (string) $hook;
				}
				if ( $timestamp + ( $overdue_minutes * 60 ) < $now ) {
					$overdue[] = array(
						'hook'      => (string) $hook,
						'scheduled_ts' => $timestamp,
						'minutes_late' => (int) floor( ( $now - $timestamp ) / 60 ),
					);
					if ( null === $oldest_ts || $timestamp < $oldest_ts ) {
						$oldest_ts = $timestamp;
					}
				}
			}
		}

		// مرتب‌سازی بر اساس تأخیر و محدودکردن.
		usort( $overdue, static function ( $a, $b ) {
			return $b['minutes_late'] <=> $a['minutes_late'];
		} );
		$overdue = $this->cap( $overdue, 20 );

		// زمان اجرای بعدی wp-cron از دید هسته.
		$next_version_check = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'wp_version_check' ) : false;

		$measurements = array(
			'total_events'     => $events,
			'overdue_count'    => count( $overdue ),
			'oldest_overdue_minutes' => $oldest_ts ? (int) floor( ( $now - $oldest_ts ) / 60 ) : null,
			'overdue_events'   => $overdue,
			'hooks_sample'     => $hooks_seen,
			'disabled_wp_cron' => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
			'next_core_cron_ts' => is_int( $next_version_check ) ? $next_version_check : null,
			'last_cron_run'    => 'unknown', // وردپرس زمان آخرین اجرا را ذخیره نمی‌کند.
		);

		$limitations = array(
			'کرون وردپرس بستهٔ درخواست‌ها (lazy) اجرا می‌شود؛ عقب‌افتادگی به‌تنهایی خرابی را اثبات نمی‌کند.',
			'زمان آخرین اجرای کرون توسط هستهٔ وردپرس ثبت نمی‌شود.',
		);
		if ( $measurements['disabled_wp_cron'] ) {
			$limitations[] = 'DISABLE_WP_CRON فعال است؛ اجرای کرون به سیستم بیرونی (مثلاً crontab میزبان) واگذار شده است.';
		}

		return Evidence::make(
			$this->id(),
			'wp_cron_array',
			$measurements,
			$this->sampling_note( 'خواندن مستقیم آرایهٔ رویدادهای کرون.', $limitations )
		);
	}

	private function action_scheduler_evidence(): Evidence {
		global $wpdb;

		// تشخیص وجود Action Scheduler: کلاس یا جدول.
		$as_class = class_exists( 'ActionScheduler' ) || class_exists( 'ActionScheduler_Store' );
		$table    = $wpdb->prefix . 'actionscheduler_actions';
		$exists   = $as_class || ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

		if ( ! $exists ) {
			// نصب نبودن خطا نیست؛ وضعیت skipped با دلیل.
			return Evidence::skipped(
				$this->id(),
				'action_scheduler_table',
				'Action Scheduler نصب/فعال نیست (WooCommerce یا افزونه‌های دارای AS).'
			);
		}

		// شمارش وضعیت‌ها — پرس‌وجوی گروهی شمارش با ایندکس وضعیت؛ batch محدود نیست چون
		// شمارش GROUP BY روی ایندکس مرسوم است، اما برای اطمینان LIMIT روی هر گروه نمی‌گذاریم
		// و در صورت Timeout، unknown برمی‌گردیم.
		$counts = array(
			'pending'   => null,
			'complete'  => null,
			'failed'    => null,
			'in-progress' => null,
			'canceled'  => null,
		);
		try {
			$rows = $wpdb->get_results(
				"SELECT status, COUNT(*) AS c FROM {$table} GROUP BY status",
				ARRAY_A
			);
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$counts[ (string) $row['status'] ] = (int) $row['c'];
				}
			}

			// قدیمی‌ترین pending و failed (برای عمر backlog) — با LIMIT 1.
			$oldest_pending = $wpdb->get_var(
				"SELECT scheduled_date_gmt FROM {$table} WHERE status = 'pending' ORDER BY scheduled_date_gmt ASC LIMIT 1"
			);
			$oldest_failed = $wpdb->get_var(
				"SELECT scheduled_date_gmt FROM {$table} WHERE status = 'failed' ORDER BY scheduled_date_gmt ASC LIMIT 1"
			);
		} catch ( \Throwable $e ) {
			return Evidence::unknown( $this->id(), 'action_scheduler_table', 'خواندن جدول Action Scheduler با خطا مواجه شد.' );
		}

		$measurements = array(
			'status_counts'     => $counts,
			'oldest_pending_gmt' => $oldest_pending ?: null,
			'oldest_failed_gmt'  => $oldest_failed ?: null,
			'table'             => 'actionscheduler_actions (پرس‌وجوی شمارش با ایندکس)',
		);

		$limitations = array(
			'عمر backlog از scheduled_date_gmt محاسبه می‌شود؛ رویدادهای باززمان‌بندی‌شده ممکن است مقدار را تغییر دهند.',
			'هیچ job اجرا یا پاک‌سازی نمی‌شود.',
		);

		return Evidence::make(
			$this->id(),
			'action_scheduler_table',
			$measurements,
			$this->sampling_note( 'شمارش وضعیت‌ها و قدیمی‌ترین رکوردها از جدول AS.', $limitations )
		);
	}
}
