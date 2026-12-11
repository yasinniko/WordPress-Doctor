<?php
/**
 * Migrationهای نسخه‌دار — تکرارپذیر با dbDelta. (WPD-CORE-001/003 + Phase 10, R004)
 *
 * جدول‌ها (با prefix وردپرس):
 *  - wpdt_scans     : سابقهٔ اسکن‌ها و وضعیت + fence_token + بودجهٔ تجمعی
 *  - wpdt_evidence  : شواهد redact‌شدهٔ هر اسکن
 *  - wpdt_findings  : یافته‌های موتور قواعد + دامنه/انقضای سرکوب
 *  - wpdt_snapshots : تصویرهای لحظه‌ای برای مقایسه
 *
 * اصول R004:
 *  - Schema versioning: هر نسخه فقط ستون/جدول «می‌افزاید»؛ حذف ممنوع (جز uninstall).
 *  - Idempotent migrations: اجرای مجدد بی‌اثر است (dbDelta + version gate).
 *  - Migration failure handling: خطای هر statement ثبت و گزارش می‌شود؛
 *    نسخهٔ DB فقط در صورت موفقیت همهٔ جدول‌ها بالا می‌رود.
 *  - Index validation: پس از اجرا وجود جدول‌ها بررسی می‌شود.
 */

namespace WpDoctor\Infrastructure;

defined( 'ABSPATH' ) || exit;

final class Migrations {

        public const OPTION_KEY = 'wpdt_db_version';

        /** نسخهٔ اسکیمای فعلی (1.0.0 → 1.1.0: ستون‌های fence/budget/suppression). */
        public const VERSION = '1.1.0';

        /** وضعیت آخرین اجرای migration برای دیباگ. */
        public const HEALTH_KEY = 'wpdt_db_health';

        public static function run(): void {
                $installed = get_option( self::OPTION_KEY, '' );
                if ( self::VERSION === $installed ) {
                        return;
                }

                $result = self::create_tables();

                if ( $result['ok'] ) {
                        update_option( self::OPTION_KEY, self::VERSION, false );
                        self::log( sprintf( 'migrations applied, version=%s (%d statements)', self::VERSION, $result['statements'] ) );
                } else {
                        // شکست: نسخه بالا نمی‌رود؛ خطا ثبت و در دفعهٔ بعد دوباره تلاش می‌شود.
                        self::log( sprintf( 'migrations FAILED: %s', $result['error'] ) );
                        update_option( self::HEALTH_KEY, array( 'ok' => false, 'error' => $result['error'], 'at' => gmdate( 'c' ) ), false );
                        return;
                }
                update_option( self::HEALTH_KEY, array( 'ok' => true, 'at' => gmdate( 'c' ) ), false );
        }

        /**
         * ایجاد/ارتقای جدول‌ها — idempotent.
         *
         * @return array {ok: bool, statements: int, error: string|null}
         */
        private static function create_tables(): array {
                global $wpdb;
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';

                $charset_collate = $wpdb->get_charset_collate();
                $prefix          = $wpdb->prefix . 'wpdt_';

                $sql = array();

                // 1.1.0: fence_token (fencing برای lease)، status_changed_at_gmt (زمان گذار)،
                // budget_used_json (بودجهٔ تجمعی منابع).
                $sql[] = "CREATE TABLE {$prefix}scans (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        created_at_gmt DATETIME NOT NULL,
                        status VARCHAR(20) NOT NULL DEFAULT 'queued',
                        reason VARCHAR(255) NULL DEFAULT NULL,
                        status_changed_at_gmt DATETIME NULL DEFAULT NULL,
                        scope_json LONGTEXT NULL,
                        steps_json LONGTEXT NULL,
                        current_step TINYINT UNSIGNED NOT NULL DEFAULT 0,
                        total_steps TINYINT UNSIGNED NOT NULL DEFAULT 0,
                        lease_owner VARCHAR(64) NULL DEFAULT NULL,
                        lease_expires_gmt DATETIME NULL DEFAULT NULL,
                        fence_token BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        budget_used_json LONGTEXT NULL,
                        cancel_requested TINYINT(1) NOT NULL DEFAULT 0,
                        completed_at_gmt DATETIME NULL DEFAULT NULL,
                        requested_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        wp_version VARCHAR(32) NOT NULL DEFAULT '',
                        php_version VARCHAR(32) NOT NULL DEFAULT '',
                        peak_memory_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        PRIMARY KEY  (id),
                        KEY status (status),
                        KEY created_at (created_at_gmt)
                ) {$charset_collate};";

