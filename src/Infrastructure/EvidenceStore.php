<?php
/**
 * EvidenceStore — ذخیره/خواندن شواهد (فقط دادهٔ redact‌شده). (WPD-CORE-002, R004)
 *
 * R004:
 *  - replace_for_collector: ذخیرهٔ idempotent هر گام — تکرارِ (retry) یک گام پس از
 *    crash هرگز Evidence تکراری تولید نمی‌کند (حذف + درج اتمیک در سطح منبع).
 *  - تضمین نهایی redaction در لایهٔ ذخیره — حتی اگر collector فراموش کند.
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Domain\Evidence;
use WpDoctor\Infrastructure\Migrations;
use WpDoctor\Security\Redactor;

defined( 'ABSPATH' ) || exit;

final class EvidenceStore {

        public function save( int $scan_id, Evidence $evidence ): int {
                global $wpdb;
                $data = $evidence->to_array();
                $data = $this->redact_evidence( $data );

                $ok = $wpdb->insert(
                        Migrations::table( 'evidence' ),
                        array(
                                'scan_id'           => $scan_id,
                                'source'            => substr( (string) $data['source'], 0, 40 ),
                                'collector_version' => substr( (string) $data['collector_version'], 0, 32 ),
                                'captured_at_gmt'   => $this->mysql_utc( (string) $data['timestamp_utc'] ),
                                'status'            => substr( (string) $data['status'], 0, 20 ),
                                'data_json'         => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
                        ),
                        array( '%d', '%s', '%s', '%s', '%s', '%s' )
                );
                return $ok ? (int) $wpdb->insert_id : 0;
        }

        /**
         * ذخیرهٔ idempotent شواهد یک collector برای یک اسکن (replace-by-source).
         * قبل از درج، شواهد قبلی همان scan+source حذف می‌شوند تا retry پس از
         * crash هرگز رکورد تکراری ایجاد نکند.
         *
         * @param Evidence[] $evidences
         * @return int تعداد ذخیره‌شده
         */
        public function replace_for_collector( int $scan_id, string $source, array $evidences ): int {
                $this->delete_for_collector( $scan_id, $source );
                $saved = 0;
                foreach ( $evidences as $evidence ) {
                        if ( ! $evidence instanceof Evidence ) {
                                continue;
                        }
                        if ( 0 !== $this->save( $scan_id, $evidence ) ) {
                                ++$saved;
                        }
                }
                return $saved;
        }

        public function delete_for_collector( int $scan_id, string $source ): void {
                global $wpdb;
                $wpdb->delete(
                        Migrations::table( 'evidence' ),
                        array( 'scan_id' => $scan_id, 'source' => substr( $source, 0, 40 ) ),
                        array( '%d', '%s' )
                );
        }

        /** شمارش شواهد یک منبع (برای تست‌های idempotency). */
        public function count_for_collector( int $scan_id, string $source ): int {
                global $wpdb;
                $table = Migrations::table( 'evidence' );
                return (int) $wpdb->get_var(
                        $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scan_id = %d AND source = %s", $scan_id, $source )
                );
        }

        public function for_scan( int $scan_id, int $limit = 200 ): array {
                global $wpdb;
                $table = Migrations::table( 'evidence' );
                $rows  = $wpdb->get_results(
                        $wpdb->prepare( "SELECT * FROM {$table} WHERE scan_id = %d ORDER BY id ASC LIMIT %d", $scan_id, $limit ),
                        ARRAY_A
                );
                $out = array();
                foreach ( (array) $rows as $row ) {
                        $out[] = array(
                                'id'      => (int) $row['id'],
                                'scan_id' => (int) $row['scan_id'],
                                'evidence' => Evidence::from_array( json_decode( (string) $row['data_json'], true ) ?: array() ),
                        );
                }
                return $out;
        }

        public function get_by_ref( string $ref ): ?Evidence {
                if ( ! preg_match( '/^ev-(\d+)$/', $ref, $m ) ) {
                        return null;
                }
                global $wpdb;
                $table = Migrations::table( 'evidence' );
                $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $m[1] ), ARRAY_A );
                if ( ! $row ) {
                        return null;
                }
                return Evidence::from_array( json_decode( (string) $row['data_json'], true ) ?: array() );
        }

        public function ref_for_id( int $id ): string {
                return 'ev-' . $id;
        }

        /** redaction نهایی لایهٔ ذخیره (فقط داده؛ نه ساختار). */
        private function redact_evidence( array $data ): array {
                $data['measurements'] = Redactor::array_walk( (array) ( $data['measurements'] ?? array() ) );
                $data['sampling']     = Redactor::array_walk( (array) ( $data['sampling'] ?? array() ) );
                $data['error']        = null === ( $data['error'] ?? null ) ? null : Redactor::text( (string) $data['error'] );
                return $data;
        }

        private function mysql_utc( string $iso ): string {
                $ts = strtotime( $iso );
                return gmdate( 'Y-m-d H:i:s', $ts ? $ts : time() );
        }
}
