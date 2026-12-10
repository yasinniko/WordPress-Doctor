<?php
/**
 * دامنهٔ اسکن: محدوده‌ای از collectorهای که باید اجرا شوند.
 */

namespace WpDoctor\Domain;

defined( 'ABSPATH' ) || exit;

final class Scope {

	public const ENVIRONMENT  = 'environment';
	public const DATABASE     = 'database';
	public const PLUGINS      = 'plugins_themes';
	public const CRON         = 'cron';
	public const WOOCOMMERCE  = 'woocommerce';

	/** @var string[] شناسه‌های collectorهای مجاز (پس از capability probe) */
	private $collectors;

	/** @var bool آیا نمونه‌گیری query (opt-in) در این اسکن فعال است؟ */
	private $with_query_sampling;

	/** @var bool آیا تحلیل لاگ PHP (opt-in) در این اسکن فعال است؟ */
	private $with_log_analysis;

	public function __construct( array $collectors, bool $with_query_sampling = false, bool $with_log_analysis = false ) {
		$this->collectors         = array_values( array_unique( $collectors ) );
		$this->with_query_sampling = $with_query_sampling;
		$this->with_log_analysis   = $with_log_analysis;
	}

	/** @return string[] */
	public function collectors(): array {
		return $this->collectors;
	}

	public function includes( string $collector_id ): bool {
		return in_array( $collector_id, $this->collectors, true );
	}

	public function with_query_sampling(): bool {
		return $this->with_query_sampling;
	}

	public function with_log_analysis(): bool {
		return $this->with_log_analysis;
	}

	/** بازنمایی قابل ذخیره در دیتابیس. */
	public function to_array(): array {
		return array(
			'collectors'          => $this->collectors,
			'with_query_sampling' => $this->with_query_sampling,
			'with_log_analysis'   => $this->with_log_analysis,
		);
	}

	public static function from_array( array $data ): self {
		$collectors = isset( $data['collectors'] ) && is_array( $data['collectors'] ) ? $data['collectors'] : array();
		return new self(
			$collectors,
			! empty( $data['with_query_sampling'] ),
			! empty( $data['with_log_analysis'] )
		);
	}

	/** همهٔ دامنه‌های ممکن (برای UI و پیش‌فرض‌ها). */
	public static function all_ids(): array {
		return array( self::ENVIRONMENT, self::DATABASE, self::PLUGINS, self::CRON, self::WOOCOMMERCE );
	}
}
