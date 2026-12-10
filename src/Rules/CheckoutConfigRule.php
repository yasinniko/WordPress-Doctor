<?php
/**
 * R-WOO-001 — پیکربندی نامعتبر صفحات checkout/cart ووکامرس.
 */

namespace WpDoctor\Rules;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Finding;

defined( 'ABSPATH' ) || exit;

final class CheckoutConfigRule extends AbstractRule {

	public function id(): string { return 'R-WOO-001'; }
	public function version(): string { return '1.0.0'; }
	public function title_fa(): string { return 'پیکربندی نامعتبر صفحهٔ پرداخت/سبد خرید ووکامرس'; }

	public function evaluate( array $evidence, array $settings ): ?Finding {
		$ev = $this->first_ok( $evidence, 'woocommerce', 'wp_options+posts' );

		if ( null === $ev ) {
			$any = $this->evidence_from( $evidence, 'woocommerce' );
			if ( array() === $any ) {
				return null; // ماژول ووکامرس در scope نبوده.
			}
			foreach ( $any as $e ) {
				if ( $e instanceof Evidence && Evidence::STATUS_SKIPPED === $e->status() ) {
					return null; // ووکامرس نصب/فعال نیست.
				}
			}
			return $this->insufficient( array( 'woocommerce/wp_options+posts' ), 'وضعیت صفحات ووکامرس قابل تعیین نبود.' );
		}

		$problems = array();
		foreach ( array( 'checkout', 'cart' ) as $key ) {
			$page = $ev->measurement( $key . '_page' );
			if ( is_array( $page ) && in_array( $page['status'], array( 'missing_option', 'unpublished_or_missing' ), true ) ) {
				$problems[] = array(
					'page'   => 'checkout' === $key ? 'پرداخت (checkout)' : 'سبد خرید (cart)',
					'status' => $page['status'],
					'detail' => isset( $page['detail'] ) ? $page['detail'] : '',
				);
			}
			// صفحهٔ منتشرشده ولی بدون بلوک/شرت‌کد → اطلاعاتی.
			if ( is_array( $page ) && 'published' === $page['status'] && 'unknown' === ( $page['mode'] ?? 'unknown' ) ) {
				$problems[] = array(
					'page'   => 'checkout' === $key ? 'پرداخت (checkout)' : 'سبد خرید (cart)',
					'status' => 'unknown_mode',
					'detail' => 'صفحه منتشر است اما هیچ بلوک یا شرت‌کد ووکامرس در آن یافت نشد.',
				);
			}
		}

		if ( array() === $problems ) {
			return null;
		}

		$has_real_problem = false;
		foreach ( $problems as $p ) {
			if ( 'unknown_mode' !== $p['status'] ) {
				$has_real_problem = true;
			}
		}

		$severity = $has_real_problem ? Finding::SEV_HIGH : Finding::SEV_INFO;
		$details  = array();
		foreach ( $problems as $p ) {
			$details[] = $p['page'] . ': ' . $p['detail'];
		}

		return new Finding(
			$this->id(),
			$this->version(),
			$severity,
			$has_real_problem ? Finding::CLS_CONFIRMED : Finding::CLS_INFORMATIONAL,
			Finding::CONF_HIGH,
			array( 'woocommerce/wp_options+posts' ),
			implode( '؛ ', $details ),
			'هر دو صفحهٔ پرداخت و سبد باید ثبت و منتشر باشند',
			'—',
			$this->title_fa(),
			'پیکربندی صفحات ووکامرس ناقص است. ' . implode( ' ', $details ) . ' این وضعیت مستقیماً از گزینه‌های ووکامرس و وضعیت انتشار صفحات خوانده شد (بدون ساخت سفارش یا تست پرداخت).',
			'مشتریان ممکن است به صفحهٔ ۴۰۴ یا صفحهٔ خالی هدایت شوند و فرایند خرید قطع شود.',
			"راهکار کم‌خطر:\n1) به ووکامرس → وضعیت → ابزارها بروید و از گزینهٔ «ایجاد صفحات پیش‌فرض ووکامرس» استفاده کنید، یا\n2) در تنظیمات ووکامرس → پیشرفته، صفحات درست را برای پرداخت/سبد انتخاب کنید.\n3) پس از اصلاح، جریان خرید را در staging کامل تست کنید (در production قبل از تست، از حالت تعمیر استفاده کنید).",
			'دسترسی مدیرکل؛ پیشنهاد اجرا در ساعات کم‌ترافیک.',
			'صفحات قبلی از پشتیبان قابل بازگردانی‌اند؛ تغییر گزینه‌های ووکامرس در هر لحظه قابل بازگشت است.',
			$this->id() . '|' . ( $has_real_problem ? 'missing' : 'mode' )
		);
	}
}
