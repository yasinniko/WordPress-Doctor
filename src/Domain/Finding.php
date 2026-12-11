<?php
/**
 * قرارداد Finding — خروجی موتور قواعد بر پایهٔ شواهد.
 *
 * الزام محصول: شناسه/نسخهٔ قاعده، شدت، اطمینان (سطح تعریف‌شده نه درصد)،
 * ارجاع به شواهد، مقدار واقعی/آستانه، توضیح فارسی، اثر، راهکار، پیش‌نیاز،
 * rollback و تفکیک قطعی/احتمالی/اطلاعاتی/شواهد ناکافی.
 */

namespace WpDoctor\Domain;

defined( 'ABSPATH' ) || exit;

final class Finding {

        // شدت.
        public const SEV_CRITICAL = 'critical';
        public const SEV_HIGH     = 'high';
        public const SEV_MEDIUM   = 'medium';
        public const SEV_LOW      = 'low';
        public const SEV_INFO     = 'info';

        // طبقه‌بندی (تفکیک قطعی/احتمالی/اطلاعاتی/شواهد ناکافی).
        public const CLS_CONFIRMED    = 'confirmed';
        public const CLS_PROBABLE     = 'probable';
        public const CLS_INFORMATIONAL = 'informational';
        public const CLS_INSUFFICIENT = 'insufficient_evidence';

        // اطمینان — سطح تعریف‌شده، نه درصد ساختگی.
        public const CONF_HIGH   = 'high';
        public const CONF_MEDIUM = 'medium';
        public const CONF_LOW    = 'low';

        // وضعیت چرخهٔ حیات.
        public const ST_ACTIVE    = 'active';
        public const ST_SUPPRESSED = 'suppressed';

        /** @var string */
        private $rule_id;

        /** @var string */
        private $rule_version;

        /** @var string critical|high|medium|low|info */
        private $severity;

        /** @var string confirmed|probable|informational|insufficient_evidence */
        private $classification;

        /** @var string high|medium|low */
        private $confidence;

        /** @var string[] ارجاع به شناسه/کلید شواهد پشتیبان */
        private $evidence_refs;

        /** @var mixed مقدار واقعی اندازه‌گیری‌شده */
        private $actual;

        /** @var mixed مقدار آستانهٔ به‌کاررفته */
        private $threshold;

        /** @var string واحد (بایت/رویداد/میلی‌ثانیه/...) */
        private $threshold_unit;

        /** @var string عنوان فارسی */
        private $title_fa;

        /** @var string توضیح فارسی: چه چیزی رخ داده و چرا مهم است */
        private $explanation_fa;

        /** @var string اثر احتمالی روی سایت */
        private $impact_fa;

        /** @var string راهکار کم‌خطر پیشنهادی */
        private $recommendation_fa;

        /** @var string پیش‌نیازهای اجرای راهکار */
        private $prerequisites_fa;

        /** @var string راهنمای بازگشت (rollback) */
        private $rollback_fa;

        /** @var string کلید یکسان‌سازی برای dedup */
        private $dedup_key;

        /** @var string active|suppressed */
        private $status;

        /** @var string|null دلیل سرکوب false positive */
        private $suppressed_reason;

        /** @var string|null تاریخ سرکوب (UTC ISO) */
        private $suppressed_at;

        /** @var array metadata قرارداد قاعده: freshness/coverage/limitations */
        private $metadata;

        public function __construct(
                string $rule_id,
                string $rule_version,
                string $severity,
                string $classification,
                string $confidence,
                array $evidence_refs,
                $actual,
                $threshold,
                string $threshold_unit,
                string $title_fa,
                string $explanation_fa,
                string $impact_fa,
                string $recommendation_fa,
                string $prerequisites_fa,
                string $rollback_fa,
                string $dedup_key,
                array $metadata = array()
        ) {
                $this->rule_id           = $rule_id;
                $this->rule_version      = $rule_version;
                $this->severity          = $severity;
                $this->classification    = $classification;
                $this->confidence        = $confidence;
                $this->evidence_refs     = $evidence_refs;
                $this->actual            = $actual;
                $this->threshold         = $threshold;
                $this->threshold_unit    = $threshold_unit;
                $this->title_fa          = $title_fa;
                $this->explanation_fa    = $explanation_fa;
                $this->impact_fa         = $impact_fa;
                $this->recommendation_fa = $recommendation_fa;
                $this->prerequisites_fa  = $prerequisites_fa;
                $this->rollback_fa       = $rollback_fa;
                $this->dedup_key         = $dedup_key;
                $this->status            = self::ST_ACTIVE;
                $this->metadata          = array_merge(
                        array(
                                'freshness'   => 'live',
                                'coverage'    => null,
                                'limitations' => array(),
                        ),
                        is_array( $metadata ) ? $metadata : array()
                );
        }

        public function rule_id(): string { return $this->rule_id; }
        public function rule_version(): string { return $this->rule_version; }
        public function severity(): string { return $this->severity; }
        public function classification(): string { return $this->classification; }
        public function confidence(): string { return $this->confidence; }
        public function evidence_refs(): array { return $this->evidence_refs; }
        public function actual() { return $this->actual; }
        public function threshold() { return $this->threshold; }
        public function threshold_unit(): string { return $this->threshold_unit; }
        public function title_fa(): string { return $this->title_fa; }
        public function explanation_fa(): string { return $this->explanation_fa; }
        public function impact_fa(): string { return $this->impact_fa; }
        public function recommendation_fa(): string { return $this->recommendation_fa; }
        public function prerequisites_fa(): string { return $this->prerequisites_fa; }
        public function rollback_fa(): string { return $this->rollback_fa; }
        public function dedup_key(): string { return $this->dedup_key; }
        public function status(): string { return $this->status; }
        public function suppressed_reason(): ?string { return $this->suppressed_reason; }
        public function suppressed_at(): ?string { return $this->suppressed_at; }

