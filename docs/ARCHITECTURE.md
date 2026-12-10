# معماری — wp-doctor-toolkit

## ۱. نمای کلی

افزونهٔ مستقل با namespace یکتای `WpDoctor` و بارگذار PSR-4 سبک (`src/Autoload.php`) — بدون Composer در هاست مشتری. bootstrap فایل ورودی، الزامات را بررسی می‌کند و در ناسازگاری فقط یک notice فارسی نمایش می‌دهد (بدون fatal).

```
wp-doctor-toolkit.php   ← ورودی + requirements check (PHP 7.4+/WP 6.0+) + activation/deactivation hooks
uninstall.php           ← حذف داده فقط با گزینهٔ صریح
src/
  Autoload.php          ← PSR-4 سبک برای WpDoctor\
  Bootstrap.php         ← سیم‌کشی: منو/دارایی/REST/cron/textdomain/نمونه‌گیری opt-in
  Domain/               ← قراردادهای خالص: Evidence, Finding, Scope, CollectorInterface
  Application/          ← ScanCoordinator (اجرای مرحله‌ای، lease، لغو، بازیابی)، RuleEngine
  Collectors/           ← ۵ بازرس: Environment, Database, PluginsThemes, Cron, WooCommerce (+ BaseCollector)
  Rules/                ← ۷ قاعدهٔ نسخه‌دار + RuleRegistry
  Infrastructure/       ← Migrations، ۴ مخزن (Scans/Evidence/Findings/Snapshots)، SettingsRepository
  Security/             ← Capabilities, Guard, Redactor, SqlFingerprint, LogPathValidator
  Localization/         ← JalaliDate (الگوریتم مرجع jalaali)، PersianNumbers
  Admin/                ← Menu, Assets, Ui, RestController, Pages/*
templates/admin/        ← ۷ قالب PHP (escaping کامل)
assets/                 ← CSS (design tokens، RTL) + JS (vanilla) + فونت محلی وزیرمتن (OFL)
languages/              ← POT + fa_IR.po/mo + en_US.po/mo
tests/                  ← Unit (PHPUnit) + Integration/Security (wp eval-file) + شواهد خام
scripts/                ← i18n.php, po2mo.php, benchmark.sh
docs/                   ← همین مستندات
```

لایه‌ها: Domain (بدون وابستگی به وردپرس — قابل تست خالص) / Application / Infrastructure / Admin / Security / Localization. God class وجود ندارد؛ بزرگ‌ترین کلاس (ScanCoordinator ~۲۸۰ خط) فقط هماهنگی می‌کند.

## ۲. تصمیم‌های معماری کلیدی (ADR فشرده)

| # | تصمیم | دلیل |
|---|---|---|
| ADR-1 | اجرای اسکن **مرحله‌به‌مرحله** (هر گام = یک درخواست HTTP مدیریت‌شده از طریق REST) | هاست اشتراکی timeout دارد؛ هیچ پردازش طولانی در یک درخواست اجرا نمی‌شود؛ لغو امن بین گام‌ها؛ بازیابی با lease آسان |
| ADR-2 | زبان مبدأ رشته‌ها **فارسی** است؛ رشته‌های سطح PHP با `__()` ترجمه‌پذیرند (POT + en_US) | بازار اول فارسی است؛ ترجمهٔ انگلیسی برای رشته‌های PHP فراهم است؛ متن HTML قالب‌ها فارسی‌اند (محدودیت شناخته‌شده در KNOWN-LIMITATIONS) |
| ADR-3 | تقویم جلالی با **پورت دقیق الگوریتم مرجع jalaali** (چرخهٔ ۳۳ ساله با breaks) | الگوریتم‌های فرمولی از حافظه یک off-by-one داشتند (مستند در TEST-REPORT)؛ پورت مرجع با ۴۰٬۵۴۲ رفت‌وبرگشت روزانه ۱۳۴۰–۱۴۵۰ صفر خطا دارد |
| ADR-4 | اندازه‌گیری حجم autoload با **پیمایش دسته‌ای bounded** (۵۰۰ ردیف، سقف زمان) نه `SUM()` روی کل جدول | بودجهٔ زمان تضمین می‌شود؛ عدد «تقریبی» با coverage صریح؛ اگر ناقص بماند lower-bound با طبقه‌بندی probable گزارش می‌شود |
| ADR-5 | نمونه‌گیری کوئری فقط برای **درخواست مدیریتی خود ابزار** (`wpdt_sample` + nonce + opt-in) | SAVEQUERIES سراسری/دائمی ممنون است؛ نمونه فقط درخواست خود افزونه را می‌پوشاند و محدودیت آن صریحاً اعلام می‌شود |
| ADR-6 | redaction **دو لایه**: در بازرس‌ها + تضمین نهایی در EvidenceStore هنگام ذخیره | حتی اگر بازرسی فراموش کند، شواهد هرگز خام ذخیره نمی‌شوند |
| ADR-7 | جداول اختصاصی با dbDelta و migration نسخه‌دار؛ حذف فقط در uninstall با گزینهٔ صریح | حفظ داده در ارتقا/غیرفعال‌سازی؛ سیاست دادهٔ مستند در DATABASE-SCHEMA |
| ADR-8 | REST به‌جای admin-ajax | permission callback استاندارد، nonce استاندارد، JSON، تست‌پذیری با `rest_do_request` |
| ADR-9 | بدون وابستگی Composer/NPM در هاست؛ ابزار build فقط برای توسعه | نصب در هاست اشتراکی با آپلود ZIP کار می‌کند |

