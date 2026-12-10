<?php
/**
 * Bootstrap — سیم‌کشی کلی افزونه.
 *
 * اصول:
 *  - بارگذاری سبک؛ هیچ کار سنگینی هنگام فعال‌سازی یا درخواست صفحات عمومی.
 *  - CSS/JS فقط در صفحات خود افزونه.
 *  - هیچ تماس خارجی/telemetry.
 *  - وظیفهٔ روزانهٔ نگهداری داده با WP-Cron، bounded و idempotent.
 */

namespace WpDoctor;

use WpDoctor\Admin\Menu;
use WpDoctor\Admin\Assets;
use WpDoctor\Admin\RestController;
use WpDoctor\Application\ScanCoordinator;
use WpDoctor\Infrastructure\Migrations;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class Bootstrap {

	private static $instance = null;

	private $booted = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// راه‌اندازی صفحات مدیریتی.
		$menu = new Menu();
		$menu->register();

		// دارایی‌ها (CSS/JS فقط صفحات افزونه).
		( new Assets() )->register();

		// REST API.
		( new RestController() )->register();

		// وظیفهٔ روزانهٔ نگهداری: پاک‌سازی retention + بازیابی اسکن‌های stale.
		add_action( 'wpdt_daily_maintenance', array( $this, 'run_daily_maintenance' ) );
		add_action( 'init', array( $this, 'schedule_cron' ) );

		// نمونه‌گیری کوئری opt-in: فقط در «درخواست نمونه» خود افزونه فعال می‌شود
		// (هرگز سراسری/دائمی) — SAVEQUERIES ثابت نمی‌شود.
		add_action( 'plugins_loaded', array( $this, 'maybe_enable_query_sampling_for_self' ), 1 );

		// بارگذاری متن ترجمه.
		add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	/**
	 * فعال‌سازی: زیرساخت داده + نقش‌ها + cron. هیچ اسکن اجرا نمی‌شود.
	 */
	public function activate(): void {
		Migrations::run();
		Capabilities::grant_default_roles();

		if ( ! wp_next_scheduled( 'wpdt_daily_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wpdt_daily_maintenance' );
		}
		Migrations::log( 'plugin activated' );
	}

	public function deactivate(): void {
		wp_clear_scheduled_hook( 'wpdt_daily_maintenance' );
		// هیچ داده‌ای در deactivate حذف نمی‌شود (سیاست حفظ داده).
		Migrations::log( 'plugin deactivated' );
	}

	/**
	 * وظیفهٔ روزانهٔ bounded:
	 *  - retention پاک‌سازی دسته‌ای
	 *  - بازیابی اسکن‌های stale (lease منقضی)
	 */
	public function run_daily_maintenance(): void {
		// قفل برای idempotency.
		if ( false !== get_transient( 'wpdt_maintenance_lock' ) ) {
			return;
		}
		set_transient( 'wpdt_maintenance_lock', 1, 10 * MINUTE_IN_SECONDS );

		try {
			$settings = new SettingsRepository();
			$scans    = new ScansRepository();
			$scans->enforce_retention( (int) $settings->get( 'retention_scans', 20 ), (int) $settings->get( 'retention_days', 90 ) );
			( new ScanCoordinator() )->recover_stale();
		} catch ( \Throwable $e ) {
			Migrations::log( 'daily maintenance error: ' . substr( $e->getMessage(), 0, 120 ) );
		}

		delete_transient( 'wpdt_maintenance_lock' );
	}

	public function schedule_cron(): void {
		if ( ! wp_next_scheduled( 'wpdt_daily_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wpdt_daily_maintenance' );
		}
	}

	/**
	 * فعال‌سازی نمونه‌گیری کوئری فقط برای «درخواست نمونه» خود افزونه.
	 * شرط: تنظیم فعال باشد + درخواست دارای nonce معتبر باشد + کاربر مجاز.
	 */
	public function maybe_enable_query_sampling_for_self(): void {
		// فقط در درخواست‌های خود افزونه.
		if ( ! isset( $_GET['wpdt_sample'] ) ) {
			return;
		}
		$settings = new SettingsRepository();
		if ( empty( $settings->get( 'query_sampling_enabled' ) ) ) {
			return;
		}
		// درخواست نمونه با لینک اداری و nonce — بدون آن، نمونه‌برداری انجام نمی‌شود.
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wpdt_sample_request' ) || ! Capabilities::can_run_scan() ) {
			return;
		}
		// فقط همین درخواست: wpdb کوئری‌ها را جمع می‌کند (سراسری نیست و پس از پایان درخواست می‌میرد).
		global $wpdb;
		if ( isset( $wpdb ) ) {
			$wpdb->savequeries = true;
		}
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'wp-doctor-toolkit', false, dirname( WPDT_BASENAME ) . '/languages' );
	}
}
