<?php
/**
 * ScanCoordinator — اجرای مرحله‌به‌مرحلهٔ اسکن با lease، لغو امن و بازیابی.
 *
 * مدل اجرا:
 *  - هر «گام» یک collector است و در یک درخواست HTTP مدیریت‌شده اجرا می‌شود
 *    (بدون درخواست طولانی روی هاست اشتراکی).
 *  - پس از پایان همهٔ گام‌ها، موتور قواعد روی شواهد اجرا و یافته‌ها ذخیره می‌شود.
 *  - وضعیت‌ها: queued/running/completed/partial/failed/cancelled + reason.
 *  - lease با انقضا برای بازیابی پس از قطع وسط کار؛ نبود یک collector
 *    بقیه را از کار نمی‌اندازد (partial با reason).
 */

namespace WpDoctor\Application;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;
use WpDoctor\Collectors\CronCollector;
use WpDoctor\Collectors\DatabaseCollector;
use WpDoctor\Collectors\EnvironmentCollector;
use WpDoctor\Collectors\PluginsThemesCollector;
use WpDoctor\Collectors\WooCommerceCollector;
use WpDoctor\Infrastructure\EvidenceStore;
use WpDoctor\Infrastructure\FindingsRepository;
use WpDoctor\Infrastructure\Migrations;
use WpDoctor\Infrastructure\ScansRepository;
use WpDoctor\Infrastructure\SettingsRepository;

defined( 'ABSPATH' ) || exit;

final class ScanCoordinator {

        private $scans;
        private $evidence;
        private $findings_repo;
        private $settings;

        public function __construct(
                ?ScansRepository $scans = null,
                ?EvidenceStore $evidence = null,
                ?FindingsRepository $findings = null,
                ?SettingsRepository $settings = null
        ) {
                $this->scans        = $scans ?? new ScansRepository();
                $this->evidence     = $evidence ?? new EvidenceStore();
                $this->findings_repo = $findings ?? new FindingsRepository();
                $this->settings    = $settings ?? new SettingsRepository();
        }

        /**
         * آغاز اسکن جدید.
         *
         * @param array $collector_ids شناسه‌های درخواستی
         * @param int   $user_id
         * @return array {ok: bool, scan_id: int, message_fa: string|null, warnings: string[]}
         */
        public function start( array $collector_ids, bool $with_log_analysis, bool $with_query_sampling, int $user_id ): array {
                // فقط شناسه‌های معتبر.
                $collector_ids = array_values( array_intersect( Scope::all_ids(), $collector_ids ) );
                if ( array() === $collector_ids ) {
                        return array( 'ok' => false, 'scan_id' => 0, 'message_fa' => 'هیچ بخش معتبری برای اسکن انتخاب نشده است.', 'warnings' => array() );
                }

                // probe قابلیت‌ها: collectorهای غیرقابل اجرا حذف می‌شوند (نه خطا).
                $available = array();
                $warnings  = array();
                foreach ( $collector_ids as $cid ) {
                        $collector = $this->make_collector( $cid );
                        if ( null === $collector ) {
                                continue;
                        }
                        $probe = $collector->capability_probe();
                        if ( empty( $probe['available'] ) ) {
                                $warnings[] = sprintf( '«%s» در این محیط اجرا نشد: %s', $collector->title_fa(), (string) $probe['reason'] );
                                continue;
                        }
                        $available[] = $cid;
                }
                if ( array() === $available ) {
                        return array( 'ok' => false, 'scan_id' => 0, 'message_fa' => 'هیچ بخش قابل اجرایی برای اسکن در این محیط وجود ندارد.', 'warnings' => $warnings );
                }

                // جلوگیری از اسکن همزمان: اگر اسکن فعال دیگری هست، رد می‌شود.
                $last = $this->scans->get_last();
                if ( $last && in_array( $last['status'], array( ScansRepository::ST_QUEUED, ScansRepository::ST_RUNNING ), true ) ) {
                        $stale = $this->scans->find_stale_running();
                        $is_stale = false;
                        foreach ( $stale as $s ) {
                                if ( (int) $s['id'] === (int) $last['id'] ) {
                                        $is_stale = true;
                                        break;
                                }
                        }
                        if ( ! $is_stale ) {
                                return array( 'ok' => false, 'scan_id' => 0, 'message_fa' => 'یک اسکن دیگر در حال اجراست. لطفاً تا پایان آن صبر کنید یا آن را لغو کنید.', 'warnings' => array() );
                        }
                        // بازیابی: اسکن stale قبلی ناموفق علامت می‌خورد.
                        $this->scans->set_status( (int) $last['id'], ScansRepository::ST_FAILED, 'lease منقضی شد و اسکن بازیابی شد (recover)' );
                }

                $scan_id = $this->scans->create( $available, $with_query_sampling, $with_log_analysis, $user_id );
                if ( 0 === $scan_id ) {
                        return array( 'ok' => false, 'scan_id' => 0, 'message_fa' => 'ایجاد رکورد اسکن در دیتابیس ناموفق بود.', 'warnings' => array() );
                }

                Migrations::log( sprintf( 'scan %d started by user %d with %d collectors', $scan_id, $user_id, count( $available ) ) );

                return array( 'ok' => true, 'scan_id' => $scan_id, 'message_fa' => null, 'warnings' => $warnings );
        }

