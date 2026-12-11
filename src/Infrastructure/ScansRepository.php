<?php
/**
 * مخزن اسکن‌ها — وضعیت، lease/fencing، گام‌ها، بودجهٔ تجمعی. (WPD-CORE-001, R004)
 *
 * معماری R004:
 *  - Atomic scan creation: INSERT..SELECT..WHERE NOT EXISTS — ایجاد دو اسکن
 *    فعال هم‌زمان در سطح دیتابیس غیرممکن است (MySQL و SQLite).
 *  - State machine صریح: هر گذار معتبر + reason + timestamp.
 *  - Lease با fencing token: هر acquire توکن را زیاد می‌کند؛ نوشتن وضعیت/گام
 *    فقط با توکن معتبر ممکن است (worker منقضی‌شده دیگر نمی‌نویسد).
 *  - CAS گذار وضعیت: set_status_cas گذار را اتمیک شرطی می‌کند.
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Domain\Scope;
use WpDoctor\Infrastructure\Migrations;

defined( 'ABSPATH' ) || exit;

/** پرتاب هنگام از دست رفتن lease در حین نوشتن (worker دوم/انقضا). */
final class WpdtLeaseLostException extends \RuntimeException {
}

final class ScansRepository {

        public const ST_QUEUED    = 'queued';
        public const ST_RUNNING   = 'running';
        public const ST_COMPLETED = 'completed';
        public const ST_PARTIAL   = 'partial';
        public const ST_FAILED    = 'failed';
        public const ST_CANCELLED = 'cancelled';

        /** مدت اعتبار lease بر حسب ثانیه. */
        public const LEASE_TTL = 90;

        /** ماشین وضعیت: گذارهای مجاز. */
        public const TRANSITIONS = array(
                self::ST_QUEUED    => array( self::ST_RUNNING, self::ST_FAILED, self::ST_CANCELLED ),
                self::ST_RUNNING   => array( self::ST_RUNNING, self::ST_COMPLETED, self::ST_PARTIAL, self::ST_FAILED, self::ST_CANCELLED ),
                self::ST_COMPLETED => array(),
                self::ST_PARTIAL   => array(),
                self::ST_FAILED    => array(),
                self::ST_CANCELLED => array(),
        );

        public static function is_final( string $status ): bool {
                return in_array( $status, array( self::ST_COMPLETED, self::ST_PARTIAL, self::ST_FAILED, self::ST_CANCELLED ), true );
        }

