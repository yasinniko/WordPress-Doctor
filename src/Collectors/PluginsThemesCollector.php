<?php
/**
 * بازرس افزونه‌ها و قالب‌ها — فهرست، نسخه، وضعیت فعال بودن.
 *
 * خط قرمزها:
 *  - هیچ افزونه‌ای deactivate یا قالبی switch نمی‌شود؛ conflict testing روی
 *    production ممنوع. پیشنهاد بازتولید در staging + راهنمای rollback.
 *  - «نسخه قدیمی» از «آسیب‌پذیری تأییدشده» جدا است؛ هیچ CVE ادعا نمی‌شود
 *    و feed امنیتی آنلاین در P0 استفاده نمی‌شود.
 *  - hookهای پرهزینه فقط با اندازه‌گیری معتبر؛ در P0 اندازه‌گیری hook نداریم،
 *    بنابراین صریحاً unknown اعلام می‌شود.
 *  - تداخل احتمالی فقط «فرضیه» است، نه اثبات.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;

defined( 'ABSPATH' ) || exit;

final class PluginsThemesCollector extends BaseCollector {

	public function id(): string {
		return Scope::PLUGINS;
	}

	public function title_fa(): string {
		return 'بازرس افزونه‌ها و قالب‌ها';
	}

	public function time_budget(): float {
		return 10.0;
	}

	public function capability_probe(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			return array( 'available' => false, 'reason' => 'API فهرست افزونه‌ها در دسترس نیست.' );
		}
		return array( 'available' => true, 'reason' => null );
	}

	public function collect( Scope $scope ): array {
		$this->start_clock();

		$evidence = array();
		$evidence[] = $this->plugins_evidence();
		$evidence[] = $this->themes_evidence();

		// هوک‌های پرهزینه: در P0 اندازه‌گیری معتبر نداریم → unknown صریح.
		$evidence[] = Evidence::unknown(
			$this->id(),
			'hook_profiling',
			'اندازه‌گیری هزینهٔ hookها در این نسخه انجام نمی‌شود؛ نیاز به instrumentation اختصاصی دارد.'
		);

		foreach ( $evidence as $ev ) {
			$ev->with_scope( $scope->collectors() );
		}

		return $evidence;
	}

	private function plugins_evidence(): Evidence {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all     = get_plugins();
		$active  = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			// network active فقط برای نمایش وضعیت؛ در P0 single-site تمرکز داریم.
			$network = get_site_option( 'active_sitewide_plugins', array() );
			$active  = array_unique( array_merge( $active, array_keys( (array) $network ) ) );
		}

		$plugins = array();
		$active_count = 0;
		foreach ( $all as $file => $data ) {
			$is_active = in_array( $file, $active, true );
			if ( $is_active ) {
				++$active_count;
			}
			$plugins[] = array(
				'name'     => $this->clean( isset( $data['Name'] ) ? $data['Name'] : $file ),
				'version'  => isset( $data['Version'] ) ? (string) $data['Version'] : 'unknown',
				'active'   => $is_active,
				'slug'     => dirname( $file ),
			);
		}

		// فهرست plugin update موجود در transient هستهٔ وردپرس (فقط خواندنی؛
		// هیچ تماس آنلاین انجام نمی‌شود — اگر هستهٔ وردپرس قبلاً چک کرده باشد).
		$update_info  = get_site_transient( 'update_plugins' );
		$update_count = 0;
		$update_slugs = array();
		if ( is_object( $update_info ) && isset( $update_info->response ) && is_object( $update_info->response ) ) {
			foreach ( array_keys( get_object_vars( $update_info->response ) ) as $plugin_file ) {
				++$update_count;
				$update_slugs[] = dirname( (string) $plugin_file );
			}
		}

		$measurements = array(
			'total_plugins'   => count( $plugins ),
			'active_plugins'  => $active_count,
			'plugins'         => $this->cap( $plugins, 200 ),
			'updates_available_cached' => array(
				'count' => $update_count,
				'slugs' => $this->cap( $update_slugs, 50 ),
				'source' => 'update_plugins transient هستهٔ وردپرس (بدون تماس آنلاین)',
			),
		);

		return Evidence::make(
			$this->id(),
			'wp_api',
			$measurements,
			$this->sampling_note(
				'خواندن مستقیم از API افزونه‌ها و گزینهٔ active_plugins.',
				array(
					'نسخه‌های قدیمی به معنی آسیب‌پذیری نیستند؛ هیچ بررسی CVE انجام نمی‌شود.',
					'وضعیت به‌روزرسانی فقط از کش موجود هستهٔ وردپرس خوانده شد؛ اگر چک آنلاین انجام نشده باشد، ناقص است.',
				)
			)
		);
	}

	private function themes_evidence(): Evidence {
		if ( ! function_exists( 'wp_get_themes' ) ) {
			require_once ABSPATH . 'wp-includes/theme.php';
		}
		$theme    = wp_get_theme();
		$parent  = $theme->parent();

		$measurements = array(
			'active_theme'  => array(
				'name'    => $this->clean( $theme->get( 'Name' ) ),
				'version' => $theme->get( 'Version' ) ?: 'unknown',
				'slug'    => $theme->get_stylesheet(),
			),
			'parent_theme'  => $parent ? array(
				'name'    => $this->clean( $parent->get( 'Name' ) ),
				'version' => $parent->get( 'Version' ) ?: 'unknown',
			) : null,
			'child_theme'   => (bool) $parent,
			'installed_themes_count' => count( (array) wp_get_themes() ),
		);

		return Evidence::make(
			$this->id(),
			'wp_api',
			$measurements,
			$this->sampling_note( 'خواندن اطلاعات قالب فعال و فهرست قالب‌های نصب‌شده.' )
		);
	}

	private function clean( $value ): string {
		$value = is_string( $value ) ? $value : '';
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : trim( strip_tags( $value ) );
	}
}
