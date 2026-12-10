<?php
/**
 * صفحهٔ گزارش — گزارش فارسی چاپی + خروجی CSV/JSON (redacted).
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ReportPage {

	public static function render(): void {
		if ( ! Capabilities::can_view_reports() ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$scans_repo = new ScansRepository();
		$scan_id    = isset( $_GET['scan_id'] ) ? (int) $_GET['scan_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scan       = $scan_id > 0 ? $scans_repo->get( $scan_id ) : $scans_repo->get_last( 'completed' );
		if ( ! $scan ) {
			$scan = $scans_repo->get_last();
		}

		$findings      = array();
		$evidence_rows = array();
		$counts        = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 );
		$brand         = '';

		if ( $scan ) {
			$scan_id      = (int) $scan['id'];
			$findings     = ( new FindingsRepository() )->for_scan( $scan_id );
			$counts       = ( new FindingsRepository() )->counts_by_severity( $scan_id );
			$evidence_rows = ( new EvidenceStore() )->for_scan( $scan_id );
			$brand        = (string) ( new SettingsRepository() )->get( 'report_brand', '' );
		}

		$scans = array();
		foreach ( ( $GLOBALS['wpdb']->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT id FROM {$GLOBALS['wpdb']->prefix}wpdt_scans WHERE status IN ('completed','partial') ORDER BY id DESC LIMIT 20"
		) ?: array() ) as $sid ) {
			$s = $scans_repo->get( (int) $sid );
			if ( $s ) {
				$scans[] = $s;
			}
		}

		include WPDT_DIR . 'templates/admin/report.php';
	}
}
