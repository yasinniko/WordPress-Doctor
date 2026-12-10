# Binary Assets — چرا فایل‌های باینری در ریپو نیستند؟

> **TL;DR (فارسی):** این ریپو از طریق کانال متنیِ API گیت‌هاب ایمپورت شده است؛ آن کانال فقط محتوای متنی را منتقل می‌کند. ۱۶ فایل باینری (فونت‌ها، کاتالوگ‌های `.mo` و اسکرین‌شات‌های QA) با اسکریپت زیر و با تأیید SHA-256 بازیابی می‌شوند. **ZIP رسمی رهایی، آرتیفکت نصبِ کانونی باقی می‌ماند و از ابتدا همه‌چیز را دارد.**

The initial source import for this repository was performed through a
text-only GitHub API channel. That channel cannot carry arbitrary binary
bytes, so 16 binary assets are intentionally absent from the git tree. This
document lists them and provides a verified restore path.

## What is missing

| Group | Files | Notes |
| --- | --- | --- |
| `assets/fonts/*.woff2` | Vazirmatn Regular / Medium / SemiBold / Bold (4 files) | Local Vazirmatn fonts (SIL OFL 1.1, see `assets/fonts/Vazirmatn-OFL-LICENSE.txt`). No CDN is used at any time. |
| `languages/*.mo` | `wp-doctor-toolkit-fa_IR.mo`, `wp-doctor-toolkit-en_US.mo` | Compiled gettext catalogs. |
| `tests/evidence/screenshots/*.png` | `01-dashboard.png` … `10-report-mobile.png` (10 files) | QA evidence screenshots referenced by `docs/TEST-REPORT.md`. |

Runtime impact while they are absent: the admin UI degrades gracefully to the
next font in the CSS stack (`font-display: swap` in
`assets/fonts/vazirmatn.css`); translation catalogs can be recompiled from the
committed `.po`/`.pot` sources (see below). Screenshots are evidence only and
do not affect plugin operation.

## Restore (recommended)

```bash
# complete set (fonts + .mo + screenshots) from the source tarball:
bash scripts/restore-binaries.sh /path/to/wp-doctor-toolkit-1.0.0-rc.1-source.tar.gz

# or pass both artifacts (ZIP first — screenshots are not in the ZIP):
bash scripts/restore-binaries.sh /path/to/wp-doctor-toolkit-1.0.0-rc.1.zip /path/to/wp-doctor-toolkit-1.0.0-rc.1-source.tar.gz
```

The script tries each provided artifact in order, refuses to write anything
whose SHA-256 does not match the pinned manifest, and exits non-zero on any
missing or corrupted asset. Note that the installable plugin ZIP ships only
the 6 runtime binaries (4 fonts + 2 `.mo`); the 10 QA
screenshots live in the `tests/evidence` tree of the source tarball.

## Alternatives

- **Manual copy:** extract either artifact and copy the 16 files to the same
  paths in the working tree.
- **Recompile `.mo` only:** `php scripts/po2mo.php languages/wp-doctor-toolkit-fa_IR.po languages/wp-doctor-toolkit-fa_IR.mo` (same for `en_US`).

## Integrity

`SHA256SUMS.txt` at the repository root pins the SHA-256 of the release
artifacts (`wp-doctor-toolkit-1.0.0-rc.1.zip`, the source tarball and the
Persian technical report PDF). The per-asset SHA-256 pins live inside
`scripts/restore-binaries.sh`.

## Canonical artifact

The installable, sellable artifact of `وردپرس‌پزشک` (WPD-1405) v1.0.0-rc.1
remains the release ZIP `wp-doctor-toolkit-1.0.0-rc.1.zip`, which bundles
everything — including all binary assets listed above.
