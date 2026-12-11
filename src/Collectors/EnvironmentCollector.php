<?php
/**
 * بازرس محیط و PHP — نسخه‌ها، محدودیت‌ها، debug، object cache و لاگ (opt-in).
 *
 * خط قرمزها:
 *  - هیچ تغییری در پیکربندی اعمال نمی‌شود (غیرفعال‌سازی debug ممنوع).
 *  - تحلیل لاگ فقط با opt-in و از مسیر allowlist شده؛ فقط tail محدود.
 *  - مسیرهای حساس redact می‌شوند؛ مقدار نامعلوم unknown اعلام می‌شود.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\Evidence;
use WpDoctor\Domain\Scope;
use WpDoctor\Infrastructure\SettingsRepository;
use WpDoctor\Security\LogPathValidator;
use WpDoctor\Security\Redactor;

defined( 'ABSPATH' ) || exit;

final class EnvironmentCollector extends BaseCollector {

        private $settings;

        public function __construct( ?SettingsRepository $settings = null ) {
                $this->settings = $settings ?? new SettingsRepository();
        }

        public function id(): string {
                return Scope::ENVIRONMENT;
        }

        public function title_fa(): string {
                return 'بازرس محیط و PHP';
        }

        public function time_budget(): float {
                return 12.0;
        }

        public function capability_probe(): array {
                // این بازرس همیشه در وردپرس قابل اجراست.
                return array( 'available' => true, 'reason' => null );
        }

        public function collect( Scope $scope ): array {
                $this->start_clock();
                $evidence = array();

                // ۱) نمای کلی محیط.
                $evidence[] = $this->environment_overview();

                // ۲) وضعیت object cache.
                $evidence[] = $this->object_cache_status();

                // ۳) تحلیل لاگ PHP — فقط opt-in و از allowlist.
                if ( $scope->with_log_analysis() && $this->settings->log_analysis_ready() ) {
                        $evidence[] = $this->log_analysis();
                } elseif ( $scope->with_log_analysis() ) {
                        $evidence[] = Evidence::skipped(
                                $this->id(),
                                'log_tail',
                                'تحلیل لاگ فعال است اما فهرست مسیرهای مجاز خالی است یا قابل استفاده نیست.'
                        );
                } else {
                        $evidence[] = Evidence::skipped( $this->id(), 'log_tail', 'تحلیل لاگ در این اسکن درخواست نشده است (opt-in).' );
                }

                foreach ( $evidence as $ev ) {
                        $ev->with_scope( $scope->collectors() );
                }

                return $evidence;
        }

        private function environment_overview(): Evidence {
                global $wpdb;

                $measurements = array(
                        'php_version'      => PHP_VERSION,
                        'php_sapi'         => PHP_SAPI,
                        'wp_version'       => get_bloginfo( 'version' ),
                        'wp_locale'        => get_locale(),
                        'multisite'        => is_multisite(),
                        'db_engine'       => $this->db_engine(),
                        'memory_limit'     => $this->memory_limit_bytes(),
                        'memory_limit_raw' => ini_get( 'memory_limit' ) ?: 'unknown',
                        'max_execution'    => (int) ini_get( 'max_execution_time' ),
                        'wp_debug'         => array(
                                'WP_DEBUG'         => ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
                                'WP_DEBUG_LOG'     => ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ),
                                'WP_DEBUG_DISPLAY' => ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ),
                                'SCRIPT_DEBUG'     => ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ),
                        ),
                        'upload_max'       => ini_get( 'upload_max_filesize' ) ?: 'unknown',
                        'post_max'         => ini_get( 'post_max_size' ) ?: 'unknown',
                        'max_input_vars'   => ini_get( 'max_input_vars' ) ?: 'unknown',
                        'opcache'         => array(
                                'enabled' => ( function_exists( 'opcache_get_status' ) && false !== @opcache_get_status() ),
                        ),
                        'timezone'         => wp_timezone_string(),
                        'wp_cron_disabled' => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
                );

                $limitations = array();
                // مسیر لاگ پیکربندی‌شده — بدون افشای مسیر کامل به غیرمجاز؛ در Evidence هم redact می‌شود.
                $log_path = ini_get( 'error_log' );
                $measurements['php_error_log_configured'] = is_string( $log_path ) && '' !== $log_path
                        ? Redactor::redact_path( $log_path )
                        : 'unknown';

                // wp-config قابل‌خواندن؟ (فقط وضعیت، نه محتوا)
                $measurements['wp_config_readable'] = is_readable( ABSPATH . 'wp-config.php' ) ? true : ( is_readable( dirname( ABSPATH ) . '/wp-config.php' ) );

                if ( -1 === $measurements['memory_limit'] ) {
                        $limitations[] = 'memory_limit نامحدود است (-1)؛ سنجش دقیق مصرف ممکن نیست.';
                }

                return Evidence::make(
                        $this->id(),
                        'wp_api',
                        $measurements,
                        $this->sampling_note(
                                'خواندن مستقیم توابع محیط و ثابت‌های وردپرس.',
                                $limitations
                        )
                );
        }

        private function object_cache_status(): Evidence {
                $measurements = array(
                        'external_object_cache' => wp_using_ext_object_cache(),
                        'persistent'           => null,
                        'dropin'               => null,
                        'last_save_time_utc'   => null,
                );

                $dropin = WP_CONTENT_DIR . '/object-cache.php';
                $measurements['dropin'] = file_exists( $dropin );

                if ( $measurements['dropin'] && $this->has_time_budget() ) {
                        // فقط وضعیت عمومی؛ بدون نوشتن.
                        $probe = wp_cache_get( 'wpdt_probe', 'wpdt' );
                        $ok    = wp_cache_set( 'wpdt_probe', (string) microtime( true ), 'wpdt', 10 );
                        $measurements['persistent'] = ( false !== $ok );
                        $measurements['set_get_roundtrip'] = ( false !== $probe || false !== wp_cache_get( 'wpdt_probe', 'wpdt' ) );
                }

                return Evidence::make(
                        $this->id(),
                        'wp_cache_probe',
                        $measurements,
                        $this->sampling_note(
                                'آزمون خواندن/نوشتن کوچک و موقتی روی object cache (کلید منقضی‌شونده ۱۰ ثانیه‌ای).'
                        )
                );
        }

        private function log_analysis(): Evidence {
                $settings   = $this->settings->all();
                $allowlist  = is_array( $settings['log_allowlist'] ) ? $settings['log_allowlist'] : array();
                $tail_lines = (int) $settings['log_tail_lines'];

                // سقف کل I/O لاگ در یک اسکن (مجموع همهٔ فایل‌ها) — R004 Phase 6.
                $total_io_budget = 16 * 1048576;

                $results   = array();
                $all_lines = array();
                $bytes_read_total = 0;
                $io_capped = false;

                foreach ( $allowlist as $path ) {
                        $validation = LogPathValidator::validate( (string) $path, $allowlist );
                        $entry = array(
                                'requested'  => Redactor::redact_path( (string) $path ),
                                'allowed'    => $validation['allowed'],
                                'reason'     => $validation['reason'],
                                'size_bytes' => $validation['size'],
                        );

                        if ( $validation['allowed'] && is_string( $validation['path'] ) ) {
                                if ( $bytes_read_total >= $total_io_budget ) {
                                        // سقف I/O پر شده — فایل بعدی خوانده نمی‌شود.
                                        $entry['allowed']       = false;
                                        $entry['reason']        = 'سقف کل خواندن لاگ در این اسکن (۱۶ مگابایت) پر شده است.';
                                        $entry['io_skipped']    = true;
                                        $io_capped              = true;
                                        $results[] = $entry;
                                        continue;
                                }
                                $lines = LogPathValidator::tail( $validation['path'], min( $tail_lines, LogPathValidator::MAX_TAIL_LINES ) );
                                $entry['lines_read'] = count( $lines );
                                foreach ( $lines as $line ) {
                                        $bytes_read_total += strlen( (string) $line ) + 1;
                                }
                                $all_lines = array_merge( $all_lines, $lines );

                                $analysis = $this->summarize_lines( $lines );
                                $entry = array_merge( $entry, $analysis );
                        }
                        $results[] = $entry;
                }

                $measurements = array(
                        'files'          => $results,
                        'summary'        => $this->summarize_lines( $all_lines ),
                        'log_io_bytes'   => $bytes_read_total,
                        'log_io_capped'  => $io_capped,
                );

                $total = count( $all_lines );
                $limitations = array(
                        'فقط انتهای فایل خوانده شده؛ خطاهای قدیمی‌تر دیده نمی‌شوند.',
                        'زمان‌های درج در لاگ به timezone سرور هستند و ممکن است با سایت یکی نباشند.',
                );
                if ( $io_capped ) {
                        $limitations[] = 'برخی فایل‌ها به دلیل سقف کل I/O لاگ خوانده نشدند.';
                }
                return Evidence::make(
                        $this->id(),
                        'log_tail',
                        $measurements,
                        $this->sampling_note(
                                sprintf( 'خواندن انتهای لاگ‌های مجاز (حداکثر %d خط از هر فایل، سقف ۸ مگابایت هر فایل و ۱۶ مگابایت مجموع).', $tail_lines ),
                                $limitations,
                                min( 1.0, $total / max( 1, $tail_lines ) )
                        )
                );
        }

        /**
         * خلاصهٔ خطاهای PHP از خطوط لاگ: نوع، بازه، منبع و نمونه‌های redact‌شده.
         */
        private function summarize_lines( array $lines ): array {
                $summary = array(
                        'lines_total'  => count( $lines ),
                        'by_type'      => array(),
                        'first_seen'   => null,
                        'last_seen'    => null,
                        'top_sources'  => array(),
                        'repeat_groups' => array(),
                        'samples'      => array(),
                );

                $fingerprints = array();
                $source_count = array();
                $pattern = '/\b(Fatal error|Parse error|Warning|Notice|Deprecated|Strict Standards|Notice on line)\b/i';

                foreach ( $lines as $line ) {
                        $line = (string) $line;
                        if ( preg_match( '/^(\[[^\]]+\])/', $line, $m ) ) {
                                $when = trim( $m[1], '[]' );
                                if ( null === $summary['first_seen'] ) {
                                        $summary['first_seen'] = $when;
                                }
                                $summary['last_seen'] = $when;
                        }
                        if ( preg_match( $pattern, $line, $m ) ) {
                                $type = strtolower( $m[1] );
                                $summary['by_type'][ $type ] = ( $summary['by_type'][ $type ] ?? 0 ) + 1;

                                // منبع احتمالی: file (line N)
                                if ( preg_match( '/in\s+([^\s]+\.[a-z]{2,4})(?:\s+on line\s+(\d+)|:(\d+))/i', $line, $sm ) ) {
                                        $src = Redactor::redact_path( $sm[1] ) . ':' . ( ! empty( $sm[2] ) ? $sm[2] : ( isset( $sm[3] ) ? $sm[3] : '?' ) );
                                        $source_count[ $src ] = ( $source_count[ $src ] ?? 0 ) + 1;
                                }

                                // گروه‌بندی تکرار: نوع + منبع + پیام نرمال‌شده.
                                $fp = md5( $type . '|' . preg_replace( '/\d+/', '#', Redactor::text( $line ) ) );
                                if ( ! isset( $fingerprints[ $fp ] ) ) {
                                        $fingerprints[ $fp ] = array( 'count' => 0, 'type' => $type, 'sample' => Redactor::sample( $line, 240 ) );
                                }
                                $fingerprints[ $fp ]['count']++;
                        }
                }

                arsort( $source_count );
                $summary['top_sources'] = $this->cap( array_keys( $source_count ), 10 );

                uasort( $fingerprints, static function ( $a, $b ) {
                        return $b['count'] <=> $a['count'];
                } );
                $summary['repeat_groups'] = $this->cap( array_values( $fingerprints ), 10 );

                return $summary;
        }

        private function memory_limit_bytes(): int {
                $limit = ini_get( 'memory_limit' );
                if ( ! is_string( $limit ) || '' === $limit ) {
                        return -1;
                }
                if ( '-1' === $limit ) {
                        return -1; // نامحدود.
                }
                $value = (int) $limit;
                $last  = strtolower( substr( $limit, -1 ) );
                switch ( $last ) {
                        case 'g': $value *= 1073741824; break;
                        case 'm': $value *= 1048576; break;
                        case 'k': $value *= 1024; break;
                }
                return $value;
        }

        private function db_engine(): array {
                global $wpdb;
                $info = array(
                        'engine'  => 'unknown',
                        'version' => 'unknown',
                );
                if ( $wpdb instanceof \wpdb ) {
                        // wpdb در محیط‌های مختلف (MySQL/MariaDB/SQLite) متفاوت است.
                        if ( defined( 'DB_ENGINE' ) && DB_ENGINE === 'sqlite' ) {
                                $info['engine'] = 'sqlite';
                        } elseif ( ! empty( $wpdb->use_mysqli ) ) {
                                $info['engine'] = 'mysql/mariadb';
                        } else {
                                $info['engine'] = class_exists( 'WP_SQLite_DB' ) && $wpdb instanceof \WP_SQLite_DB ? 'sqlite' : 'mysql';
                        }
                        if ( method_exists( $wpdb, 'db_version' ) ) {
                                $v = $wpdb->db_version();
                                if ( is_string( $v ) || is_numeric( $v ) ) {
                                        $info['version'] = (string) $v;
                                }
                        }
                }
                return $info;
        }
}
