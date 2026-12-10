<?php
/**
 * صفحهٔ اسکن — انتخاب scope، پیشرفت واقعی مرحله‌ای، لغو امن.
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Application\ScanCoordinator;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ScanPage {

	public static function render(): void {
		if ( ! Capabilities::can_run_scan() ) {
			wp_die( 'دسترسی ندارید.' );
		}

		$coordinator = new ScanCoordinator();
		$collectors  = $coordinator->available_collectors();
		$settings    = new SettingsRepository();
		$all         = $settings->all();

		include WPDT_DIR . 'templates/admin/scan.php';
	}
}
