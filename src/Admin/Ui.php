<?php
/**
 * ابزارهای مشترک UI — برچسب‌ها، قالب‌بندی اعداد/تاریخ شمسی.
 */

namespace WpDoctor\Admin;

use WpDoctor\Domain\Finding;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Localization\JalaliDate;
use WpDoctor\Localization\PersianNumbers;

defined( 'ABSPATH' ) || exit;

final class Ui {

	private static $settings = null;

	public static function settings(): SettingsRepository {
		if ( null === self::$settings ) {
			self::$settings = new SettingsRepository();
		}
		return self::$settings;
	}

	public static function digits_mode(): string {
		$s = self::settings()->all();
		return isset( $s['display_digits'] ) ? (string) $s['display_digits'] : 'fa-ir';
	}

	/** عدد با ارقام فارسی/لاتین. */
	public static function num( $value, bool $thousands = true ): string {
		return PersianNumbers::format( $value, self::digits_mode(), $thousands );
	}

	/** حجم بایت فارسی. */
	public static function bytes( $bytes ): string {
		return PersianNumbers::format_bytes( $bytes, self::digits_mode() );
	}

	/** تاریخ شمسی از رشتهٔ MySQL GMT. */
	public static function jalali( ?string $mysql_gmt, bool $with_time = true ): string {
		if ( empty( $mysql_gmt ) ) {
			return '—';
		}
		$ts = strtotime( $mysql_gmt . ' UTC' );
		if ( false === $ts ) {
			return '—';
		}
		$tz = wp_timezone_string();
		return JalaliDate::format( $ts, $tz, $with_time );
	}

	/** برچسب شدت. */
	public static function severity_badge( string $severity ): string {
		$label = Finding::severity_label( $severity );
		return '<span class="wpdt-badge wpdt-sev-' . esc_attr( $severity ) . '">' . esc_html( $label ) . '</span>';
	}

	/** برچسب وضعیت شواهد. */
	public static function status_badge( string $status ): string {
		$labels = array(
			'ok'       => __('موجود', 'wp-doctor-toolkit'),
			'unknown'  => __('نامعلوم', 'wp-doctor-toolkit'),
			'error'    => __('خطا', 'wp-doctor-toolkit'),
			'insufficient' => __('شواهد ناکافی', 'wp-doctor-toolkit'),
			'skipped'  => __('اجرا نشد', 'wp-doctor-toolkit'),
		);
		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return '<span class="wpdt-badge wpdt-status-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/** برچسب طبقه‌بندی. */
	public static function classification_badge( string $classification ): string {
		return '<span class="wpdt-badge wpdt-cls-' . esc_attr( $classification ) . '">' . esc_html( Finding::classification_label( $classification ) ) . '</span>';
	}

	/** برچسب وضعیت اسکن. */
	public static function scan_status_fa( string $status ): string {
		$map = array(
			'queued'    => __('در صف', 'wp-doctor-toolkit'),
			'running'   => __('در حال اجرا', 'wp-doctor-toolkit'),
			'completed' => __('کامل شد', 'wp-doctor-toolkit'),
			'partial'   => __('ناقص (با خطا در بخشی از گام‌ها)', 'wp-doctor-toolkit'),
			'failed'    => __('ناموفق', 'wp-doctor-toolkit'),
			'cancelled' => __('لغو شد', 'wp-doctor-toolkit'),
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}

	/** عنوان بازرس. */
	public static function collector_title( string $id ): string {
		$map = array(
			'environment' => __('محیط و PHP', 'wp-doctor-toolkit'),
			'database'    => __('دیتابیس', 'wp-doctor-toolkit'),
			'plugins_themes' => __('افزونه‌ها و قالب‌ها', 'wp-doctor-toolkit'),
			'cron'        => __('کرون و Action Scheduler', 'wp-doctor-toolkit'),
			'woocommerce' => __('ووکامرس', 'wp-doctor-toolkit'),
		);
		return isset( $map[ $id ] ) ? $map[ $id ] : $id;
	}

	/** آدرس صفحهٔ داخلی. */
	public static function admin_url( string $tab ): string {
		return admin_url( 'admin.php?page=wp-doctor-toolkit' . ( '' !== $tab ? '-' . $tab : '' ) );
	}

	public static function esc_multiline( string $text ): string {
		return nl2br( esc_html( $text ) );
	}
}
