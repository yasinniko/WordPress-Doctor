<?php
/**
 * داشبورد — نمای کلی، وضعیت محیط، آخرین اسکن، یافته‌های اولویت‌دار، wizard.
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Application\ScanCoordinator;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class DashboardPage {

	public static function render(): void {
		if ( ! Capabilities::can_view_reports() ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$scans_repo     = new ScansRepository();
		$findings_repo  = new FindingsRepository();
		$last_scan      = $scans_repo->get_last();
		$findings       = array();
		$counts         = array( 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0 );
		$env            = array();
		$coordinator    = new ScanCoordinator();

		if ( $last_scan ) {
			$findings = array_slice(
				array_filter( $findings_repo->for_scan( (int) $last_scan['id'] ), static function ( $f ) {
					return 'suppressed' !== $f->status() && 'insufficient_evidence' !== $f->classification();
				} ),
				0,
				5
			);
			$counts = $findings_repo->counts_by_severity( (int) $last_scan['id'] );
		}

		// نمای محیط سبک (بدون اسکن).
		$env = array(
			'php'   => PHP_VERSION,
			'wp'    => get_bloginfo( 'version' ),
			'limit' => ini_get( 'memory_limit' ) ?: 'unknown',
			'cache' => wp_using_ext_object_cache() ? 'object cache خارجی فعال' : 'object cache خارجی غیرفعال',
			'woo'   => class_exists( 'WooCommerce' ) ? ( defined( 'WC_VERSION' ) ? WC_VERSION : 'فعال' ) : null,
		);

		$wizard_done = (bool) get_option( 'wpdt_wizard_done', false );
		$collectors  = $coordinator->available_collectors();

		include WPDT_DIR . 'templates/admin/dashboard.php';
	}
}
