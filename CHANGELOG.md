# Changelog — wp-doctor-toolkit

## 1.0.0-rc.2-dev (R004 — 2026-12-11)

اصلاح مهندسی پس از بازبینی مستقل (WPD-1405-R004). نسخهٔ مبنا: 1.0.0-rc.1 (شاخهٔ
`review/wpd-1405-baseline-rc1`). نام نسخه تا عبور کامل گیت‌های حیاتی (از جمله
MySQL/MariaDB واقعی که در این محیط NOT TESTED است) rc.2 نهایی نمی‌شود.

### اصلاح‌شده‌ها (WPD-SEC)
- WPD-SEC-001 — بازطراحی Redactor: پوشش Authorization/Bearer/Basic/JWT، توکن‌های
  base64url، کوکی‌های چندمقداری، session id، رمزهای دارای فاصله/کوتیشن/escaped
  (JSON)، OAuth credentials، IPv6 فشرده با اعتبارسنجی، کلیدهای حساس آرایه (تضمین
  ساختاری نه صرفاً regex)، UTF-8 نامعتبر (scrub به U+FFFD)، سقف ورودی/عمق/تعداد
  آیتم؛ شکست PCRE هرگز متن خام برنمی‌گرداند (`<redaction-failed>`). helper جدید
  `structured()` برای اندازه‌گیری‌های allowlist.
- WPD-SEC-002 — اصلاح الگوریتم `tail()`: نیازمندی مرجع بازبین (۴ خط، ۲ خط آخر =
  خط ۳ و ۴) + newline پایانی/CRLF/مرز chunk/خط بلندتر از chunk/فایل حجیم بدون
  newline/خطای fread-fseek/چرخش فایل؛ سقف ۸KB هر خط و ۸MB هر فایل.
- WPD-SEC-003 — امنیت مسیر: رد URL/stream wrapper/NUL، نام‌فایل حساس ممنوع حتی
  با allowlist، تشخیص symlink والد، بازبینی هویت فایل پس از fopen (کاهش TOCTOU).
- WPD-SEC-004 — CSV Formula Injection پس از trim (فاصله/CR/TAB ابتدای سلول
  نمی‌تواند گارد را دور بزند)؛ تست پذیرش روی خروجی واقعی export با همهٔ بردارها.

### اصلاح‌شده‌ها (WPD-DB)
- WPD-DB-001 — مقدار `auto-on` با API رسمی `wp_autoload_values_to_autoload()`
  (WP 6.6+) و fallback نسخه‌محور؛ تفکیک دقیق از تقریبی و صفر واقعی از خطا.
- WPD-DB-002 — حذف GROUP BY/ORDER BY LENGTH روی کل جدول؛ گذر واحد bounded
  (keyset ۱۰۰۰ ردیفی) با بودجهٔ صریح پرس‌وجو/ردیف/زمان؛ مرتب‌سازی top-N در PHP.
- WPD-DB-003 — QueryProfiler با مکانیزم واقعی وردپرس (ثابت SAVEQUERIES
  request-scoped؛ بدون drop-in/wp-config/general log). روش قبیل که فقط
  `$wpdb->queries` را می‌خواند همیشه خالی بود — اصلاح شد؛ SQL خام هرگز ذخیره
  نمی‌شود (فقط fingerprint امن).

### اصلاح‌شده‌ها (WPD-CORE)
- WPD-CORE-001 — ایجاد اتمیک اسکن (INSERT..SELECT..WHERE NOT EXISTS)، ماشین
  وضعیت صریح با گذارهای معتبر و timestamp، lease با fencing token، ذخیرهٔ گام‌ها
  فقط با مالکیت lease.
- WPD-CORE-002 — نهایی‌سازی فقط زیر lease؛ save_all جایگزین‌کننده (retry هرگز
  یافتهٔ تکراری نمی‌سازد)؛ بازیابی crash وسط گام با حذف شواهد ناقص worker مرده.
- WPD-CORE-003 — ستون‌های دیتابیس منبع حقیقت وضعیت یافته؛ سرکوب با reason/زمان/
  دامنه/انقضای بازبینی (۹۰ روز پیش‌فرض)؛ unsuppress.

### افزوده‌شده‌ها
- بودجهٔ تجمعی منابع (ResourceBudget): سقف زمان کل، حافظهٔ آزاد پیش از گام سنگین،
  ردیف شواهد، بایت لاگ (سقف ۱۶MB مجموع فایل‌های لاگ)؛ نقض بودجه ⇒ partial با reason.
- ماتریس پوشش تشخیصی (coverage matrix) در داشبورد.
- Corpus اعتبارسنجی قواعد: ۸۵ سناریوی dev + ۲۱ holdout مستقل (۱۲+ سناریو برای
  هر ۷ قاعده: مثبت/منفی/مرزی/فقدان/ناقص/نامعتبر/کهنه/متناقض/تنوع محیط) با
  TP/FP/TN/FN/امتناع/Precision/Recall/F1.
