# Changelog — wp-doctor-toolkit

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
