# چک‌لیست انتشار — wp-doctor-toolkit 1.0.0-rc.1

وضعیت هر مورد: PASS / FAIL / PARTIAL / NOT TESTED / BLOCKED — شواهد ارجاع‌شده.

## ۱. کد و ساختار
- [x] PASS — ساختار کامل: entrypoint، uninstall.php، readme.txt، README/CHANGELOG/SECURITY/LICENSE، src/، assets/، templates/، languages/، tests/، docs/، scripts/
- [x] PASS — lint PHP همهٔ فایل‌ها بدون خطا (php -l روی ۳۸ فایل)
- [x] PASS — namespace یکتا WpDoctor + PSR-4 سبک؛ بدون God class
- [x] PASS — بدون وابستگی Composer/NPM در زمان اجرا

## ۲. الزامات فارسی/RTL/شمسی
- [x] PASS — منوها/پیام‌ها/فرم‌ها/گزارش‌ها فارسی طبیعی
- [x] PASS — RTL واقعی با CSS Logical Properties؛ عناصر دوزبانه dir=ltr
- [x] PASS — فونت محلی وزیرمتن (OFL)؛ بدون CDN
- [x] PASS — تاریخ شمسی: ۴۰٬۵۴۲ رفت‌وبرگشت روزانه ۱۳۴۰–۱۴۵۰ صفر خطا + مرزهای کبیسه/اسفند/فروردین/نیمه‌شب تحویل
- [x] PASS — اعداد فارسی/عربی نرمال؛ حفظ صفر ابتدایی؛ ارقام نمایشی قابل تنظیم
- [x] PASS — تبدیل ریال/تومان با رشتهٔ رقم بدون float و خطای صریح
- [x] PARTIAL — ترجمهٔ en برای رشته‌های PHP آماده و بارگذاری‌شده؛ متن HTML قالب‌ها فارسی مبدأ (KNOWN-LIMITATIONS §1)
- [x] PASS — موبایل (۳۹۰px) بررسی شد (اسکرین‌شات ۰۹/۱۰)؛ WCAG کامل ادعا نمی‌شود

## ۳. عملکرد P0
- [x] PASS — داشبورد/wizard/probe/اسکن دستی با scope/progress واقعی/لغو امن
- [x] PASS — بازرس محیط و PHP (با unknown صریح)؛ تحلیل لاگ opt-in/allowlist/traversal/symlink/سقف
- [x] PASS — بازرس دیتابیس (autoload آگاه از yes/on/auto؛ حجم تقریبی bounded؛ گزینه حجیم بدون مقدار؛ sampling opt-in)
- [x] PASS — بازرس افزونه/قالب (بدون CVE/feed آنلاین؛ تداخل=فرضیه)
- [x] PASS — بازرس کرون/AS (بدون اجرای job)
- [x] PASS — بازرس ووکامرس اختیاری (نسخه/HPOS/صفحات؛ بی‌خطا بدون ووکامرس)
- [x] PASS — موتور قواعد: ۷ قاعده + قرارداد کامل Evidence/Finding + dedup + FP suppression + آستانه در بازهٔ امن
- [x] PASS — snapshot/مقایسه با هشدار workload؛ گزارش چاپی؛ CSV/JSON redact؛ retention؛ برند؛ تفکیک دسترسی

## ۴. امنیت/مجوز
- [x] PASS — جدول نقش/قابلیت + permission callback همهٔ endpointها + nonce
- [x] PASS — آزمون XSS/SQLi/CSRF/IDOR/priv-escalation/mass-assignment/rate-limit/traversal/symlink/CSV-injection (۲۰/۲۰)
- [x] PASS — redaction دو لایه + سیاست مستند + نمونهٔ خام بدون secret
- [x] PASS — بدون telemetry/تماس خارجی/ذخیرهٔ secret

## ۵. حفظ داده
- [x] PASS — migration نسخه‌دار؛ حفظ داده در deactivate/reactivate (Integration §13)
- [x] PASS — uninstall فقط با گزینهٔ صریح
- [x] PASS — retention روزانه دسته‌ای با کف/سقف

## ۶. کارایی
- [x] PASS — سربار idle در نویز (<+۵٪)؛ asset صفر روی صفحات عمومی
- [x] PASS — اسکن روی ۱k/۱۰k گزینه؛ لاگ ۸MB؛ حافظهٔ افزوده ≈+۴MiB

## ۷. سازگاری و نصب
- [x] PASS — نصب ZIP روی وردپرس تازهٔ فارسی بدون fatal؛ جداول ساخته شد؛ ماژول ووکامرس با/بدون WC
- [x] PASS — گزارش خالی واقعی در نصب تازه
- [ ] NOT TESTED — PHP 7.4–8.2، وردپرس ۶.۰–۶.۷، MySQL/MariaDB، Multisite، ووکامرس غیر از 9.8.5

## ۸. E2E
- [x] PASS — اسکن تعاملی کامل از مرورگر (پیشرفت واقعی تا ۱۰۰٪، بدون خطای کنسول)
- [x] PASS — ۱۰ اسکرین‌شات واقعی (داشبورد/اسکن/یافته/شواهد/snapshot/گزارش/تنظیمات/اسکن‌اجرا/موبایل×۲)

## ۹. بسته‌بندی
- [x] PASS — ZIP استاندارد نصب (پوشهٔ ریشهٔ slug)
- [x] PASS — source archive (tar.gz)
- [x] PASS — SHA256SUMS برای همهٔ artifacts
- [x] PASS — rule-catalog.md + redaction-policy.md + نمونهٔ raw findings + benchmark خام

## ۱۰. گیت‌های مانع انتشار

- [x] بدون Critical/High حل‌نشده — (یادداشت: بازبینی مستقل بیرونی هنوز انجام نشده؛ الزام فرایند)
- [x] بدون فساد/ازدست‌رفت داده، شکست نصب، دسترسی غیرمجاز
- [x] تست‌های حیاتی موجود و PASS (ماتریس: TEST-REPORT §1)

## نتیجه

**وضعیت پیشنهادی: RELEASE CANDIDATE READY FOR INDEPENDENT REVIEW** (مشروط به بازبینی مستقل طبق فرایند محصول) — موارد NOT TESTED در §7 پیش از انتشار عمومی باید آزموده شوند.
