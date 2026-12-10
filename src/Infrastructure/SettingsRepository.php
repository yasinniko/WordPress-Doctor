<?php
/**
 * SettingsRepository — تنظیمات افزونه با اعتبارسنجی و آستانه‌های امن.
 *
 * اصل: هر مقدار ورودی کاربر در بازهٔ امن محدود می‌شود (threshold clamping).
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Security\LogPathValidator;

defined( 'ABSPATH' ) || exit;

final class SettingsRepository {

	public const OPTION_KEY = 'wpdt_settings';

	/** مقادیر پیش‌فرض. */
	public const DEFAULTS = array(
		// لاگ.
		'log_analysis_enabled'   => false,
		'log_allowlist'          => array(),
		'log_tail_lines'         => 300,
		// نمونه‌گیری query.
		'query_sampling_enabled'  => false,
		'query_slow_ms'          => 100,
		// آستانه‌های قواعد (بازهٔ امن در threshold_bounds()).
		'autoload_warn_bytes'    => 800000,
		'autoload_high_bytes'    => 1500000,
		'cron_overdue_minutes'   => 120,
		'as_failed_threshold'   => 10,
		'php_errors_repeat_min' => 10,
		'memory_limit_low_mb'   => 64,
		// نگهداری داده.
		'retention_scans'       => 20,
		'retention_days'        => 90,
		// نمایش.
		'display_digits'        => 'fa-ir', // fa-ir | latin
		'timezone_note'         => '', // یادداشت مدیر دربارهٔ شرایط workload
		// برند گزارش.
		'report_brand'          => '',
	);

	public function all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out = self::DEFAULTS;
		foreach ( $out as $key => $default ) {
			if ( array_key_exists( $key, $stored ) ) {
				$out[ $key ] = $stored[ $key ];
			}
		}
		return $out;
	}

	public function get( string $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/** ذخیره با اعتبارسنجی/محدودسازی. خروجی: تنظیمات اعمال‌شده. */
	public function update( array $input ): array {
		$current = $this->all();
		$clean   = $current;

		// بول‌ها.
		foreach ( array( 'log_analysis_enabled', 'query_sampling_enabled' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$clean[ $flag ] = ! empty( $input[ $flag ] );
			}
		}

		// اعداد صحیح با clamp.
		$int_fields = array(
			'log_tail_lines'         => array( 50, 500 ),
			'query_slow_ms'          => array( 20, 5000 ),
			'autoload_warn_bytes'    => array( 262144, 5242880 ), // 256KB..5MB
			'autoload_high_bytes'    => array( 524288, 10485760 ),
			'cron_overdue_minutes'   => array( 15, 10080 ),
			'as_failed_threshold'   => array( 1, 1000 ),
			'php_errors_repeat_min'  => array( 2, 10000 ),
			'memory_limit_low_mb'   => array( 32, 512 ),
			'retention_scans'       => array( 5, 500 ),
			'retention_days'        => array( 7, 3650 ),
		);
		foreach ( $int_fields as $field => $bounds ) {
			if ( array_key_exists( $field, $input ) ) {
				$value = (int) $input[ $field ];
				$clean[ $field ] = max( $bounds[0], min( $bounds[1], $value ) );
			}
		}
		// سازگاری آستانه‌های autoload: high باید > warn باشد.
		if ( $clean['autoload_high_bytes'] <= $clean['autoload_warn_bytes'] ) {
			$clean['autoload_high_bytes'] = min(
				self::DEFAULTS['autoload_high_bytes'],
				$clean['autoload_warn_bytes'] + 262144
			);
		}

		// اعداد نمایش.
		if ( isset( $input['display_digits'] ) ) {
			$clean['display_digits'] = in_array( $input['display_digits'], array( 'fa-ir', 'latin' ), true )
				? $input['display_digits']
				: self::DEFAULTS['display_digits'];
		}

		// متون.
		foreach ( array( 'timezone_note', 'report_brand' ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$clean[ $field ] = substr( sanitize_text_field( (string) $input[ $field ] ), 0, 191 );
			}
		}

		// allowlist لاگ.
		if ( array_key_exists( 'log_allowlist', $input ) ) {
			$raw = is_array( $input['log_allowlist'] ) ? $input['log_allowlist'] : array();
			$san = LogPathValidator::sanitize_allowlist( $raw );
			$clean['log_allowlist'] = $san['clean'];
		}

		update_option( self::OPTION_KEY, $clean, false );
		return $clean;
	}

	/** بازهٔ امن هر آستانه برای نمایش در UI/مستندات. */
	public function threshold_bounds(): array {
		return array(
			'autoload_warn_bytes'   => array( 262144, 5242880, 'بایت' ),
			'autoload_high_bytes'   => array( 524288, 10485760, 'بایت' ),
			'cron_overdue_minutes'  => array( 15, 10080, 'دقیقه' ),
			'as_failed_threshold'   => array( 1, 1000, 'مورد' ),
			'php_errors_repeat_min' => array( 2, 10000, 'تکرار' ),
			'memory_limit_low_mb'   => array( 32, 512, 'مگابایت' ),
			'query_slow_ms'         => array( 20, 5000, 'میلی‌ثانیه' ),
		);
	}

	/** آیا تحلیل لاگ عملاً ممکن است (فعال + حداقل یک مسیر مجاز)؟ */
	public function log_analysis_ready( array $settings = null ): bool {
		$s = $settings ?? $this->all();
		return ! empty( $s['log_analysis_enabled'] ) && is_array( $s['log_allowlist'] ) && count( $s['log_allowlist'] ) > 0;
	}
}
