# ماتریس سازگاری — wp-doctor-toolkit 1.0.0-rc.1

## ۱. ترکیب‌های آزموده‌شده (PASS واقعی)

| مؤلفه | نسخهٔ آزموده | نتیجه | شواهد |
|---|---|---|---|
| وردپرس | 6.8.3 (fa_IR, RTL) | **PASS** | نصب از ZIP + Integration/E2E کامل |
| PHP | 8.3.27 (CLI static, NTS) | **PASS** | lint همهٔ فایل‌ها + هر سه مجموعهٔ تست + E2E |
| WooCommerce | 9.8.5 (ماژول) | **PASS** | probe/shواهد wc_api/pages + HPOS=enabled |
| دیتابیس | SQLite (drop-in رسمی sqlite-database-integration 3.2.0) | **PASS** | کوئری‌ها قابل حمل نوشته شدند؛ همهٔ تست‌ها |
| مرورگر (E2E) | Chromium (Playwright/agent-browser) | **PASS** | ۸ صفحه دسکتاپ + موبایل، بدون خطای کنسول |
| WP-CLI | 3.0.1 | **PASS** | eval-file برای Integration/Security |
| PHPUnit | 10.5.67 | **PASS** | 139 تست/1195 assertion (R004) |

## ۲. ترکیب‌های اعلام‌شده اما آزموده‌نشده (ادعای سازگاری نداریم)

| مؤلفه | وضعیت | یادداشت |
|---|---|---|
| PHP 7.4 / 8.0 / 8.1 / 8.2 | **NOT TESTED** | کد با سینتکس ۷.۴ نوشته شده (بدون enum/readonly/match)؛ آزمایش روی این نسخه‌ها انجام نشده |
| وردپرس 6.0–6.7 | **NOT TESTED** | حداقل تعریف‌شده 6.0؛ فقط 6.8.3 آزموده شد |
| MySQL / MariaDB واقعی | **NOT TESTED** | کوئری‌های بازرس prepared و portable؛ در محیط آزمون SQLite جایگزین بود |
| WooCommerce 8.x و قدیمی‌تر | **NOT TESTED** | تشخیص HPOS با گارد نسخه (unknown صریح در نبود API) |
| HPOS با sync فعال | **PARTIAL** | وضعیت sync خوانده می‌شود؛ رفتار عملی sync آزمایش نشد |
| Multisite | **NOT TESTED** | هیچ گیت ویژه‌ای فعال نیست؛ ادعای پشتیبانی نداریم |
| صفحه‌سازها (Elementor و…) | **N/A** | افزونه هیچ خروجی front-end ندارد |
| Classic checkout در برابر Blocks | **PARTIAL** | تشخیص block/shortcode پیاده و برای حالت block (نصب تازه) آزموده شد؛ حالت classic با شرت‌کد در unit-test پوشش داده شد ولی روی نصب واقعی WooCommerce کلاسیک تست نشد |

## ۳. سازگاری HPOS/Blocks

- **HPOS:** اعلام فقط پس از بررسی واقعی (`OrderUtil::custom_orders_table_usage_is_enabled`)؛ در آزمون: enabled گزارش شد. در نبود API → unknown.
- **Blocks:** تشخیص بلوک/شرت‌کد از محتوای صفحات checkout/cart؛ در نسخهٔ آزموده هر دو صفحه block بودند.
- **سفارش‌ها:** هیچ دسترسی مستقیمی به جداول سفارش وجود ندارد (فقط گزینه‌های پیکربندی و وضعیت صفحات).

## ۴. حداقل نسخهٔ نصب

- PHP ≥ 7.4 (اعلام‌شده) — **آزموده‌شده روی 8.3**
- WordPress ≥ 6.0 (اعلام‌شده) — **آزموده‌شده تا 6.8**
- در ناسازگاری: notice فارسی بدون fatal (کد در `wp-doctor-toolkit.php` گیت‌دار است)

## ۵. توصیهٔ ماتریس انتشار عمومی

پیش از RC عمومی: اجرای همین مجموعهٔ تست روی PHP 7.4/8.1، وردپرس 6.4، MySQL 8 + MariaDB 10.6 واقعی، و ووکامرس 8.5 — این‌ها هنوز **NOT TESTED** هستند.

## ارتقای واقعی rc.1 → R004 (R004)

- روی SQLite (WP 6.8.3): **آزموده شد — PASS (۲۸/۲۸)**: نصب از بستهٔ واقعی
  rc.1، دادهٔ واقعی (اسکن/یافته/snapshot/تنظیمات/سرکوب)، ارتقا به 1.1.0،
  حفظ کامل داده، شکست کنترل‌شدهٔ migration بدون افزایش نسخه.
- روی MySQL/MariaDB: همان مسیر migration را طی می‌کند اما **آزموده نشد**
  (سرور در محیط موجود نیست). فرمان تکرارپذیر ارزیابی:

```bash
# پیش‌نیاز: PHP 8.4، wp-cli، وردپرس با MySQL 8 یا MariaDB 10.6
wp plugin install wp-doctor-toolkit-1.0.0-rc.1.zip --activate
wp eval-file tests/Migration/run-migration.php phase1   # دادهٔ واقعی
wp plugin install wp-doctor-toolkit-1.0.0-rc.2-dev.zip --activate  # ارتقا
wp eval-file tests/Migration/run-migration.php phase2   # اعتبارسنجی
```

خروجی ماتریس آزمون کامل در `evidence/compatibility/` پس از اجرا تکمیل می‌شود؛
تا آن زمان گیت G5 باز است (ACCEPTANCE-MATRIX).
