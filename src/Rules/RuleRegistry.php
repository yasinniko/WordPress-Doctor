<?php
/**
 * RuleRegistry — فهرست رسمی قواعد نسخه‌دار.
 */

namespace WpDoctor\Rules;

use WpDoctor\Rules\RuleInterface;

defined( 'ABSPATH' ) || exit;

final class RuleRegistry {

	/** @var RuleInterface[]|null */
	private static $rules = null;

	/** @return RuleInterface[] */
	public static function all(): array {
		if ( null === self::$rules ) {
			self::$rules = array(
				new AutoloadSizeRule(),
				new CronOverdueRule(),
				new ActionSchedulerBacklogRule(),
				new PhpMemoryLimitRule(),
				new PhpRepeatedErrorsRule(),
				new SlowQueryPatternRule(),
				new CheckoutConfigRule(),
			);
		}
		return self::$rules;
	}

	public static function find( string $rule_id ): ?RuleInterface {
		foreach ( self::all() as $rule ) {
			if ( $rule->id() === $rule_id ) {
				return $rule;
			}
		}
		return null;
	}
}
