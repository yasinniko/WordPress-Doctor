<?php
/**
 * EvidenceStore — ذخیره/خواندن شواهد (فقط دادهٔ redact‌شده).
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
		// تضمین نهایی redact — حتی اگر collector فراموش کرده باشد.
		$data['measurements'] = Redactor::array_walk( (array) $data['measurements'] );
		$data['sampling']    = Redactor::array_walk( (array) $data['sampling'] );
		$data['error']       = null === $data['error'] ? null : Redactor::text( (string) $data['error'] );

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
				'id'     => (int) $row['id'],
				'scan_id' => (int) $row['scan_id'],
				'evidence' => Evidence::from_array( json_decode( (string) $row['data_json'], true ) ?: array() ),
			);
		}
		return $out;
	}

	public function get_by_ref( string $ref ): ?Evidence {
		// ref قالب: "ev-123"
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

	private function mysql_utc( string $iso ): string {
		$ts = strtotime( $iso );
		return gmdate( 'Y-m-d H:i:s', $ts ? $ts : time() );
	}
}
