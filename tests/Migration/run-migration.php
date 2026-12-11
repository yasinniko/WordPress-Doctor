<?php
/**
 * تست مهاجرت واقعی rc.1 → R004 (Phase 10).
 *
 * اجرا توسط اسکریپت scripts/r004-migration-test.sh:
 *   run-migration.php phase1  → ثبت دادهٔ واقعی روی rc.1
 *   run-migration.php phase2  → اعتبارسنجی پس از ارتقا به R004
 *   run-migration.php phase3  → شکست کنترل‌شدهٔ migration
 *
 * معیارها:
 *  - Schema versioning: 1.0.0 → 1.1.0 فقط با افزودن ستون.
 *  - Idempotency: اجرای دوبارهٔ migration بی‌اثر است.
 *  - حفظ کامل داده: اسکن/یافته/شاهد/snapshot/تنظیمات/سرکوب.
 *  - شکست کنترل‌شده: خطای migration نسخه را بالا نمی‌برد.
 */

// wp-cli eval-file آرگومان‌ها را در $args می‌دهد؛ $argv برای اجرای مستقیم php.
$phase = '';
if ( isset( $args ) && is_array( $args ) && ! empty( $args ) ) {
        $phase = (string) $args[0];
} elseif ( isset( $argv[1] ) ) {
        $phase = (string) $argv[1];
}

final class WpdtMigrationRunner {
        public static array $results = array();
        public static int $passed = 0;
        public static int $failed = 0;

        public static function assert( bool $cond, string $msg ): void {
                if ( $cond ) { ++self::$passed; self::$results[] = array( 'ok' => true, 'msg' => $msg ); }
                else { ++self::$failed; self::$results[] = array( 'ok' => false, 'msg' => $msg ); fwrite( STDERR, 'FAIL: ' . $msg . "\n" ); }
        }
        public static function assert_equals( $expected, $actual, string $msg ): void {
                self::assert( $expected === $actual, $msg . ' | expected=' . var_export( $expected, true ) . ' actual=' . var_export( $actual, true ) );
        }
        public static function section( string $name ): void { fwrite( STDOUT, "== {$name}\n" ); }
        public static function summary(): void {
                fwrite( STDOUT, wp_json_encode( array(
                        'passed' => self::$passed,
                        'failed' => self::$failed,
                        'total'  => self::$passed + self::$failed,
                ), JSON_UNESCAPED_UNICODE ) . "\n" );
                exit( self::$failed > 0 ? 1 : 0 );
        }
}

$M = 'WpdtMigrationRunner';
${'M'}::section( 'Migration ' . $phase );

