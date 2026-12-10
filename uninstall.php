<?php
/**
 * uninstall.php — حذف کامل داده فقط با گزینهٔ صریح مدیر.
 *
 * سیاست: تا وقتی گزینهٔ wpdt_delete_data_on_uninstall = 1 در تنظیمات ثبت
 * نشده باشد، هیچ جدول/گزینه‌ای حذف نمی‌شود (حفظ داده‌ها هنگام حذف/نصب مجدد).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// چندسایتی: فقط network-wide حذف، همهٔ سایت‌ها را پاک می‌کند.
if ( is_multisite() ) {
	$network_activated = false;
	// بررسی فعال‌سازی شبکه‌ای با یک راه مطمئن: وجود گزینهٔ حذف در سایت اصلی.
	if ( get_site_option( 'wpdt_network_active', false ) ) {
		$network_activated = true;
	}
}

$settings = get_option( 'wpdt_settings', array() );
if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
	return; // حذف داده فعال نیست؛ هیچ چیزی پاک نمی‌شود.
}

global $wpdb;

// حذف جدول‌های اختصاصی.
$tables = array(
	$wpdb->prefix . 'wpdt_scans',
	$wpdb->prefix . 'wpdt_evidence',
	$wpdb->prefix . 'wpdt_findings',
	$wpdb->prefix . 'wpdt_snapshots',
);
foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

// حذف گزینه‌ها.
delete_option( 'wpdt_db_version' );
delete_option( 'wpdt_settings' );
delete_option( 'wpdt_wizard_done' );
delete_option( 'wpdt_internal_log' );
delete_option( 'wpdt_fp_registry' );

// حذف قابلیت‌ها از نقش‌ها.
if ( function_exists( 'wp_roles' ) ) {
	foreach ( wp_roles()->get_names() as $role_slug => $label ) {
		$role = get_role( $role_slug );
		if ( $role ) {
			$role->remove_cap( 'wpdt_run_scan' );
			$role->remove_cap( 'wpdt_view_reports' );
		}
	}
	remove_role( 'wpdt_report_viewer' );
}

// حذف زمان‌بندی cron.
wp_clear_scheduled_hook( 'wpdt_daily_maintenance' );

// transients نرخ‌گذاری.
global $wpdb; // phpcs:ignore Generic.CodeAnalysis.DuplicateAssignment
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wpdt_%' OR option_name LIKE '_transient_timeout_wpdt_%'"
);