        /** metadata قرارداد قاعده (freshness/coverage/limitations). */
        public function metadata(): array { return $this->metadata; }
        public function freshness(): string { return (string) ( $this->metadata['freshness'] ?? 'live' ); }
        public function coverage() { return $this->metadata['coverage'] ?? null; }
        public function limitations(): array { return (array) ( $this->metadata['limitations'] ?? array() ); }

        public function mark_suppressed( string $reason, string $at_utc ): self {
                $this->status            = self::ST_SUPPRESSED;
                $this->suppressed_reason = $reason;
                $this->suppressed_at     = $at_utc;
                return $this;
        }

        public function severity_rank(): int {
                switch ( $this->severity ) {
                        case self::SEV_CRITICAL: return 5;
                        case self::SEV_HIGH:     return 4;
                        case self::SEV_MEDIUM:   return 3;
                        case self::SEV_LOW:      return 2;
                        default:                 return 1;
                }
        }

        public function to_array(): array {
                return array(
                        'rule_id'           => $this->rule_id,
                        'rule_version'      => $this->rule_version,
                        'severity'          => $this->severity,
                        'classification'    => $this->classification,
                        'confidence'        => $this->confidence,
                        'evidence_refs'      => $this->evidence_refs,
                        'actual'            => $this->actual,
                        'threshold'         => $this->threshold,
                        'threshold_unit'    => $this->threshold_unit,
                        'title_fa'          => $this->title_fa,
                        'explanation_fa'    => $this->explanation_fa,
                        'impact_fa'         => $this->impact_fa,
                        'recommendation_fa' => $this->recommendation_fa,
                        'prerequisites_fa'  => $this->prerequisites_fa,
                        'rollback_fa'       => $this->rollback_fa,
                        'dedup_key'         => $this->dedup_key,
                        'status'            => $this->status,
                        'suppressed_reason' => $this->suppressed_reason,
                        'suppressed_at'     => $this->suppressed_at,
                        'metadata'          => $this->metadata,
                );
        }

        public static function from_array( array $data ): self {
                $f = new self(
                        isset( $data['rule_id'] ) ? (string) $data['rule_id'] : '',
                        isset( $data['rule_version'] ) ? (string) $data['rule_version'] : '',
                        isset( $data['severity'] ) ? (string) $data['severity'] : self::SEV_INFO,
                        isset( $data['classification'] ) ? (string) $data['classification'] : self::CLS_INFORMATIONAL,
                        isset( $data['confidence'] ) ? (string) $data['confidence'] : self::CONF_LOW,
                        isset( $data['evidence_refs'] ) && is_array( $data['evidence_refs'] ) ? $data['evidence_refs'] : array(),
                        isset( $data['actual'] ) ? $data['actual'] : null,
                        isset( $data['threshold'] ) ? $data['threshold'] : null,
                        isset( $data['threshold_unit'] ) ? (string) $data['threshold_unit'] : '',
                        isset( $data['title_fa'] ) ? (string) $data['title_fa'] : '',
                        isset( $data['explanation_fa'] ) ? (string) $data['explanation_fa'] : '',
                        isset( $data['impact_fa'] ) ? (string) $data['impact_fa'] : '',
                        isset( $data['recommendation_fa'] ) ? (string) $data['recommendation_fa'] : '',
                        isset( $data['prerequisites_fa'] ) ? (string) $data['prerequisites_fa'] : '',
                        isset( $data['rollback_fa'] ) ? (string) $data['rollback_fa'] : '',
                        isset( $data['dedup_key'] ) ? (string) $data['dedup_key'] : '',
                        isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array()
                );
                if ( ! empty( $data['status'] ) && self::ST_SUPPRESSED === $data['status'] ) {
                        $f->mark_suppressed(
                                isset( $data['suppressed_reason'] ) ? (string) $data['suppressed_reason'] : '',
                                isset( $data['suppressed_at'] ) ? (string) $data['suppressed_at'] : ''
                        );
                }
                return $f;
        }

        public static function severity_label( string $severity ): string {
                $map = array(
                        self::SEV_CRITICAL => 'بحرانی',
                        self::SEV_HIGH     => 'بالا',
                        self::SEV_MEDIUM   => 'متوسط',
                        self::SEV_LOW      => 'کم',
                        self::SEV_INFO     => 'اطلاعاتی',
                );
                return isset( $map[ $severity ] ) ? $map[ $severity ] : $severity;
        }

        public static function classification_label( string $classification ): string {
                $map = array(
                        self::CLS_CONFIRMED    => 'قطعی (مبتنی بر شواهد اندازه‌گیری‌شده)',
                        self::CLS_PROBABLE     => 'احتمالی (نیازمند بررسی بیشتر)',
                        self::CLS_INFORMATIONAL => 'اطلاعاتی',
                        self::CLS_INSUFFICIENT => 'شواهد ناکافی',
                );
                return isset( $map[ $classification ] ) ? $map[ $classification ] : $classification;
        }

        public static function confidence_label( string $confidence ): string {
                $map = array(
                        self::CONF_HIGH   => 'زیاد',
                        self::CONF_MEDIUM => 'متوسط',
                        self::CONF_LOW    => 'کم',
                );
                return isset( $map[ $confidence ] ) ? $map[ $confidence ] : $confidence;
        }
}
