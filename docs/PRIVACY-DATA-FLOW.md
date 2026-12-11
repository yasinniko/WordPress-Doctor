# PRIVACY-DATA-FLOW — جریان داده و حریم خصوصی (R004)

## اصل معماری

«اندازه‌گیری ساختاریافتهٔ allowlist مقدم بر ذخیرهٔ متن آزاد است.» هر متنی که
ذخیره می‌شود ابتدا از `Redactor` عبور می‌کند؛ اگر پاک‌سازی قابل اتکا نباشد،
متن خام ذخیره نمی‌شود (`<redaction-failed>`).

## مسیرهای داده و پاک‌سازی

| مسیر | گارد | شواهد |
| --- | --- | --- |
| Collector → EvidenceStore | `Redactor::array_walk` روی measurements/sampling + `Redactor::text` روی error — در لایهٔ ذخیره، حتی اگر collector فراموش کند | S10 امنیتی: secret fixture در جدول شواهد یافت نشد |
| EvidenceStore → REST findings | همان دادهٔ پاک‌شده | S10: پاسخ REST بدون secret |
| EvidenceStore → خروجی CSV | redaction + گارد Formula Injection | S9 + S10 |
| Exception پیام‌ها | `Redactor::sample` هنگام ثبت در steps/log | کد ScanCoordinator |
| SQL نمونه‌برداری | فقط fingerprint امن (`SqlFingerprint::safe`)؛ رد اگر literal ناقص بماند | S10 + integration بخش ۱۹ |
| مسیرهای فایل در گزارش | `Redactor::redact_path` (نسبی داخل ABSPATH؛ خارج از ریشه `<path>`؛ نام فایل حساس هرگز) | unit + integration بخش ۷ |
| تنظیمات (برند/یادداشت) | `sanitize_text_field` | S1 امنیتی |
| سرکوب FP | reason با `substr` سقف ۱۰۰۰ کاراکتر | کد FindingsRepository |

## داده‌ای که هرگز جمع‌آوری/ذخیره نمی‌شود

- `option_value` (فقط LENGTH و نام گزینه).
- payload هرزگار Action Scheduler.
- محتوای سفارش/مشتری ووکامرس (فقط وضعیت پیکربندی صفحات checkout/cart).
- هرگونه تماس خارجی: افزونه هیچ درخواست خروجی ندارد (بدون CDN/تلمتری).
- فایل‌های پیکربندی/کلید (blocklist نام فایل + allowlist مدیر).

## داده‌های حذف‌شونده توسط کاربر

- retention خودکار (سقف تعداد/روز + دستهٔ ≤۲۰۰ ردیف در هر اجرا).
- حذف snapshot با گارد مجوز.
- uninstall.php: حذف داده فقط با انتخاب صریح مدیر.

## شکار نشت (روش آزمون)

در هر اجرای مجموعهٔ امنیتی، یک secret مصنوعی با شناسهٔ ردیابی
(`WPDSEC-E2E-LeakMe-…`) از کل جریان عبور داده می‌شود و در:
۱) جدول شواهد، ۲) جدول یافته‌ها، ۳) پاسخ REST، ۴) خروجی CSV —
جست‌وجو می‌شود. نبود آن‌جا شرط PASS است (S10).

## محدودیت‌ها

- PII عمومی (نام/آدرس مشتری) در متن آزاد با regex قابل تشخیص قطعی نیست؛ لایهٔ
  دفاع، «عدم جمع‌آوری» در معماری است نه پاک‌سازی متنی.
- Redactionِ چندلایه است ولی هیچ سیاستی ۱۰۰٪ نیست؛ سیاست کامل در `redaction-policy.md`.
