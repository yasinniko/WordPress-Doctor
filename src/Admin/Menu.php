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
			'وردپرس‌پزشک',
			'وردپرس‌پزشک',
			Capabilities::VIEW_REPORTS,
			self::SLUG,
			array( \WpDoctor\Admin\Pages\DashboardPage::class, 'render' ),
			'dashicons-heart'
		);

		add_submenu_page(
			self::SLUG,
			'داشبورد',
			'داشبورد',
			Capabilities::VIEW_REPORTS,
			self::SLUG,
			array( \WpDoctor\Admin\Pages\DashboardPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			'اسکن و تشخیص',
			'اسکن و تشخیص',
			Capabilities::RUN_SCAN,
			self::SLUG . '-scan',
			array( \WpDoctor\Admin\Pages\ScanPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			'یافته‌ها',
			'یافته‌ها',
			Capabilities::VIEW_REPORTS,
			self::SLUG . '-findings',
			array( \WpDoctor\Admin\Pages\FindingsPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			'شواهد',
			'شواهد',
			Capabilities::VIEW_REPORTS,
			self::SLUG . '-evidence',
			array( \WpDoctor\Admin\Pages\EvidencePage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			'تصاویر لحظه‌ای',
			'تصاویر لحظه‌ای',
			Capabilities::RUN_SCAN,
			self::SLUG . '-snapshots',
			array( \WpDoctor\Admin\Pages\SnapshotsPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			'گزارش',
			'گزارش',
			Capabilities::VIEW_REPORTS,
			self::SLUG . '-report',
			array( \WpDoctor\Admin\Pages\ReportPage::class, 'render' )
		);

		add_submenu_page(
			self::SLUG,
			'تنظیمات',
			'تنظیمات',
			Capabilities::RUN_SCAN,
			self::SLUG . '-settings',
			array( \WpDoctor\Admin\Pages\SettingsPage::class, 'render' )
		);
	}
}
