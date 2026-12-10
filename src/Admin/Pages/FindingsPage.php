<?php
/**
 * صفحهٔ یافته‌ها — فهرست با فیلتر شدت/طبقه‌بندی + جزئیات شواهد و راهکار.
 */

namespace WpDoctor\Admin\Pages;

use WpDoctor\Admin\Ui;
use WpDoctor\Domain\Finding;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class FindingsPage {

        public static function render(): void {
                if ( ! Capabilities::can_view_reports() ) {
                        wp_die( 'دسترسی ندارید.' );
                }

                $scans_repo    = new ScansRepository();
                $findings_repo = new FindingsRepository();
                $evidence      = new EvidenceStore();

                $scan_id = isset( $_GET['scan_id'] ) ? (int) $_GET['scan_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $sev     = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $cls     = isset( $_GET['classification'] ) ? sanitize_key( wp_unslash( $_GET['classification'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                // اسکن هدف: پارامتر یا آخرین.
                $scan = $scan_id > 0 ? $scans_repo->get( $scan_id ) : $scans_repo->get_last();
                $findings = array(); // [db_id => Finding]
                if ( $scan ) {
                        $scan_id = (int) $scan['id'];
                        foreach ( $findings_repo->for_scan_with_ids( $scan_id ) as $db_id => $f ) {
                                if ( '' !== $sev && $f->severity() !== $sev ) {
                                        continue;
                                }
                                if ( '' !== $cls && $f->classification() !== $cls ) {
                                        continue;
                                }
                                $findings[ $db_id ] = $f;
                        }
                }

                // شواهد برای نمایش در جزئیات (map by ref).
                $evidence_by_ref = array();
                if ( $scan_id > 0 ) {
                        foreach ( $evidence->for_scan( $scan_id ) as $row ) {
                                $evidence_by_ref[ $evidence->ref_for_id( $row['id'] ) ] = $row['evidence'];
                        }
                }

                $scans = array();
                foreach ( array_slice( $GLOBALS['wpdb']->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                        $GLOBALS['wpdb']->prepare(
                                "SELECT id FROM {$GLOBALS['wpdb']->prefix}wpdt_scans WHERE status IN ('completed','partial') ORDER BY id DESC LIMIT 20"
                        )
                ) ?: array(), 0, 20 ) as $sid ) {
                        $s = $scans_repo->get( (int) $sid );
                        if ( $s ) {
                                $scans[] = $s;
                        }
                }

                include WPDT_DIR . 'templates/admin/findings.php';
        }
}
