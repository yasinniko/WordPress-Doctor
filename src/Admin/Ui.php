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
			'ok'       => 'موجود',
			'unknown'  => 'نامعلوم',
			'error'    => 'خطا',
			'insufficient' => 'شواهد ناکافی',
			'skipped'  => 'اجرا نشد',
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
			'queued'    => 'در صف',
			'running'   => 'در حال اجرا',
			'completed' => 'کامل شد',
			'partial'   => 'ناقص (با خطا در بخشی از گام‌ها)',
			'failed'    => 'ناموفق',
			'cancelled' => 'لغو شد',
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}

	/** عنوان بازرس. */
	public static function collector_title( string $id ): string {
		$map = array(
			'environment' => 'محیط و PHP',
			'database'    => 'دیتابیس',
			'plugins_themes' => 'افزونه‌ها و قالب‌ها',
			'cron'        => 'کرون و Action Scheduler',
			'woocommerce' => 'ووکامرس',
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
