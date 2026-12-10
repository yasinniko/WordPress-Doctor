<?php
/**
 * SnapshotsRepository — تصویرهای لحظه‌ای نسخه‌دار برای مقایسهٔ قبل/بعد.
 *
 * مقایسه فقط در «شرایط همسان workload» معتبر است؛ در غیر این صورت
 * پیام صریح عدم قابلیت مقایسه نمایش داده می‌شود (همبستگی ≠ علیت).
 */

namespace WpDoctor\Infrastructure;

use WpDoctor\Infrastructure\Migrations;

defined( 'ABSPATH' ) || exit;

final class SnapshotsRepository {

	public function create( int $scan_id, string $label, string $workload_note, array $metrics ): int {
		global $wpdb;
		$metrics['meta'] = array(
			'wp_version' => get_bloginfo( 'version' ),
			'php_version' => PHP_VERSION,
			'locale'     => get_locale(),
		);
		$ok = $wpdb->insert(
			Migrations::table( 'snapshots' ),
			array(
				'scan_id'         => $scan_id,
				'label'          => substr( sanitize_text_field( $label ), 0, 191 ),
				'workload_note'  => substr( sanitize_text_field( $workload_note ), 0, 191 ),
				'created_at_gmt' => current_time( 'mysql', true ),
				'metrics_json'   => wp_json_encode( $metrics, JSON_UNESCAPED_UNICODE ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public function get( int $snapshot_id ): ?array {
		global $wpdb;
		$table = Migrations::table( 'snapshots' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $snapshot_id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	public function all( int $limit = 100 ): array {
		global $wpdb;
		$table = Migrations::table( 'snapshots' );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT " . (int) $limit, ARRAY_A );
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = $this->hydrate( $row );
		}
		return $out;
	}

	public function delete( int $snapshot_id ): bool {
		global $wpdb;
		$table = Migrations::table( 'snapshots' );
		return false !== $wpdb->delete( $table, array( 'id' => $snapshot_id ), array( '%d' ) );
	}

	/**
	 * مقایسهٔ دو snapshot.
	 *
	 * اگر workload_note دو تصویر یکسان نباشد، مقایسه «نامعتبر» اعلام می‌شود.
	 *
	 * @return array {comparable: bool, reason: string|null, fields: array}
	 */
	public function compare( int $a_id, int $b_id ): array {
		$a = $this->get( $a_id );
		$b = $this->get( $b_id );
		if ( ! $a || ! $b ) {
			return array( 'comparable' => false, 'reason' => 'یکی از تصاویر یافت نشد.', 'fields' => array() );
		}

		$comparable = ( $a['workload_note'] !== '' )
			&& ( $a['workload_note'] === $b['workload_note'] )
			&& ( $a['metrics']['meta']['wp_version'] === $b['metrics']['meta']['wp_version'] );

		$fields = array();
		foreach ( $this->comparable_keys() as $key => $label ) {
			$va = isset( $a['metrics'][ $key ] ) ? $a['metrics'][ $key ] : null;
			$vb = isset( $b['metrics'][ $key ] ) ? $b['metrics'][ $key ] : null;
			$fields[] = array(
				'key'   => $key,
				'label' => $label,
				'a'     => $va,
				'b'     => $vb,
				'delta' => ( is_numeric( $va ) && is_numeric( $vb ) ) ? ( $vb - $va ) : null,
			);
		}

		if ( ! $comparable ) {
			return array(
				'comparable' => false,
				'reason'     => 'شرایط workload دو تصویر یکسان نیست؛ اعداد قابل مقایسهٔ معتبر نیستند و تفاوت‌ها لزوماً نتیجهٔ تغییر نیست.',
				'fields'     => $fields,
			);
		}
		return array( 'comparable' => true, 'reason' => null, 'fields' => $fields );
	}

	/** کلیدهای قابل مقایسه با برچسب فارسی. */
	public function comparable_keys(): array {
		return array(
			'autoload_size_approx_bytes' => 'حجم تقریبی autoload (بایت)',
			'options_total_count'         => 'تعداد کل گزینه‌ها',
			'autoload_options_count'      => 'تعداد گزینه‌های autoload',
			'cron_overdue_count'         => 'رویدادهای کرون عقب‌افتاده',
			'as_failed_count'            => 'شکست‌های Action Scheduler',
			'php_error_count_7d'         => 'خطاهای PHP ثبت‌شده (بازهٔ لاگ)',
			'active_plugins'             => 'تعداد افزونه‌های فعال',
			'findings_high_plus'         => 'یافته‌های با شدت بالا و بحرانی',
		);
	}

	private function hydrate( array $row ): array {
		return array(
			'id'            => (int) $row['id'],
			'scan_id'       => (int) $row['scan_id'],
			'label'         => (string) $row['label'],
			'workload_note' => (string) $row['workload_note'],
			'created_at_gmt' => (string) $row['created_at_gmt'],
			'metrics'       => json_decode( (string) $row['metrics_json'], true ) ?: array(),
		);
	}
}
