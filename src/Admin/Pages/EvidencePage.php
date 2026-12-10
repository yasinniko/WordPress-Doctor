<?php
/**
 * صفحهٔ شواهد — نمایش EvidenceStore به تفکیک منبع/روش با وضعیت.
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class EvidencePage {

	public static function render(): void {
		if ( ! Capabilities::can_view_reports() ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$scans_repo = new ScansRepository();
		$store      = new EvidenceStore();

		$scan_id = isset( $_GET['scan_id'] ) ? (int) $_GET['scan_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scan    = $scan_id > 0 ? $scans_repo->get( $scan_id ) : $scans_repo->get_last();

		$rows = array();
		if ( $scan ) {
			$rows = $store->for_scan( (int) $scan['id'] );
		}

		$scans = array();
		foreach ( ( $GLOBALS['wpdb']->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT id FROM {$GLOBALS['wpdb']->prefix}wpdt_scans ORDER BY id DESC LIMIT 20"
		) ?: array() ) as $sid ) {
			$s = $scans_repo->get( (int) $sid );
			if ( $s ) {
				$scans[] = $s;
			}
		}

		include WPDT_DIR . 'templates/admin/evidence.php';
	}
}
