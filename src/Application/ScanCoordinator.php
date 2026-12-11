<?php
/**
 * ScanCoordinator — اجرای مرحله‌به‌مرحلهٔ اسکن با lease/fencing، لغو امن،
 * بازیابی crash و بودجهٔ تجمعی منابع. (WPD-CORE-001/002 + Phase 6.1, R004)
 *
 * مدل اجرا (هاست اشتراکی):
 *  - هر «گام» یک collector است و در یک درخواست HTTP مدیریت‌شده اجرا می‌شود.
 *  - وضعیت‌ها: queued/running/completed/partial/failed/cancelled + reason.
 *  - lease با fencing token: نوشتن وضعیت/گام فقط با مالکیت معتبر؛ worker
 *    منقضی‌شده پس از واگذاری lease دیگر هیچ داده یا وضعیتی ثبت نمی‌کند.
 *  - نهایی‌سازی (اجرای قواعد) فقط زیر lease انجام می‌شود؛ دو مرورگر موازی
 *    هرگز یافتهٔ تکراری تولید نمی‌کنند (save_all جایگزین‌کننده + CAS).
 *  - شکست یک Collector => partial با reason؛ بقیهٔ گام‌های سبک ادامه می‌یابند.
 *  - بودجهٔ تجمعی: نزدیک سقف، گام سنگین جدید متوقف و partial ثبت می‌شود.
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
use WpDoctor\Security\Redactor;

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
                $this->scans         = $scans ?? new ScansRepository();
                $this->evidence      = $evidence ?? new EvidenceStore();
                $this->findings_repo = $findings ?? new FindingsRepository();
                $this->settings      = $settings ?? new SettingsRepository();
        }

        /**
         * آغاز اسکن جدید — ایجاد رکورد اتمیک (بدون امکان دو اسکن فعال).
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

                // بازیابی اسکن‌های stale قبل از ایجاد (اگر lease منقضی شده باشد).
                foreach ( $this->scans->find_stale_running() as $stale ) {
                        $this->scans->set_status_cas(
                                (int) $stale['id'],
                                ScansRepository::ST_FAILED,
                                array( ScansRepository::ST_QUEUED, ScansRepository::ST_RUNNING ),
                                'lease منقضی شد و اسکن بازیابی شد (recover)'
                        );
                }

                // ایجاد اتمیک — اگر اسکن فعالی هست، ردیف ساخته نمی‌شود.
                $scan_id = $this->scans->create( $available, $with_query_sampling, $with_log_analysis, $user_id );
                if ( 0 === $scan_id ) {
                        return array(
                                'ok'        => false,
                                'scan_id'   => 0,
                                'message_fa' => 'ایجاد رکورد اسکن ممکن نشد (اسکن فعال دیگری وجود دارد یا دیتابیس خطا داد).',
                                'warnings'  => array(),
                        );
                }

                Migrations::log( sprintf( 'scan %d started by user %d with %d collectors', $scan_id, $user_id, count( $available ) ) );

                return array( 'ok' => true, 'scan_id' => $scan_id, 'message_fa' => null, 'warnings' => $warnings );
        }

        /**
         * اجرای یک گام از اسکن. مرورگر این متد را به‌صورت مرحله‌ای صدا می‌زند.
                 */
        public function run_step( int $scan_id ): array {
                $scan = $this->scans->get( $scan_id );
                if ( null === $scan ) {
                        return array( 'ok' => false, 'done' => true, 'message_fa' => 'اسکن یافت نشد.', 'progress' => 0 );
                }

                // اسکن‌های پایانیافته: فقط وضعیت.
                if ( ScansRepository::is_final( (string) $scan['status'] ) ) {
                        return array( 'ok' => true, 'done' => true, 'message_fa' => null, 'progress' => 100, 'status' => $scan['status'] );
                }

                // لغو: بین گام‌ها امن است.
                if ( 1 === (int) $scan['cancel_requested'] ) {
                        $this->scans->set_status_cas(
                                $scan_id,
                                ScansRepository::ST_CANCELLED,
                                array( ScansRepository::ST_QUEUED, ScansRepository::ST_RUNNING ),
                                'درخواست کاربر'
                        );
                        return array( 'ok' => true, 'done' => true, 'message_fa' => 'اسکن با موفقیت لغو شد.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_CANCELLED );
                }

                // گام بعدی: pending، یا runningِ رهاشده توسط worker منقضی‌شده
                // (چون ما اکنون lease داریم، running یعنی worker قبلی سقوط کرده).
                $steps      = $scan['steps'];
                $next_index = null;
                foreach ( $steps as $i => $step ) {
                        if ( in_array( $step['status'], array( 'pending', 'running' ), true ) ) {
                                $next_index = $i;
                                break;
                        }
                }

                if ( null === $next_index ) {
                        // همهٔ گام‌ها انجام شده → نهایی‌سازی (زیر lease).
                        return $this->finalize( $scan_id, $scan, $steps );
                }

                // lease + fencing token.
                $owner = 'step_' . wp_generate_password( 12, false );
                $fence = $this->scans->acquire_lease( $scan_id, $owner );
                if ( 0 === $fence ) {
                        return array( 'ok' => true, 'done' => false, 'message_fa' => 'گام دیگری در حال اجراست؛ لطفاً دوباره تلاش کنید.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_RUNNING );
                }

                try {
                        $cid = (string) $steps[ $next_index ]['id'];

                        // بازیابی از crash وسط گام: گام running مانده از worker قبلی
                        // اینجا اتمیک به pending برمی‌گردد و شواهد ناقص آن حذف می‌شود
                        // (idempotent replace در ادامه انجام می‌شود).
                        $crashed = 'running' === (string) $steps[ $next_index ]['status'];

                        if ( null === $this->make_collector( $cid ) ) {
                                $steps[ $next_index ]['status'] = 'skipped';
                                $steps[ $next_index ]['note']   = 'collector یافت نشد.';
                                $this->scans->save_steps( $scan_id, $steps, $next_index + 1, null, $owner );
                                $this->scans->heartbeat( $scan_id );
                                return array( 'ok' => true, 'done' => false, 'message_fa' => 'بخش «' . $cid . '» نادیده گرفته شد.', 'progress' => $this->progress_of( $scan, $next_index + 1 ), 'status' => ScansRepository::ST_RUNNING );
                        }

                        // بودجهٔ تجمعی — قبل از آغاز گام سنگین.
                        $budget = ResourceBudget::from_usage( $scan['budget_used'] );
                        $budget_check = $budget->can_start_step();
                        if ( ! $budget_check['ok'] ) {
                                $steps[ $next_index ]['status'] = 'skipped';
                                $steps[ $next_index ]['note']   = 'بودجه: ' . $budget_check['reason_fa'];
                                $this->scans->save_steps( $scan_id, $steps, $next_index + 1, null, $owner );
                                $this->scans->heartbeat( $scan_id );
                                Migrations::log( sprintf( 'scan %d collector %s skipped by budget', $scan_id, $cid ) );
                                return array(
                                        'ok'         => true,
                                        'done'       => false,
                                        'message_fa' => 'بخش «' . $cid . '» به دلیل محدودیت بودجهٔ منابع رد شد؛ سایر گام‌های سبک ادامه می‌یابند.',
                                        'progress'   => $this->progress_of( $scan, $next_index + 1 ),
                                        'status'     => ScansRepository::ST_RUNNING,
                                );
                        }

                        $steps[ $next_index ]['status'] = 'running';
                        $this->scans->save_steps( $scan_id, $steps, $next_index + 1, null, $owner );
                        $this->scans->heartbeat( $scan_id );

                        $collector = $this->make_collector( $cid );
                        $scope     = Scope::from_array( $scan['scope'] );
                        $t0        = microtime( true );

                        // اجرای واقعی — تمام پرس‌وجوها فقط خواندنی هستند.
                        // (تکرار پس از crash ایمن است: replace_for_collector)
                        $evidences = $collector->collect( $scope );
                        $elapsed   = microtime( true ) - $t0;
                        if ( $crashed ) {
                                // شواهد ناقص worker قبلی قبل از درج جدید حذف می‌شود.
                                $this->evidence->delete_for_collector( $scan_id, $cid );
                        }
                        $saved_rows = 0;
                        foreach ( $evidences as $ev ) {
                                if ( $this->evidence->save( $scan_id, $ev ) ) {
                                        ++$saved_rows;
                                }
                        }
                        $this->scans->add_budget_usage( $scan_id, $owner, array( 'wall_time_s' => round( $elapsed, 3 ) ) );

                        $steps[ $next_index ]['status'] = 'done';
                        $steps[ $next_index ]['note']   = null;
                        $this->scans->save_steps( $scan_id, $steps, $next_index + 1, $collector->memory_peak(), $owner );
                        $this->scans->heartbeat( $scan_id );

                        $progress = $this->progress_of( $scan, $next_index + 1 );
                        return array(
                                'ok'         => true,
                                'done'       => false,
                                'message_fa' => 'بخش «' . $collector->title_fa() . '» کامل شد.',
                                'progress'   => $progress,
                                'status'     => ScansRepository::ST_RUNNING,
                        );
                } catch ( \WpDoctor\Infrastructure\WpdtLeaseLostException $e ) {
                        // lease از دست رفت (worker دوم) — بدون نوشتن خارج می‌شویم.
                        return array( 'ok' => true, 'done' => false, 'message_fa' => 'اجرای این گام به worker دیگری واگذار شد.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_RUNNING );
                } catch ( \Throwable $e ) {
                        // شکست Collector => گام failed؛ سایر گام‌ها ادامه می‌یابند (partial).
                        $steps[ $next_index ]['status'] = 'failed';
                        $steps[ $next_index ]['note']   = Redactor::sample( $e->getMessage(), 180 );
                        try {
                                $this->scans->save_steps( $scan_id, $steps, $next_index + 1, null, $owner );
                        } catch ( \WpDoctor\Infrastructure\WpdtLeaseLostException $lost ) {
                                return array( 'ok' => true, 'done' => false, 'message_fa' => 'اجرای این گام به worker دیگری واگذار شد.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_RUNNING );
                        }
                        $this->scans->heartbeat( $scan_id );
                        Migrations::log( sprintf( 'scan %d collector %s failed: %s', $scan_id, (string) $steps[ $next_index ]['id'], Redactor::sample( $e->getMessage(), 120 ) ) );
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

        /** نهایی‌سازی: اجرای قواعد و تعیین وضعیت نهایی — فقط زیر lease. */
        private function finalize( int $scan_id, array $scan, array $steps ): array {
                $owner = 'finalize_' . wp_generate_password( 12, false );
                $fence = $this->scans->acquire_lease( $scan_id, $owner );
                if ( 0 === $fence ) {
                        // worker دیگری در حال نهایی‌سازی است.
                        return array( 'ok' => true, 'done' => true, 'message_fa' => null, 'progress' => 100, 'status' => ScansRepository::ST_RUNNING );
                }

                try {
                        // لغو پیش از نهایی‌سازی.
                        if ( 1 === (int) $scan['cancel_requested'] ) {
                                $this->scans->set_status_cas( $scan_id, ScansRepository::ST_CANCELLED, array( ScansRepository::ST_QUEUED, ScansRepository::ST_RUNNING ), 'درخواست کاربر', $owner );
                                return array( 'ok' => true, 'done' => true, 'message_fa' => 'اسکن لغو شد.', 'progress' => $this->progress_of( $scan ), 'status' => ScansRepository::ST_CANCELLED );
                        }

                        // CAS: فقط اگر هنوز queued/running است نهایی‌سازی می‌کنیم؛
                        // این از نهایی‌سازی دوبارهٔ worker دیگر جلوگیری می‌کند.
                        // (اگر CAS شکست بخورد، worker دیگری تمام کرده — وضعیت همان را برمی‌گردانیم.)
                        $claimed = $this->scans->set_status_cas(
                                $scan_id,
                                ScansRepository::ST_RUNNING,
                                array( ScansRepository::ST_QUEUED, ScansRepository::ST_RUNNING ),
                                'finalizing',
                                $owner
                        );
                        if ( ! $claimed ) {
                                return array( 'ok' => true, 'done' => true, 'message_fa' => null, 'progress' => 100, 'status' => (string) $scan['status'] );
                        }

                        $evidence_objects = array();
                        foreach ( $this->evidence->for_scan( $scan_id ) as $row ) {
                                $evidence_objects[] = $row['evidence'];
                        }

                        $engine   = new RuleEngine();
                        $findings = $engine->evaluate_all( $evidence_objects );
                        // save_all جایگزین‌کننده است => retry هرگز یافتهٔ تکراری نمی‌سازد.
                        $this->findings_repo->save_all( $scan_id, $findings );

                        $failed_steps  = 0;
                        $skipped_steps = 0;
                        $budget_skips  = 0;
                        foreach ( $steps as $step ) {
                                if ( 'failed' === $step['status'] ) {
                                        ++$failed_steps;
                                }
                                if ( 'skipped' === $step['status'] ) {
                                        ++$skipped_steps;
                                        if ( false !== strpos( (string) ( $step['note'] ?? '' ), 'بودجه' ) ) {
                                                ++$budget_skips;
                                        }
                                }
                        }

                        if ( $failed_steps > 0 ) {
                                $status = ScansRepository::ST_PARTIAL;
                                $reason = sprintf( '%d بخش با خطا مواجه شد.', $failed_steps );
                        } elseif ( $budget_skips > 0 ) {
                                $status = ScansRepository::ST_PARTIAL;
                                $reason = sprintf( '%d بخش به دلیل محدودیت بودجهٔ منابع اجرا نشد.', $budget_skips );
                        } elseif ( $skipped_steps > 0 ) {
                                $status = ScansRepository::ST_PARTIAL;
                                $reason = sprintf( '%d بخش در این محیط در دسترس نبود.', $skipped_steps );
                        } else {
                                $status   = ScansRepository::ST_COMPLETED;
                                $reason   = null;
                        }

                        $this->scans->set_status_cas( $scan_id, $status, array( ScansRepository::ST_RUNNING ), $reason, $owner );

                        Migrations::log( sprintf( 'scan %d finalized (%s) with %d findings', $scan_id, $status, count( $findings ) ) );

                        return array(
                                'ok'              => true,
                                'done'            => true,
                                'message_fa'      => 'اسکن کامل شد.',
                                'progress'         => 100,
                                'status'          => $status,
                                'findings_count'  => count( $findings ),
                        );
                } finally {
                        $this->scans->release_lease( $scan_id, $owner );
                }
        }

        /** درخواست لغو (بین گام‌ها و پیش از نهایی‌سازی اعمال می‌شود). */
        public function cancel( int $scan_id ): bool {
                $scan = $this->scans->get( $scan_id );
                if ( null === $scan ) {
                        return false;
                }
                if ( ScansRepository::is_final( (string) $scan['status'] ) ) {
                        return true; // از قبل تمام شده.
                }
                $this->scans->request_cancel( $scan_id );
                return true;
        }

        /** بازیابی اسکن‌های stale (فراخوانی از cron روزانه). */
        public function recover_stale(): int {
                $count = 0;
                foreach ( $this->scans->find_stale_running() as $scan ) {
                        if ( $this->scans->set_status_cas(
                                (int) $scan['id'],
                                ScansRepository::ST_FAILED,
                                array( ScansRepository::ST_QUEUED, ScansRepository::ST_RUNNING ),
                                'lease منقضی؛ اسکن بازیابی شد (stale).'
                        ) ) {
                                ++$count;
                        }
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
