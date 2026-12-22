<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\ExpansionFact;
use Carbon\CarbonImmutable;

/**
 * Formation and running cost, totalled from their items — V4 §19 R19.8, R19.9.
 *
 * *"Total formation cost and operating/renewal cost per jurisdiction from itemised components using
 * exact decimal arithmetic, and return an explainable trace naming every item with its amount,
 * currency, as-of date and source."*
 *
 * ## Why a total is only as current as its oldest item
 *
 * A formation cost is a licence fee plus a registration fee plus a notarisation. Each was read on a
 * day, and the days differ: a licence schedule published last month beside a notarial tariff from
 * two years ago. The total is a single figure and a reader takes its date to be one date — so the
 * date this publishes is the OLDEST of the items', and the trace names every one with its own.
 *
 * Taking the newest, or the cell's own `as_of`, would make a total look fresher than its weakest
 * part. That is the specific way a cost comparison misleads: the figure is right and the reader's
 * belief about how current it is, is not.
 *
 * ## Items that cannot be priced refuse the total
 *
 * An item in a currency with no rate on file is not dropped. Dropping it would publish a total
 * missing a component, which reads as a cheaper jurisdiction — and the component most likely to be
 * in an unusual currency is the one most likely to be large. The total comes back unavailable,
 * naming what could not be priced.
 *
 * Nor is a total given where a step of the way out has no cost on file. What is missing is said, and
 * the steps are listed as they are.
 *
 * ## And an itemless cell is not a zero
 *
 * A cell with a stated amount and no items publishes that amount with its own date and a trace
 * saying the figure was stated rather than built. A cell with neither is `not_yet_measured`, like
 * every other unresearched thing in this module.
 */
final class CostTotals
{
    public function __construct(private readonly ?CurrencyConverter $converter = null) {}

    /**
     * The total for one cost cell, with the trace that explains it.
     *
     * @return array{total: Metric, items: list<array<string, mixed>>, oldest_as_of: string|null, unpriceable: list<array<string, mixed>>}
     */
    public function for(?ExpansionFact $fact, string $currency, ?int $ratesOf = null): array
    {
        if (! $fact instanceof ExpansionFact) {
            return [
                'total' => Metric::unavailable(
                    Unavailable::NOT_YET_MEASURED,
                    'Nobody has researched this cost yet.',
                    [],
                    'لم يبحث أحد هذه التكلفة بعد.',
                ),
                'items' => [],
                'oldest_as_of' => null,
                'unpriceable' => [],
            ];
        }

        $items = $this->itemsOf($fact);

        if ($items === []) {
            // A stated figure with no breakdown. Published with its own date and a trace that says
            // the figure was stated rather than built, so a reader is not told it was itemised.
            return [
                'total' => $this->stated($fact, $currency, $ratesOf),
                'items' => [],
                'oldest_as_of' => $fact->as_of?->toDateString(),
                'unpriceable' => [],
            ];
        }

        $converter = $this->converter ?? CurrencyConverter::make();
        $unpriced = self::withoutACost($fact);

        $sum = null;
        $trace = [];
        $unpriceable = [];
        $oldest = null;

        foreach ($items as $item) {
            $asOf = $item['as_of'] ?? $fact->as_of?->toDateString();
            $on = CarbonImmutable::parse((string) $asOf);
            $oldest = $oldest === null || $on->lessThan($oldest) ? $on : $oldest;

            try {
                $priced = $converter->convertRaw(
                    (string) $item['amount'],
                    (string) $item['currency'],
                    $currency,
                    $on,
                    $ratesOf,
                );
            } catch (\Throwable) {
                $unpriceable[] = [
                    'label' => $item['label'],
                    'label_ar' => $item['label_ar'],
                    'amount' => (string) $item['amount'],
                    'currency' => (string) $item['currency'],
                    'native_figure' => Metric::ok(Money::of((string) $item['amount'], (string) $item['currency'])),
                    'as_of' => $on->toDateString(),
                ];

                continue;
            }

            $sum = $sum === null ? $priced->amount : $sum->plus($priced->amount);

            $trace[] = [
                'label' => $item['label'],
                'label_ar' => $item['label_ar'],

                // Both: what the schedule says, and what it comes to in the reader's money. A
                // converted figure alone hides which way the rate went.
                'native_amount' => (string) $item['amount'],
                'native_currency' => (string) $item['currency'],
                'native_figure' => Metric::ok(Money::of((string) $item['amount'], (string) $item['currency'])),
                'amount' => (string) $priced->amount,
                'currency' => $currency,
                'as_of' => $on->toDateString(),

                // Where the item came from, where the cell says. R19.8 asks for the source on every
                // item, and a cell citing one source for a list of items cites it for each.
                'legal_source_version_id' => $fact->legal_source_version_id === null ? null : (int) $fact->legal_source_version_id,
                'source_locator' => $fact->source_locator,
            ];
        }

        if ($unpriceable !== []) {
            /*
             * Refused, not shrunk. A total missing a component reads as a cheaper jurisdiction, and
             * the component most likely to be in an unusual currency is the one most likely to be
             * large.
             */
            return [
                'total' => Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    count($unpriceable).' of '.count($items).' cost items could not be converted into '.$currency.'.',
                    ['unpriceable' => count($unpriceable), 'items' => count($items)],
                    'تعذّر تحويل '.count($unpriceable).' من '.count($items).' من بنود التكلفة إلى '.$currency.'.',
                ),
                'items' => $trace,
                'oldest_as_of' => $oldest?->toDateString(),
                'unpriceable' => $unpriceable,
            ];
        }

