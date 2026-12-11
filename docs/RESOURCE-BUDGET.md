# RESOURCE-BUDGET — بودجهٔ تجمعی منابع (R004)

## فلسفه

هدف محصول: اجرای امن روی هاست اشتراکی بدون Redis/VPS. سقف‌ها «تجمعی» در سطح
کل اسکن اعمال می‌شوند، نه صرفاً هر Collector.

## سقف‌ها (پیش‌فرض پروفایل ۱۲۸MiB)

| منبع | سقف | محل اعمال |
| --- | --- | --- |
| زمان کل گام‌های یک اسکن | ۱۲۰ ثانیه | ResourceBudget + persisted در `scans.budget_used_json` |
| حافظهٔ آزاد پیش از گام سنگین | ۱۶ MiB | `ResourceBudget::memory_headroom_bytes()` |
| پرس‌وجوهای بازرس دیتابیس | ۳۰۰ در هر اجرا | `DatabaseCollector::QUERY_BUDGET` |
| ردیف‌های خوانده‌شدهٔ دیتابیس | ۶۰٬۰۰۰ در هر اجرا | `DatabaseCollector::ROW_BUDGET` |
| بایت خوانده‌شدهٔ هر فایل لاگ | ۸ MiB | `LogPathValidator::MAX_FILE_SIZE` |
| **مجموع** I/O لاگ یک اسکن | ۱۶ MiB | `EnvironmentCollector::log_analysis()` |
| طول هر خط لاگ خروجی | ۸ KB | `LogPathValidator::MAX_LINE_BYTES` |
| نمونه‌های query کند | ۱۵ | `QueryProfiler::MAX_SAMPLES` |
| زمان هر Collector | ۱۰–۱۸ ثانیه (per-collector) | `BaseCollector::time_budget()` + `has_time_budget()` |

## رفتار در نزدیکی سقف

۱. گام سنگین جدید **اجرا نمی‌شود** و با status=skipped و note «بودجه: …» ثبت می‌شود.
۲. گام‌های سبک ادامه می‌یابند (partial نه failed).
۳. در نهایی‌سازی، وجود skip-بودجه ⇒ وضعیت اسکن `partial` با reason صریح.
۴. داده‌های قبلی هرگز حذف نمی‌شوند.

## شواهد اندازه‌گیری‌شده (SQLite compat، WP 6.8.3، PHP 8.4)

| سناریو | wall | peak mem | نتیجه |
| --- | --- | --- | --- |
| اسکن دیتابیس ۱٬۱۵۴ گزینه | ۲۸ms | 48.1MiB | completed |
| اسکن دیتابیس ۱۰٬۱۵۶ گزینه | ۶۴ms | 54.1MiB | completed |
| اسکن دیتابیس ۵۰٬۰۰۰ گزینه (استرس) | ۱۹۸ms | 74.6MiB | completed + measurement_complete=true |
| اسکن کامل ۵ ماژول (با ۵۰k گزینه موجود) | ۲۱۱ms | 74.6MiB | completed |
| لاگ ۸MiB (فقط انتهای مجاز) | ۴۴ms | 48.1MiB | completed |

منبع: `evidence/performance/benchmark-raw.txt` و `benchmark-extra-raw.txt`.

## محدودیت‌های صادقانه

- PHP جلوگیری «قطعی» از OOM را ممکن نمی‌کند؛ این کنترل‌ها احتمال برخورد با
  سقف حافظه را به‌شدت کاهش می‌دهند اما ادعای حذف کامل OIM/OOM نداریم.
- اگر `memory_limit = -1` باشد کنترل headroom غیرفعال می‌شود (نامشخص گزارش می‌شود).
- سهم CPU قابل اندازه‌گیری قابل‌حمل نیست؛ فقط wall-clock ثبت می‌شود.
