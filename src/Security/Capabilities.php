<?php
/**
 * قابلیت‌ها و نقش‌ها — اصل least privilege.
 *
 * دو قابلیت مستقل:
 *  - wpdt_run_scan      : اجرای اسکن و تغییر تنظیمات
 *  - wpdt_view_reports  : مشاهدهٔ گزارش‌ها و یافته‌ها
 *
 * نقش «مدیرکل» هر دو را می‌گیرد. یک نقش کمکی «مشاهده‌گر گزارش وردپرس‌پزشک»
 * فقط قابلیت مشاهده می‌گیرد تا مدیر بتواند دسترسی گزارش را جدا کند.
 */

namespace WpDoctor\Security;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	public const RUN_SCAN     = 'wpdt_run_scan';
	public const VIEW_REPORTS = 'wpdt_view_reports';

	public const REPORT_VIEWER_ROLE = 'wpdt_report_viewer';

	public static function grant_default_roles(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::RUN_SCAN );
			$admin->add_cap( self::VIEW_REPORTS );
		}

		// نقش اختیاری برای تفکیک دسترسی گزارش (مثلاً برای مشتری آژانس).
		if ( null === get_role( self::REPORT_VIEWER_ROLE ) ) {
			add_role(
				self::REPORT_VIEWER_ROLE,
				__('مشاهده‌گر گزارش وردپرس‌پزشک', 'wp-doctor-toolkit'),
				array(
					self::VIEW_REPORTS       => true,
					'read'                   => true,
				)
			);
		}
	}

	public static function revoke_caps(): void {
		foreach ( wp_roles()->get_names() as $role_slug => $label ) {
			$role = get_role( $role_slug );
			if ( $role ) {
				$role->remove_cap( self::RUN_SCAN );
				$role->remove_cap( self::VIEW_REPORTS );
			}
		}
		remove_role( self::REPORT_VIEWER_ROLE );
	}

	/** آیا کاربر فعلی می‌تواند اسکن اجرا کند؟ */
	public static function can_run_scan( ?int $user_id = null ): bool {
		return user_can( $user_id ?? get_current_user_id(), self::RUN_SCAN );
	}

	/** آیا کاربر فعلی می‌تواند گزارش‌ها را ببیند؟ */
	public static function can_view_reports( ?int $user_id = null ): bool {
		return user_can( $user_id ?? get_current_user_id(), self::VIEW_REPORTS );
	}

	/** جدول نقش/قابلیت برای مستندات threat model. */
	public static function matrix(): array {
		return array(
			array( 'administrator', __('بله', 'wp-doctor-toolkit'), __('بله', 'wp-doctor-toolkit'), __('همهٔ عملیات اسکن/تنظیمات/گزارش/حذف', 'wp-doctor-toolkit') ),
			array( 'wpdt_report_viewer', __('خیر', 'wp-doctor-toolkit'), __('بله', 'wp-doctor-toolkit'), __('مشاهدهٔ داشبورد، یافته‌ها، شواهد redact‌شده، گزارش و خروجی', 'wp-doctor-toolkit') ),
			array( __('editor و پایین‌تر', 'wp-doctor-toolkit'), __('خیر', 'wp-doctor-toolkit'), __('خیر', 'wp-doctor-toolkit'), __('هیچ دسترسی؛ منو و REST برای این نقش‌ها پنهان است', 'wp-doctor-toolkit') ),
			array( __('کاربر مهمان / عمومی', 'wp-doctor-toolkit'), __('خیر', 'wp-doctor-toolkit'), __('خیر', 'wp-doctor-toolkit'), __('هیچ endpoint دسترسی ندارد؛ nonce و permission callback', 'wp-doctor-toolkit') ),
		);
	}
}