        if ($unpriced > 0) {
            $all = count($items) + $unpriced;

            return [
                'total' => Metric::missing(
                    Unavailable::NOT_YET_MEASURED,
                    'The cost of '.$unpriced.' of the '.$all.' steps has not been looked up, so there is no total.',
                    'لم تُبحث تكلفة كل الخطوات: ينقص '.$unpriced.' من '.$all.'، فلا إجمالي.',
                    ['unpriced' => $unpriced, 'items' => $all],
                ),
                'items' => $trace,
                'oldest_as_of' => $oldest?->toDateString(),
                'unpriceable' => [],
            ];
        }

        return [
            'total' => Metric::estimated(
                Money::of($sum ?? '0', $currency),

                /*
                 * The OLDEST item's date, not the newest and not the cell's. A total is one figure
                 * and a reader takes its date to be one date; publishing the newest would make the
                 * total look fresher than its weakest part, which is the specific way a cost
                 * comparison misleads — the figure right, the belief about its currency wrong.
                 */
                'Added up from its parts, the oldest read on '.($oldest === null ? 'an unknown day' : PeriodName::day($oldest->toDateString(), 'en')).'.',
                [
                    'items' => count($trace),
                    'oldest_as_of' => $oldest?->toDateString(),
                    'as_of' => $oldest?->toDateString(),
                ],
                'مجموع بنوده، وأقدمها قُرئ في '.($oldest === null ? 'يوم غير معروف' : PeriodName::day($oldest->toDateString(), 'ar')).'.',
            ),
            'items' => $trace,
            'oldest_as_of' => $oldest?->toDateString(),
            'unpriceable' => [],
        ];
    }

    /** The steps somebody listed without knowing what they cost. */
    private static function withoutACost(ExpansionFact $fact): int
    {
        return count(array_filter(
            is_array($fact->items) ? $fact->items : [],
            static fn (mixed $item): bool => is_array($item) && is_string($item['label'] ?? null) && ($item['amount'] ?? null) === null,
        ));
    }

    /** A cell with a figure and no breakdown. */
    private function stated(ExpansionFact $fact, string $currency, ?int $ratesOf): Metric
    {
        $bounds = $fact->bounds();

        if ($bounds === null && self::withoutACost($fact) > 0) {
            return Metric::missing(
                Unavailable::NOT_YET_MEASURED,
                'The steps are on file. What they cost has not been looked up.',
                'الخطوات مسجَّلة، ولم يُبحث ما تكلّفه.',
            );
        }

        if ($bounds === null) {
            return Metric::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'This cost cell carries neither a figure nor any items.',
                [],
                'لا تحمل خانة التكلفة هذه رقماً ولا بنوداً.',
            );
        }

        $converter = $this->converter ?? CurrencyConverter::make();
        $on = $fact->as_of ?? CarbonImmutable::now();

        try {
            $low = $converter->convertRaw($bounds[0], (string) $fact->currency, $currency, $on, $ratesOf);
            $high = $converter->convertRaw($bounds[1], (string) $fact->currency, $currency, $on, $ratesOf);
        } catch (\Throwable) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'No exchange rate on file from '.$fact->currency.' to '.$currency.' for '.PeriodName::day($on->toDateString(), 'en').'.',
                ['from' => $fact->currency, 'to' => $currency],
                'لا يوجد سعر صرف مسجَّل من '.$fact->currency.' إلى '.$currency.' بتاريخ '.PeriodName::day($on->toDateString(), 'ar').'.',
            );
        }

        $meta = ['items' => 0, 'stated_rather_than_itemised' => true, 'as_of' => $on->toDateString()];

        if ($bounds[0] === $bounds[1]) {
            return Metric::estimated(
                Money::of($low->amount, $currency),
                'Given as one figure, as read on '.PeriodName::day($on->toDateString(), 'en').'.',
                $meta,
                'ورد رقماً واحداً، كما قُرئ في '.PeriodName::day($on->toDateString(), 'ar').'.',
            );
        }

        return Metric::range(
            Money::of($low->amount, $currency),
            Money::of($high->amount, $currency),
            'Given as a range, as read on '.PeriodName::day($on->toDateString(), 'en').'.',
            $meta,
            'ورد نطاقاً، كما قُرئ في '.PeriodName::day($on->toDateString(), 'ar').'.',
        );
    }

    /**
     * The items on a cell, keeping only those that can be read.
     *
     * An item with no amount or no currency is dropped and NOT counted as unpriceable, because it is
     * not a conversion failure — it is a row somebody typed incompletely, and the honest place to
     * surface that is the research screen rather than an owner's comparison.
     *
     * @return list<array{label: string, label_ar: string|null, amount: string, currency: string, as_of: string|null}>
     */
    private function itemsOf(ExpansionFact $fact): array
    {
        $raw = is_array($fact->items) ? $fact->items : [];
        $out = [];

        foreach ($raw as $item) {
            if (! is_array($item) || ! isset($item['amount'], $item['currency']) || ! is_numeric($item['amount'])) {
                continue;
            }

            $out[] = [
                'label' => is_string($item['label'] ?? null) ? $item['label'] : 'Unnamed item',
                'label_ar' => is_string($item['label_ar'] ?? null) ? $item['label_ar'] : null,
                'amount' => (string) $item['amount'],
                'currency' => mb_strtoupper((string) $item['currency']),
                'as_of' => is_string($item['as_of'] ?? null) ? $item['as_of'] : null,
            ];
        }

        return $out;
    }
}