if ( 'phase1' === $phase ) {
        // ----- روی نسخهٔ rc.1: ایجاد دادهٔ واقعی -----
        ${'M'}::assert( get_option( 'wpdt_db_version' ) === '1.0.0', 'rc.1: نسخهٔ دیتابیس 1.0.0 است' );

        $coord = new WpDoctor\Application\ScanCoordinator();
        $start = $coord->start( array( 'environment', 'database', 'cron' ), false, false, 1 );
        ${'M'}::assert( $start['ok'], 'rc.1: اسکن آغاز شد' );
        $scan_id = (int) $start['scan_id'];
        $g = 0;
        while ( $g < 30 ) { ++$g; $res = $coord->run_step( $scan_id ); if ( ! empty( $res['done'] ) ) { break; } }
        ${'M'}::assert( in_array( ( new WpDoctor\Infrastructure\ScansRepository() )->get( $scan_id )['status'], array( 'completed', 'partial' ), true ), 'rc.1: اسکن کامل شد' );

        // گزینهٔ حجیم برای یافتهٔ واقعی (مجموع > آستانهٔ پیش‌فرض ۸۰۰KB).
        update_option( 'wpdt_fixture_big1', str_repeat( 'x', 300000 ), true );
        update_option( 'wpdt_fixture_big2', str_repeat( 'y', 300000 ), true );
        update_option( 'wpdt_fixture_big3', str_repeat( 'z', 300000 ), true );
        $start2 = $coord->start( array( 'database' ), false, false, 1 );
        $scan2   = (int) $start2['scan_id'];
        $g = 0;
        while ( $g < 30 ) { ++$g; $res = $coord->run_step( $scan2 ); if ( ! empty( $res['done'] ) ) { break; } }

        // snapshot + تنظیمات + سرکوب.
        ( new WpDoctor\Infrastructure\SnapshotsRepository() )->create( $scan2, 'پیش از ارتقا', 'workload-ثابت', array( 'options_total_count' => 120 ) );
        ( new WpDoctor\Infrastructure\SettingsRepository() )->update( array( 'autoload_warn_bytes' => 600000, 'report_brand' => 'آژانس تست' ) );
        $f = null;
        foreach ( ( new WpDoctor\Infrastructure\FindingsRepository() )->for_scan( $scan2 ) as $finding ) {
                if ( null === $f ) { $f = $finding; }
        }
        if ( $f ) {
                ( new WpDoctor\Infrastructure\FindingsRepository() )->suppress( $f->rule_id(), $f->dedup_key(), 'سرکوب پیش از ارتقا' );
        }

        // اثر انگشت داده برای مقایسهٔ پس از ارتقا.
        global $wpdb;
        $state = array(
                'scans'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans" ),
                'evidence'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_evidence" ),
                'findings'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_findings" ),
                'snapshots' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_snapshots" ),
                'scan1'     => $scan_id,
                'scan2'     => $scan2,
        );
        update_option( 'wpdt_migration_fixture_state', $state, false );
        ${'M'}::assert( $state['scans'] >= 2 && $state['evidence'] > 0 && $state['findings'] > 0 && $state['snapshots'] >= 1, 'rc.1: دادهٔ واقعی ایجاد شد (' . wp_json_encode( $state ) . ')' );
        ${'M'}::summary();
}

