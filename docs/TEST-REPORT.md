# گزارش تست — wp-doctor-toolkit 1.0.0-rc.1

**تاریخ اجرا:** 2026-12-08 · **محیط آزمون:** وردپرس 6.8.3 (fa_IR، RTL، SQLite با drop-in رسمی sqlite-database-integration 3.2.0)، PHP 8.3.27 (static CLI)، WooCommerce 9.8.5، WP-CLI 3.0.1، PHPUnit 10.5.67 · **فرمان‌های تکرارپذیر:** §۶

## ۱. خلاصهٔ نتایج

| مجموعه | تعداد | نتیجه | شواهد خام |
|---|---|---|---|
| Unit (PHPUnit) | ۸۵ تست / ۹۳۳ assertion | **PASS 100٪** | `tests/evidence/unit-results.txt` |
| Integration (wp eval-file) | ۱۱۱ assertion | **PASS 100٪** | `tests/evidence/integration-results.txt` |
| Security | ۲۰ assertion | **PASS 100٪** | `tests/evidence/security-results.txt` |
| Corpus قواعد (TP/FP/FN/TN) | ۱۸ مورد برچسب‌خورده | **PASS 100٪** (هر قاعده) | `tests/Unit/rules-corpus-summary.json` |
| E2E مرورگر (نصب ZIP، اسکن، UI) | ۸ صفحه + موبایل | **PASS** (بدون خطای کنسول) | `tests/evidence/screenshots/` |
| Performance | idle/اسکن/لاگ حجیم | **PASS** (هدف <+۵٪) | `tests/evidence/benchmark-raw.txt` |

## ۲. پوشش Unit (بدون وردپرس — تست‌پذیری خالص دامنه)

- **تقویم جلالی (۲۰ تست):** تبدیل‌های مرجع (۱۴۰۳/۱/۱=2024-03-20 و …)، سال کبیسه (۱۳۹۹/۱۴۰۳/۱۴۰۸ کبیسه، ۱۴۰۲/۱۴۰۴ نه)، مرز اسفند/فروردین (۳۰ اسفند ۱۴۰۳ معتبر، ۲۹ اسفند ۱۴۰۲ آخرین روز)، **نیمه‌شب تحویل سال به وقت تهران** (±۱ ثانیه)، تاریخ نامعتبر، timezone نامعتبر→UTC، رفت‌وبرگشت هر روز سال‌های ۱۴۰۳ و ۱۴۰۴.
- **اعداد فارسی (۱۱ تست):** نرمال‌سازی ارقام فارسی/عربی/مختلط، حفظ صفر ابتدایی شناسه‌ها، قالب هزارگان فارسی (٬)، اعداد صحیح بزرگ بدون دقت float، حجم بایت، **تبدیل ریال/تومان با رشتهٔ رقم** (خطای صریح در غیرمضرب ۱۰، بدون گردش)، ورودی فارسی برای تبدیل.
- **Redactor (۱۷ تست):** مسیر داخل/خارج ABSPATH، ایمیل، IPv4/IPv6، توکن hex/base64، جفت password/api_key/secret (شکل `'DB_PASSWORD','value'` و `key=value`)، پارامتر حساس URL، کوکی، موبایل ۰۹…، آرایهٔ بازگشتی، رشتهٔ معمولی بدون over-redaction، نمونهٔ واقعی خطای لاگ.
- **SqlFingerprint (۸ تست):** حذف literal رشته/عدد، فشرده‌سازی IN، هرگز نگه‌نداشتن مقدار حساس، نرمال‌سازی فاصله، truncation سقف ۳۰۰+۱.
- **LogPathValidator (۱۲ تست):** رد مسیر نسبی، نرمال‌سازی traversal، allowlist خالی، مسیر موجود/غیرموجود/پوشه/symlink، فایل بزرگتر از سقف، tail (تعداد خط، فایل بدون newline، فایل ناموجود).
- **قواعد (corpus برچسب‌خورده):** برای هر ۷ قاعده ورودی مثبت/منفی/مرزی/نبود داده (جزئیات §۴).

