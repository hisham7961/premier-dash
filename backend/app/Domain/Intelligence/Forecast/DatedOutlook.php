<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use JsonSerializable;

/** A projection of dated numbers, with the history it was read from and what was left out of it. */
final class DatedOutlook implements JsonSerializable
{
    private const WHY = [
        'no_day' => ['It carries no day that can be read.', 'لا يحمل تاريخاً يمكن قراءته.'],
        'no_value' => ['It has no value.', 'لا قيمة له.'],
        'day_to_come' => ['Its day has not come yet.', 'لم يأتِ تاريخه بعد.'],
        'period_still_running' => ['Its period is not over yet.', 'لم تنتهِ فترته بعد.'],
    ];

    /**
     * @param  array<string, array{count: int, days: list<string>}>  $leftOut
     */
    public function __construct(
        public readonly Projection $projection,
        public readonly Series $history,
        public readonly array $leftOut,
        /** Finished periods since the last number. Above nought the projection begins in the past. */
        public readonly ?int $periodsSinceTheLast,
        public readonly string $grain,
    ) {}

    public function isAvailable(): bool
    {
        return $this->projection->available;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $left = [];

        foreach ($this->leftOut as $why => $numbers) {
            $left[] = ['why' => $why, 'text' => self::WHY[$why][0], 'text_ar' => self::WHY[$why][1], ...$numbers];
        }

        return [
            'grain' => $this->grain,
            'history' => array_map(
                static fn (array $point) => ['bucket' => $point['bucket'], 'value' => (string) $point['value']], $this->history->points,
            ),
            'points' => array_map(static fn (array $point) => [
                'bucket' => $point['bucket'], 'value' => (string) $point['value'],
                'lower' => $point['lower'] === null ? null : (string) $point['lower'],
                'upper' => $point['upper'] === null ? null : (string) $point['upper'],
            ], $this->projection->points),
            'projection' => $this->projection,
            'left_out' => $left,
            'periods_since_the_last' => $this->periodsSinceTheLast,
        ];
    }
}
