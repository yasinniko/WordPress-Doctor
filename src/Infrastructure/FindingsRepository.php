<?php
/**
 * FindingsRepository — ذخیره/خواندن یافته‌ها + سرکوب FP با دامنه/انقضا. (WPD-CORE-002/003, R004)
 *
 * R004:
 *  - save_all جایگزین‌کننده است (replace-by-scan): نهایی‌سازی تکراری (retry /
 *    دو worker) هرگز یافتهٔ تکراری تولید نمی‌کند.
 *  - ستون‌های دیتابیس منبع معتبر «وضعیت چرخهٔ حیات» هستند؛ خواندن از
 *    data_json با ستون‌ها همگام‌سازی می‌شود (data consistency).
 *  - سرکوب دارای reason، زمان، دامنه و سیاست بازبینی/انقضاست؛ سرکوب قدیمیِ
 *    منقضی‌شده خودکار بی‌اثر می‌شود (مسئلهٔ جدید با شرایط متفاوت دوباره ظاهر می‌شود).
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Domain\Finding;
use WpDoctor\Infrastructure\Migrations;

defined( 'ABSPATH' ) || exit;

final class FindingsRepository {

        /** بازبینی سرکوب پس از این مدت (روز) — پیش‌فرض سیاست محصول. */
        public const SUPPRESS_REVIEW_DAYS = 90;

        /**
         * ذخیرهٔ idempotent یافته‌های یک اسکن — ابتدا حذف ردیف‌های قبلی همان اسکن.
         *
         * @param Finding[] $findings
         * @return int
         */
        public function save_all( int $scan_id, array $findings ): int {
                global $wpdb;
                $table = Migrations::table( 'findings' );

                // Idempotency: نهایی‌سازی مجدد نباید یافتهٔ تکراری بسازد.
                $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scan_id = %d", $scan_id ) );
                if ( $existing > 0 ) {
                        $this->delete_scan_findings( $scan_id );
                }

                $saved = 0;
                foreach ( $findings as $finding ) {
                        if ( ! $finding instanceof Finding ) {
                                continue;
                        }
                        $data = $finding->to_array();
                        $ok = $wpdb->insert(
                                $table,
                                array(
                                        'scan_id'            => $scan_id,
                                        'rule_id'            => substr( (string) $data['rule_id'], 0, 40 ),
                                        'rule_version'       => substr( (string) $data['rule_version'], 0, 32 ),
                                        'severity'           => substr( (string) $data['severity'], 0, 12 ),
                                        'classification'    => substr( (string) $data['classification'], 0, 32 ),
                                        'dedup_key'          => substr( (string) $data['dedup_key'], 0, 191 ),
                                        'status'             => substr( (string) $data['status'], 0, 12 ),
                                        'suppressed_reason'  => $data['suppressed_reason'],
                                        'suppressed_at_gmt'  => $data['suppressed_at'] ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $data['suppressed_at'] ) ) : null,
                                        'suppressed_scope'   => 'rule+dedup',
                                        'suppressed_until_gmt' => $this->suppressed_until( (string) $data['suppressed_at'] ),
                                        'created_at_gmt'     => current_time( 'mysql', true ),
                                        'data_json'          => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
                                )
                        );
                        if ( false !== $ok ) {
                                ++$saved;
                        }
                }
                return $saved;
        }

        public function for_scan( int $scan_id, int $limit = 500 ): array {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                $rows  = $wpdb->get_results(
                        $wpdb->prepare( "SELECT * FROM {$table} WHERE scan_id = %d ORDER BY id ASC LIMIT %d", $scan_id, $limit ),
                        ARRAY_A
                );
                $out = array();
                foreach ( (array) $rows as $row ) {
                        $out[] = $this->hydrate_row( $row );
                }
                return $out;
        }

        /** مانند for_scan ولی با نگاشت «id دیتابیس => Finding» (برای سرکوب FP). */
        public function for_scan_with_ids( int $scan_id, int $limit = 500 ): array {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                $rows  = $wpdb->get_results(
                        $wpdb->prepare( "SELECT * FROM {$table} WHERE scan_id = %d ORDER BY id ASC LIMIT %d", $scan_id, $limit ),
                        ARRAY_A
                );
                $out = array();
                foreach ( (array) $rows as $row ) {
                        $out[ (int) $row['id'] ] = $this->hydrate_row( $row );
                }
                return $out;
        }

        /**
         * همگام‌سازی data_json با ستون‌های معتبر دیتابیس (منبع حقیقت: ستون‌ها).
         * ستون‌های چرخهٔ حیات (status/suppressed_*) بر decoded json اولویت دارند
         * تا داشبورد، REST و خروجی CSV همیشه همسان باشند.
         */
        private function hydrate_row( array $row ): Finding {
                $data = json_decode( (string) $row['data_json'], true ) ?: array();
                if ( isset( $row['status'] ) ) {
                        $data['status'] = (string) $row['status'];
                }
                if ( 'suppressed' === ( $data['status'] ?? '' ) ) {
                        $data['suppressed_reason'] = $row['suppressed_reason'] ?? ( $data['suppressed_reason'] ?? '' );
                        $data['suppressed_at']     = ! empty( $row['suppressed_at_gmt'] )
                                ? (string) $row['suppressed_at_gmt']
                                : ( $data['suppressed_at'] ?? '' );
                }
                return Finding::from_array( $data );
        }

        /**
         * سرکوب false positive: با reason، زمان، دامنه و سیاست بازبینی/انقضا.
         *
         * @param string      $rule_id
         * @param string      $dedup_key  فقط همین ترکیب قاعده+شرط سرکوب می‌شود؛
         *                 مسئلهٔ جدید با شرایط متفاوت (dedup_key دیگر) دوباره ظاهر می‌شود.
         * @param string      $reason
         * @param int|null    $review_days سیاست بازبینی (پیش‌فرض ۹۰ روز؛ max 365).
         */
        public function suppress( string $rule_id, string $dedup_key, string $reason, ?int $review_days = null ): bool {
                global $wpdb;
                $table  = Migrations::table( 'findings' );
                $now    = current_time( 'mysql', true );
                $reason = substr( $reason, 0, 1000 );

                $review_days = max( 1, min( 365, $review_days ?? self::SUPPRESS_REVIEW_DAYS ) );
                $until_gmt   = gmdate( 'Y-m-d H:i:s', time() + $review_days * DAY_IN_SECONDS );

                // ثبت سیاست سرکوب در option برای اعمال در اسکن‌های بعدی.
                $registry = get_option( 'wpdt_fp_registry', array() );
                if ( ! is_array( $registry ) ) {
                        $registry = array();
                }
                $key = md5( $rule_id . '|' . $dedup_key );
                $registry[ $key ] = array(
                        'rule_id'     => $rule_id,
                        'dedup_key'   => $dedup_key,
                        'reason'      => $reason,
                        'at'          => gmdate( 'c' ),
                        'scope'       => 'rule+dedup',
                        'expires_gmt' => $until_gmt,
                );
                if ( count( $registry ) > 500 ) {
                        $registry = array_slice( $registry, -500, null, true );
                }
                update_option( 'wpdt_fp_registry', $registry, false );

                // اعمال روی یافته‌های موجود.
                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table}
                                 SET status = 'suppressed', suppressed_reason = %s, suppressed_at_gmt = %s,
                                     suppressed_scope = %s, suppressed_until_gmt = %s
                                 WHERE rule_id = %s AND dedup_key = %s AND status = 'active'",
                                $reason,
                                $now,
                                'rule+dedup',
                                $until_gmt,
                                $rule_id,
                                $dedup_key
                        )
                );
                return false !== $affected;
        }

        /** حذف سرکوب (Unsuppress) — یافته‌ها دوباره فعال می‌شوند. */
        public function unsuppress( string $rule_id, string $dedup_key ): bool {
                global $wpdb;
                $table = Migrations::table( 'findings' );

                $registry = get_option( 'wpdt_fp_registry', array() );
                if ( is_array( $registry ) ) {
                        unset( $registry[ md5( $rule_id . '|' . $dedup_key ) ] );
                        update_option( 'wpdt_fp_registry', $registry, false );
                }

                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table}
                                 SET status = 'active', suppressed_reason = NULL, suppressed_at_gmt = NULL,
                                     suppressed_scope = NULL, suppressed_until_gmt = NULL
                                 WHERE rule_id = %s AND dedup_key = %s AND status = 'suppressed'",
                                $rule_id,
                                $dedup_key
                        )
                );
                return false !== $affected;
        }

        /** فهرست سرکوب‌های «معتبر و منقضی‌نشده» برای اعمال در ارزیابی قواعد. */
        public function suppression_registry(): array {
                $registry = get_option( 'wpdt_fp_registry', array() );
                if ( ! is_array( $registry ) ) {
                        return array();
                }
                $now = time();
                $valid = array();
                foreach ( $registry as $key => $entry ) {
                        if ( empty( $entry['expires_gmt'] ) ) {
                                $valid[ $key ] = $entry; // بدون انقضا (سازگاری قدیمی)
                                continue;
                        }
                        $expires = strtotime( (string) $entry['expires_gmt'] );
                        if ( false !== $expires && $expires > $now ) {
                                $valid[ $key ] = $entry;
                        }
                }
                return $valid;
        }

        public function delete_scan_findings( int $scan_id ): void {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                $wpdb->delete( $table, array( 'scan_id' => $scan_id ), array( '%d' ) );
        }

        /** شمارش بر اساس شدت برای داشبورد/گزارش. */
        public function counts_by_severity( int $scan_id ): array {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                $rows  = $wpdb->get_results(
                        $wpdb->prepare(
                                "SELECT severity, COUNT(*) AS c FROM {$table}
                                 WHERE scan_id = %d AND status = 'active' AND classification != 'insufficient_evidence'
                                 GROUP BY severity",
                                $scan_id
                        ),
                        ARRAY_A
                );
                $out = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 );
                foreach ( (array) $rows as $row ) {
                        $out[ $row['severity'] ] = (int) $row['c'];
                }
                return $out;
        }

        /** تاریخ انقضای سرکوب برای یک suppressed_at داده‌شده. */
        private function suppressed_until( string $suppressed_at ): ?string {
                $ts = strtotime( $suppressed_at );
                if ( false === $ts || '' === $suppressed_at ) {
                        return null;
                }
                return gmdate( 'Y-m-d H:i:s', $ts + self::SUPPRESS_REVIEW_DAYS * DAY_IN_SECONDS );
        }
}
