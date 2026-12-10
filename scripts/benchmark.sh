#!/usr/bin/env bash
# بنچمارک عملکرد وردپرس‌پزشک — نسخهٔ ۲ (پارامتری و قابل حمل)
#
# روش اجرا (نمونه):
#   ./scripts/benchmark.sh
#   WPDT_PHP=/path/to/php WPDT_WPCLI="/path/to/php /path/to/wp-cli.phar" \
#   WPDT_DOCROOT=/path/to/wordpress ./scripts/benchmark.sh
#
# متغیرهای محیطی:
#   WPDT_PHP      باینری PHP            (پیش‌فرض: php)
#   WPDT_WPCLI    فرمان کامل wp-cli     (پیش‌فرض: wp)
#   WPDT_DOCROOT  ریشهٔ نصب وردپرس      (پیش‌فرض: ./wordpress)
#   WPDT_PORT     پورت سرور توسعه      (پیش‌فرض: 8090)
#   WPDT_OUT      فایل خروجی خام        (پیش‌فرض: tests/evidence/benchmark-raw.txt)
#
# بخش‌ها:
#   ۱) سربار حالت idle صفحهٔ عمومی (افزونه فعال در برابر غیرفعال)
#   ۲) زمان/حافظهٔ اسکن روی دیتاست 1k و 10k گزینه
#   ۳) لاگ حجیم ۸ مگابایتی محدودشده
#   ۴) اسکن کامل ۵ ماژول
#
# خروجی: متن خام در stdout و در فایل WPDT_OUT

set -u

PHP_BIN="${WPDT_PHP:-php}"
WP="${WPDT_WPCLI:-wp}"
DOCROOT="${WPDT_DOCROOT:-./wordpress}"
PORT="${WPDT_PORT:-8090}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
OUT="${WPDT_OUT:-$SCRIPT_DIR/../tests/evidence/benchmark-raw.txt}"

cd "$DOCROOT" || { echo "WPDT_DOCROOT یافت نشد: $DOCROOT" >&2; exit 1; }

log() { echo "$@" | tee -a "$OUT"; }

# ---------- آماره‌های زمان پاسخ (بدون وابستگی به python؛ فقط awk) ----------
measure_requests() {
        local n=$1 label=$2 t
        local times=()
        for _ in $(seq 1 "$n"); do
                t=$(curl -s -o /dev/null -w '%{time_total}' "http://127.0.0.1:${PORT}/" || echo 0)
                times+=("$t")
        done
        local stats
        stats=$(printf '%s\n' "${times[@]}" | sort -g | awk -v n="$n" '
                NR == 1                { min = $1 }
                                       { max = $1 }
                NR == int((n+1)/2)     { p50 = $1 }
                NR == int(n*0.95+0.5)  { p95 = $1 }
                END { printf "n=%d p50=%.4fs p95=%.4fs min=%.4fs max=%.4fs", n, p50, p95, min, max }')
        log "  $label  $stats"
}

# ---------- سرور توسعه ----------
SERVER_PID=""
cleanup() {
        if [ -n "$SERVER_PID" ]; then
                kill "$SERVER_PID" 2>/dev/null
                wait "$SERVER_PID" 2>/dev/null
        fi
        rm -f "$DOCROOT/wp-content/wpdt-bench-huge.log"
}
trap cleanup EXIT

log "=== WPDT BENCHMARK $(date -u +%Y-%m-%dT%H:%M:%SZ) ==="
DB_DESC=$($WP eval 'echo ( defined( "DB_ENGINE" ) ? DB_ENGINE : ( defined( "DATABASE_TYPE" ) ? DATABASE_TYPE : "mysql" ) );' 2>/dev/null || echo "unknown")
log "ENV: PHP $($PHP_BIN -r 'echo PHP_VERSION;' 2>/dev/null) | WP $($WP core version 2>/dev/null) | DB=${DB_DESC} | $(uname -sr)"
log "LAB: curl loopback 127.0.0.1:${PORT}, docroot=${DOCROOT}"

"$PHP_BIN" -S "127.0.0.1:${PORT}" -t "$DOCROOT" >/tmp/wpdt-server.log 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 30); do
        if curl -s -o /dev/null "http://127.0.0.1:${PORT}/"; then break; fi
        sleep 0.5
done

# گرم کردن (جدا از اندازه‌گیری)
for _ in 1 2 3 4 5; do curl -s -o /dev/null "http://127.0.0.1:${PORT}/"; done

# --- بخش ۱: سربار idle ---
log "--- IDLE OVERHEAD (صفحهٔ اصلی عمومی؛ افزونه فعال) ---"
measure_requests 60 "active-1"
log "--- IDLE (افزونه غیرفعال) ---"
$WP plugin deactivate wp-doctor-toolkit --quiet
measure_requests 60 "inactive"
log "--- IDLE (فعال مجدد) ---"
$WP plugin activate wp-doctor-toolkit --quiet
measure_requests 60 "active-2"

kill "$SERVER_PID" 2>/dev/null
wait "$SERVER_PID" 2>/dev/null
SERVER_PID=""

