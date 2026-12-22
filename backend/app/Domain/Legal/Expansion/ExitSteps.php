<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\ExpansionFact;

/**
 * Leaving a place: the steps in their order, what each costs, and how long the whole of it takes.
 *
 * The length is what the source says of the whole. It is never added up from the steps, because two
 * of them can run side by side. A step nobody has priced is still a step: it is listed, and the
 * comparison then gives no total rather than one that leaves it out.
 */
final class ExitSteps
{
    /**
     * @param  Metric|null  $withheld  what a reader who may not see costs is told instead, or null for one who may
     * @return list<array{label: string, label_ar: string|null, days: int|null, as_of: string|null, cost: Metric}>
     */
    public static function of(ExpansionFact $fact, ?Metric $withheld): array
    {
        $steps = [];

        foreach (is_array($fact->items) ? $fact->items : [] as $item) {
            if (! is_array($item) || ! is_string($item['label'] ?? null)) {
                continue;
            }

            [$amount, $currency] = [$item['amount'] ?? null, (string) ($item['currency'] ?? '')];

            $steps[] = [
                'label' => $item['label'],
                'label_ar' => is_string($item['label_ar'] ?? null) ? $item['label_ar'] : null,
                'days' => is_int($item['days'] ?? null) ? $item['days'] : null,
                'as_of' => is_string($item['as_of'] ?? null) ? $item['as_of'] : $fact->as_of?->toDateString(),
                'cost' => match (true) {
                    ! is_numeric($amount) || $currency === '' => Metric::missing(
                        Unavailable::NOT_YET_MEASURED,
                        'What this step costs has not been looked up.',
                        'لم يُبحث ما تكلّفه هذه الخطوة.',
                    ),
                    $withheld !== null => $withheld,
                    default => Metric::ok(Money::of((string) $amount, $currency)),
                },
            ];
        }

        return $steps;
    }

    /** From the decision to close until the company is struck off, in days. */
    public static function takes(ExpansionFact $fact): Metric
    {
        $on = (string) $fact->as_of?->toDateString();

        if ($fact->days_low === null || $fact->days_high === null) {
            return Metric::missing(
                Unavailable::NOT_YET_MEASURED,
                'How long it takes has not been looked up.',
                'لم يُبحث كم يستغرق ذلك.',
            );
        }

        $told = [
            'As read on '.PeriodName::day($on, 'en').'.',
            ['unit' => 'days', 'as_of' => $on],
            'كما قُرئ في '.PeriodName::day($on, 'ar').'.',
        ];

        return $fact->days_low === $fact->days_high
            ? Metric::estimated($fact->days_low, ...$told)
            : Metric::range($fact->days_low, $fact->days_high, ...$told);
    }
}
