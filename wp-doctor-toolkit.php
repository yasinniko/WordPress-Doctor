<?php
/**
 * Plugin Name:       وردپرس‌پزشک (wp-doctor-toolkit)
 * Plugin URI:       https://example.invalid/wp-doctor-toolkit
 * Description:       ابزار تشخیص شواهد‌محور برای طراحان و مدیران سایت وردپرسی: مشکلات را با شدت، اطمینان و راهکار کم‌خطر توضیح می‌دهد. بدون تغییر خودکار، بدون تماس بیرونی.
 * Version:           1.0.0-rc.2-dev
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            وردپرس‌پزشک
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-doctor-toolkit
 * Domain Path:       /languages
 */

/*
 * WPD-1405 — wp-doctor-toolkit
 *
 * این فایل نقطهٔ ورود افزونه است. منطق اصلی در پوشهٔ src/ بارگذاری می‌شود.
 * الزامات نسخه هنگام بارگذاری بررسی می‌شود و در صورت ناسازگاری،
 * یک پیام فارسی بدون خطای مهلک نمایش داده می‌شود.
 */

defined( 'ABSPATH' ) || exit;

// شناسه‌های ثابت افزونه.
define( 'WPDT_VERSION', '1.0.0-rc.2-dev' );
define( 'WPDT_FILE', __FILE__ );
define( 'WPDT_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPDT_URL', plugin_dir_url( __FILE__ ) );
define( 'WPDT_BASENAME', plugin_basename( __FILE__ ) );

/*
 * الزامات حداقلی: PHP >= 7.4 و WordPress >= 6.0
 * در صورت عدم برقراری، پیام فارسی مناسب در admin نمایش داده می‌شود (بدون fatal).
 */
$wpdt_php_ok = version_compare( PHP_VERSION, '7.4.0', '>=' );
$wpdt_wp_ok  = version_compare( get_bloginfo( 'version' ), '6.0', '>=' );

if ( ! $wpdt_php_ok || ! $wpdt_wp_ok ) {
	add_action(
		'admin_notices',
		static function () use ( $wpdt_php_ok, $wpdt_wp_ok ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$message = '';
			if ( ! $wpdt_php_ok ) {
				/* translators: %s: نسخه PHP فعلی سرور */
				$message .= '<p>' . sprintf( esc_html__( 'افزونه «وردپرس‌پزشک» به PHP نسخه ۷.۴ یا بالاتر نیاز دارد؛ نسخهٔ فعلی سرور شما %s است. لطفاً با میزبان خود تماس بگیرید.', 'wp-doctor-toolkit' ), esc_html( PHP_VERSION ) ) . '</p>';
			}
			if ( ! $wpdt_wp_ok ) {
				/* translators: %s: نسخه وردپرس فعلی */
				$message .= '<p>' . sprintf( esc_html__( 'افزونه «وردپرس‌پزشک» به وردپرس نسخهٔ ۶.۰ یا بالاتر نیاز دارد؛ نسخهٔ فعلی شما %s است. لطفاً وردپرس را به‌روزرسانی کنید.', 'wp-doctor-toolkit' ), esc_html( get_bloginfo( 'version' ) ) ) . '</p>';
			}
			printf(
				'<div class="notice notice-error"><h2>%s</h2>%s<p>%s</p></div>',
				esc_html__( 'وردپرس‌پزشک: محیط با الزامات افزونه سازگار نیست', 'wp-doctor-toolkit' ),
				wp_kses_post( $message ),
				esc_html__( 'تا رفع این ناسازگاری، هیچ قابلیتی از افزونه فعال نمی‌شود و تأثیری روی سایت ندارد.', 'wp-doctor-toolkit' )
			);
		}
	);
	return; // بارگذاری منطق افزونه انجام نمی‌شود؛ بدون خطای مهلک.
}

// بارگذاری خودکار کلاس‌ها (PSR-4 برای پوشه src/WpDoctor).
require_once WPDT_DIR . 'src/Autoload.php';
\WpDoctor\Autoload::register();

// راه‌اندازی افزونه.
\WpDoctor\Bootstrap::instance()->boot();

/*
 * قلاب‌های فعال‌سازی/غیرفعال‌سازی جدا از منطق اصلی هستند تا حتی هنگام
 * فعال‌سازی در محیط‌های خاص، رفتار قابل پیش‌بینی بماند.
 * هنگام فعال‌سازی هیچ اسکن سنگین یا اسکنی اجرا نمی‌شود.
 */
register_activation_hook(
	__FILE__,
	static function () {
		\WpDoctor\Bootstrap::instance()->activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		\WpDoctor\Bootstrap::instance()->deactivate();
	}
);