# --- بخش ۲: اسکن روی دیتاست‌های option ---
scan_dataset() {
        local count=$1 label=$2
        $WP eval "
        global \$wpdb;
        // ساخت گزینه‌های fixture (۴۰۰ بایت هر کدام؛ نیمی autoload)
        \$existing = (int) \$wpdb->get_var(\"SELECT COUNT(*) FROM {\$wpdb->options} WHERE option_name LIKE 'wpdt_bench_%'\");
        if ( \$existing !== $count ) {
                \$wpdb->query(\"DELETE FROM {\$wpdb->options} WHERE option_name LIKE 'wpdt_bench_%'\");
                \$t0 = microtime(true);
                for ( \$i = 0; \$i < $count; \$i++ ) {
                        \$wpdb->query(\$wpdb->prepare(\"INSERT INTO {\$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)\", 'wpdt_bench_' . \$i, str_repeat('b', 400), \$i % 2 ? 'yes' : 'no'));
                }
                echo \"fixture $label created in \" . round(microtime(true) - \$t0, 2) . \"s\n\";
        }
        \$coord = new \WpDoctor\Application\ScanCoordinator();
        \$t = microtime(true);
        \$scan = \$coord->start(array('database'), false, false, 1);
        \$g = 0;
        do { \$res = \$coord->run_step((int)\$scan['scan_id']); \$g++; } while (empty(\$res['done']) && \$g < 60);
        \$dt = round((microtime(true) - \$t) * 1000);
        \$repo = new \WpDoctor\Infrastructure\ScansRepository();
        \$s = \$repo->get((int)\$scan['scan_id']);
        \$peak = (int) \$s['peak_memory_bytes'];
        \$total_opts = (int) \$wpdb->get_var(\"SELECT COUNT(*) FROM {\$wpdb->options}\");
        echo \"SCAN $label: steps=\" . \$s['total_steps'] . \" status={\$s['status']} wall_ms={\$dt} peak_mem=\" . round(\$peak/1048576, 1) . \"MiB total_options={\$total_opts}\n\";
        \$wpdb->delete(\$wpdb->prefix . 'wpdt_scans', array('id' => (int)\$scan['scan_id']));
        " 2>&1 | tee -a "$OUT"
}

log "--- SCAN DATASET: 1k options (علاوه بر baseline) ---"
scan_dataset 1000 "1k"
log "--- SCAN DATASET: 10k options ---"
scan_dataset 10000 "10k"
$WP eval 'global $wpdb; $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", "wpdt_bench_%")); echo "cleanup done\n";' 2>&1 | tee -a "$OUT"

# --- بخش ۳: لاگ حجیم محدودشده ---
$WP eval '
$log = WP_CONTENT_DIR . "/wpdt-bench-huge.log";
$fp = fopen($log, "wb");
while (ftell($fp) < 8388608) {
        fwrite($fp, "[" . gmdate("d-M-Y H:i:s") . " UTC] PHP Warning: Undefined variable $q in " . ABSPATH . "wp-content/plugins/fake/index.php on line 42\n");
}
fclose($fp);
clearstatcache(true, $log);
echo "log size=" . round(filesize($log)/1048576, 2) . " MiB\n";
$settings = new \WpDoctor\Infrastructure\SettingsRepository();
$settings->update(array("log_analysis_enabled" => true, "log_allowlist" => array($log), "log_tail_lines" => 500));
$t = microtime(true);
$coord = new \WpDoctor\Application\ScanCoordinator();
$scan = $coord->start(array("environment"), true, false, 1);
$g = 0;
do { $res = $coord->run_step((int)$scan["scan_id"]); $g++; } while (empty($res["done"]) && $g < 30);
$dt = round((microtime(true) - $t) * 1000);
$repo = new \WpDoctor\Infrastructure\ScansRepository();
$s = $repo->get((int)$scan["scan_id"]);
echo "SCAN heavy-log: wall_ms={$dt} status={$s["status"]} peak_mem=" . round((int)$s["peak_memory_bytes"]/1048576, 1) . "MiB\n";
$settings->update(array("log_analysis_enabled" => false, "log_allowlist" => array()));
@unlink($log);
global $wpdb;
$wpdb->delete($wpdb->prefix . "wpdt_scans", array("id" => (int)$scan["scan_id"]));
' 2>&1 | tee -a "$OUT"

# --- بخش ۴: اسکن کامل ۵ ماژول ---
log "--- FULL-SCAN (۵ ماژول) ---"
$WP eval '
$coord = new \WpDoctor\Application\ScanCoordinator();
$t = microtime(true);
$scan = $coord->start(array("environment", "database", "plugins_themes", "cron", "woocommerce"), false, false, 1);
$g = 0;
do { $res = $coord->run_step((int)$scan["scan_id"]); $g++; } while (empty($res["done"]) && $g < 60);
$dt = round((microtime(true) - $t) * 1000);
$repo = new \WpDoctor\Infrastructure\ScansRepository();
$s = $repo->get((int)$scan["scan_id"]);
echo "FULL-SCAN(5 collectors): wall_ms={$dt} status={$s["status"]} peak_mem=" . round((int)$s["peak_memory_bytes"]/1048576, 1) . "MiB\n";
global $wpdb;
$wpdb->delete($wpdb->prefix . "wpdt_scans", array("id" => (int)$scan["scan_id"]));
' 2>&1 | tee -a "$OUT"

log "=== BENCHMARK COMPLETE ==="
