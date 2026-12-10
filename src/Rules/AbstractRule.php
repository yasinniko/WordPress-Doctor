<?php
/**
 * پایهٔ قواعد — ابزار مشترک برای یافتن شواهد و ساخت یافته.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;
use WpDoctor\Infrastructure\Migrations;

defined( 'ABSPATH' ) || exit;

abstract class AbstractRule implements RuleInterface {

	/**
	 * شواهد مرتبط با یک منبع را برمی‌گرداند.
	 *
	 * @param Evidence[] $evidence
	 */
	protected function evidence_from( array $evidence, string $source, ?string $method = null ): array {
		$out = array();
		foreach ( $evidence as $ev ) {
			if ( ! $ev instanceof Evidence ) {
				continue;
			}
			if ( $ev->source() !== $source ) {
				continue;
			}
			if ( null !== $method && $ev->method() !== $method ) {
				continue;
			}
			$out[] = $ev;
		}
		return $out;
	}

	/** اولین شاهد موفق از یک منبع/روش. */
	protected function first_ok( array $evidence, string $source, ?string $method = null ): ?Evidence {
		foreach ( $this->evidence_from( $evidence, $source, $method ) as $ev ) {
			if ( Evidence::STATUS_OK === $ev->status() ) {
				return $ev;
			}
		}
		return null;
	}

	/** ساخت یافتهٔ «شواهد ناکافی». */
	protected function insufficient( array $evidence_refs, string $why ): Finding {
		return new Finding(
			$this->id(),
			$this->version(),
			Finding::SEV_INFO,
			Finding::CLS_INSUFFICIENT,
			Finding::CONF_LOW,
			$evidence_refs,
			null,
			null,
			'',
			$this->title_fa(),
			$why,
			'قابل تعیین نیست.',
			'برای این قاعده دادهٔ کافی موجود نیست؛ در صورت نیاز، scope اسکن را کامل‌تر کنید (مثلاً فعال‌سازی تحلیل لاگ یا نمونه‌گیری کوئری در تنظیمات).',
			'—',
			'—',
			$this->id()
		);
	}

	/** ثبت رویداد داخلی (بدون داده حساس) برای دیباگ قواعد. */
	protected function debug_log( string $msg ): void {
		if ( defined( 'WPDT_DEBUG' ) && WPDT_DEBUG ) {
			Migrations::log( 'rule ' . $this->id() . ': ' . $msg );
		}
	}
}
