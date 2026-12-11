# بازبینی امنیت — wp-doctor-toolkit (R004)

به‌روزرسانی R004 (2026-12-11). مدل تهدید: `THREAT-MODEL.md` · سیاست پاک‌سازی:
`redaction-policy.md` · جریان داده: `PRIVACY-DATA-FLOW.md` · شواهد خام:
`evidence/security/`.

## نتیجهٔ مجموعهٔ امنیتی: ۳۸/۳۸ سبز (روی وردپرس 6.8.3 واقعی)

پوشش S1–S12: XSS در تنظیمات، SQLi (کست/prepare + بقای جدول)، CSRF/nonce،
IDOR (حذف snapshot توسط viewer)، privilege escalation (نقش viewer و
subscriber)، mass-assignment (فیلد ناشناس رد)، **CSV Formula Injection روی
خروجی واقعی export با ۷ بردار (=، +، -، @، TAB، CR، فاصله-ابتدایی)**،
redaction، **شکار نشت secret از کل جریان اسکن → دیتابیس/REST/CSV**، سیاست
سرکوب (دامنه/انقضا/unsuppress)، خروجی مهمان (401/403).

## اصلاحات امنیتی R004 نسبت به بازبینی مستقل

1. **WPD-SEC-001 (VERIFIED):** بازطراحی Redactor — ۴۱ تست واحد شامل
   leak-hunt با fixture ردیابی‌شده؛ قبل: نشت Authorization کوتاه و IPv6 فشرده
   (شواهد قبل/بعد در `evidence/regression/before-after-results.txt`)؛ بعد: پاک.
   تضمین ساختاری کلیدهای حساس آرایه + fail-safe PCRE.
2. **WPD-SEC-002 (VERIFIED):** الگوریتم tail — قبل: `["line-1","line-2"]`
   برای مرجع ۴خطی بازبین؛ بعد: `["line-3","line-4"]` + پوشش CRLF/newline
   پایانی/مرز chunk/فایل حجیم/encoding نامعتبر.
3. **WPD-SEC-003 (VERIFIED):** مسیر لاگ — رد wrapper/NUL/نام حساس/سymlink والد؛
   هویت فایل پس از fopen. TOCTOU ادعای حذف کامل نمی‌شود (کاهش‌یافته/مستند).
4. **WPD-SEC-004 (VERIFIED):** CSV پس از trim + سقف reason سرکوب + گاردهای REST.

## مسائل باز امنیتی با شدت بالا/بحرانی

هیچ مورد شناخته‌شده‌ای وجود ندارد؛ محدودیت‌های honest در THREAT-MODEL و
KNOWN-LIMITATIONS ثبت شده‌اند (از جمله: PII عمومی در متن آزاد = دفاع معماری
نه regex؛ IDOR سطح اسکن = site-scoped by design با مستندسازی صریح).
