<?php
/**
 * RuleEngine — ارزیابی شواهد با قواعد، dedup، سرکوب FP و ترتیب خروجی.
 *
 * اصل: هر قاعده با try/catch اجرا می‌شود؛ خطای یک قاعده بقیه را نمی‌اندازد.
 */

namespace WpDoctor\Application;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Rules\RuleRegistry;

defined( 'ABSPATH' ) || exit;

final class RuleEngine {

	private $settings;
	private $findings_repo;

	public function __construct( ?SettingsRepository $settings = null, ?FindingsRepository $findings_repo = null ) {
		$this->settings      = $settings ?? new SettingsRepository();
		$this->findings_repo = $findings_repo ?? new FindingsRepository();
	}

	/**
	 * ارزیابی همهٔ قواعد روی شواهد یک اسکن.
	 *
	 * @param Evidence[] $evidence
	 * @return Finding[]
	 */
	public function evaluate_all( array $evidence ): array {
		$settings = $this->settings->all();
		$registry = $this->findings_repo->suppression_registry();
		$findings = array();
		$seen_dedup = array();

		foreach ( RuleRegistry::all() as $rule ) {
			try {
				$finding = $rule->evaluate( $evidence, $settings );
			} catch ( \Throwable $e ) {
				// خطای یک قاعده => یافتهٔ خطا برای همان قاعده؛ بقیه ادامه می‌یابند.
				$findings[] = ( new Finding(
					$rule->id(),
					$rule->version(),
					Finding::SEV_INFO,
					Finding::CLS_INSUFFICIENT,
					Finding::CONF_LOW,
					array(),
					null,
					null,
					'',
					$rule->title_fa(),
					'ارزیابی این قاعده با خطای داخلی مواجه شد.',
					'—',
					'نیازی به اقدام نیست؛ گزارش را برای پشتیبانی ارسال کنید.',
					'—',
					'—',
					$rule->id() . '|error'
				) );
				continue;
			}

			if ( null === $finding ) {
				continue;
			}

			// Dedup در سطح اسکن با dedup_key.
			$dk = $finding->dedup_key();
			if ( isset( $seen_dedup[ $dk ] ) ) {
				continue;
			}
			$seen_dedup[ $dk ] = true;

			// اعمال سیاست سرکوب false positive ثبت‌شده مدیر.
			$sup_key = md5( $finding->rule_id() . '|' . $dk );
			if ( isset( $registry[ $sup_key ] ) && Finding::ST_ACTIVE === $finding->status() ) {
				$finding->mark_suppressed(
					sprintf(
						'این یافته توسط مدیر به‌عنوان مثبت کاذب علامت خورده است (دلیل: %s — تاریخ: %s).',
						$registry[ $sup_key ]['reason'],
						$registry[ $sup_key ]['at']
					),
					$registry[ $sup_key ]['at']
				);
			}

			$findings[] = $finding;
		}

		// ترتیب: شدت نزولی، سپس اطمینان.
		usort( $findings, static function ( Finding $a, Finding $b ) {
			$by_sev = $b->severity_rank() <=> $a->severity_rank();
			if ( 0 !== $by_sev ) {
				return $by_sev;
			}
			$conf_rank = array( Finding::CONF_HIGH => 3, Finding::CONF_MEDIUM => 2, Finding::CONF_LOW => 1 );
			return ( $conf_rank[ $b->confidence() ] ?? 0 ) <=> ( $conf_rank[ $a->confidence() ] ?? 0 );
		} );

		return $findings;
	}
}
