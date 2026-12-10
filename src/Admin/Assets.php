<?php
/**
 * دارایی‌ها — CSS/JS فقط در صفحات خود افزونه. بدون CDN.
 */

namespace WpDoctor\Admin;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue( string $hook ): void {
		// فقط صفحات افزونه (top-level menu: toplevel_page_wp-doctor-toolkit...).
		if ( false === strpos( $hook, 'wp-doctor-toolkit' ) ) {
			return;
		}

		wp_enqueue_style(
			'wpdt-admin',
			WPDT_URL . 'assets/css/admin.css',
			array(),
			WPDT_VERSION
		);

		// فونت محلی وزیرمتن (OFL) — بدون Google Fonts/CDN.
		wp_enqueue_style(
			'wpdt-fonts',
			WPDT_URL . 'assets/fonts/vazirmatn.css',
			array(),
			WPDT_VERSION
		);

		wp_enqueue_script(
			'wpdt-admin',
			WPDT_URL . 'assets/js/admin.js',
			array(),
			WPDT_VERSION,
			true
		);

		wp_localize_script(
			'wpdt-admin',
			'wpdtData',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'wp-doctor-toolkit/v1/' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'i18n'      => array(
					'confirmCancel'   => 'اسکن لغو شود؟ گام در حال اجرا برای امنیت داده‌ها به پایان می‌رسد و سپس متوقف می‌شود.',
					'starting'        => 'در حال شروع اسکن…',
					'running'         => 'در حال اجرا…',
					'cancelled'       => 'اسکن لغو شد.',
					'failed'          => 'شروع اسکن ناموفق بود.',
					'rateLimited'     => 'تعداد درخواست‌های شما بیش از حد مجاز است؛ کمی بعد دوباره تلاش کنید.',
					'networkError'    => 'خطای شبکه؛ دوباره تلاش کنید.',
					'confirmDelete'   => 'این تصویر لحظه‌ای برای همیشه حذف شود؟',
					'confirmFp'       => 'این یافته به‌عنوان «مثبت کاذب» علامت بخورد و در اسکن‌های بعدی سرکوب شود؟',
					'seeDetails'      => 'مشاهدهٔ جزئیات',
				),
				'scanPage'  => isset( $_GET['page'] ) && 'wp-doctor-toolkit-scan' === $_GET['page'],
			)
		);
	}
}
