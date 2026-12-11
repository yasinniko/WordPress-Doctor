# SCAN-STATE-MACHINE — ماشین وضعیت اسکن (R004)

## وضعیت‌ها

`queued` → `running` → `completed | partial | failed | cancelled`

## گذارهای مجاز

```
queued  → running, failed, cancelled
running → running (ادامه), completed, partial, failed, cancelled
completed | partial | failed | cancelled → (پایانی؛ فقط retention حذف می‌کند)
```

هر گذار نامعتبر در `ScansRepository::set_status_cas` رد و در لاگ داخلی ثبت
می‌شود. هر گذار معتبر دارای `status_changed_at_gmt` است؛ گذارهای پایانی
`completed_at_gmt` و آزادسازی lease را ثبت می‌کنند.

## اجزای هم‌زمانی

| سازوکار | پیاده‌سازی | تضمین |
| --- | --- | --- |
| ایجاد اتمیک اسکن | `INSERT..SELECT..WHERE NOT EXISTS (اسکن فعال)` | دو اسکن فعال هم‌زمان غیرممکن (MySQL و SQLite) |
| Lease | ستون‌های `lease_owner/lease_expires_gmt` (TTL=90s) + acquire شرطی | فقط یک worker روی هر گام |
| Fencing token | `fence_token` با هر acquire زیاد می‌شود؛ `save_steps` فقط با مالکیت lease | worker منقضی‌شده دیگر نمی‌نویسد (`WpdtLeaseLostException`) |
| Heartbeat | transient با TTL هم‌اندازهٔ lease | تشخیص «بین گام‌ها سالم» در برابر stale |
| CAS گذار وضعیت | `set_status_cas(from=[...])` | نهایی‌سازی دوباره غیرممکن |
| Idempotency گام | گام running رهاشده با حذف شواهد ناقص worker مرده دوباره اجرا می‌شود | crash وسط گام ⇒ بدون شاهد تکراری |
| Idempotency نهایی | `FindingsRepository::save_all` جایگزین‌کننده | retry ⇒ بدون یافتهٔ تکراری |
| Cancel | فلگ `cancel_requested` بین گام‌ها و پیش از نهایی‌سازی اعمال می‌شود | لغو امن |

## بازیابی stale

`find_stale_running` + `recover_stale`: اسکن فعال با lease منقضی یا بدون
heartbeat بیش از TTL ⇒ CAS به `failed` با reason «lease منقضی».

## شواهد

integration (بخش‌های ۱۵–۲۰): اسکن همزمان رد شد، لغو امن، بازیابی stale به
failed، گذار نامعتبر رد شد، نهایی‌سازی idempotent، بازیابی crash، بودجه ⇒ partial.

## محدودیت

آزمون «چند پردازش/درخواست HTTP موازی واقعی» در این محیط انجام نشد؛ رفتار
هم‌زمانی با تست‌های ترتیبیِ شبیه‌سازی‌شدهٔ گذارها + سازوکارهای سطح دیتابیس
(atomic/CAS/fencing) پوشش داده شد. ارجاع: REMEDIATION-MATRIX (CORE-002 PARTIAL).