- i18n واقعی: ۵۰ رشتهٔ رابط درون `__()`؛ POT (۴۰ رشته) + fa_IR و en_US کامل
  (PO+MO)؛ بارگذاری ترجمه در WP راستی‌آزمایی شد.
- اعتبارسنجی مستقل تقویم جلالی: ۸٬۰۳۶ روز (۲۰۱۵→۲۰۳۷) در برابر jdatetime — صفر مغایرت.
- بازطراحی رابط (Deep Teal): توکن‌های رنگ جدید، ماتریس پوشش، وضعیت اسکن،
  دسترس‌پذیری فوکوس/کنتراست/reduced-motion؛ اسکرین‌شات واقعی مرورگر در عرض‌های
  ۱۴۴۰/۷۶۸/۳۹۰/۳۲۰.
- تست مهاجرت واقعی rc.1 → R004 (نصب از بستهٔ rc.1، دادهٔ واقعی، ارتقا، حفظ کامل
  داده، شکست کنترل‌شدهٔ migration بدون افزایش نسخه) — ۲۸/۲۸.
- Migrations 1.1.0: ستون‌های fence_token/budget_used_json/status_changed_at_gmt/
  suppressed_scope/suppressed_until_gmt با افزودن idempotent و validation.

[مقایسه]: تمام نتایج تست در docs/TEST-REPORT.md و REMEDIATION-MATRIX.

## 1.0.0-rc.1 (2026-12-08)

نسخهٔ نخست — تمام دامنهٔ P0.

### افزوده‌شده‌ها
- راه‌اندازی: wizard فارسی سه‌مرحله‌ای، probe قابلیت‌های محیط، requirements check بدون fatal (PHP 7.4+ / WP 6.0+).
- داشبورد: وضعیت محیط، آخرین تشخیص، یافته‌های اولویت‌دار.
- اسکن و تشخیص: انتخاب scope، اجرای مرحله‌ای با lease/recovery، لغو امن، پیشرفت واقعی از طریق REST.
- بازرس‌ها: محیط/PHP (نسخه‌ها، محدودیت‌ها، object cache، تحلیل لاگ opt-in با allowlist و سقف ۸MB/۵۰۰ خط)، دیتابیس (حجم جدول‌ها از information_schema، اندازه‌گیری batch-bound حجم autoload، گزینه‌های حجیم بدون مقدار، نمونه‌گیری کوئری کند opt-in)، افزونه/قالب (فهرست/نسخه/وضعیت؛ بدون CVE و feed آنلاین)، کرون/Action Scheduler (عقب‌افتادگی، شکست‌ها، عمر backlog)، ووکامرس (نسخه، HPOS، صفحات checkout/cart، تشخیص Block/Classic).
- موتور قواعد: ۷ قاعدهٔ نسخه‌دار با آستانه‌های قابل تنظیم در بازهٔ امن، dedup، سرکوب false positive با دلیل و تاریخ، تفکیک قطعی/احتمالی/اطلاعاتی/شواهد ناکافی.
- EvidenceStore با قرارداد کامل شاهد (منبع/نسخه/زمان/روش/نمونه‌گیری/تازگی/وضعیت) و redaction تضمینی هنگام ذخیره.
- snapshot نسخه‌دار + مقایسه با هشدار workload.
- گزارش فارسی چاپی، خروجی CSV (با محافظت Formula Injection) و JSON.
- REST API: ۱۱ endpoint با permission callback، nonce، نرخ‌گذاری (۱۲ اسکن/ساعت).
- نقش‌ها: قابلیت‌های wpdt_run_scan و wpdt_view_reports + نقش «مشاهده‌گر گزارش».
- تاریخ شمسی (الگوریتم مرجع jalaali؛ ۴۰٬۵۴۲ تست رفت‌وبرگشت روزانه)، اعداد فارسی/عربی/لاتین، تبدیل دقیق ریال/تومان بدون float.
- فونت محلی وزیرمتن (OFL) — بدون CDN.
- retention خودکار روزانه (batch حداکثر ۲۰۰ ردیف).
- uninstall.php با گزینهٔ صریح حذف داده.
- ترجمه: POT، fa_IR و en_US (PO+MO).

### امنیت
- اصل least privilege در همهٔ endpointها؛ آزمون XSS/SQLi/CSRF/IDOR/privilege escalation/mass assignment/rate limit/path traversal/symlink/CSV injection در مجموعهٔ تست امنیتی.

[مقایسه]: تمام نتایج تست در docs/TEST-REPORT.md.
