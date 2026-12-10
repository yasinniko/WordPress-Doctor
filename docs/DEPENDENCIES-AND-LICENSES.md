# وابستگی‌ها و مجوزها — wp-doctor-toolkit 1.0.0-rc.1

## کد افزونه

- **همهٔ کد افزونه:** GPL-2.0-or-later (متن کامل: `LICENSE`).
- **بدون وابستگی Composer/NPM در زمان اجرا.** بارگذار PSR-4 سبک اختصاصی (`src/Autoload.php`).
- هیچ کد یا طراحی اختصاصی محصول دیگری کپی نشده است. الگوریتم تبدیل تاریخ از الگوریتم عمومی جلالی (چرخهٔ ۳۳ ساله، هم‌ارز jalaali-js با مجوز MIT) پیاده‌سازی شده است؛ پیاده‌سازی این نسخه بازنویسی PHP مستقل است.

## فونت

| فایل | مجوز |
|---|---|
| `assets/fonts/Vazirmatn-{Regular,Medium,SemiBold,Bold}.woff2` | SIL OFL 1.1 (`assets/fonts/Vazirmatn-OFL-LICENSE.txt`) |

فونت‌ها به‌صورت محلی همراه افزونه توزیع می‌شوند؛ هیچ Google Fonts/CDN استفاده نمی‌شود.

## کتابخانه‌های خارجی در زمان اجرا

**هیچ.** jQuery فقط در صورت نیاز خود وردپرس در صفحات مدیریتی هست (افزونه JS آن را نمی‌خواهد).

## ابزارهای توسعه/تست (خارج از بستهٔ نصب)

| ابزار | نقش |
|---|---|
| PHPUnit 10.5 | تست‌های واحد |
| WP-CLI 3.0 | هارنس Integration/Security روی نصب واقعی |
| PHP 8.3.27 (CLI) | اجرای تست/lint |
| sqlite-database-integration 3.2.0 (GPL) | فقط محیط آزمون وردپرس |
| agent-browser (Playwright/Chromium) | E2E و اسکرین‌شات |
| Python/PIL | راستی‌آزمایی برنامه‌ای تصاویر |
| `scripts/i18n.php` و `scripts/po2mo.php` (GPL) | ابزار داخلی i18n |

## سازگاری توزیع با اکوسیستم وردپرس

- ساختار استاندارد افزونه (entrypoint/readme.txt/languages)، `Requires at least` / `Requires PHP` / Text Domain / Domain Path در هدر.
- جداول با prefix وردپرس؛ uninstall.php استاندارد؛ بدون تماس خارجی؛ بدون وابستگی اجباری.
- فونت OFL اجازهٔ بسته‌بندی همراه GPL را دارد (فایل مجوز همراه است).
