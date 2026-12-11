<?php
/**
 * قرارداد Evidence — بستهٔ دادهٔ خام redact‌شدهٔ حاصل از یک collector.
 *
 * الزام محصول: هر شاهد باید منبع، نسخهٔ collector، زمان، محدوده، روش،
 * اندازه‌گیری‌های redact‌شده، محدودیت‌های نمونه‌گیری، تازگی و وضعیت داشته باشد.
 */

namespace WpDoctor\Domain;

defined( 'ABSPATH' ) || exit;

final class Evidence {

        public const STATUS_OK            = 'ok';
        public const STATUS_UNKNOWN       = 'unknown';
        public const STATUS_ERROR         = 'error';
        public const STATUS_INSUFFICIENT  = 'insufficient';
        public const STATUS_SKIPPED       = 'skipped';

        public const FRESH_LIVE   = 'live';
        public const FRESH_STALE  = 'stale';

        /** @var string منبع: environment|database|plugins_themes|cron|woocommerce */
        private $source;

        /** @var string نسخهٔ collector تولیدکننده */
        private $collector_version;

        /** @var string زمان ثبت UTC به قالب ISO-8601 */
        private $timestamp_utc;

        /** @var string[] دامنهٔ اسکن */
        private $scope;

        /** @var string روش گردآوری: wp_api|information_schema|bounded_batch|file_tail|sampled_request|... */
        private $method;

        /** @var array اندازه‌گیری‌های redact‌شده */
        private $measurements;

        /** @var array توضیح نمونه‌گیری/پوشش/محدودیت‌ها */
        private $sampling;

        /** @var string live|stale */
        private $freshness;

        /** @var string ok|unknown|error|insufficient|skipped */
        private $status;

        /** @var string|null پیام خطا/دلیل (بدون داده حساس) */
        private $error;

        public function __construct(
                string $source,
                string $collector_version,
                string $timestamp_utc,
                array $scope,
                string $method,
                array $measurements,
                array $sampling = array(),
                string $freshness = self::FRESH_LIVE,
                string $status = self::STATUS_OK,
                ?string $error = null
        ) {
                $this->source            = $source;
                $this->collector_version = $collector_version;
                $this->timestamp_utc     = $timestamp_utc;
                $this->scope             = $scope;
                $this->method            = $method;
                $this->measurements      = $measurements;
                $this->sampling          = $sampling;
                $this->freshness         = $freshness;
                $this->status            = $status;
                $this->error             = $error;
        }

        public static function make( string $source, string $method, array $measurements, array $sampling = array() ): self {
                return new self(
                        $source,
                        WPDT_VERSION,
                        gmdate( 'c' ),
                        array(),
                        $method,
                        $measurements,
                        $sampling
                );
        }

        public static function unknown( string $source, string $method, string $reason ): self {
                return self::make(
                        $source,
                        $method,
                        array( 'reason' => $reason ),
                        array(
                                'limitations' => array( 'unknown_reason' ),
                                'coverage'   => 0.0,
                        )
                )->with_status( self::STATUS_UNKNOWN, $reason );
        }

        public static function skipped( string $source, string $method, string $reason ): self {
                return self::make( $source, $method, array( 'reason' => $reason ), array( 'limitations' => array( 'skipped' ) ) )
                        ->with_status( self::STATUS_SKIPPED, $reason );
        }

        public function with_status( string $status, ?string $error = null ): self {
                $this->status = $status;
                $this->error  = $error;
                return $this;
        }

        public function with_scope( array $scope ): self {
                $this->scope = $scope;
                return $this;
        }

        /** علامت‌گذاری تازگی شواهد (live|stale) — برای قواعد و corpus. */
        public function with_freshness( string $freshness ): self {
                if ( in_array( $freshness, array( self::FRESH_LIVE, self::FRESH_STALE ), true ) ) {
                        $this->freshness = $freshness;
                }
                return $this;
        }

        public function source(): string { return $this->source; }
        public function collector_version(): string { return $this->collector_version; }
        public function timestamp_utc(): string { return $this->timestamp_utc; }
        public function scope(): array { return $this->scope; }
        public function method(): string { return $this->method; }
        public function measurements(): array { return $this->measurements; }
        public function sampling(): array { return $this->sampling; }
        public function freshness(): string { return $this->freshness; }
        public function status(): string { return $this->status; }
        public function error(): ?string { return $this->error; }

        /** کلید دادهٔ اندازه‌گیری با پشتیبانی از مقدار پیش‌فرض unknown. */
        public function measurement( string $key, $default = null ) {
                return array_key_exists( $key, $this->measurements ) ? $this->measurements[ $key ] : $default;
        }

        public function to_array(): array {
                return array(
                        'source'            => $this->source,
                        'collector_version' => $this->collector_version,
                        'timestamp_utc'     => $this->timestamp_utc,
                        'scope'             => $this->scope,
                        'method'            => $this->method,
                        'measurements'      => $this->measurements,
                        'sampling'          => $this->sampling,
                        'freshness'         => $this->freshness,
                        'status'            => $this->status,
                        'error'             => $this->error,
                );
        }

        public static function from_array( array $data ): self {
                return new self(
                        isset( $data['source'] ) ? (string) $data['source'] : '',
                        isset( $data['collector_version'] ) ? (string) $data['collector_version'] : '',
                        isset( $data['timestamp_utc'] ) ? (string) $data['timestamp_utc'] : gmdate( 'c' ),
                        isset( $data['scope'] ) && is_array( $data['scope'] ) ? $data['scope'] : array(),
                        isset( $data['method'] ) ? (string) $data['method'] : '',
                        isset( $data['measurements'] ) && is_array( $data['measurements'] ) ? $data['measurements'] : array(),
                        isset( $data['sampling'] ) && is_array( $data['sampling'] ) ? $data['sampling'] : array(),
                        isset( $data['freshness'] ) ? (string) $data['freshness'] : self::FRESH_LIVE,
                        isset( $data['status'] ) ? (string) $data['status'] : self::STATUS_OK,
                        isset( $data['error'] ) ? (string) $data['error'] : null
                );
        }
}
