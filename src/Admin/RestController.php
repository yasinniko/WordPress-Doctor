<?php
/**
 * REST API — namespace: wp-doctor-toolkit/v1
 *
 * امنیت:
 *  - هر endpoint دارای permission callback با قابلیت مربوطه.
 *  - nonce برای CSRF (در REST از X-WP-Nonce؛ صحت با wp_rest).
 *  - rate limit روی عملیات‌های آغاز اسکن.
 *  - خروجی CSV/JSON همیشه redact و ایمن از Formula Injection.
 */

namespace WpDoctor\Admin;

use WpDoctor\Application\ScanCoordinator;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\Migrations;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Infrastructure\SnapshotsRepository;
use WpDoctor\Security\Capabilities;
use WpDoctor\Security\Guard;
use WpDoctor\Security\Redactor;

defined( 'ABSPATH' ) || exit;

final class RestController {

        public const NS = 'wp-doctor-toolkit/v1';

        public function register(): void {
                add_action( 'rest_api_init', array( $this, 'routes' ) );
        }

        public function routes(): void {
                register_rest_route(
                        self::NS,
                        '/collectors',
                        array(
                                'methods'             => 'GET',
                                'callback'            => array( $this, 'get_collectors' ),
                                'permission_callback' => function () {
                                        return $this->guard_view( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/scans',
                        array(
                                'methods'             => 'POST',
                                'callback'            => array( $this, 'start_scan' ),
                                'permission_callback' => function () {
                                        return $this->guard_run( 'wp_rest' );
                                },
                                'args'                => array(
                                        'collectors'         => array(
                                                'required'          => true,
                                                'type'              => 'array',
                                                'items'             => array( 'type' => 'string' ),
                                                'sanitize_callback' => function ( $v ) {
                                                        return \WpDoctor\Security\Guard::sanitize_vector( is_array( $v ) ? $v : array(), 'key' );
                                                },
                                        ),
                                        'with_log_analysis'  => array( 'type' => 'boolean', 'default' => false ),
                                        'with_query_sampling' => array( 'type' => 'boolean', 'default' => false ),
                                ),
                        )
                );

                register_rest_route(
                        self::NS,
                        '/scans/(?P<scan_id>\d+)',
                        array(
                                'methods'             => 'GET',
                                'callback'            => array( $this, 'scan_status' ),
                                'permission_callback' => function () {
                                        return $this->guard_view( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/scans/(?P<scan_id>\d+)/step',
                        array(
                                'methods'             => 'POST',
                                'callback'            => array( $this, 'run_step' ),
                                'permission_callback' => function () {
                                        return $this->guard_run( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/scans/(?P<scan_id>\d+)/cancel',
                        array(
                                'methods'             => 'POST',
                                'callback'            => array( $this, 'cancel_scan' ),
                                'permission_callback' => function () {
                                        return $this->guard_run( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/scans/(?P<scan_id>\d+)/findings',
                        array(
                                'methods'             => 'GET',
                                'callback'            => array( $this, 'scan_findings' ),
                                'permission_callback' => function () {
                                        return $this->guard_view( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/scans/(?P<scan_id>\d+)/export',
                        array(
                                'methods'             => 'GET',
                                'callback'            => array( $this, 'export_scan' ),
                                'permission_callback' => function () {
                                        return $this->guard_view( 'wp_rest' );
                                },
                                'args'                => array(
                                        'format' => array(
                                                'type'              => 'string',
                                                'enum'              => array( 'json', 'csv' ),
                                                'default'           => 'json',
                                                'sanitize_callback' => 'sanitize_key',
                                        ),
                                ),
                        )
                );

                register_rest_route(
                        self::NS,
                        '/findings/(?P<finding_id>\d+)/suppress',
                        array(
                                'methods'             => 'POST',
                                'callback'            => array( $this, 'suppress_finding' ),
                                'permission_callback' => function () {
                                        return $this->guard_run( 'wp_rest' );
                                },
                                'args'                => array(
                                        'reason' => array(
                                                'required'          => true,
                                                'type'              => 'string',
                                                'sanitize_callback' => 'sanitize_textarea_field',
                                        ),
                                ),
                        )
                );

                register_rest_route(
                        self::NS,
                        '/snapshots',
                        array(
                                'methods'             => 'GET',
                                'callback'            => array( $this, 'list_snapshots' ),
                                'permission_callback' => function () {
                                        return $this->guard_view( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/snapshots/(?P<snapshot_id>\d+)',
                        array(
                                'methods'             => 'DELETE',
                                'callback'            => array( $this, 'delete_snapshot' ),
                                'permission_callback' => function () {
                                        return $this->guard_run( 'wp_rest' );
                                },
                        )
                );

                register_rest_route(
                        self::NS,
                        '/settings',
                        array(
                                'methods'             => 'POST',
                                'callback'            => array( $this, 'update_settings' ),
                                'permission_callback' => function () {
                                        return $this->guard_run( 'wp_rest' );
                                },
                        )
                );
        }

        // ---------- callbacks ----------

        public function get_collectors(): \WP_REST_Response {
                $coordinator = new ScanCoordinator();
                return new \WP_REST_Response( array(
                        'collectors' => $coordinator->available_collectors(),
                ) );
        }

        public function start_scan( \WP_REST_Request $request ): \WP_REST_Response {
                // نرخ‌گذاری: حداکثر ۱۲ آغاز اسکن در ساعت برای هر کاربر.
                if ( ! Guard::rate_limit( 'scan_start_' . get_current_user_id(), 12, HOUR_IN_SECONDS ) ) {
                        return new \WP_REST_Response(
                                array( 'code' => 'wpdt_rate_limited', 'message_fa' => 'تعداد درخواست‌های اسکن شما بیش از حد مجاز است؛ کمی بعد تلاش کنید.' ),
                                429
                        );
                }

                $collectors = (array) $request->get_param( 'collectors' );
                $result     = ( new ScanCoordinator() )->start(
                        $collectors,
                        (bool) $request->get_param( 'with_query_sampling' ),
                        (bool) $request->get_param( 'with_log_analysis' ),
                        get_current_user_id()
                );
                if ( ! $result['ok'] ) {
                        return new \WP_REST_Response( array( 'code' => 'wpdt_start_failed', 'message_fa' => $result['message_fa'] ), 409 );
                }
                return new \WP_REST_Response( $result );
        }

        public function scan_status( \WP_REST_Request $request ): \WP_REST_Response {
                $scan_id = (int) $request->get_param( 'scan_id' );
                $scan    = ( new ScansRepository() )->get( $scan_id );
                if ( null === $scan ) {
                        return new \WP_REST_Response( array( 'code' => 'wpdt_not_found', 'message_fa' => 'اسکن یافت نشد.' ), 404 );
                }
                $total   = max( 1, (int) $scan['total_steps'] );
                $done_ct = 0;
                $steps   = array();
                foreach ( $scan['steps'] as $step ) {
                        $steps[] = array(
                                'id'     => $step['id'],
                                'status' => $step['status'],
                                'note'   => isset( $step['note'] ) ? $step['note'] : null,
                        );
                        if ( in_array( $step['status'], array( 'done', 'failed', 'skipped' ), true ) ) {
                                ++$done_ct;
                        }
                }
                return new \WP_REST_Response( array(
                        'id'             => $scan_id,
                        'status'         => $scan['status'],
                        'reason'         => $scan['reason'],
                        'progress'       => (int) min( 100, round( $done_ct * 100 / $total ) ),
                        'steps'          => $steps,
                        'created_at_gmt' => $scan['created_at_gmt'],
                        'completed_at_gmt' => $scan['completed_at_gmt'],
                        'wp_version'     => $scan['wp_version'],
                        'php_version'    => $scan['php_version'],
                ) );
        }

        public function run_step( \WP_REST_Request $request ): \WP_REST_Response {
                $scan_id = (int) $request->get_param( 'scan_id' );
                $result  = ( new ScanCoordinator() )->run_step( $scan_id );
                if ( ! $result['ok'] ) {
                        return new \WP_REST_Response( array( 'code' => 'wpdt_step_failed', 'message_fa' => $result['message_fa'] ), 404 );
                }
                return new \WP_REST_Response( $result );
        }

        public function cancel_scan( \WP_REST_Request $request ): \WP_REST_Response {
                $scan_id = (int) $request->get_param( 'scan_id' );
                $ok      = ( new ScanCoordinator() )->cancel( $scan_id );
                return new \WP_REST_Response( array( 'ok' => (bool) $ok, 'message_fa' => $ok ? 'درخواست لغو ثبت شد؛ در پایان گام جاری متوقف می‌شود.' : 'اسکن یافت نشد.' ), $ok ? 200 : 404 );
        }

        public function scan_findings( \WP_REST_Request $request ): \WP_REST_Response {
                $scan_id  = (int) $request->get_param( 'scan_id' );
                $repo     = new FindingsRepository();
                $findings = array();
                foreach ( $repo->for_scan( $scan_id ) as $f ) {
                        $data = $f->to_array();
                        $data['id'] = null;
                        $findings[] = $data;
                }
                return new \WP_REST_Response( array( 'findings' => $findings, 'counts' => $repo->counts_by_severity( $scan_id ) ) );
        }

        public function export_scan( \WP_REST_Request $request ): \WP_REST_Response {
                $scan_id = (int) $request->get_param( 'scan_id' );
                $format  = sanitize_key( (string) $request->get_param( 'format', 'json' ) );

                $scans_repo = new ScansRepository();
                $scan       = $scans_repo->get( $scan_id );
                if ( null === $scan ) {
                        return new \WP_REST_Response( array( 'code' => 'wpdt_not_found', 'message_fa' => 'اسکن یافت نشد.' ), 404 );
                }

                $findings = ( new FindingsRepository() )->for_scan( $scan_id );
                $evidence = array();
                foreach ( ( new EvidenceStore() )->for_scan( $scan_id ) as $row ) {
                        $evidence[] = $row['evidence']->to_array();
                }

                $payload = array(
                        'generated_at_utc' => gmdate( 'c' ),
                        'scan'             => array(
                                'id'          => $scan_id,
                                'status'      => $scan['status'],
                                'wp_version'  => $scan['wp_version'],
                                'php_version' => $scan['php_version'],
                                'created_gmt'  => $scan['created_at_gmt'],
                        ),
                        'findings'         => array_map( static function ( $f ) { return $f->to_array(); }, $findings ),
                        'evidence'         => $evidence,
                        'redaction'        => 'خروجی بر اساس سیاست redaction نسخهٔ 1.0.0 پاک‌سازی شده است.',
                );

                if ( 'csv' === $format ) {
                        $csv = $this->findings_csv( $findings, $scan );
                        header( 'Content-Type: text/csv; charset=utf-8' );
                        header( 'Content-Disposition: attachment; filename="wp-doctor-report-' . $scan_id . '.csv"' );
                        header( 'X-Content-Type-Options: nosniff' );
                        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput -- داده CSV با escaping اختصاصی.
                        exit;
                }

                header( 'Content-Type: application/json; charset=utf-8' );
                header( 'Content-Disposition: attachment; filename="wp-doctor-report-' . $scan_id . '.json"' );
                header( 'X-Content-Type-Options: nosniff' );
                echo wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ); // phpcs:ignore WordPress.Security.EscapeOutput
                exit;
        }

        /** CSV با محافظت Formula Injection (=, +, -, @, TAB, CR) — عمومی برای تست پذیرش امنیتی. */
        public function findings_csv( array $findings, array $scan ): string {
                $rows   = array();
                $rows[] = array( 'شناسه قاعده', 'نسخه', 'شدت', 'اطمینان', 'طبقه‌بندی', 'عنوان', 'مقدار واقعی', 'آستانه', 'وضعیت', 'توضیح' );
                foreach ( $findings as $f ) {
                        $d = $f->to_array();
                        $rows[] = array(
                                $d['rule_id'],
                                $d['rule_version'],
                                $d['severity'],
                                $d['confidence'],
                                $d['classification'],
                                $d['title_fa'],
                                is_scalar( $d['actual'] ) ? (string) $d['actual'] : wp_json_encode( $d['actual'], JSON_UNESCAPED_UNICODE ),
                                is_scalar( $d['threshold'] ) ? (string) $d['threshold'] : wp_json_encode( $d['threshold'], JSON_UNESCAPED_UNICODE ),
                                $d['status'],
                                $d['explanation_fa'],
                        );
                }

                $out = '';
                foreach ( $rows as $row ) {
                        $cells = array();
                        foreach ( $row as $cell ) {
                                $cell = (string) $cell;
                                // محافظت CSV Formula Injection: بایت اول خام (TAB/CR)
                                // و اولین کاراکتر پس از فاصله‌ها (=, +, -, @) هر دو بررسی می‌شوند
                                // تا فاصله/سطر جدید ابتدایی دور زده نشود.
                                $first_raw     = isset( $cell[0] ) ? $cell[0] : '';
                                $trimmed_first = '' !== trim( $cell ) ? ltrim( $cell )[0] : '';
                                $danger        = in_array( $first_raw, array( "\t", "\r" ), true )
                                        || in_array( $trimmed_first, array( '=', '+', '-', '@' ), true );
                                if ( $danger ) {
                                        $cell = "'" . $cell;
                                }
                                $cells[] = '"' . str_replace( '"', '""', $cell ) . '"';
                        }
                        $out .= implode( ',', $cells ) . "\r\n";
                }
                // BOM برای سازگاری UTF-8 با Excel.
                return "\xEF\xBB\xBF" . $out;
        }

        public function suppress_finding( \WP_REST_Request $request ): \WP_REST_Response {
                $finding_id = (int) $request->get_param( 'finding_id' );
                $reason     = (string) $request->get_param( 'reason' );

                global $wpdb;
                $table = Migrations::table( 'findings' );
                $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $finding_id ), ARRAY_A );
                if ( ! $row ) {
                        return new \WP_REST_Response( array( 'code' => 'wpdt_not_found', 'message_fa' => 'یافته یافت نشد.' ), 404 );
                }
                $data = json_decode( (string) $row['data_json'], true ) ?: array();
                $ok   = ( new FindingsRepository() )->suppress(
                        isset( $data['rule_id'] ) ? (string) $data['rule_id'] : '',
                        isset( $data['dedup_key'] ) ? (string) $data['dedup_key'] : '',
                        $reason
                );
                return new \WP_REST_Response( array( 'ok' => (bool) $ok, 'message_fa' => $ok ? 'یافته به‌عنوان مثبت کاذب ثبت و برای اسکن‌های بعدی سرکوب شد.' : 'ثبت سرکوب ناموفق بود.' ) );
        }

        public function list_snapshots(): \WP_REST_Response {
                $repo = new SnapshotsRepository();
                return new \WP_REST_Response( array( 'snapshots' => $repo->all( 50 ) ) );
        }

        public function delete_snapshot( \WP_REST_Request $request ): \WP_REST_Response {
                $id = (int) $request->get_param( 'snapshot_id' );
                $ok = ( new SnapshotsRepository() )->delete( $id );
                return new \WP_REST_Response( array( 'ok' => (bool) $ok, 'message_fa' => $ok ? 'تصویر لحظه‌ای حذف شد.' : 'حذف ناموفق بود.' ) );
        }

        public function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
                $body  = $request->get_json_params();
                if ( ! is_array( $body ) ) {
                        $body = array();
                }
                // بستن wizard داشبورد — ساده و مستقل.
                if ( ! empty( $body['wizard_dismissed'] ) ) {
                        update_option( 'wpdt_wizard_done', 1, false );
                }
                // پذیرش فقط فیلدهای شناخته‌شده (anti mass-assignment).
                $allowed = array(
                        'log_analysis_enabled', 'log_allowlist', 'log_tail_lines',
                        'query_sampling_enabled', 'query_slow_ms',
                        'autoload_warn_bytes', 'autoload_high_bytes', 'cron_overdue_minutes',
                        'as_failed_threshold', 'php_errors_repeat_min', 'memory_limit_low_mb',
                        'retention_scans', 'retention_days', 'display_digits', 'timezone_note', 'report_brand',
                );
                $clean_input = array();
                foreach ( $body as $k => $v ) {
                        if ( in_array( $k, $allowed, true ) ) {
                                $clean_input[ $k ] = $v;
                        }
                }
                $updated = ( new SettingsRepository() )->update( $clean_input );
                return new \WP_REST_Response( array( 'ok' => true, 'settings' => $updated, 'message_fa' => 'تنظیمات ذخیره شد.' ) );
        }

        // ---------- guards ----------

        private function guard_run( string $action ) {
                $check = Guard::check( Capabilities::RUN_SCAN, $action );
                return $check['ok'] ? true : new \WP_Error( $check['code'], $check['message_fa'], array( 'status' => 403 ) );
        }

        private function guard_view( string $action ) {
                $check = Guard::check( Capabilities::VIEW_REPORTS, $action );
                return $check['ok'] ? true : new \WP_Error( $check['code'], $check['message_fa'], array( 'status' => 403 ) );
        }
}
