<?php
/**
 * Migrationهای نسخه‌دار — تکرارپذیر با dbDelta.
 *
 * جدول‌ها (با prefix وردپرس):
 *  - wpdt_scans     : سابقهٔ اسکن‌ها و وضعیت
 *  - wpdt_evidence  : شواهد redact‌شدهٔ هر اسکن
 *  - wpdt_findings  : یافته‌های موتور قواعد
 *  - wpdt_snapshots : تصویرهای لحظه‌ای برای مقایسه
 *
 * charset/collation از $wpdb گرفته می‌شود؛ ارتقا فقط با افزودن migration؛
 * حذف هیچ جدولی انجام نمی‌شود (حذف فقط در uninstall با گزینهٔ صریح).
 */

namespace WpDoctor\Infrastructure;

defined( 'ABSPATH' ) || exit;

final class Migrations {

	public const OPTION_KEY = 'wpdt_db_version';
	public const VERSION    = '1.0.0';

	public static function run(): void {
		$installed = get_option( self::OPTION_KEY, '' );
		if ( self::VERSION === $installed ) {
			return;
		}

		self::create_tables();

		// migrationهای آتی بر اساس نسخهٔ قبلی اینجا اضافه می‌شوند؛
		// ارتقا باید داده را حفظ کند (فقط افزودن ستون/جدول).
		update_option( self::OPTION_KEY, self::VERSION, false );

		// ثبت لاگ فنی داخلی افزونه (محدود و بدون داده حساس).
		self::log( sprintf( 'migrations applied, version=%s', self::VERSION ) );
	}

	private static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$prefix          = $wpdb->prefix . 'wpdt_';

		$sql = array();

		$sql[] = "CREATE TABLE {$prefix}scans (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			created_at_gmt DATETIME NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'queued',
			reason VARCHAR(255) NULL DEFAULT NULL,
			scope_json LONGTEXT NULL,
			steps_json LONGTEXT NULL,
			current_step TINYINT UNSIGNED NOT NULL DEFAULT 0,
			total_steps TINYINT UNSIGNED NOT NULL DEFAULT 0,
			lease_owner VARCHAR(64) NULL DEFAULT NULL,
			lease_expires_gmt DATETIME NULL DEFAULT NULL,
			cancel_requested TINYINT(1) NOT NULL DEFAULT 0,
			completed_at_gmt DATETIME NULL DEFAULT NULL,
			requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			wp_version VARCHAR(32) NOT NULL DEFAULT '',
			php_version VARCHAR(32) NOT NULL DEFAULT '',
			peak_memory_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at_gmt)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$prefix}evidence (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_id BIGINT UNSIGNED NOT NULL,
			source VARCHAR(40) NOT NULL DEFAULT '',
			collector_version VARCHAR(32) NOT NULL DEFAULT '',
			captured_at_gmt DATETIME NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'ok',
			data_json LONGTEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY scan_id (scan_id),
			KEY source (source)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$prefix}findings (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_id BIGINT UNSIGNED NOT NULL,
			rule_id VARCHAR(40) NOT NULL DEFAULT '',
			rule_version VARCHAR(32) NOT NULL DEFAULT '',
			severity VARCHAR(12) NOT NULL DEFAULT 'info',
			classification VARCHAR(32) NOT NULL DEFAULT 'informational',
			dedup_key VARCHAR(191) NOT NULL DEFAULT '',
			status VARCHAR(12) NOT NULL DEFAULT 'active',
			suppressed_reason TEXT NULL,
			suppressed_at_gmt DATETIME NULL DEFAULT NULL,
			created_at_gmt DATETIME NOT NULL,
			data_json LONGTEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY scan_id (scan_id),
			KEY rule_id (rule_id),
			KEY severity (severity),
			KEY dedup_key (dedup_key)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$prefix}snapshots (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_id BIGINT UNSIGNED NOT NULL,
			label VARCHAR(191) NOT NULL DEFAULT '',
			workload_note VARCHAR(191) NOT NULL DEFAULT '',
			created_at_gmt DATETIME NOT NULL,
			metrics_json LONGTEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY scan_id (scan_id),
			KEY created_at (created_at_gmt)
		) {$charset_collate};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/** نام جدول با prefix. */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'wpdt_' . $name;
	}

	/** لاگ داخلی محدود — حلقه‌ای با سقف ۵۰۰ ردیف. */
	public static function log( string $message ): void {
		$messages = get_option( 'wpdt_internal_log', array() );
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}
		$messages[] = array( 'at' => gmdate( 'c' ), 'msg' => substr( $message, 0, 255 ) );
		if ( count( $messages ) > 500 ) {
			$messages = array_slice( $messages, -500 );
		}
		update_option( 'wpdt_internal_log', $messages, false );
	}
}
