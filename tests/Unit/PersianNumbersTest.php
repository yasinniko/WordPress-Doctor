<?php

namespace WpDoctor\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpDoctor\Localization\PersianNumbers;

/** تست اعداد فارسی/عربی/لاتین — نرمال‌سازی، حفظ صفر ابتدایی، تبدیل ارز. */
final class PersianNumbersTest extends TestCase {

	public function test_normalize_fa_to_latin(): void {
		$this->assertSame( '123', PersianNumbers::normalize( '۱۲۳' ) );
		$this->assertSame( '456', PersianNumbers::normalize( '٤٥٦' ) ); // ارقام عربی.
		$this->assertSame( '09121234567', PersianNumbers::normalize( '۰۹۱۲۱۲۳۴۵۶۷' ) );
		$this->assertSame( 'mixed123', PersianNumbers::normalize( 'mixed۱۲۳' ) );
	}

	public function test_has_fa_digits(): void {
		$this->assertTrue( PersianNumbers::has_fa_digits( '۱۲۳' ) );
		$this->assertTrue( PersianNumbers::has_fa_digits( '٤' ) );
		$this->assertFalse( PersianNumbers::has_fa_digits( '123' ) );
	}

	public function test_latin_to_fa(): void {
		$this->assertSame( '۱۲۳', PersianNumbers::latin_to_fa( '123' ) );
	}

	/** شناسه‌ها/شماره پیگیری با حفظ صفر ابتدایی. */
	public function test_leading_zeros_preserved(): void {
		$this->assertSame( '۰۹۱۲۱۲۳۴۵۶۷', PersianNumbers::latin_to_fa( '09121234567' ) );
		$this->assertSame( '09121234567', PersianNumbers::normalize( '۰۹۱۲۱۲۳۴۵۶۷' ) );
	}

	public function test_format_thousands(): void {
		$this->assertSame( '۱۲٬۳۴۵', PersianNumbers::format( 12345, 'fa-ir', true ) );
		$this->assertSame( '12,345', PersianNumbers::format( 12345, 'latin', true ) );
		$this->assertSame( '۱۲۳۴۵', PersianNumbers::format( 12345, 'fa-ir', false ) );
	}

	/** اعداد صحیح بزرگ بدون از دست رفتن دقت (بدون float). */
	public function test_big_integers_no_scientific(): void {
		$this->assertSame( '۹٬۰۰۷٬۱۹۹٬۲۵۴٬۷۴۰٬۹۹۲', PersianNumbers::format( 9007199254740992, 'fa-ir', true ) );
	}

	public function test_format_bytes(): void {
		$this->assertStringContainsString( 'بایت', PersianNumbers::format_bytes( 500, 'fa-ir' ) );
		$this->assertStringContainsString( 'کیلوبایت', PersianNumbers::format_bytes( 2048, 'fa-ir' ) );
		$this->assertStringContainsString( 'مگابایت', PersianNumbers::format_bytes( 1572864, 'fa-ir' ) );
	}

	/** تبدیل ریال/تومان دقیق (رشتهٔ رقم، بدون float، بدون گردش). */
	public function test_currency_conversion_exact(): void {
		$this->assertSame( '1500', PersianNumbers::convert_currency_units( '15000', 'IRR', 'Toman' )['result'] );
		$this->assertSame( '150000', PersianNumbers::convert_currency_units( '15000', 'Toman', 'IRR' )['result'] );
		// ریال غیرمضرب ۱۰ → خطای صریح (بدون گردش).
		$this->assertFalse( PersianNumbers::convert_currency_units( '15001', 'IRR', 'Toman' )['ok'] );
		// واحد نامعتبر.
		$this->assertFalse( PersianNumbers::convert_currency_units( '100', 'USD', 'Toman' )['ok'] );
		// ورودی غیرعددی.
		$this->assertFalse( PersianNumbers::convert_currency_units( 'abc', 'IRR', 'Toman' )['ok'] );
		// عدد خیلی بزرگ بدون خطای دقت.
		$this->assertSame( '1000000000000', PersianNumbers::convert_currency_units( '10000000000000', 'IRR', 'Toman' )['result'] );
	}

	/** ورودی با ارقام فارسی نرمال می‌شود. */
	public function test_normalize_input_for_currency(): void {
		$this->assertSame( '500', PersianNumbers::convert_currency_units( '۵۰۰۰', 'IRR', 'Toman' )['result'] );
	}
}
