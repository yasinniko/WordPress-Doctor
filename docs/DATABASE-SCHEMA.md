# طرح دیتابیس — wp-doctor-toolkit

## ۱. جداول اختصاصی (با prefix وردپرس، charset از `$wpdb->get_charset_collate()`)

### `wp_wpdt_scans` — سابقهٔ اسکن‌ها
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT UNSIGNED PK | شناسهٔ اسکن |
| created_at_gmt | DATETIME | زمان ایجاد (UTC) |
| status | VARCHAR(20) | queued/running/completed/partial/failed/cancelled |
| reason | VARCHAR(255) | دلیل وضعیت (مثلاً «۱ بخش با خطا مواجه شد») |
| scope_json | LONGTEXT | نمای JSON دامنهٔ اسکن |
| steps_json | LONGTEXT | وضعیت گام‌ها [{id,status,note}] |
| current_step / total_steps | TINYINT UNSIGNED | پیشرفت |
| lease_owner / lease_expires_gmt | VARCHAR(64)/DATETIME | lease اجرای گام (TTL ۹۰ ثانیه) |
| cancel_requested | TINYINT(1) | درخواست لغو امن |
| completed_at_gmt | DATETIME | زمان پایان |
| requested_by | BIGINT UNSIGNED | کاربر آغازگر |
| wp_version / php_version | VARCHAR(32) | محیط ثبت‌شده |
| peak_memory_bytes | BIGINT UNSIGNED | حافظهٔ پیک گام‌ها |

ایندکس: `status`, `created_at_gmt`.

### `wp_wpdt_evidence` — شواهد redact‌شده
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT UNSIGNED PK | ارجاع با قالب `ev-<id>` |
| scan_id | BIGINT UNSIGNED (idx) | — |
| source | VARCHAR(40) | environment/database/plugins_themes/cron/woocommerce |
| collector_version | VARCHAR(32) | نسخهٔ بازرس تولیدکننده |
| captured_at_gmt | DATETIME | — |
| status | VARCHAR(20) | ok/unknown/error/insufficient/skipped |
| data_json | LONGTEXT | قرارداد کامل Evidence (لایهٔ دوم redaction هنگام ذخیره) |

### `wp_wpdt_findings` — یافته‌ها
| ستون | نوع | توضیح |
|---|---|---|
| id | BIGINT UNSIGNED PK | برای عملیات سرکوب FP |
| scan_id | BIGINT UNSIGNED (idx) | — |
| rule_id / rule_version | VARCHAR(40)/(32) | قاعدهٔ مولد |
| severity | VARCHAR(12) | critical/high/medium/low/info |
| classification | VARCHAR(32) | confirmed/probable/informational/insufficient_evidence |
| dedup_key | VARCHAR(191) (idx) | یکسان‌سازی برای سرکوب FP |
| status | VARCHAR(12) | active/suppressed |
| suppressed_reason / suppressed_at_gmt | TEXT/DATETIME | دلیل و زمان سرکوب FP |
| created_at_gmt | DATETIME | — |
| data_json | LONGTEXT | کل قرارداد Finding |

### `wp_wpdt_snapshots` — تصاویر لحظه‌ای
| ستون | نوع |
|---|---|
| id, scan_id (idx), label, workload_note, created_at_gmt (idx), metrics_json | — |

ایندکس‌ها: scan_id، created_at.

## ۲. گزینه‌ها (options API)

| گزینه | محتوا |
|---|---|
| `wpdt_db_version` | نسخهٔ migration فعلی |
| `wpdt_settings` | تنظیمات اعتبارسنجی‌شده (آستانه‌ها، allowlist لاگ، retention، نمایش، برند) |
| `wpdt_wizard_done` | پرش از wizard |
| `wpdt_internal_log` | لاگ داخلی محدود (سقف ۵۰۰ ردیف، بدون دادهٔ حساس) |
| `wpdt_fp_registry` | رجیستری سرکوب FP (rule_id+dedup_key ⇒ دلیل/تاریخ) |

transients: `wpdt_rl_*` (نرخ‌گذاری)، `wpdt_maintenance_lock` (قفل وظیفهٔ روزانه).

## ۳. سیاست داده

- **ساخت:** dbDelta نسخه‌دار؛ فقط در فعال‌سازی (و بار اول)؛ idempotent.
- **ارتقا:** افزودن migration در `Migrations::run()` بر اساس نسخهٔ قبلی؛ داده همیشه حفظ می‌شود (تست‌شده در Integration §13).
- **غیرفعال‌سازی:** هیچ داده‌ای حذف نمی‌شود؛ فقط زمان‌بندی cron پاک می‌شود.
- **حذف کامل:** فقط در `uninstall.php` و **تنها با** `wpdt_settings.delete_data_on_uninstall=1`؛ در غیر این صورت همهٔ جداول/گزینه‌ها باقی می‌مانند.
- **نگهداری روزانه:** `wpdt_daily_maintenance` (WP-Cron) → پاک‌سازی retention (کف ۵/سقف ۵۰۰ اسکن، ۷ تا ۳۶۵۰ روز) با دستهٔ حداکثر ۲۰۰ ردیف + بازیابی اسکن‌های stale؛ قفل transient برای idempotency.
- **دادهٔ حساس:** در شواهد/یافته‌ها فقط مقدار redact‌شده ذخیره می‌شود (Redactor در EvidenceStore تضمینی است). مقدار گزینه‌های حجیم دیتابیس هرگز خوانده نمی‌شود؛ فقط نام و طول.
- **دسترسی SQL:** همهٔ پرس‌وجوها از طریق `$wpdb->prepare` یا کوئری‌های ثابت-پارامتر؛ هیچ SQL دلخواهی از ورودی کاربر پذیرفته نمی‌شود؛ هیچ EXPLAIN روی query تغییردهنده و هیچ تغییر schema هسته انجام نمی‌شود.
