<?php
/**
 * صفحهٔ تصاویر لحظه‌ای — ساخت از اسکن کامل، فهرست و مقایسه.
 *
 * مقایسه فقط با «شرایط workload یکسان» معتبر است؛ در غیر این صورت
 * پیام صریح عدم قابلیت مقایسه نمایش داده می‌شود.
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\SnapshotsRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class SnapshotsPage {

	public static function render(): void {
		if ( ! Capabilities::can_run_scan() ) {
			wp_die( 'دسترسی ندارید.' );
		}

		// ساخت تصویر لحظه‌ای (POST با nonce — صفحهٔ مدیریت خود افزونه).
		$notice = null;
		if ( isset( $_POST['wpdt_create_snapshot'] ) && check_admin_referer( 'wpdt_snapshot_action', 'wpdt_snapshot_nonce' ) ) {
			$scan_id = isset( $_POST['scan_id'] ) ? (int) $_POST['scan_id'] : 0;
			$label   = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
			$workload = isset( $_POST['workload_note'] ) ? sanitize_text_field( wp_unslash( $_POST['workload_note'] ) ) : '';
			if ( $scan_id > 0 ) {
				$created = self::create_snapshot_for_scan( $scan_id, $label, $workload );
				$notice  = $created
					? array( 'type' => 'success', 'text' => 'تصویر لحظه‌ای ساخته شد.' )
					: array( 'type' => 'error', 'text' => 'ساخت تصویر ناموفق بود؛ اسکن کامل و بدون خطا باشد.' );
			}
		}

		$snapshots_repo = new SnapshotsRepository();
		$scans_repo     = new ScansRepository();
		$snapshots      = $snapshots_repo->all( 50 );

		$completed_scans = array();
		foreach ( ( $GLOBALS['wpdb']->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT id FROM {$GLOBALS['wpdb']->prefix}wpdt_scans WHERE status IN ('completed','partial') ORDER BY id DESC LIMIT 20"
		) ?: array() ) as $sid ) {
			$s = $scans_repo->get( (int) $sid );
			if ( $s ) {
				$completed_scans[] = $s;
			}
		}

		// مقایسه.
		$cmp_a = isset( $_GET['cmp_a'] ) ? (int) $_GET['cmp_a'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cmp_b = isset( $_GET['cmp_b'] ) ? (int) $_GET['cmp_b'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$comparison = null;
		if ( $cmp_a > 0 && $cmp_b > 0 && $cmp_a !== $cmp_b ) {
			$comparison = $snapshots_repo->compare( $cmp_a, $cmp_b );
		}

		include WPDT_DIR . 'templates/admin/snapshots.php';
	}

	/** ساخت تصویر از شواهد یک اسکن تکمیل‌شده. */
	public static function create_snapshot_for_scan( int $scan_id, string $label, string $workload_note ): bool {
		$scans_repo = new ScansRepository();
		$scan       = $scans_repo->get( $scan_id );
		if ( ! $scan || ! in_array( $scan['status'], array( 'completed', 'partial' ), true ) ) {
			return false;
		}

		$store     = new EvidenceStore();
		$metrics   = array(
			'autoload_size_approx_bytes' => null,
			'options_total_count'         => null,
			'autoload_options_count'      => null,
			'cron_overdue_count'         => null,
			'as_failed_count'            => null,
			'php_error_count_7d'         => null,
			'active_plugins'             => null,
			'findings_high_plus'         => null,
		);

		foreach ( $store->for_scan( $scan_id ) as $row ) {
			$ev  = $row['evidence'];
			$m   = $ev->measurements();
			switch ( $ev->method() ) {
				case 'bounded_batch':
					if ( is_numeric( $m['autoload_size_approx'] ?? null ) ) {
						$metrics['autoload_size_approx_bytes'] = (int) $m['autoload_size_approx'];
					}
					if ( is_numeric( $m['options_total_count'] ?? null ) ) {
						$metrics['options_total_count'] = (int) $m['options_total_count'];
					}
					$groups = $m['autoload_groups'] ?? array();
					$autoload_count = 0;
					foreach ( (array) $groups as $gk => $gc ) {
						if ( in_array( $gk, array( 'yes', 'on', 'auto' ), true ) ) {
							$autoload_count += (int) $gc;
						}
					}
					$metrics['autoload_options_count'] = $autoload_count;
					break;
				case 'wp_cron_array':
					$metrics['cron_overdue_count'] = (int) ( $m['overdue_count'] ?? 0 );
					break;
				case 'action_scheduler_table':
					$metrics['as_failed_count'] = isset( $m['status_counts']['failed'] ) && is_numeric( $m['status_counts']['failed'] )
						? (int) $m['status_counts']['failed'] : null;
					break;
				case 'log_tail':
					$total = 0;
					foreach ( (array) ( $m['summary']['by_type'] ?? array() ) as $c ) {
						$total += (int) $c;
					}
					$metrics['php_error_count_7d'] = $total;
					break;
				case 'wp_api':
					if ( $ev->source() === 'plugins_themes' ) {
						$metrics['active_plugins'] = isset( $m['active_plugins'] ) ? (int) $m['active_plugins'] : null;
					}
					break;
			}
		}

		$counts = ( new FindingsRepository() )->counts_by_severity( $scan_id );
		$metrics['findings_high_plus'] = $counts['critical'] + $counts['high'];

		$id = ( new SnapshotsRepository() )->create( $scan_id, $label, $workload_note, $metrics );
		return $id > 0;
	}
}
