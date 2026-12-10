# بازبینی امنیتی (Security Review) — wp-doctor-toolkit 1.0.0-rc.1

**تاریخ:** 2026-12-08 · **بازبین:** توسعه‌دهندهٔ محصول (بازبینی مستقل بیرونی همچنان لازم است) · **وضعیت کلی:** PASS با یادداشت‌ها

## ۱. متدولوژی

1. **آزمون خودکار (۲۰ مورد، همه PASS):** `tests/Security/run-security.php` روی نصب واقعی وردپرس 6.8.3 + PHP 8.3.27 — پوشش XSS، SQLi، CSRF، IDOR، privilege escalation، mass assignment، guest/subscriber access، نرخ‌گذاری، CSV Formula Injection، redaction.
2. **بازبینی دستی کد** بر اساس چک‌لیست زیر.
3. **آزمون‌های integration مرتبط** (اجرا در وردپرس واقعی): مسیر allowlist/traversal/symlink، redaction شواهد لاگ، مقاومت داده در deactivate/reactivate.

## ۲. چک‌لیست بازبینی کد

| مورد | وضعیت | شاهد |
|---|---|---|
| least privilege در همهٔ endpointها (permission_callback) | PASS | ۱۱ route در `RestController`؛ هر کدام `guard_run` یا `guard_view` |
| nonce برای CSRF (جایگزین مجوز نیست) | PASS | `Guard::check` = قابلیت + nonce با هم |
| ورودی: sanitize (int/ key/ text/ textarea/ url) | PASS | `SettingsPage`, `RestController` (args تایپ‌دار REST) |
| خروجی: escape متناسب با context | PASS | همهٔ قالب‌ها esc_html/esc_attr/esc_url؛ خروجی CSV با quoting + BOM |
| prepared SQL در همهٔ مخازن | PASS | `ScansRepository`… (بازبینی خط‌به‌خط؛ استثنائات با phpcs:ignore مستند: IN با placeholderهای ساخته‌شده از `%d`) |
| مسیر فایل: allowlist + realpath + بدون symlink + سقف حجم | PASS | `LogPathValidator::validate/tail` |
| خروجی CSV: Formula Injection | PASS | پیشوند `'` برای سلول‌های آغازین با `= + - @ TAB CR` |
| deserialization خطرناک / eval / اجرای ورودی | PASS | هیچ‌کدام در کد نیست |
| تماس خارجی / telemetry | PASS | صفر تماس خروجی؛ جستجوی کد برای `wp_remote_*`/`curl` → فقط خواندن transient هسته |
| ذخیرهٔ secret/cookie/session/کارت | PASS | چنین داده‌ای جمع‌آوری نمی‌شود؛ `Redactor` در `EvidenceStore` تضمینی |
| rate limit | PASS | `Guard::rate_limit` (12/ساعت/کاربر) + تک‌اسکن هم‌زمان |
| uninstall امن (فقط با گزینهٔ صریح) | PASS | `uninstall.php` گیت `delete_data_on_uninstall` |
| asset فقط در صفحات افزونه | PASS | `Assets::enqueue` شرط hook؛ اندازه‌گیری صفر مرجع در HTML صفحهٔ اصلی |
| لاگ داخلی محدود/redact | PASS | `Migrations::log` سقف ۵۰۰، بدون پارامتر ورودی کاربر |

## ۳. یافته‌های بازبینی و اصلاحات انجام‌شده در طول توسعه

| یافته | شدت | اصلاح |
|---|---|---|
| `memory_peak()` protected بود و Coordinator از بیرون صدایش می‌زد → گام ووکامرس failed می‌شد | باگ (امنیتی نیست) | public شد؛ تست E2E اضافه شد |
| کامپایلر MO اولیه فرمت نامعتبر تولید می‌کرد | باگ | کامپایلر بازنویسی شد؛ بارگذاری en_US با `__()` تأیید شد |
| کوئری retention با `LIMIT x, MAX` روی SQLite خطا می‌داد | باگ سازگاری | بازنویسی قابل حمل (COUNT + LIMIT ASC) |

## ۴. ریسک‌های باقیمانده (شفاف)

1. **redaction مبتنی بر الگو** — پوشش گسترده اما نه کامل؛ پذیرش مستند (THREAT-MODEL §4).
2. **محیط تست SQLite بوده است** — MySQL/MariaDB production رفتار کوئری‌های شمارش AS را ممکن است کمی متفاوت کند (COMPATIBILITY-MATRIX).
3. **لاگ‌های ووکامرس خوانده نمی‌شوند** (تصمیم PII/حجم) → unknown صریح.
4. بازبینی مستقل بیرونی طبق فرایند محصول، پیش از انتشار عمومی الزامی است.

## ۵. پوشش تست امنیتی خودکار (اجرای 2026-12-08)

```
{"passed":20,"failed":0,"total":20}   — tests/Security/run-security.php
```

شواهد خام: `tests/evidence/security-results.txt`