        /**
         * اجرای یک گام از اسکن. مرورگر این متد را به‌صورت مرحله‌ای صدا می‌زند.
         *
         * @return array اطلاعات وضعیت برای UI (پیشرفت، گام بعدی، پیام‌ها)
         */
        public function run_step( int $scan_id ): array {
                $scan = $this->scans->get( $scan_id );
                if ( null === $scan ) {
                        return array( 'ok' => false, 'done' => true, 'message_fa' => 'اسکن یافت نشد.', 'progress' => 0 );
                }

                // اسکن‌های پایانیافته: فقط وضعیت.
                if ( in_array( $scan['status'], array( ScansRepository::ST_COMPLETED, ScansRepository::ST_PARTIAL, ScansRepository::ST_FAILED, ScansRepository::ST_CANCELLED ), true ) ) {
                        return array( 'ok' => true, 'done' => true, 'message_fa' => null, 'progress' => 100, 'status' => $scan['status'] );
                }

                // لغو: بین گام‌ها امن است؛ گام در حال اجرا نیمه‌کاره نمی‌ماند.
                if ( 1 === (int) $scan['cancel_requested'] ) {
                        $this->scans->set_status( $scan_id, ScansRepository::ST_CANCELLED, 'درخواست کاربر' );
                        return array( 'ok' => true, 'done' => true, 'message_fa' => 'اسکن با موفقیت لغو شد.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_CANCELLED );
                }

                // گام بعدی.
                $steps = $scan['steps'];
                $next_index = null;
                foreach ( $steps as $i => $step ) {
                        if ( 'pending' === $step['status'] ) {
                                $next_index = $i;
                                break;
                        }
                }

                if ( null === $next_index ) {
                        // همهٔ گام‌ها انجام شده → نهایی‌سازی (اجرای قواعد).
                        return $this->finalize( $scan_id, $scan, $steps );
                }

                // lease.
                $owner = 'step_' . wp_generate_password( 12, false );
                if ( ! $this->scans->acquire_lease( $scan_id, $owner ) ) {
                        return array( 'ok' => true, 'done' => false, 'message_fa' => 'گام قبلی هنوز در حال اجراست؛ لطفاً دوباره تلاش کنید.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_RUNNING );
                }

                try {
                        $cid = (string) $steps[ $next_index ]['id'];
                        $collector = $this->make_collector( $cid );
                        $scope    = Scope::from_array( $scan['scope'] );

                        if ( null === $collector ) {
                                $steps[ $next_index ]['status'] = 'skipped';
                                $steps[ $next_index ]['note']   = 'collector یافت نشد.';
                                $this->scans->save_steps( $scan_id, $steps, $next_index + 1 );
                                $this->scans->heartbeat( $scan_id );
                                return array( 'ok' => true, 'done' => false, 'message_fa' => 'بخش «' . $cid . '» نادیده گرفته شد.', 'progress' => $this->progress_of( $scan, $next_index + 1 ), 'status' => ScansRepository::ST_RUNNING );
                        }

                        $steps[ $next_index ]['status'] = 'running';
                        $this->scans->save_steps( $scan_id, $steps, $next_index + 1 );
                        $this->scans->heartbeat( $scan_id );

                        // اجرای واقعی — تمام پرس‌وجوها فقط خواندنی هستند.
                        $evidences = $collector->collect( $scope );
                        foreach ( $evidences as $ev ) {
                                $this->evidence->save( $scan_id, $ev );
                        }

                        $steps[ $next_index ]['status'] = 'done';
                        $this->scans->save_steps( $scan_id, $steps, $next_index + 1, $collector->memory_peak() );
                        $this->scans->heartbeat( $scan_id );

                        $progress = $this->progress_of( $scan, $next_index + 1 );
                        return array(
                                'ok'         => true,
                                'done'       => false,
                                'message_fa' => 'بخش «' . $collector->title_fa() . '» کامل شد.',
                                'progress'   => $progress,
                                'status'     => ScansRepository::ST_RUNNING,
                        );
                } catch ( \Throwable $e ) {
                        $steps[ $next_index ]['status'] = 'failed';
                        $steps[ $next_index ]['note']   = substr( $e->getMessage(), 0, 200 );
                        $this->scans->save_steps( $scan_id, $steps, $next_index + 1 );
                        $this->scans->heartbeat( $scan_id );
                        Migrations::log( sprintf( 'scan %d collector %s failed: %s', $scan_id, (string) $steps[ $next_index ]['id'], substr( $e->getMessage(), 0, 120 ) ) );
                        return array(
                                'ok'         => true,
                                'done'       => false,
                                'message_fa' => 'اجرای یک بخش با خطا مواجه شد؛ سایر بخش‌ها ادامه می‌یابند (partial).',
                                'progress'   => $this->progress_of( $scan, $next_index + 1 ),
                                'status'     => ScansRepository::ST_RUNNING,
                        );
                } finally {
                        $this->scans->release_lease( $scan_id, $owner );
                }
        }

        /** نهایی‌سازی: اجرای قواعد و تعیین وضعیت نهایی. */
        private function finalize( int $scan_id, array $scan, array $steps ): array {
                $evidence_objects = array();
                foreach ( $this->evidence->for_scan( $scan_id ) as $row ) {
                        $evidence_objects[] = $row['evidence'];
                }

                $engine   = new RuleEngine();
                $findings = $engine->evaluate_all( $evidence_objects );
                $this->findings_repo->save_all( $scan_id, $findings );

                $failed_steps  = 0;
                $skipped_steps = 0;
                foreach ( $steps as $step ) {
                        if ( 'failed' === $step['status'] ) {
                                ++$failed_steps;
                        }
                        if ( 'skipped' === $step['status'] ) {
                                ++$skipped_steps;
                        }
                }

                if ( $failed_steps > 0 ) {
                        $this->scans->set_status( $scan_id, ScansRepository::ST_PARTIAL, sprintf( '%d بخش با خطا مواجه شد.', $failed_steps ) );
                        $status = ScansRepository::ST_PARTIAL;
                } else {
                        $this->scans->set_status( $scan_id, ScansRepository::ST_COMPLETED );
                        $status = ScansRepository::ST_COMPLETED;
                }

                Migrations::log( sprintf( 'scan %d finalized (%s) with %d findings', $scan_id, $status, count( $findings ) ) );

                return array(
                        'ok'         => true,
                        'done'       => true,
                        'message_fa' => 'اسکن کامل شد.',
                        'progress'   => 100,
                        'status'     => $status,
                        'findings_count' => count( $findings ),
                );
        }

        /** درخواست لغو (بین گام‌ها اعمال می‌شود). */
        public function cancel( int $scan_id ): bool {
                $scan = $this->scans->get( $scan_id );
                if ( null === $scan ) {
                        return false;
                }
                if ( in_array( $scan['status'], array( ScansRepository::ST_COMPLETED, ScansRepository::ST_PARTIAL, ScansRepository::ST_FAILED, ScansRepository::ST_CANCELLED ), true ) ) {
                        return true; // از قبل تمام شده.
                }
                $this->scans->request_cancel( $scan_id );
                return true;
        }

        /** بازیابی اسکن‌های stale (فراخوانی از cron روزانه). */
        public function recover_stale(): int {
                $count = 0;
                foreach ( $this->scans->find_stale_running() as $scan ) {
                        $this->scans->set_status( (int) $scan['id'], ScansRepository::ST_FAILED, 'lease منقضی؛ اسکن بازیابی شد (stale).' );
                        ++$count;
                }
                return $count;
        }

        /** ساخت collector بر اساس شناسه. */
        public function make_collector( string $id ) {
                switch ( $id ) {
                        case Scope::ENVIRONMENT: return new EnvironmentCollector( $this->settings );
                        case Scope::DATABASE:    return new DatabaseCollector( $this->settings );
                        case Scope::PLUGINS:     return new PluginsThemesCollector();
                        case Scope::CRON:        return new CronCollector();
                        case Scope::WOOCOMMERCE: return new WooCommerceCollector();
                }
                return null;
        }

        /** فهرست collectorهای در دسترس برای UI (probe سریع). */
        public function available_collectors(): array {
                $out = array();
                foreach ( Scope::all_ids() as $id ) {
                        $collector = $this->make_collector( $id );
                        if ( null === $collector ) {
                                continue;
                        }
                        $probe = $collector->capability_probe();
                        $out[] = array(
                                'id'        => $id,
                                'title_fa'  => $collector->title_fa(),
                                'available' => ! empty( $probe['available'] ),
                                'reason'    => isset( $probe['reason'] ) ? $probe['reason'] : null,
                        );
                }
                return $out;
        }

        private function progress_of( array $scan, ?int $override_current = null ): int {
                $total   = max( 1, (int) $scan['total_steps'] );
                $current = null === $override_current ? (int) $scan['current_step'] : $override_current;
                return (int) min( 100, round( $current * 100 / $total ) );
        }
}
