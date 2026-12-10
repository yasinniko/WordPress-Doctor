<?php
/**
 * بازرس ووکامرس (اختیاری) — نسخه، HPOS، صفحات checkout/cart، محدودیت‌ها.
 *
 * خط قرمزها:
 *  - هیچ سفارش/پرداخت ساخته نمی‌شود؛ هیچ تماسی با درگاه انجام نمی‌شود؛
 *    سبد یا اطلاعات مشتری تغییر نمی‌کند.
 *  - ماژول در نبود WooCommerce بی‌خطا غیرفعال می‌شود.
 *  - HPOS فقط پس از بررسی واقعی اعلام می‌شود؛ تفاوت Classic/Blocks روشن است.
 *  - واحد ارز فقط برای نمایش، با واحد صریح؛ هیچ جمع‌زنی بین ارزها انجام نمی‌شود.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;

defined( 'ABSPATH' ) || exit;

final class WooCommerceCollector extends BaseCollector {

	public function id(): string {
		return Scope::WOOCOMMERCE;
	}

	public function title_fa(): string {
		return 'بازرس ووکامرس';
	}

	public function time_budget(): float {
		return 10.0;
	}

	public function capability_probe(): array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array( 'available' => false, 'reason' => 'WooCommerce فعال نیست؛ ماژول ووکامرس نادیده گرفته می‌شود.' );
		}
		return array( 'available' => true, 'reason' => null );
	}

	public function collect( Scope $scope ): array {
		$this->start_clock();

		if ( ! class_exists( 'WooCommerce' ) ) {
			// دفاع دوم — نباید هرگز رخ دهد چون probe جلوی اجرا را می‌گیرد.
			return array( Evidence::skipped( $this->id(), 'wc_check', 'WooCommerce فعال نیست.' ) );
		}

		$evidence = array();
		$evidence[] = $this->core_evidence();
		$evidence[] = $this->pages_evidence();

		// خطاهای مرتبط: لاگ‌های wc-logs در P0 خوانده نمی‌شوند (حجم/PII) → unknown صریح.
		$evidence[] = Evidence::unknown(
			$this->id(),
			'wc_logs',
			'لاگ‌های ووکامرس در نسخهٔ فعلی خوانده نمی‌شوند (حجم بالا و ریسک داده شخصی).'
		);

		foreach ( $evidence as $ev ) {
			$ev->with_scope( $scope->collectors() );
		}

		return $evidence;
	}

	private function core_evidence(): Evidence {
		$measurements = array(
			'wc_version'       => defined( 'WC_VERSION' ) ? WC_VERSION : 'unknown',
			'hpos_enabled'    => 'unknown',
			'hpos_sync_state' => 'unknown',
			'default_currency'=> 'unknown',
		);

		// HPOS — بررسی واقعی (فقط با API رسمی).
		if ( class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) ) {
			try {
				// روش رسمی: feature controller.
				if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
					&& method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
					$measurements['hpos_enabled'] = (bool) call_user_func(
						array( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' )
					);
				}
			} catch ( \Throwable $e ) {
				$measurements['hpos_enabled'] = 'unknown';
			}
		}
		// HPOS sync (آیا جداول قدیمی هم به‌روز نگه داشته می‌شوند؟).
		$sync = get_option( 'woocommerce_custom_orders_table_data_sync_enabled', null );
		if ( null !== $sync ) {
			$measurements['hpos_sync_state'] = ( 'yes' === $sync ) ? 'enabled' : 'disabled';
		}

		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$measurements['default_currency'] = get_woocommerce_currency();
		}

		return Evidence::make(
			$this->id(),
			'wc_api',
			$measurements,
			$this->sampling_note(
				'خواندن ثابت‌ها و گزینه‌های پیکربندی ووکامرس؛ بدون دسترسی مستقیم به جداول سفارش.',
				array( 'واحد ارز فقط نمایشی است؛ هیچ تبدیل یا جمع‌زنی بین ارزها انجام نمی‌شود.' )
			)
		);
	}

	private function pages_evidence(): Evidence {
		$measurements = array(
			'checkout_page' => 'unknown',
			'cart_page'     => 'unknown',
		);

		foreach ( array( 'checkout' => 'woocommerce_checkout_page_id', 'cart' => 'woocommerce_cart_page_id' ) as $key => $option_name ) {
			$page_id = (int) get_option( $option_name, 0 );
			if ( $page_id <= 0 ) {
				$measurements[ $key . '_page' ] = array(
					'status' => 'missing_option',
					'detail' => 'شناسهٔ صفحه در تنظیمات ثبت نشده است.',
				);
				continue;
			}
			$page = get_post( $page_id );
			if ( ! $page || 'publish' !== $page->post_status ) {
				$measurements[ $key . '_page' ] = array(
					'status' => 'unpublished_or_missing',
					'detail' => 'صفحهٔ ثبت‌شده منتشر نشده یا حذف شده است.',
				);
				continue;
			}
			// تشخیص Blocks در برابر Classic (کلاسیک: shortcode؛ بلوک: کامنت بلوک).
			$content   = (string) $page->post_content;
			$has_block = false !== strpos( $content, 'wp:woocommerce/' );
			$has_sc    = false !== strpos( $content, '[woocommerce_' . $key . ']' );
			$measurements[ $key . '_page' ] = array(
					'status'  => 'published',
					'mode'    => $has_block ? 'block' : ( $has_sc ? 'classic' : 'unknown' ),
					'detail'  => $has_block ? 'صفحه از بلوک‌های ووکامرس استفاده می‌کند.' : ( $has_sc ? 'صفحه از shortcode استفاده می‌کند.' : 'هیچ بلوک/شرت‌کد ووکامرس در محتوای صفحه یافت نشد.' ),
				);
		}

		return Evidence::make(
			$this->id(),
			'wp_options+posts',
			$measurements,
			$this->sampling_note( 'بررسی گزینه‌های صفحات ووکامرس و وضعیت انتشار آن‌ها (بدون ساخت سفارش یا بازدید جریان پرداخت).' )
		);
	}
}