if ( 'phase2' === $phase ) {
        // ----- پس از ارتقا به R004: صحت مهاجرت -----
        global $wpdb;
        $state = get_option( 'wpdt_migration_fixture_state', array() );
        ${'M'}::assert( ! empty( $state ), 'وضعیت fixture موجود است' );

        ${'M'}::assert( get_option( 'wpdt_db_version' ) === '1.1.0', 'ارتقا: نسخهٔ دیتابیس 1.1.0 شد' );

        // ستون‌های جدید با بررسی portable.
        foreach ( array(
                'scans'    => array( 'fence_token', 'budget_used_json', 'status_changed_at_gmt' ),
                'findings' => array( 'suppressed_scope', 'suppressed_until_gmt' ),
        ) as $table => $cols ) {
                $raw   = $wpdb->get_results( "SHOW COLUMNS FROM {$wpdb->prefix}wpdt_{$table}", ARRAY_N );
                $names = array();
                foreach ( (array) $raw as $c ) { $names[] = strtolower( (string) $c[0] ); }
                foreach ( $cols as $col ) {
                        ${'M'}::assert( in_array( strtolower( $col ), $names, true ), "ستون جدید {$table}.{$col} پس از ارتقا موجود است" );
                }
        }

        // حفظ کامل داده.
        ${'M'}::assert_equals( (int) $state['scans'], (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_scans" ), 'تعداد اسکن‌ها پس از ارتقا حفظ شد' );
        ${'M'}::assert_equals( (int) $state['evidence'], (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_evidence" ), 'شواهد پس از ارتقا حفظ شدند' );
        ${'M'}::assert_equals( (int) $state['findings'], (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_findings" ), 'یافته‌ها پس از ارتقا حفظ شدند' );
        ${'M'}::assert_equals( (int) $state['snapshots'], (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpdt_snapshots" ), 'snapshots پس از ارتقا حفظ شدند' );

        // اسکن‌های قدیمی با کد جدید خوانا هستند.
        $repo     = new WpDoctor\Infrastructure\ScansRepository();
        $old_scan = $repo->get( (int) $state['scan1'] );
        ${'M'}::assert( null !== $old_scan && is_array( $old_scan['steps'] ) && array() !== $old_scan['steps'], 'اسکن قدیمی با کد جدید خوانا است' );
        ${'M'}::assert( 0 === (int) $old_scan['fence_token'], 'fence_token اسکن قدیمی صفر مقداردهی شد' );

        $findings = ( new WpDoctor\Infrastructure\FindingsRepository() )->for_scan( (int) $state['scan2'] );
        ${'M'}::assert( count( $findings ) > 0, 'یافته‌های اسکن rc.1 با کد جدید خوانده می‌شوند' );
        $has_suppressed = false;
        foreach ( $findings as $f ) {
                if ( 'suppressed' === $f->status() && false !== strpos( (string) $f->suppressed_reason(), 'پیش از ارتقا' ) ) {
                        $has_suppressed = true;
                }
        }
        ${'M'}::assert( $has_suppressed, 'سرکوب rc.1 پس از ارتقا معتبر است (ستون منبع حقیقت)' );

        $settings = ( new WpDoctor\Infrastructure\SettingsRepository() )->get( 'report_brand' );
        ${'M'}::assert_equals( 'آژانس تست', $settings, 'تنظیمات پس از ارتقا حفظ شد' );

        // اسکن جدید روی دیتابیس ارتقایافته کار می‌کند.
        $coord  = new WpDoctor\Application\ScanCoordinator();
        $start3 = $coord->start( array( 'database' ), false, false, 1 );
        ${'M'}::assert( $start3['ok'], 'اسکن جدید روی اسکیمای ارتقایافته آغاز شد' );
        $g = 0;
        while ( $g < 30 ) { ++$g; $res = $coord->run_step( (int) $start3['scan_id'] ); if ( ! empty( $res['done'] ) ) { break; } }
        $new_scan = $repo->get( (int) $start3['scan_id'] );
        ${'M'}::assert( in_array( $new_scan['status'], array( 'completed', 'partial' ), true ), 'اسکن جدید پس از ارتقا کامل شد (' . $new_scan['status'] . ')' );
        ${'M'}::assert( '' !== (string) $new_scan['status_changed_at_gmt'], 'گذار وضعیت اسکن جدید ثبت شد' );

        // Idempotency: اجرای دوبارهٔ migration بی‌اثر است.
        $before = get_option( 'wpdt_db_version' );
        WpDoctor\Infrastructure\Migrations::run();
        ${'M'}::assert_equals( $before, get_option( 'wpdt_db_version' ), 'اجرای مجدد migration نسخه را تغییر نداد (idempotent)' );

        // داده‌های هستهٔ وردپرس دست‌نخورده‌اند.
        ${'M'}::assert( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'post'" ) > 0, 'محتوای هستهٔ وردپرس دست‌نخورده است' );
        ${'M'}::summary();
}

if ( 'phase3' === $phase ) {
        // ----- شکست کنترل‌شدهٔ migration -----
        global $wpdb;
        // شبیه‌سازی شکست واقعی: prefix موقتاً غیرمعتبر می‌شود (معادل نبود
        // مجوز CREATE روی MySQL) — DDL شکست می‌خورد اما نوشتن options سالم می‌ماند
        // تا ثبت خطا (health) قابل بررسی باشد.
        $real_prefix  = $wpdb->prefix;
        $wpdb->prefix = $real_prefix . "bad'name_";
        update_option( 'wpdt_db_version', '1.0.0', false ); // شبیه‌سازی نصب قدیمی.

        WpDoctor\Infrastructure\Migrations::run();

        $after = get_option( 'wpdt_db_version' );
        ${'M'}::assert( '1.1.0' !== $after, 'شکست migration نسخهٔ دیتابیس را بالا نبرد (' . (string) $after . ')' );
        $health = get_option( WpDoctor\Infrastructure\Migrations::HEALTH_KEY, array() );
        ${'M'}::assert( is_array( $health ) && ! empty( $health ) && true !== ( $health['ok'] ?? true ), 'خطای migration در wpdt_db_health ثبت شد: ' . ( is_array( $health ) ? (string) wp_json_encode( $health ) : 'none' ) );

        // بازگردانی و تلاش مجدد.
        $wpdb->prefix = $real_prefix;
        delete_option( WpDoctor\Infrastructure\Migrations::HEALTH_KEY );
        WpDoctor\Infrastructure\Migrations::run();
        ${'M'}::assert_equals( '1.1.0', get_option( 'wpdt_db_version' ), 'پس از رفع خطا migration دوباره موفق شد' );
        ${'M'}::summary();
}

fwrite( STDERR, "unknown phase\n" );
exit( 1 );
