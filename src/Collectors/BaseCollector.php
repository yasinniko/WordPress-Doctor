<?php
/**
 * پایهٔ Collectorها — کنترل بودجهٔ زمان/حجم و ابزارهای مشترک.
 */

namespace WpDoctor\Collectors;

use WpDoctor\Domain\CollectorInterface;
use WpDoctor\Domain\Evidence;
use WpDoctor\Security\Redactor;

defined( 'ABSPATH' ) || exit;

abstract class BaseCollector implements CollectorInterface {

        /** @var float زمان شروع اجرای فعلی. */
        private $started_at = 0.0;

        /** @var int حداکثر بایت دادهٔ خام جمع‌آوری‌شده در این اجرا. */
        protected $data_budget = 1048576; // 1 MiB

        /** @var int بایت مصرف‌شده. */
        private $bytes_used = 0;

        protected function start_clock(): void {
                $this->started_at = microtime( true );
                $this->bytes_used = 0;
        }

        /** زمان سپری‌شده (ثانیه). */
        protected function elapsed(): float {
                return microtime( true ) - $this->started_at;
        }

        /** آیا بودجهٔ زمان باقی است؟ */
        protected function has_time_budget(): bool {
                return $this->elapsed() < $this->time_budget();
        }

        /**
         * ثبت payload با سقف حجم — در صورت سرریز، علامت truncation برمی‌گرداند.
         *
         * @return array {value: string|null, truncated: bool, limit: int}
         */
        protected function budgeted_string( ?string $value, int $max = 2000 ): array {
                if ( null === $value ) {
                        return array( 'value' => null, 'truncated' => false, 'limit' => $max );
                }
                $len = strlen( $value );
                if ( $this->bytes_used + $len > $this->data_budget || $len > $max ) {
                        $take = max( 0, min( $max, $this->data_budget - $this->bytes_used ) );
                        $this->bytes_used += $take;
                        return array(
                                'value'     => $take > 0 ? Redactor::sample( substr( $value, 0, $take ), $take ) : null,
                                'truncated' => true,
                                'limit'     => $max,
                        );
                }
                $this->bytes_used += $len;
                return array( 'value' => $value, 'truncated' => false, 'limit' => $max );
        }

        /** کوتاه‌سازی آرایه با سقف. */
        protected function cap( array $items, int $limit ): array {
                return array_slice( $items, 0, $limit );
        }

        /** تاریخچهٔ اجرا برای sampling metadata. */
        protected function sampling_note( string $note, array $limitations = array(), float $coverage = 1.0 ): array {
                return array(
                        'note'        => $note,
                        'limitations' => $limitations,
                        'coverage'    => round( $coverage, 3 ),
                );
        }

        /** حجم پیک حافظهٔ فعلی (بایت) — عمومی چون ScanCoordinator برای ثبت آن را می‌خواند. */
        public function memory_peak(): int {
                return (int) memory_get_peak_usage( true );
        }
}
