<?php
/**
 * منوی مدیریتی — دو نقش مجزا: اجرای اسکن / مشاهدهٔ گزارش.
 */

namespace WpDoctor\Admin;

use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Menu {

	const SLUG = 'wp-doctor-toolkit';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_pages' ) );
	}

	public function add_pages(): void {
		// ورودی اصلی: داشبورد. مشاهده برای نقش گزارش؛ زیرمجموعه‌های حساس فقط برای مجری اسکن.
		$can_view = Capabilities::can_view_reports();
		$can_run  = Capabilities::can_run_scan();

		if ( ! $can_view && ! $can_run ) {
			return; // نقش بدون دسترسی: هیچ منویی.
		}

		add_menu_page(
			__('وردپرس‌پزشک', 'wp-doctor-toolkit'),
			__('وردپرس‌پزشک', 'wp-doctor-toolkit'),
			Capabilities::VIEW_REPORTS,
			self::SLUG,
			array( \WpDoctor\Admin\Pages\DashboardPage::class, 'render' ),
			'dashicons-heart'
		);

		add_submenu_page(
			self::SLUG,
			__('داشبورد', 'wp-doctor-toolkit'),
			__('داشبورد', 'wp-doctor-toolkit'),
			Capabilities::VIEW_REPORTS,
			self::SLUG,
			array( \WpDoctor\Admin\Pages\DashboardPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__('اسکن و تشخیص', 'wp-doctor-toolkit'),
			__('اسکن و تشخیص', 'wp-doctor-toolkit'),
			Capabilities::RUN_SCAN,
			self::SLUG . '-scan',
			array( \WpDoctor\Admin\Pages\ScanPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__('یافته‌ها', 'wp-doctor-toolkit'),
			__('یافته‌ها', 'wp-doctor-toolkit'),
			Capabilities::VIEW_REPORTS,
			self::SLUG . '-findings',
			array( \WpDoctor\Admin\Pages\FindingsPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__('شواهد', 'wp-doctor-toolkit'),
			__('شواهد', 'wp-doctor-toolkit'),
			Capabilities::VIEW_REPORTS,
			self::SLUG . '-evidence',
			array( \WpDoctor\Admin\Pages\EvidencePage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__('تصاویر لحظه‌ای', 'wp-doctor-toolkit'),
			__('تصاویر لحظه‌ای', 'wp-doctor-toolkit'),
			Capabilities::RUN_SCAN,
			self::SLUG . '-snapshots',
			array( \WpDoctor\Admin\Pages\SnapshotsPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__('گزارش', 'wp-doctor-toolkit'),
			__('گزارش', 'wp-doctor-toolkit'),
			Capabilities::VIEW_REPORTS,
			self::SLUG . '-report',
			array( \WpDoctor\Admin\Pages\ReportPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			__('تنظیمات', 'wp-doctor-toolkit'),
			__('تنظیمات', 'wp-doctor-toolkit'),
			Capabilities::RUN_SCAN,
			self::SLUG . '-settings',
			array( \WpDoctor\Admin\Pages\SettingsPage::class, 'render' )
		);
	}
}