## ۳. پوشش Integration (نصب واقعی وردپرس فارسی)

۱. زیرساخت فعال‌سازی: ۴ جدول، caps مدیر، نقش viewer، زمان‌بندی maintenance.
۲. اسکن اول نصب تازه بدون ووکامرس: بدون fatal؛ probe ووکامرس غیرفعال (یا فعال، بسته به محیط)؛ وضعیت نهایی completed/partial.
۳. قرارداد شواهد: همهٔ رکوردها source/version/timestamp/sampling/status معتبر.
۴. گزارش خالی واقعی: در نصب تازه فقط یافته‌های واقعاً قابل‌ارزیابی (لاگ/کوئری opt-in خاموش → سکوت قواعد مربوطه).
۵. fixture مثبت: ۹۰۰KB autoload مصنوعی → R-DB-001 با شدت medium/high و طبقه‌بندی confirmed (اندازه‌گیری کامل)؛ شناسایی گزینهٔ حجیم **بدون نمایش مقدار**؛ عدم وجود مقدار خام در شواهد.
۶. fixture کرون: رویداد واقعی ۳ روز عقب‌افتاده → R-CRON-001 شدت high، طبقه‌بندی probable (عقب‌افتادگی ≠ خرابی).
۷. fixture لاگ: ۲۶ خط با ایمیل/IP/مسیر → R-LOG-001؛ **راستی‌آزمایی redaction** (ایمیل/IP/ABSPATH هرگز در شواهد نیست، placeholder هست)؛ traversal و symlink رد شدند.
۸. تنظیمات: clamp آستانه‌ها به بازهٔ امن (زیر حداقل، بالای حداکثر، منفی)؛ حفظ رابطهٔ warn<high.
۹. snapshot/مقایسه: workload یکسان → قابل مقایسه با دلتای واقعی؛ workload متفاوت → پیام صریح عدم مقایسه.
۱۰. سرکوب FP: ثبت با دلیل → یافتهٔ مشابه در اسکن بعدی suppressed با دلیل و تاریخ.
۱۱. امنیت: editor بدون cap رد؛ nonce نامعتبر رد؛ nonce معتبر+cap مجاز؛ dispatch واقعی REST بدون nonce → 403؛ نرخ‌گذاری بعد از ۱۲ بار مسدود؛ XSS در ورودی تنظیمات پاک شد.
۱۲. retention: حذف دسته‌ای با کف امن ۵؛ کاهش تعداد.
۱۳. داده در deactivate/reactivate حفظ شد؛ زمان‌بندی پاک و بازگشت.
۱۴. تاریخ شمسی در محیط WP (نیمه‌شب تحویل سال).
۱۵. ووکامرس: با WooCommerce فعال probe آماده؛ شواهد wc_api (نسخهٔ ۹.۸.۵، HPOS=enabled، صفحات block) و wc_logs=unknown.

## ۴. جدول TP/FP/FN/TN قواعد (corpus برچسب‌خورده)

از `rules-corpus-summary.json` (تولیدشده در همان اجرای تست):

| قاعده | TP | FP | FN | TN | precision | recall |
|---|---|---|---|---|---|---|
| R-DB-001 AutoloadSizeRule | ۲ | ۰ | ۰ | ۳ | 1.00 | 1.00 |
| R-CRON-001 CronOverdueRule | ۲ | ۰ | ۰ | ۱ | 1.00 | 1.00 |
| R-CRON-002 ActionSchedulerBacklogRule | ۱ | ۰ | ۰ | ۱ | 1.00 | 1.00 |
| R-ENV-001 PhpMemoryLimitRule | ۱ | ۰ | ۰ | ۱ | 1.00 | 1.00 |
| R-LOG-001 PhpRepeatedErrorsRule | ۱ | ۰ | ۰ | ۱ | 1.00 | 1.00 |
| R-DB-002 SlowQueryPatternRule | ۱ | ۰ | ۰ | ۱ | 1.00 | 1.00 |
| R-WOO-001 CheckoutConfigRule | ۱ | ۰ | ۰ | ۱ | 1.00 | 1.00 |
| **جمع** | **۹** | **۰** | **۰** | **۹** | — | — |

