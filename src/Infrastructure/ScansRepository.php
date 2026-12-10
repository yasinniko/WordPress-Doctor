<?php
/**
 * مخزن اسکن‌ها — وضعیت، lease، گام‌ها.
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Domain\Scope;
use WpDoctor\Infrastructure\Migrations;

defined( 'ABSPATH' ) || exit;

final class ScansRepository {

        public const ST_QUEUED    = 'queued';
        public const ST_RUNNING   = 'running';
        public const ST_COMPLETED = 'completed';
        public const ST_PARTIAL   = 'partial';
        public const ST_FAILED    = 'failed';
        public const ST_CANCELLED = 'cancelled';

        /** مدت اعتبار lease بر حسب ثانیه (پیش‌فرض ۹۰ ثانیه). */
        public const LEASE_TTL = 90;

        public function create( array $collector_ids, bool $with_query_sampling, bool $with_log_analysis, int $user_id ): int {
                global $wpdb;

                $steps = array();
                foreach ( $collector_ids as $cid ) {
                        $steps[] = array(
                                'id'     => $cid,
                                'status' => 'pending', // pending|running|done|failed|skipped
                                'note'   => null,
                        );
                }

                $ok = $wpdb->insert(
                        Migrations::table( 'scans' ),
                        array(
                                'created_at_gmt'   => current_time( 'mysql', true ),
                                'status'           => self::ST_QUEUED,
                                'scope_json'       => wp_json_encode( ( new Scope( $collector_ids, $with_query_sampling, $with_log_analysis ) )->to_array() ),
                                'steps_json'       => wp_json_encode( $steps ),
                                'current_step'     => 0,
                                'total_steps'      => count( $steps ),
                                'requested_by'     => $user_id,
                                'wp_version'       => get_bloginfo( 'version' ),
                                'php_version'      => PHP_VERSION,
                        ),
                        array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
                );
                if ( false === $ok ) {
                        return 0;
                }
                // نکته: heartbeat باید پس از خواندن insert_id بیاید؛ set_transient روی
                // جدول options اجرا می‌شود و insert_id را تغییر می‌دهد.
                $scan_id = (int) $wpdb->insert_id;
                $this->heartbeat( $scan_id );
                return $scan_id;
        }

        public function get( int $scan_id ): ?array {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $scan_id ), ARRAY_A );
                return $row ? $this->hydrate( $row ) : null;
        }

        public function get_last( string $status = '' ): ?array {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                if ( '' !== $status ) {
                        $row = $wpdb->get_row(
                                $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT 1", $status ),
                                ARRAY_A
                        );
                } else {
                        $row = $wpdb->get_row( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 1", ARRAY_A );
                }
                return $row ? $this->hydrate( $row ) : null;
        }

        /**
         * اسکن‌های فعالِ ممکن برای بازیابی پس از crash.
         *
         * قاعدهٔ staleness (با heartbeat):
         *  - lease منقضی (کراش وسط گام)، یا
         *  - بدون lease و بدون heartbeat اخیر (کراش/بسته‌شدن مرورگر بین گام‌ها).
         *  - «بین گام‌ها با lease آزاد و heartbeat تازه» stale نیست — اسکن سالم است.
         */
        public function find_stale_running( int $older_than_seconds = self::LEASE_TTL ): array {
                global $wpdb;
                $table  = Migrations::table( 'scans' );
                $cutoff = gmdate( 'Y-m-d H:i:s', time() - $older_than_seconds );
                $rows   = $wpdb->get_results(
                        $wpdb->prepare(
                                "SELECT * FROM {$table}
                                 WHERE status IN ('queued','running')
                                   AND (
                                                (lease_expires_gmt IS NOT NULL AND lease_expires_gmt < %s)
                                                OR (lease_owner IS NULL)
                                   )
                                 ORDER BY id ASC LIMIT 20",
                                $cutoff
                        ),
                        ARRAY_A
                );
                $out = array();
                foreach ( (array) $rows as $row ) {
                        // بدون lease: فقط اگر heartbeat هم منقضی شده باشد stale است.
                        if ( null === $row['lease_owner'] ) {
                                $hb = get_transient( 'wpdt_scan_hb_' . (int) $row['id'] );
                                if ( false !== $hb ) {
                                        continue; // بین گام‌ها با فعالیت اخیر — سالم.
                                }
                        }
                        $out[] = $this->hydrate( $row );
                }
                return $out;
        }

        /** ثبت heartbeat فعالیت اسکن (TTL هم‌اندازهٔ lease). */
        public function heartbeat( int $scan_id ): void {
                set_transient( 'wpdt_scan_hb_' . $scan_id, time(), self::LEASE_TTL );
        }

        /** گرفتن lease؛ اگر آزاد/منقضی باشد true. */
        public function acquire_lease( int $scan_id, string $owner ): bool {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $now   = current_time( 'mysql', true );
                $exp   = gmdate( 'Y-m-d H:i:s', time() + self::LEASE_TTL );
                // فقط وقتی lease آزاد یا منقضی است.
                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table}
                                 SET lease_owner = %s, lease_expires_gmt = %s, status = %s
                                 WHERE id = %d
                                   AND (lease_owner IS NULL OR lease_owner = %s OR lease_expires_gmt < %s)
                                   AND status IN ('queued','running')",
                                $owner,
                                $exp,
                                self::ST_RUNNING,
                                $scan_id,
                                $owner,
                                $now
                        )
                );
                return $affected > 0;
        }

        public function release_lease( int $scan_id, string $owner ): void {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table} SET lease_owner = NULL, lease_expires_gmt = NULL WHERE id = %d AND lease_owner = %s",
                                $scan_id,
                                $owner
                        )
                );
        }

        public function set_status( int $scan_id, string $status, ?string $reason = null ): void {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $data = array( 'status' => $status );
                if ( null !== $reason ) {
                        $data['reason'] = substr( $reason, 0, 255 );
                }
                if ( in_array( $status, array( self::ST_COMPLETED, self::ST_PARTIAL, self::ST_FAILED, self::ST_CANCELLED ), true ) ) {
                        $data['completed_at_gmt'] = current_time( 'mysql', true );
                }
                $wpdb->update( $table, $data, array( 'id' => $scan_id ) );
        }

        public function request_cancel( int $scan_id ): void {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $wpdb->update( $table, array( 'cancel_requested' => 1 ), array( 'id' => $scan_id ) );
        }

        public function save_steps( int $scan_id, array $steps, int $current_step, ?int $peak_memory = null ): void {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $data   = array(
                        'steps_json'   => wp_json_encode( $steps ),
                        'current_step' => $current_step,
                );
                if ( null !== $peak_memory ) {
                        $data['peak_memory_bytes'] = $peak_memory;
                }
                $wpdb->update( $table, $data, array( 'id' => $scan_id ) );
        }

        /**
         * نگهداری داده‌ها (retention): حذف دسته‌ای اسکن‌های قدیمی.
         *
         * @return int تعداد اسکن‌های حذفشده در این اجرا.
         */
        public function enforce_retention( int $keep_scans, int $keep_days ): int {
                global $wpdb;
                $keep_scans = max( 5, min( 500, $keep_scans ) );
                $keep_days  = max( 7, min( 3650, $keep_days ) );

                // فقط اسکن‌های پایانی‌شده حذف می‌شوند (نه در حال اجرا) — پیاده‌سازی قابل حمل (MySQL/SQLite).
                $cutoff_date = gmdate( 'Y-m-d H:i:s', time() - $keep_days * DAY_IN_SECONDS );
                $table        = Migrations::table( 'scans' );
                $evidence      = Migrations::table( 'evidence' );
                $findings      = Migrations::table( 'findings' );
                $snapshots     = Migrations::table( 'snapshots' );
                $final_states  = "'completed','partial','failed','cancelled'";

                // ۱) تعداد کل اسکن‌های نهایی‌شده → ids مازاد بر keep (قدیمی‌ترین‌ها).
                $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status IN ({$final_states})" );
                $ids   = array();
                if ( $total > $keep_scans ) {
                        $excess = $total - $keep_scans;
                        $ids    = (array) $wpdb->get_col(
                                $wpdb->prepare( "SELECT id FROM {$table} WHERE status IN ({$final_states}) ORDER BY id ASC LIMIT %d", $excess )
                        );
                }
                // ۲) اسکن‌های قدیمی‌تر از سقف روز.
                $date_ids = (array) $wpdb->get_col(
                        $wpdb->prepare( "SELECT id FROM {$table} WHERE status IN ({$final_states}) AND created_at_gmt < %s", $cutoff_date )
                );
                $ids = array_values( array_unique( array_map( 'intval', array_merge( $ids, $date_ids ) ) ) );

                if ( array() === $ids ) {
                        return 0;
                }
                $deleted = 0;
                $batch   = array_slice( $ids, 0, 200 ); // سقف هر اجرا برای ماندگاری در بودجهٔ cron.
                $batch   = array_map( 'intval', $batch );
                if ( array() === $batch ) {
                        return 0;
                }
                $placeholders = implode( ',', array_fill( 0, count( $batch ), '%d' ) );
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders dynamically built & bound below.
                $wpdb->query( $wpdb->prepare( "DELETE FROM {$evidence} WHERE scan_id IN ({$placeholders})", ...$batch ) );
                $wpdb->query( $wpdb->prepare( "DELETE FROM {$findings} WHERE scan_id IN ({$placeholders})", ...$batch ) );
                $wpdb->query( $wpdb->prepare( "DELETE FROM {$snapshots} WHERE scan_id IN ({$placeholders})", ...$batch ) );
                $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", ...$batch ) );
                Migrations::log( sprintf( 'retention cleanup removed %d scans', (int) $deleted ) );
                return (int) $deleted;
        }

        private function hydrate( array $row ): array {
                $row['id']             = (int) $row['id'];
                $row['current_step']   = (int) $row['current_step'];
                $row['total_steps']    = (int) $row['total_steps'];
                $row['cancel_requested'] = (int) $row['cancel_requested'];
                $row['steps']          = json_decode( (string) $row['steps_json'], true ) ?: array();
                $row['scope']          = json_decode( (string) $row['scope_json'], true ) ?: array();
                $row['requested_by']   = (int) $row['requested_by'];
                $row['peak_memory_bytes'] = (int) $row['peak_memory_bytes'];
                return $row;
        }
}
