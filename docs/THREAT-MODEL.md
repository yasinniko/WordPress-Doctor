# مدل تهدید (Threat Model) — wp-doctor-toolkit

## ۱. مرز سیستم و دارایی‌ها

**دارایی‌های حساس:**
- داده‌های مشتری در دیتابیس وردپرس (گزینه‌ها، سفارش‌ها، کاربران)
- فایل‌های لاگ سرور (حاوی IP، ایمیل، مسیر، گاهی توکن)
- اعتبارنامه‌های نشست (cookie/session کاربران مدیر)
- خود شواهد/یافته‌های افزونه (نباید حاوی دادهٔ حساس باشند)

**مرز اعتماد:** کل افزونه در سمت سرور وردپرس اجرا می‌شود؛ هیچ مؤلفهٔ بیرونی نیست. مرز ورودی: REST API (فقط کاربران لاگین‌شده)، صفحات مدیریت، تنظیمات، مسیرهای لاگ allowlist شده.

## ۲. جدول نقش/قابلیت

| نقش | wpdt_run_scan | wpdt_view_reports | دسترسی عملیاتی |
|---|---|---|---|
| administrator | بله | بله | همهٔ عملیات: اسکن، تنظیمات، snapshot، سرکوب FP، حذف |
| wpdt_report_viewer (نقش افزونه) | خیر | بله | مشاهدهٔ داشبورد/یافته‌ها/شواهد redact‌شده/گزارش/خروجی |
| editor و پایین‌تر | خیر | خیر | هیچ منو/endpointی نمایش داده نمی‌شود |
| کاربر مهمان/عمومی | خیر | خیر | همهٔ endpointها 401/403؛ nonce و permission callback |

## ۳. ماتریس تهدید و کنترل‌ها

| تهدید | بردار | کنترل | آزمون |
|---|---|---|---|
| **XSS** | مقدار خروجی UI (برند گزارش، دلیل FP، متن یافته‌ها) | `sanitize_text_field/textarea` در ورودی + `esc_html/esc_attr/wp_kses` در همهٔ خروجی‌های قالب | Security S1؛ ورودی `<script>` ذخیره/نمایش پاک شد |
| **SQLi** | scan_id/snapshot_id/finding_id و فیلترها | کست `(int)` همهٔ شناسه‌ها + `$wpdb->prepare` در همهٔ مخازن | Security S2؛ `1 OR 1=1` و `1; DROP TABLE` خنثی شدند |
| **CSRF** | فرم‌های مدیریت/تنظیمات/REST | nonce (`wp_rest` / `wpdt_*_action`) + permission callback؛ nonce جایگزین مجوز نیست | Security S3؛ POST بدون nonce → 403 |
| **IDOR / access بدون مجوز** | endpointهای حذف/سرکوب/تنظیمات | تفکیک cap اجرا/مشاهده در هر endpoint؛ viewer نمی‌تواند DELETE کند | Security S4؛ DELETE snapshot توسط viewer → 403 |
| **Privilege escalation** | تلاش نقش‌سازی از طریق settings | allowlist فیلدها (anti mass-assignment)؛ هیچ رشته‌ای به نقش‌ها ترجمه نمی‌شود | Security S5 |
| **Mass assignment** | فیلدهای ناشناس در POST /settings | پذیرش فقط کلیدهای شناخته‌شده | Security S5 |
| **Path traversal در لاگ** | مسیر allowlist | sanitize نرمال‌ساز (حذف `..`)، `realpath`، بررسی containment، فقط فایل مستقیم داخل پوشهٔ مجاز، رد symlink، سقف حجم ۸MB | Integration §7؛ مسیر خارج از allowlist و symlink رد شدند |
| **افشای داده در خروجی** | export JSON/CSV، شواهد | Redactor دو لایه + SqlFingerprint + CSV Formula Injection guard (`=`,`+`,`-`,`@`,TAB,CR) | Security S6/S7؛ Integration §5/§7؛ نمونهٔ خام بدون secret |
| **Rate/replay و اسکن هم‌زمان** | آغاز پشت‌سرهم اسکن | نرخ‌گذاری ۱۲ اسکن/ساعت/کاربر (transient)؛ تک‌اسکن هم‌زمان با lease | Security S3h؛ Integration §2 |
| **DoS با فایل حجیم لاگ** | مسیر لاگ عظیم | سقف حجم ۸MB + فقط tail ۵۰۰ خط با خواندن بلوکی معکوس (بدون بارگذاری کامل) | Benchmark بخش ۳ (لاگ ۸MB → ۲۵ms) |
| **اجرای job/تغییر داده** | سوءاستفاده از اسکن | همهٔ کوئری‌های بازرس فقط SELECT/COUNT؛ هیچ UPDATE/DELETE/INSERT روی دادهٔ مشتری؛ بازبینی کد | بازبینی امنیتی §کد |

## ۴. ریسک‌های پذیرفته‌شده و بیانات صادقانه

- **خواندن information_schema** ممکن است در برخی هاست‌ها مجاز نباشد → unknown صریح.
- **لاگ PHP** ممکن است timezone سرور (نه سایت) داشته باشد → در محدودیت شاهد ذکر شده.
- هیچ امنیت یا حریم خصوصی «بی‌نقص» نیست: redaction مبتنی بر الگو است؛ اگر دادهٔ حساس در الگوی ناشناخته‌ای (مثلاً در نام یک گزینهٔ عجیب) باشد ممکن است بماند؛ به همین دلیل مقدار گزینه‌های حجیم اصلاً ذخیره نمی‌شود.
- کوکی/session هرگز خوانده یا ذخیره نمی‌شود؛ در متن لاگ نمونه‌های redact‌شده با placeholder بازگردانده می‌شوند.

## ۵. فعالیت‌های حساس (logging)

لاگ داخلی افزونه (`wpdt_internal_log`): رویدادهای مدیریتی (اجرای migration، اسکن، retention، خطا) — فقط متن کوتاه بدون پارامترهای کاربر؛ سقف ۵۰۰ ردیف؛ در uninstall حذف می‌شود. لاگ عملیاتی tamper-proof نیست و چنین ادعایی نداریم.