**محدودیت تعمیم (صریح):** corpus کوچک است (۱۸ مورد؛ ۱–۳ مثبت به‌ازای قاعده). precision/recall فقط روی همین corpus معتبرند و به‌عنوان ادعای تعمیم‌یافته گزارش نمی‌شوند. علاوه بر corpus، برای هر قاعده ۳–۴ تست مستقل مثبت/منفی/مرزی/نبود داده (بخش ۲) نیز اجرا می‌شود و ۱۵ fixture واقعی در Integration پوشش داده شده است.

## ۵. E2E مرورگر (نصب از ZIP + UI + اسکن تعاملی)

- نصب `wp plugin install wp-doctor-toolkit-1.0.0.zip --activate` → موفق؛ ۴ جدول ساخته شد.
- ورود مدیر؛ صفحات داشبورد/اسکن/یافته‌ها/شواهد/snapshot/گزارش/تنظیمات بارگذاری و RTL/فارسی رندر شدند (راستی‌آزمایی هم programmatic تصویر — ابعاد و نسبت پیکسل معنادار — و هم accessibility tree متنی).
- **اجرای اسکن از خود مرورگر با JS:** دکمهٔ شروع → POST /scans → حلقهٔ step تا ۱۰۰٪ پیشرفت → پیام «اسکن کامل شد.» — بدون خطای کنسول مرورگر.
- موبایل (۳90×844): رندر درست.
- صفحهٔ عمومی: صفر مرجع افزونه در HTML.
- ۱۰ اسکرین‌شات واقعی در `tests/evidence/screenshots/`.

## ۶. فرمان‌های تکرارپذیر

```bash
# محیط آزمون (مستندات کامل در TEST-REPORT پیوست بسته):
# WP 6.8.3 + fa_IR + sqlite-database-integration 3.2.0 + PHP 8.3.27 + WP-CLI 3.0.1

# Unit
php phpunit.phar
# Integration
wp eval-file tests/Integration/run-integration.php
# Security
wp eval-file tests/Security/run-security.php
# Benchmark
bash scripts/benchmark.sh
```

## ۷. مواردی که این محیط نتوانست آزموده شود (NOT TESTED)

- **میزبانی MySQL/MariaDB واقعی:** همهٔ integration/E2E روی SQLite drop-in رسمی اجرا شد؛ کوئری‌ها قابل حمل نوشته شده‌اند اما تاخیرهای واقعی MySQL اندازه‌گیری نشده است (COMPATIBILITY-MATRIX).
- **هستهٔ چندسایتی (Multisite):** تست واقعی نشده؛ گیت ورودی وجود دارد اما ادعای سازگاری نداریم.
- **مرورگر Safari/فایرفاکس:** E2E فقط با Chromium انجام شد.
- **PHP 7.4/8.0–8.2:** فقط PHP 8.3 آزموده شد (ماتریس).

## ۸. اشکالات کشف و اصلاح‌شده در طول تست (شفافیت)

1. off-by-one در فرمول اولیهٔ تبدیل جلالی (۳٬۶۸۷ شکست رفت‌وبرگشت در دامنهٔ ۱۳۷۰–۱۴۲۰) → پورت دقیق الگوریتم مرجع؛ صفر خطا.
2. `memory_peak()` protected → گام ووکامرس failed؛ عمومی شد.
3. retention با `LIMIT x, MAX` روی SQLite ناسازگار → بازنویسی قابل حمل.
4. کامپایلر MO با layout نامعتبر → بازنویسی استاندارد؛ تأیید بارگذاری en_US.
5. ورود تعاملی مرورگر در سرور تک‌رشته‌ای کند بود → تزریق کوکی auth از سرور برای E2E (ادمین واقعی، بدون تغییر رفتار افزونه).
