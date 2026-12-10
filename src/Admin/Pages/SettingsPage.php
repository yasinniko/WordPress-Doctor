<?php
/**
 * تنظیمات — لاگ allowlist، آستانه‌ها در بازهٔ امن، retention، نمایش، برند.
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\Capabilities;
use WpDoctor\Security\LogPathValidator;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public static function render(): void {
		if ( ! Capabilities::can_run_scan() ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$repo = new SettingsRepository();
		$notice = null;
		$notice_type = 'success';

		if ( isset( $_POST['wpdt_save_settings'] ) && check_admin_referer( 'wpdt_settings_action', 'wpdt_settings_nonce' ) ) {
			$input = array(
				'log_analysis_enabled'  => isset( $_POST['log_analysis_enabled'] ),
				'log_allowlist'         => isset( $_POST['log_allowlist'] ) ? (array) wp_unslash( $_POST['log_allowlist'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- در repository sanitize می‌شود.
				'log_tail_lines'        => isset( $_POST['log_tail_lines'] ) ? (int) wp_unslash( $_POST['log_tail_lines'] ) : 300,
				'query_sampling_enabled' => isset( $_POST['query_sampling_enabled'] ),
				'query_slow_ms'         => isset( $_POST['query_slow_ms'] ) ? (int) wp_unslash( $_POST['query_slow_ms'] ) : 100,
				'autoload_warn_bytes'   => isset( $_POST['autoload_warn_bytes'] ) ? (int) wp_unslash( $_POST['autoload_warn_bytes'] ) : 800000,
				'autoload_high_bytes'   => isset( $_POST['autoload_high_bytes'] ) ? (int) wp_unslash( $_POST['autoload_high_bytes'] ) : 1500000,
				'cron_overdue_minutes'  => isset( $_POST['cron_overdue_minutes'] ) ? (int) wp_unslash( $_POST['cron_overdue_minutes'] ) : 120,
				'as_failed_threshold'   => isset( $_POST['as_failed_threshold'] ) ? (int) wp_unslash( $_POST['as_failed_threshold'] ) : 10,
				'php_errors_repeat_min' => isset( $_POST['php_errors_repeat_min'] ) ? (int) wp_unslash( $_POST['php_errors_repeat_min'] ) : 10,
				'memory_limit_low_mb'   => isset( $_POST['memory_limit_low_mb'] ) ? (int) wp_unslash( $_POST['memory_limit_low_mb'] ) : 64,
				'retention_scans'       => isset( $_POST['retention_scans'] ) ? (int) wp_unslash( $_POST['retention_scans'] ) : 20,
				'retention_days'        => isset( $_POST['retention_days'] ) ? (int) wp_unslash( $_POST['retention_days'] ) : 90,
				'display_digits'        => isset( $_POST['display_digits'] ) ? sanitize_key( wp_unslash( $_POST['display_digits'] ) ) : 'fa-ir',
				'timezone_note'         => isset( $_POST['timezone_note'] ) ? sanitize_text_field( wp_unslash( $_POST['timezone_note'] ) ) : '',
				'report_brand'          => isset( $_POST['report_brand'] ) ? sanitize_text_field( wp_unslash( $_POST['report_brand'] ) ) : '',
			);
			$repo->update( $input );
			$notice = 'تنظیمات ذخیره شد.';
		}

		$settings = $repo->all();
		$bounds   = $repo->threshold_bounds();

		// اعتبارسنجی مسیرهای allowlist برای بازخورد فوری.
		$allowlist_status = array();
		if ( is_array( $settings['log_allowlist'] ) ) {
			foreach ( $settings['log_allowlist'] as $path ) {
				$v = LogPathValidator::validate( (string) $path, $settings['log_allowlist'] );
				$allowlist_status[] = array(
					'path'    => (string) $path,
					'allowed' => $v['allowed'],
					'reason'  => $v['reason'],
				);
			}
		}

		include WPDT_DIR . 'templates/admin/settings.php';
	}
}