## ۳. جریان اسکن (Sequence)

```
مرورگر                REST (wp-doctor-toolkit/v1)        ScanCoordinator                Collectorها
   │ POST /scans ───────────►│  (cap wpdt_run_scan + nonce + rate limit 12/h)
   │                          │  probe قابلیت‌ها ──► ایجاد رکورد scan (queued) + steps_json
   │ ◄── scan_id ────────────│
   │ POST /scans/{id}/step ─►│  acquire_lease (TTL 90s)
   │                          │  اجرای collector بعدی (budget زمان/حجم) ──► فقط خواندن
   │                          │  ذخیرهٔ Evidence (redact تضمینی) ──► گام done
   │ ◄── progress/message ───│  release_lease
   │  (تکرار تا done)        │  پس از آخرین گام: RuleEngine روی شواهد → Findings → status=completed/partial
   │ GET /scans/{id}/findings|/evidence|/report|/export
```

- **لغو**: کاربر `cancel_requested=1` ثبت می‌کند؛ coordinator بین گام‌ها می‌ایستد (گام در حال اجرا برای یکپارچگی داده به پایان می‌رسد؛ جمعاً چند ثانیه).
- **بازیابی**: وظیفهٔ روزانه و اجرای گام، اسکن‌های با lease منقضی را failed با reason ثبت می‌کنند.
- **نبود یک collector**: probe آن را حذف می‌کند؛ بقیه اجرا می‌شوند (اگر گامی خطا بخورد → status=partial با reason؛ سایر گام‌ها ادامه می‌یابند).

## ۴. جریان شواهد → یافته

```
Collector (فقط خواندن، بودجه‌دار)
   └─ Evidence (منبع/روش/اندازه‌گیری redact‌شده/نمونه‌گیری/تازگی/وضعیت)
        └─ EvidenceStore.save() → redaction نهایی → جدول wpdt_evidence
RuleEngine.evaluate_all(shahadat, settings)
   ├─ برای هر قاعده: try/catch (خطای یک قاعده ⇒ یافتهٔ «خطای داخلی» برای همان قاعده، ادامهٔ بقیه)
   ├─ dedup با dedup_key
   ├─ اعمال registry سرکوب FP (rule_id+dedup_key → suppressed با دلیل/تاریخ)
   └─ مرتب‌سازی بر اساس شدت سپس اطمینان
FindingsRepository → wpdt_findings → UI/گزارش/خروجی
```

## ۵. تصمیم‌های فارسی‌محور

- RTL در همه‌جا با CSS Logical Properties (`margin-block-end`، `border-inline-start` و…)؛ عناصر دوزبانه (SQL، مسیر، fingerprint) با `dir="ltr"`.
- فونت وزیرمتن به‌صورت محلی (OFL) — بدون Google Fonts/CDN.
- تاریخ: نمایش شمسی از UTC با timezone سایت؛ تاریخ تقویمی صرف هرگز با timestamp جابه‌جا نمی‌شود؛ تست مرز اسفند/فروردین کبیسه و نیمه‌شب تحویل سال.
- اعداد: ورودی فارسی/عربی نرمال؛ نمایش قابل تنظیم؛ شناسه‌ها بدون حذف صفر ابتدایی؛ تبدیل ریال/تومان با رشتهٔ رقم (بدون float، خطای صریح در عدم مضرب‌بودن).
- واحد پول نمایش: برای ووکامرس از واحد واقعی سفارش؛ هیچ جمع‌زنی بین ارزها بدون سیاست مستند (در P0 اصلاً جمع‌زنی مالی وجود ندارد).

## ۶. بارگذاری سبک

Bootstrap فقط قلاب‌ها را ثبت می‌کند؛ در صفحات عمومی هیچ assetی enqueue نمی‌شود (شرط `strpos($hook, 'wp-doctor-toolkit')`)؛ نمونه‌گیری کوئری فقط در درخواست `wpdt_sample` با nonce فعال می‌شود. اندازه‌گیری‌ها در PERFORMANCE-REPORT.
