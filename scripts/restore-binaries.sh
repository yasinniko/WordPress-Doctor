#!/usr/bin/env bash
#
# restore-binaries.sh — وردپرس‌پزشک (WPD-1405)
#
# Restores the binary assets that could not be committed through the
# text-only GitHub push channel used for the initial source import.
# Each asset is extracted from the official release artifacts and verified
# against a pinned SHA-256 before it is written into the working tree.
#
# Usage:
#   bash scripts/restore-binaries.sh /path/to/wp-doctor-toolkit-1.0.0-rc.1-source.tar.gz
#   bash scripts/restore-binaries.sh /path/to/wp-doctor-toolkit-1.0.0-rc.1.zip /path/to/wp-doctor-toolkit-1.0.0-rc.1-source.tar.gz
#
# Sources:
#   - source tarball (...-source.tar.gz): complete set — all 16 assets
#     (4 woff2 fonts, 2 gettext .mo catalogs, 10 QA screenshots)
#   - installable ZIP (...-rc.1.zip): runtime set — 6 assets (fonts and .mo) only;
#     QA screenshots are not shipped inside the installable plugin ZIP.
#
# Exit codes: 0 = all assets restored and verified, 1 = missing/mismatched.

set -euo pipefail

if [ "$#" -lt 1 ]; then
        echo "usage: bash scripts/restore-binaries.sh <artifact.tar.gz|artifact.zip> [more artifacts...]" >&2
        exit 1
fi

for src in "$@"; do
        if [ ! -f "${src}" ]; then
                echo "not a file: ${src}" >&2
                exit 1
        fi
done

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PREFIX="wp-doctor-toolkit"   # top-level folder inside both artifacts
TMP="$(mktemp)"
trap 'rm -f "${TMP}"' EXIT

SOURCES=("$@")

# extract <relative-path> — pulls the asset bytes into ${TMP} from the first
# artifact that contains it; returns non-zero when no artifact has it.
extract() {
        local rel="$1" member src
        member="${PREFIX}/${rel}"
        for src in "${SOURCES[@]}"; do
                case "${src}" in
                        *.zip)
                                if unzip -p "${src}" "${member}" > "${TMP}" 2>/dev/null && [ -s "${TMP}" ]; then
                                        return 0
                                fi
                                ;;
                        *.tar.gz|*.tgz)
                                if tar -xzOf "${src}" "${member}" > "${TMP}" 2>/dev/null && [ -s "${TMP}" ]; then
                                        return 0
                                fi
                                ;;
                        *)
                                echo "unsupported artifact (need .zip or .tar.gz): ${src}" >&2
                                return 2
                                ;;
                esac
        done
        return 1
}

MANIFEST='assets/fonts/Vazirmatn-Bold.woff2 836fae7d42d83faa249bc00e0099592be98a1fa260d22d82f269b6091e585627
assets/fonts/Vazirmatn-Medium.woff2 3333e31188a2b628db8780ca22fd5aad85bc083ccee9beb8d4d52db18cb98d48
assets/fonts/Vazirmatn-Regular.woff2 e382101336c6eb32cfb31381c027d02d2e0354bad08f6a395d4088beb3db3d91
assets/fonts/Vazirmatn-SemiBold.woff2 6a39a3c25eb18503cad590527b95bb5d4062b889a7ebbd3f01b0488d239e0499
languages/wp-doctor-toolkit-en_US.mo be7312537eff94ecadc44a599afd848d475aa258b1e93f012e18c781064bbf69
languages/wp-doctor-toolkit-fa_IR.mo e6724b6f7b69d8639cab1e004542ba8259dad2d6fe01f086ac5e78982944e706
tests/evidence/screenshots/01-dashboard.png 14e6ce16413ad709f2551261e3b4552a3f36c6e7588caf515c0669c2e76edb7a
tests/evidence/screenshots/02-scan.png 597f35a5528c5c2baaaec6cd47b954f77db82f21ce571f8e8330efe20db8f785
tests/evidence/screenshots/03-findings.png 0325654d4f0f4f5c85ee00e61f190862e858b1a0fb927d4b6f0713d8b025c38c
tests/evidence/screenshots/04-evidence.png 882a9fb68a579a5d25faf0c6656c88aee565df1bbbdd42244e26e95eaeaa862e
tests/evidence/screenshots/05-report.png 63d312ff1878c3cfe0d45be6526eec2f9b8c358fc934f85873d34ca8301137a8
tests/evidence/screenshots/06-snapshots.png 5fde23a065d0012372335b717e98ea8b0886e758c5f26bdd691d62bcb8d4ed4f
tests/evidence/screenshots/07-settings.png 28fac9cee2babcffc64608548941bc6d6faaf4d42d4544bb66de61161856553f
tests/evidence/screenshots/08-scan-running.png 0cbea9519042e839615e3c01b18a4f305182f455b861f2ed2b2a925f27d38d64
tests/evidence/screenshots/09-findings-mobile.png 1652fe7079d5148e4b2a685ca94bc90b5ee61927b946f9b4867d0c53cf50ed22
tests/evidence/screenshots/10-report-mobile.png 1e048051f3217f36e8f375e6531232e447633945b8f750c18fdef5f9263198fa'

fail=0
ok=0
while read -r rel expected; do
        [ -n "${rel}" ] || continue
        if ! extract "${rel}"; then
                echo "MISSING  ${rel} (not found in any provided artifact)"
                fail=$((fail + 1))
                continue
        fi
        actual="$(sha256sum "${TMP}" | cut -d' ' -f1)"
        if [ "${actual}" != "${expected}" ]; then
                echo "BAD SHA  ${rel}"
                fail=$((fail + 1))
        else
                mkdir -p "$(dirname "${ROOT}/${rel}")"
                mv "${TMP}" "${ROOT}/${rel}"
                echo "OK       ${rel}"
                ok=$((ok + 1))
        fi
done <<EOF
${MANIFEST}
EOF

echo
if [ "${fail}" -ne 0 ]; then
        echo "FAILED: ${fail} asset(s) missing or corrupted; ${ok} verified."
        exit 1
fi
echo "All ${ok} binary assets restored and SHA-256 verified."
