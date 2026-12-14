<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use JsonSerializable;

/**
 * Why a detector could not answer — which is a different thing from answering "nothing".
 *
 * The distinction the brief draws between *verified zero*, *missing information* and
 * *incomplete history* is the whole reason this class exists. "No anomalies" and "not enough
 * history to look for anomalies" look identical on a screen that only renders insights, and
 * only one of them is reassuring.
 */
final class Unavailable implements JsonSerializable
{
    /** There is history, but not enough of it for the method to mean anything. */
    public const TOO_LITTLE_HISTORY = 'too_little_history';

    /** The dataset this needs has never been synchronised. */
    public const NOT_SYNCHRONISED = 'not_synchronised';

    /** The reader may not see what it would have to read. */
    public const NOT_PERMITTED = 'not_permitted';

    /** The metric it needs is not available for the companies in scope. */
    public const METRIC_UNAVAILABLE = 'metric_unavailable';

    /**
     * @param  array{en: string, ar: string}  $said
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $said,
        public readonly ?int $needs = null,
        public readonly ?int $has = null,
    ) {}

    /**
     * @param  string  $what  what is being counted, in English
     * @param  string|null  $whatAr  the same noun in Arabic. Without it the Arabic sentence
     *                               says "8 are needed" and leaves the reader to guess eight
     *                               of what, which the English sentence never does.
     */
    public static function tooLittleHistory(
        int $needs,
        int $has,
        string $what = 'periods',
        ?string $whatAr = null,
    ): self {
        return new self(self::TOO_LITTLE_HISTORY, [
            'en' => 'Not enough history: '.$needs.' '.$what.' are needed and '.$has.' are available.',
            'ar' => 'التاريخ غير كافٍ: المطلوب '.$needs.' '.($whatAr ?? 'فترة').' والمتاح '.$has.'.',
        ], $needs, $has);
    }

    public static function notSynchronised(string $dataset): self
    {
        return new self(self::NOT_SYNCHRONISED, [
            'en' => 'The '.$dataset.' data has not been synchronised, so this cannot be checked.',
            'ar' => 'لم تُزامَن بيانات '.$dataset.'، فلا يمكن فحص هذا.',
        ]);
    }

    public static function metricUnavailable(string $metric): self
    {
        return new self(self::METRIC_UNAVAILABLE, [
            'en' => 'The figure this needs ('.$metric.') is not available for the companies in scope.',
            'ar' => 'الرقم المطلوب ('.$metric.') غير متاح للشركات ضمن النطاق.',
        ]);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'reason' => $this->reason,
            'said' => $this->said,
            'needs' => $this->needs,
            'has' => $this->has,
        ];
    }
}
