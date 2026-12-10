#!/usr/bin/env bash
# بنچمارک عملکرد وردپرس‌پزشک
#  - بخش ۱: سربار حالت idle صفحات عمومی (افزونه فعال در برابر غیرفعال)
#  - بخش ۲: زمان/حافظهٔ اسکن روی دیتاست 1k و 10k گزینه
#  - بخش ۳: لاگ حجیم ۸ مگابایتی محدودشده
# خروجی: JSON خام در stdout + فایل benchmark-raw.txt

set -u
WP=/home/z/tools/wp-cli.phar
PHP=/home/z/tools/php83
DOCROOT=/home/z/wp/wordpress
OUT=/home/z/my-project/wp-doctor-toolkit/tests/evidence/benchmark-raw.txt
cd "$DOCROOT"
export PATH=/home/z/bin:$PATH

log() { echo "$@" | tee -a "$OUT"; }

measure_requests() {
  local n=$1 label=$2
  local times=()
  for i in $(seq 1 "$n"); do
    t=$(curl -s -o /dev/null -w '%{time_total}' "http://127.0.0.1:8090/")
    times+=("$t")
  done
  # محاسبهٔ p50/p95/median با python
  printf '%s\n' "${times[@]}" | python3 -c "
import sys, statistics
v = sorted(float(x) for x in sys.stdin.read().split())
n = len(v)
p50 = v[n//2]
p95 = v[min(n-1, int(n*0.95))]
print(f'{\"$label\"} n={n} median={statistics.median(v):.4f}s p50={p50:.4f}s p95={p95:.4f}s min={v[0]:.4f}s max={v[-1]:.4f}s')
"
}

log "=== WPDT BENCHMARK $(date -u +%Y-%m-%dT%H:%M:%SZ) ==="
log "ENV: PHP $(php -r 'echo PHP_VERSION;') | WP $($WP core version) | SQLite | DB_ENGINE=$(php -r 'echo DB_ENGINE;')"
log "LAB: curl loopback, fa_IR, theme twenty*"

# --- بخش ۱: سربار idle ---
$PHP -S 127.0.0.1:8090 >/tmp/wpdt-server.log 2>&1 &
SERVER_PID=$!
sleep 2
curl -s -o /dev/null "http://127.0.0.1:8090/" || { echo "server failed"; exit 1; }

# گرم کردن (جدا از اندازه‌گیری)
for i in 1 2 3 4 5; do curl -s -o /dev/null "http://127.0.0.1:8090/"; done

log "--- IDLE OVERHEAD (صفحهٔ اصلی عمومی؛ افزونه فعال) ---"
measure_requests 60 "active-1"
log "--- IDLE (افزونه غیرفعال) ---"
$WP plugin deactivate wp-doctor-toolkit --quiet
measure_requests 60 "inactive"
log "--- IDLE (فعال مجدد) ---"
$WP plugin activate wp-doctor-toolkit --quiet
measure_requests 60 "active-2"

kill $SERVER_PID 2>/dev/null
wait $SERVER_PID 2>/dev/null

# --- بخش ۲: اسکن روی دیتاست‌های option ---
$PHP -r 'define("ABSPATH", getenv("ABSPATH") ?: "");' 2>/dev/null # noop
scan_dataset() {
  local count=$1 label=$2
  $WP eval "
  global \$wpdb;
  // ساخت گزینه‌های fixture
  \$existing = (int) \$wpdb->get_var(\"SELECT COUNT(*) FROM {\$wpdb->options} WHERE option_name LIKE 'wpdt_bench_%'\");
  if (\$existing !== $count) {
    \$wpdb->query(\"DELETE FROM {\$wpdb->options} WHERE option_name LIKE 'wpdt_bench_%'\");
    \$t0 = microtime(true);
    for (\$i = 0; \$i < $count; \$i++) {
      // ۴۰۰ بایت هر کدام؛ نیمی autoload
      \$wpdb->query(\$wpdb->prepare(\"INSERT INTO {\$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)\", 'wpdt_bench_' . \$i, str_repeat('b', 400), \$i % 2 ? 'yes' : 'no'));
    }
    echo \"fixture $label created in \" . round(microtime(true) - \$t0, 2) . \"s\n\";
  }
  \$coord = new \WpDoctor\Application\ScanCoordinator();
  \$t = microtime(true);
  \$m0 = memory_get_peak_usage(true);
  \$scan = \$coord->start(array('database'), false, false, 1);
  \$g = 0;
  do { \$res = \$coord->run_step((int)\$scan['scan_id']); \$g++; } while (empty(\$res['done']) && \$g < 60);
  \$dt = round((microtime(true) - \$t) * 1000);
  \$repo = new \WpDoctor\Infrastructure\ScansRepository();
  \$s = \$repo->get((int)\$scan['scan_id']);
  \$peak = (int) \$s['peak_memory_bytes'];
  \$total_opts = (int) \$wpdb->get_var(\"SELECT COUNT(*) FROM {\$wpdb->options}\");
  echo \"SCAN $label: steps=\" . \$s['total_steps'] . \" status={\$s['status']} wall_ms={\$dt} peak_mem=\" . round(\$peak/1048576, 1) . \"MiB total_options={\$total_opts}\n\";
  // حذف evidence این اسکن برای تمیزی
  \$wpdb->delete(\$wpdb->prefix . 'wpdt_scans', array('id' => (int)\$scan['scan_id']));
  " 2>&1 | grep -v "^Warning"
}

log "--- SCAN DATASET: 1k options (علاوه بر baseline) ---"
scan_dataset 1000 "1k"
log "--- SCAN DATASET: 10k options ---"
scan_dataset 10000 "10k"
$WP eval 'global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", "wpdt_bench_%"); echo "cleanup done\n";' 2>/dev/null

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
' 2>&1 | grep -v "^Warning" | tee -a "$OUT"

log "=== BENCHMARK COMPLETE ==="