                $sql[] = "CREATE TABLE {$prefix}evidence (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        scan_id BIGINT UNSIGNED NOT NULL,
                        source VARCHAR(40) NOT NULL DEFAULT '',
                        collector_version VARCHAR(32) NOT NULL DEFAULT '',
                        captured_at_gmt DATETIME NOT NULL,
                        status VARCHAR(20) NOT NULL DEFAULT 'ok',
                        data_json LONGTEXT NOT NULL,
                        PRIMARY KEY  (id),
                        KEY scan_id (scan_id),
                        KEY source (source)
                ) {$charset_collate};";

                // 1.1.0: suppressed_scope + suppressed_until_gmt (سیاست دامنه/انقضای سرکوب).
                $sql[] = "CREATE TABLE {$prefix}findings (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        scan_id BIGINT UNSIGNED NOT NULL,
                        rule_id VARCHAR(40) NOT NULL DEFAULT '',
                        rule_version VARCHAR(32) NOT NULL DEFAULT '',
                        severity VARCHAR(12) NOT NULL DEFAULT 'info',
                        classification VARCHAR(32) NOT NULL DEFAULT 'informational',
                        dedup_key VARCHAR(191) NOT NULL DEFAULT '',
                        status VARCHAR(12) NOT NULL DEFAULT 'active',
                        suppressed_reason TEXT NULL,
                        suppressed_at_gmt DATETIME NULL DEFAULT NULL,
                        suppressed_scope VARCHAR(32) NULL DEFAULT NULL,
                        suppressed_until_gmt DATETIME NULL DEFAULT NULL,
                        created_at_gmt DATETIME NOT NULL,
                        data_json LONGTEXT NOT NULL,
                        PRIMARY KEY  (id),
                        KEY scan_id (scan_id),
                        KEY rule_id (rule_id),
                        KEY severity (severity),
                        KEY dedup_key (dedup_key)
                ) {$charset_collate};";

                $sql[] = "CREATE TABLE {$prefix}snapshots (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        scan_id BIGINT UNSIGNED NOT NULL,
                        label VARCHAR(191) NOT NULL DEFAULT '',
                        workload_note VARCHAR(191) NOT NULL DEFAULT '',
                        created_at_gmt DATETIME NOT NULL,
                        metrics_json LONGTEXT NOT NULL,
                        PRIMARY KEY  (id),
                        KEY scan_id (scan_id),
                        KEY created_at (created_at_gmt)
                ) {$charset_collate};";

                $statements = 0;
                try {
                        $wpdb->hide_errors();
                        foreach ( $sql as $statement ) {
                                dbDelta( $statement );
                                ++$statements;
                        }
                } catch ( \Throwable $e ) {
                        return array(
                                'ok'         => false,
                                'statements' => $statements,
                                'error'      => substr( $e->getMessage(), 0, 200 ),
                        );
                } finally {
                        $wpdb->show_errors();
                }

                // Index/table validation: هر چهار جدول باید موجود باشند.
                $missing = array();
                foreach ( array( 'scans', 'evidence', 'findings', 'snapshots' ) as $name ) {
                        $check = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table( $name ) ) );
                        if ( self::table( $name ) !== $check ) {
                                // SQLite plugin: SHOW TABLES ندارد؛ بررسی جایگزین portable.
                                $exists = $wpdb->get_var(
                                        $wpdb->prepare( "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = %s", self::table( $name ) )
                                );
                                if ( null === $exists || (string) $exists === '0' ) {
                                        $missing[] = $name;
                                }
                        }
                }
                if ( array() !== $missing ) {
                        return array(
                                'ok'         => false,
                                'statements' => $statements,
                                'error'      => 'missing tables: ' . implode( ',', $missing ),
                        );
                }

                // 1.1.0: اطمینان قطعی از وجود ستون‌های جدید (dbDelta در برخی لایه‌های SQLite
                // ستون اضافه نمی‌کند؛ ALTER صریح idempotent با بررسی قبلی).
                $ensure = self::ensure_columns();
                if ( array() !== $ensure['missing_after'] ) {
                        return array(
                                'ok'         => false,
                                'statements' => $statements,
                                'error'      => 'missing columns: ' . implode( ',', $ensure['missing_after'] ),
                        );
                }

                return array( 'ok' => true, 'statements' => $statements, 'error' => null );
        }

        /**
         * افزودن صریح ستون‌های نسخه ۱.۱.۰ در صورت نبود (idempotent، MySQL + SQLite).
         *
         * @return array {missing_after: string[]}
         */
        private static function ensure_columns(): array {
                global $wpdb;

                $columns = array(
                        self::table( 'scans' )     => array(
                                'fence_token'          => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
                                'budget_used_json'     => 'LONGTEXT NULL',
                                'status_changed_at_gmt' => 'DATETIME NULL DEFAULT NULL',
                        ),
                        self::table( 'findings' )   => array(
                                'suppressed_scope'     => "VARCHAR(32) NULL DEFAULT NULL",
                                'suppressed_until_gmt' => 'DATETIME NULL DEFAULT NULL',
                        ),
                );

                $missing_after = array();
                foreach ( $columns as $table => $defs ) {
                        $existing = self::table_columns( $table );
                        foreach ( $defs as $column => $definition ) {
                                if ( in_array( strtolower( $column ), $existing, true ) ) {
                                        continue;
                                }
                                $wpdb->query( "ALTER TABLE {$table} ADD COLUMN {$column} {$definition}" );
                                if ( ! in_array( strtolower( $column ), self::table_columns( $table ), true ) ) {
                                        $missing_after[] = "{$table}.{$column}";
                                }
                        }
                }
                return array( 'missing_after' => $missing_after );
        }

        /** ستون‌های یک جدول (portable: SHOW COLUMNS — MySQL و لایهٔ SQLite هر دو پشتیبانی می‌کنند). */
        private static function table_columns( string $table ): array {
                global $wpdb;
                $rows = array();
                try {
                        $wpdb->hide_errors();
                        // SHOW COLUMNS روی هر دو موتور کار می‌کند؛ PRAGMA در لایهٔ
                        // سازگاری SQLite پذیرفته نمی‌شود و information_schema در MySQL.
                        $raw = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_N );
                        foreach ( (array) $raw as $col ) {
                                $rows[] = isset( $col[0] ) ? $col[0] : '';
                        }
                } catch ( \Throwable $e ) {
                        $rows = array();
                } finally {
                        $wpdb->show_errors();
                }
                return array_map( 'strtolower', array_map( 'strval', array_filter( (array) $rows, static function ( $c ) {
                        return '' !== $c;
                } ) ) );
        }

        /** نام جدول با prefix. */
        public static function table( string $name ): string {
                global $wpdb;
                return $wpdb->prefix . 'wpdt_' . $name;
        }

        /** لاگ داخلی محدود — حلقه‌ای با سقف ۵۰۰ ردیف. */
        public static function log( string $message ): void {
                $messages = get_option( 'wpdt_internal_log', array() );
                if ( ! is_array( $messages ) ) {
                        $messages = array();
                }
                $messages[] = array( 'at' => gmdate( 'c' ), 'msg' => substr( $message, 0, 255 ) );
                if ( count( $messages ) > 500 ) {
                        $messages = array_slice( $messages, -500 );
                }
                update_option( 'wpdt_internal_log', $messages, false );
        }
}
