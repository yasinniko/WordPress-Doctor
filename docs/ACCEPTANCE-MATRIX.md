# ACCEPTANCE-MATRIX — گیت‌های پذیرش R004 (G1–G8)

هر گیت: PASS / FAIL / PARTIAL / NOT TESTED / BLOCKED. ملاک، شواهد واقعی است؛
نه وجود کد.

| گیت | معیار | وضعیت | شواهد |
| --- | --- | --- | --- |
| **G1 Correctness** | Log tail صحیح؛ اندازه‌گیری autoload صحیح؛ evidence قواعد؛ نبود false completion؛ نبود inconsistent state | **PASS** | مرجع ۴خطی بازبین در LogPathValidatorTest سبز؛ API رسمی autoload (auto-on) در integration بخش ۵؛ cancel/بودجه/خطای collector هرگز completed نمی‌سازند (بخش‌های ۲۰ و ۶)؛ ستون‌ها منبع حقیقت (بخش ۲۱) |
| **G2 Security** | تست‌های رگرسیون redaction؛ نبود نشت secret؛ امنیت فایل‌سیستم؛ کنترل دسترسی؛ خروجی امن؛ نبود مشکل باز high/critical | **PASS** | unit ۱۳۹ سبز (Redactor ۴۱ تست + leak-hunt)؛ security ۳۸/۳۸ شامل S10 (شکار نشت DB/REST/CSV) و S9 (CSV با ۷ بردار)؛ ماتریس نقش در THREAT-MODEL |
| **G3 Reliability** | گذارهای اتمیک؛ concurrency؛ crash recovery؛ cancel safety؛ integrity | **PARTIAL** | گذار اتمیک/CAS/fencing/idempotency ✓ (integration ۱۵–۱۸، ۲۰)؛ **آزمون هم‌زمانی واقعی چند-پردازشی HTTP انجام نشد** (تولید خطای خروجی در محیط آزمون؛ سازوکار‌ها سطح-دیتابیس‌اند و به‌صورت ترتیبی شبیه‌سازی شدند) |
| **G4 Performance** | پروفایل ۱۲۸MiB؛ سربار idle؛ اسکن‌های bounded؛ مدیریت فراتر از ظرفیت؛ شواهد خام بنچمارک | **PASS** (پروفایل SQLite) | ۵۰k استرس: ۱۹۸ms / 74.6MiB / completed؛ idle متناوب A/B/A/B (۲۵۰×۶) اختلاف p95 در حد نویز و <۵٪؛ بودجه ⇒ partial با reason؛ خروجی خام در evidence/performance |
| **G5 Compatibility** | MySQL واقعی؛ MariaDB واقعی؛ سازگاری اعلامی PHP/WP؛ رفتار اختیاری WooCommerce؛ ارتقا و نصب | **BLOCKED** | سرور MySQL/MariaDB در محیط موجود نیست → **NOT TESTED**؛ ارتقای واقعی rc.1→R004 روی SQLite ✓ (۲۸/۲۸)؛ فرمان‌های تکرارپذیر برای اجرای روی MySQL در COMPATIBILITY-MATRIX |
| **G6 UX & Localization** | رابط فارسی‌اول؛ واکنش‌گرا؛ RTL صحیح؛ تاریخ جلالی معتبر؛ ترجمه‌ها؛ اسکرین‌شات واقعی | **PARTIAL** | فارسی‌اول کامل؛ RTL واقعی؛ جلالی در برابر مرجع مستقل ۸٬۰۳۶ روز صفر مغایرت؛ i18n واقعی برای ۵۰ رشتهٔ رابط (fa/en) ✓؛ اسکرین‌شات مرورگر در ۱۴۴۰/۷۶۸/۳۹۰/۳۲۰ ✓؛ **قالب‌ها Persian-first‌اند (رشته‌ها ترجمه‌پذیر نیستند)** و آزمون خودکار دسترس‌پذیری انجام نشد |
| **G7 Test Evidence** | تست‌های تکرارپذیر؛ شواهد رگرسیون؛ خروجی خام؛ نبود نتیجهٔ ساختگی؛ محدودیت‌های مستند | **PASS** | همهٔ اسکریپت‌ها در بسته؛ قبل/بعد در REMEDIATION-MATRIX؛ خروجی خام unit/integration/security/performance/migration در evidence/؛ محدودیت‌ها در همین سند و KNOWN-LIMITATIONS |
| **G8 Delivery Integrity** | سورس کامل؛ ZIP نصب معتبر؛ SHA-256؛ نبود باینری گمشده؛ نبود secret؛ بستهٔ خودبسنده | **PASS** | QC نهایی بسته (بازگشایی در مسیر تازه + hash + lint + تست‌های قابل اجرا + بررسی نبود فایل محرمانه) — گزارش در DELIVERY-REPORT-fa.md |

## گیت‌های حیاتی باز

- **G5** (BLOCKED): تا اجرای واقعی روی MySQL و MariaDB نام نسخه rc.2 نمی‌شود.
- **G3** (PARTIAL): هم‌زمانی چندپردازشی واقعی — درخواست HTTP موازی در محیط
  آزمون قابل راه‌اندازی نبود؛ توصیهٔ تکمیل پیش از بازبینی مستقل بعدی.
- **G6** (PARTIAL): ترجمه‌پذیری قالب‌ها + آزمون دسترس‌پذیری خودکار.

## نتیجهٔ نسخه‌گذاری

چون دست‌کم یک گیت حیاتی (G5) شواهد ندارد، نام نسخه: **1.0.0-rc.2-dev** (نه rc.2).