        /**
         * ایجاد اتمیک اسکن — اگر اسکن فعالی وجود داشته باشد هیچ ردیفی ساخته نمی‌شود.
         *
         * @return int شناسهٔ اسکن یا ۰ (اسکن فعال موجود / خطا).
         */
        public function create( array $collector_ids, bool $with_query_sampling, bool $with_log_analysis, int $user_id ): int {
                global $wpdb;
                $table = Migrations::table( 'scans' );

                $steps = array();
                foreach ( $collector_ids as $cid ) {
                        $steps[] = array(
                                'id'     => $cid,
                                'status' => 'pending', // pending|running|done|failed|skipped
                                'note'   => null,
                        );
                }

                $scope_json = wp_json_encode( ( new Scope( $collector_ids, $with_query_sampling, $with_log_analysis ) )->to_array() );
                $steps_json = wp_json_encode( $steps );
                $now        = current_time( 'mysql', true );

                // INSERT اتمیک: فقط وقتی هیچ اسکن فعالی نیست (قابل حمل بین MySQL و SQLite
                // با derived table بدون وابستگی به FROM DUAL).
                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "INSERT INTO {$table}
                                 (created_at_gmt, status, status_changed_at_gmt, scope_json, steps_json, current_step, total_steps, requested_by, wp_version, php_version)
                                 SELECT %s, %s, %s, %s, %s, %d, %d, %d, %s, %s
                                 FROM (SELECT 1) AS init
                                 WHERE NOT EXISTS (
                                        SELECT 1 FROM {$table} WHERE status IN ('" . self::ST_QUEUED . "','" . self::ST_RUNNING . "')
                                 )",
                                $now,
                                self::ST_QUEUED,
                                $now,
                                $scope_json,
                                $steps_json,
                                0,
                                count( $steps ),
                                $user_id,
                                get_bloginfo( 'version' ),
                                PHP_VERSION
                        )
                );
                if ( 1 !== (int) $affected ) {
                        return 0;
                }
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

        /** ثبت heartbeat فعالیت اسکن. */
        public function heartbeat( int $scan_id ): void {
                set_transient( 'wpdt_scan_hb_' . $scan_id, time(), self::LEASE_TTL );
        }

        /**
         * گرفتن lease + افزایش fencing token.
         *
         * @return int توکن جدید (≥۱) یا ۰ اگر lease در دست worker دیگر بود.
         */
        public function acquire_lease( int $scan_id, string $owner ): int {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $now   = current_time( 'mysql', true );
                $exp   = gmdate( 'Y-m-d H:i:s', time() + self::LEASE_TTL );

                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table}
                                 SET lease_owner = %s, lease_expires_gmt = %s, status = %s, fence_token = fence_token + 1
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
                if ( 1 !== (int) $affected ) {
                        return 0;
                }

                $token = $wpdb->get_var(
                        $wpdb->prepare( "SELECT fence_token FROM {$table} WHERE id = %d AND lease_owner = %s", $scan_id, $owner )
                );
                return (int) $token;
        }

        /**
         * تمدید lease برای همان owner (worker طولانی‌مدت).
         */
        public function renew_lease( int $scan_id, string $owner ): bool {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $exp   = gmdate( 'Y-m-d H:i:s', time() + self::LEASE_TTL );
                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table} SET lease_expires_gmt = %s WHERE id = %d AND lease_owner = %s",
                                $exp,
                                $scan_id,
                                $owner
                        )
                );
                return 1 === (int) $affected;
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

        /**
         * گذار وضعیت با CAS — اتمیک، با اعتبارسنجی ماشین وضعیت، reason و timestamp.
         *
         * @param string $status وضعیت جدید
         * @param array  $from  وضعیت‌های مجاز فعلی (CAS). خالی = هر وضعیت (بدون شرط).
         * @param string|null $lease_owner اگر داده شود، مالکیت lease هم بررسی می‌شود.
         */
        public function set_status_cas( int $scan_id, string $status, array $from = array(), ?string $reason = null, ?string $lease_owner = null ): bool {
                global $wpdb;
                $table = Migrations::table( 'scans' );

                // اعتبارسنجی گذار با ماشین وضعیت (خوانده‌شده از وضعیت فعلی).
                $current = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $scan_id ) );
                if ( null === $current ) {
                        return false;
                }
                if ( isset( self::TRANSITIONS[ $current ] ) && ! in_array( $status, self::TRANSITIONS[ $current ], true ) ) {
                        Migrations::log( sprintf( 'invalid transition scan=%d %s->%s rejected', $scan_id, $current, $status ) );
                        return false;
                }

                // ساخت پرس‌وجو با ترتیب دقیق placeholderها.
                $now        = current_time( 'mysql', true );
                $set_parts  = array( 'status = %s', 'status_changed_at_gmt = %s' );
                $args       = array( $status, $now );
                if ( null !== $reason ) {
                        $set_parts[] = 'reason = %s';
                        $args[]      = substr( $reason, 0, 255 );
                }
                if ( self::is_final( $status ) ) {
                        $set_parts[] = 'completed_at_gmt = %s';
                        $args[]      = $now;
                        $set_parts[] = 'lease_owner = NULL';
                        $set_parts[] = 'lease_expires_gmt = NULL';
                }
                $where_parts = array( 'id = %d' );
                $args[]      = $scan_id;
                if ( array() !== $from ) {
                        $in           = implode( ',', array_fill( 0, count( $from ), '%s' ) );
                        $where_parts[] = "status IN ({$in})";
                        $args          = array_merge( $args, $from );
                }
                if ( null !== $lease_owner ) {
                        $where_parts[] = 'lease_owner = %s';
                        $args[]        = $lease_owner;
                }

                $sql      = "UPDATE {$table} SET " . implode( ', ', $set_parts ) . ' WHERE ' . implode( ' AND ', $where_parts );
                $affected = $wpdb->query( $wpdb->prepare( $sql, ...$args ) );
                return 1 === (int) $affected;
        }

        /** سازگار با API قبلی — بدون CAS (تمام گذارها با ماشین وضعیت اعتبارسنجی می‌شوند). */
        public function set_status( int $scan_id, string $status, ?string $reason = null ): void {
                $this->set_status_cas( $scan_id, $status, array(), $reason );
        }

        public function request_cancel( int $scan_id ): void {
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $wpdb->update( $table, array( 'cancel_requested' => 1 ), array( 'id' => $scan_id ) );
        }

        /**
         * ذخیرهٔ گام‌ها با fencing — فقط وقتی lease همچنان مال ماست.
         *
         * @throws WpdtLeaseLostException اگر lease از دست رفت.
         */
        public function save_steps( int $scan_id, array $steps, int $current_step, ?int $peak_memory = null, ?string $lease_owner = null ): void {
                global $wpdb;
                $table = Migrations::table( 'scans' );

                if ( null !== $lease_owner ) {
                        $sql  = "UPDATE {$table} SET steps_json = %s, current_step = %d"
                              . ( null !== $peak_memory ? ', peak_memory_bytes = %d' : '' )
                              . ' WHERE id = %d AND lease_owner = %s';
                        $args = array_merge(
                                array( wp_json_encode( $steps ), $current_step ),
                                null !== $peak_memory ? array( $peak_memory ) : array(),
                                array( $scan_id, $lease_owner )
                        );
                        $affected = $wpdb->query( $wpdb->prepare( $sql, ...$args ) );
                        if ( 1 !== (int) $affected ) {
                                throw new WpdtLeaseLostException( 'lease lost while saving steps' );
                        }
                        return;
                }

                $data = array(
                        'steps_json'   => wp_json_encode( $steps ),
                        'current_step' => $current_step,
                );
                if ( null !== $peak_memory ) {
                        $data['peak_memory_bytes'] = $peak_memory;
                }
                $wpdb->update( $table, $data, array( 'id' => $scan_id ) );
        }

        /**
         * افزودن مصرف تجمعی بودجه (JSON ادغام‌شونده).
         */
        public function add_budget_usage( int $scan_id, string $lease_owner, array $delta ): void {
                $scan = $this->get( $scan_id );
                if ( null === $scan ) {
                        return;
                }
                $current = is_array( $scan['budget_used'] ) ? $scan['budget_used'] : array();
                $merged  = $current;
                foreach ( $delta as $key => $value ) {
                        $merged[ $key ] = ( isset( $merged[ $key ] ) && is_numeric( $merged[ $key ] ) && is_numeric( $value ) )
                                ? $merged[ $key ] + $value
                                : $value;
                }
                global $wpdb;
                $table = Migrations::table( 'scans' );
                $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table} SET budget_used_json = %s WHERE id = %d AND lease_owner = %s",
                                wp_json_encode( $merged ),
                                $scan_id,
                                $lease_owner
                        )
                );
        }

        /**
         * نگهداری داده‌ها (retention): حذف دسته‌ای اسکن‌های قدیمی.
         */
        public function enforce_retention( int $keep_scans, int $keep_days ): int {
                global $wpdb;
                $keep_scans = max( 5, min( 500, $keep_scans ) );
                $keep_days  = max( 7, min( 3650, $keep_days ) );

                $cutoff_date = gmdate( 'Y-m-d H:i:s', time() - $keep_days * DAY_IN_SECONDS );
                $table        = Migrations::table( 'scans' );
                $evidence     = Migrations::table( 'evidence' );
                $findings     = Migrations::table( 'findings' );
                $snapshots    = Migrations::table( 'snapshots' );
                $final_states = "'" . implode( "','", array( self::ST_COMPLETED, self::ST_PARTIAL, self::ST_FAILED, self::ST_CANCELLED ) ) . "'";

                $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status IN ({$final_states})" );
                $ids   = array();
                if ( $total > $keep_scans ) {
                        $excess = $total - $keep_scans;
                        $ids    = (array) $wpdb->get_col(
                                $wpdb->prepare( "SELECT id FROM {$table} WHERE status IN ({$final_states}) ORDER BY id ASC LIMIT %d", $excess )
                        );
                }
                $date_ids = (array) $wpdb->get_col(
                        $wpdb->prepare( "SELECT id FROM {$table} WHERE status IN ({$final_states}) AND created_at_gmt < %s", $cutoff_date )
                );
                $ids = array_values( array_unique( array_map( 'intval', array_merge( $ids, $date_ids ) ) ) );

                if ( array() === $ids ) {
                        return 0;
                }
                $batch = array_slice( $ids, 0, 200 );
                $batch = array_map( 'intval', $batch );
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
                $row['id']               = (int) $row['id'];
                $row['current_step']     = (int) $row['current_step'];
                $row['total_steps']      = (int) $row['total_steps'];
                $row['cancel_requested'] = (int) $row['cancel_requested'];
                $row['fence_token']      = isset( $row['fence_token'] ) ? (int) $row['fence_token'] : 0;
                $row['steps']            = json_decode( (string) $row['steps_json'], true ) ?: array();
                $row['scope']            = json_decode( (string) $row['scope_json'], true ) ?: array();
                $row['requested_by']     = (int) $row['requested_by'];
                $row['peak_memory_bytes'] = (int) $row['peak_memory_bytes'];
                $row['budget_used']      = isset( $row['budget_used_json'] ) ? ( json_decode( (string) $row['budget_used_json'], true ) ?: array() ) : array();
                return $row;
        }
}
