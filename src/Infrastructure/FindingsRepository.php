<?php
/**
 * FindingsRepository — ذخیره/خواندن یافته‌ها + سرکوب false positive + dedup.
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Domain\Finding;
use WpDoctor\Infrastructure\Migrations;

defined( 'ABSPATH' ) || exit;

final class FindingsRepository {

        public function save_all( int $scan_id, array $findings ): void {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                foreach ( $findings as $finding ) {
                        if ( ! $finding instanceof Finding ) {
                                continue;
                        }
                        $data = $finding->to_array();
                        $wpdb->insert(
                                $table,
                                array(
                                        'scan_id'           => $scan_id,
                                        'rule_id'           => substr( (string) $data['rule_id'], 0, 40 ),
                                        'rule_version'      => substr( (string) $data['rule_version'], 0, 32 ),
                                        'severity'          => substr( (string) $data['severity'], 0, 12 ),
                                        'classification'    => substr( (string) $data['classification'], 0, 32 ),
                                        'dedup_key'         => substr( (string) $data['dedup_key'], 0, 191 ),
                                        'status'            => substr( (string) $data['status'], 0, 12 ),
                                        'suppressed_reason' => $data['suppressed_reason'],
                                        'suppressed_at_gmt' => $data['suppressed_at'] ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $data['suppressed_at'] ) ) : null,
                                        'created_at_gmt'    => current_time( 'mysql', true ),
                                        'data_json'         => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
                                )
                        );
                }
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
                        $out[] = Finding::from_array( json_decode( (string) $row['data_json'], true ) ?: array() );
                }
                return $out;
        }

        /** مانند for_scan ولی با نگاشت «id دیتابیس => Finding» (برای سرکوب FP). */
        public function for_scan_with_ids( int $scan_id, int $limit = 500 ): array {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                $rows  = $wpdb->get_results(
                        $wpdb->prepare( "SELECT id, data_json FROM {$table} WHERE scan_id = %d ORDER BY id ASC LIMIT %d", $scan_id, $limit ),
                        ARRAY_A
                );
                $out = array();
                foreach ( (array) $rows as $row ) {
                        $out[ (int) $row['id'] ] = Finding::from_array( json_decode( (string) $row['data_json'], true ) ?: array() );
                }
                return $out;
        }

        /** سرکوب false positive برای آینده: بر اساس rule_id + dedup_key. */
        public function suppress( string $rule_id, string $dedup_key, string $reason ): bool {
                global $wpdb;
                $table = Migrations::table( 'findings' );
                $now   = current_time( 'mysql', true );
                $reason = substr( $reason, 0, 1000 );

                // ثبت سیاست سرکوب در option برای اعمال در اسکن‌های بعدی.
                $registry = get_option( 'wpdt_fp_registry', array() );
                if ( ! is_array( $registry ) ) {
                        $registry = array();
                }
                $key = md5( $rule_id . '|' . $dedup_key );
                $registry[ $key ] = array(
                        'rule_id'    => $rule_id,
                        'dedup_key'  => $dedup_key,
                        'reason'     => $reason,
                        'at'         => gmdate( 'c' ),
                );
                if ( count( $registry ) > 500 ) {
                        $registry = array_slice( $registry, -500, null, true );
                }
                update_option( 'wpdt_fp_registry', $registry, false );

                // اعمال روی یافته‌های موجود اسکن‌های قبلی.
                $affected = $wpdb->query(
                        $wpdb->prepare(
                                "UPDATE {$table}
                                 SET status = 'suppressed', suppressed_reason = %s, suppressed_at_gmt = %s
                                 WHERE rule_id = %s AND dedup_key = %s AND status = 'active'",
                                $reason,
                                $now,
                                $rule_id,
                                $dedup_key
                        )
                );
                return $affected !== false;
        }

        /** فهرست سرکوب‌ها برای اعمال در ارزیابی قواعد. */
        public function suppression_registry(): array {
                $registry = get_option( 'wpdt_fp_registry', array() );
                return is_array( $registry ) ? $registry : array();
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
}
