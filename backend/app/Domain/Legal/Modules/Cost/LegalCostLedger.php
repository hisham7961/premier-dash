<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Cost;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Domain\Support\Figures;
use App\Models\LegalCost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What legal compliance has cost and what it already owes — V4 §4 (R4.18), §24 (R24.25).
 *
 * ## This class produces no forecast, and that is the requirement
 *
 * R4.18 asks for the forecast *"returned separately from committed or already-incurred legal costs,
 * so the forecast and the commitment are never a single number"*, and its acceptance says a single
 * blended figure fails the row even when the arithmetic is right.
 *
 * The separation is structural rather than conventional. This class reads recorded rows and returns
 * two figures, `incurred` and `committed`, each `Metric::ok` over exact decimals. The projection is
 * produced by a different class in a different module — `App\Domain\Intelligence\Forecast\LegalCostOutlook`,
 * which reuses the one forecast engine §2 permits — and the two never meet in one object. There is
 * no method here that adds them, and nothing in `LegalCostVocabulary` names a third state they
 * could be added into.
 *
 * `ARCHITECTURE.md` §2 is what forced that shape and it turned out to be the right one: Legal may
 * not import Intelligence, so the forecast could not have been computed here even if somebody had
 * wanted to blend it in.
 *
 * ## Missing is not zero
 *
 * An entity with no recorded legal spend returns `unavailable` with a named reason, not a total of
 * nought. §35, and the one place it would be easiest to get wrong: `SUM()` over no rows is zero in
 * SQL and reads on a screen as "this cost us nothing".
 */
final readonly class LegalCostLedger
{
    /**
     * The two recorded figures, side by side and never added.
     *
     * The keys are deliberately not `total` and a breakdown. A caller handed a total will print the
     * total; a caller handed two figures has to choose which to print, and choosing is the point.
     *
     * @return array{
     *     currency: string,
     *     from: string,
     *     to: string,
     *     incurred: Metric,
     *     committed: Metric,
     * }
     */
    public function recorded(
        string $currency,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $entityId = null,
    ): array {
        return [
            'currency' => $currency,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'incurred' => $this->sum(LegalCostVocabulary::INCURRED, $currency, $from, $to, $entityId),
            'committed' => $this->sum(LegalCostVocabulary::COMMITTED, $currency, $from, $to, $entityId),
        ];
    }

    /**
     * The monthly history of incurred spend, as buckets a forecast engine can read.
     *
     * Returned as plain strings keyed by the first day of each month rather than as a
     * `Forecast\Series`: that class is in Intelligence and Legal may not import it. The caller in
     * Intelligence builds the series from this, which also keeps the gap rule in one place — a
     * month with no recorded spend is **absent** from this array rather than present as nought,
     * because a month nobody recorded and a month that cost nothing are different facts and the
     * engine treats a hole differently from a measured zero.
     *
     * Incurred only. A committed cost is money owed on a future date, and feeding it into a history
     * of what was spent would make the forecast partly a restatement of the commitment it is meant
     * to be published separately from.
     *
     * @return array<string, string>
     */
    public function monthlyIncurredHistory(
        string $currency,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $entityId = null,
    ): array {
        $rows = self::costsOf($entityId)
            ->incurred()
            ->whereNotNull('incurred_on')
            ->whereDate('incurred_on', '>=', $from->toDateString())
            ->whereDate('incurred_on', '<=', $to->toDateString())
            ->selectRaw("date_trunc('month', incurred_on)::date as bucket, currency, incurred_on, sum(amount) as amount")
            ->groupBy('bucket', 'currency', 'incurred_on')
            ->orderBy('bucket')
            ->get();

        /** @var array<string, MoneySum> $buckets */
        $buckets = [];

        foreach ($rows as $row) {
            $bucket = (string) $row->bucket;

            $buckets[$bucket] ??= new MoneySum($currency, CurrencyConverter::make());
            $buckets[$bucket]->add(
                (string) $row->amount,
                (string) $row->currency,
                CarbonImmutable::parse((string) $row->incurred_on),
            );
        }

        $history = [];

        foreach ($buckets as $bucket => $sum) {
            // A bucket whose conversion failed is dropped rather than carried at a partial total.
            // A short month in a history is a measurement that is wrong by an unknown amount, and
            // the engine would fit a line through it; an absent month is a hole it can see.
            if (! $sum->isComplete()) {
                continue;
            }

            $history[$bucket] = $sum->total()->toDecimalString();
        }

        return $history;
    }

    /**
     * Buckets dropped from the history because a rate was missing, so the basis can name them.
     *
     * Published rather than swallowed: a projection fitted to nine of twelve months is a different
     * claim from one fitted to twelve, and a reader comparing the figure against their own records
     * is owed the difference.
     *
     * @return list<string>
     */
    public function monthsWithoutARate(
        string $currency,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $entityId = null,
    ): array {
        $measured = array_keys($this->monthlyIncurredHistory($currency, $from, $to, $entityId));

        $all = self::costsOf($entityId)
            ->incurred()
            ->whereNotNull('incurred_on')
            ->whereDate('incurred_on', '>=', $from->toDateString())
            ->whereDate('incurred_on', '<=', $to->toDateString())
            ->selectRaw("distinct date_trunc('month', incurred_on)::date as bucket")
            ->orderBy('bucket')
            ->pluck('bucket')
            ->map(strval(...))
            ->all();

        return array_values(array_diff($all, $measured));
    }

    /**
     * One entity's costs, or everything the reader holds where a page asks across entities.
     *
     * The entity is named here and not left to the scope, which lets through every entity the
     * reader holds: one entity's page would otherwise add up its neighbours' money as its own.
     *
     * @return Builder<LegalCost>
     */
    private static function costsOf(?int $entityId): Builder
    {
        return LegalCost::query()->when($entityId !== null, static fn (Builder $query) => $query->where('legal_entity_id', $entityId));
    }

    /**
     * One recorded figure in one currency, or a named reason there is none.
     *
     * Converted through the shared converter at each row's own date, like every other money figure
     * in this module: a committed renewal fee in dirhams and an advisor's invoice in dinars are
     * added at the rates of the days they belong to, and an unavailable rate makes the figure
     * unavailable rather than short.
     */
    private function sum(
        string $state,
        string $currency,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $entityId,
    ): Metric {
        $dateColumn = $state === LegalCostVocabulary::INCURRED ? 'incurred_on' : 'due_on';

        $rows = self::costsOf($entityId)
            ->where('state', $state)
            ->whereNotNull($dateColumn)
            ->whereDate($dateColumn, '>=', $from->toDateString())
            ->whereDate($dateColumn, '<=', $to->toDateString())
            ->selectRaw("currency, {$dateColumn} as on_date, category, sum(amount) as amount")
            ->groupBy('currency', 'on_date', 'category')
            ->get();

        if ($rows->isEmpty()) {
            return Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                sprintf(
                    'No %s legal cost is recorded between %s and %s. Nothing recorded is not the '
                    .'same as nothing spent.',
                    $state,
                    Figures::inline($from->toDateString()),
                    Figures::inline($to->toDateString()),
                ),
                ['state' => $state, 'rows' => 0],
                sprintf(
                    'لا توجد تكلفة قانونية %s مسجلة بين %s و%s. وغياب التسجيل ليس كغياب الإنفاق.',
                    $state === LegalCostVocabulary::INCURRED ? 'متكبَّدة' : 'ملتزَم بها',
                    Figures::inline($from->toDateString()),
                    Figures::inline($to->toDateString()),
                ),
            );
        }

        $sum = new MoneySum($currency, CurrencyConverter::make());
        $byCategory = [];

        foreach ($rows as $row) {
            $sum->add(
                (string) $row->amount,
                (string) $row->currency,
                CarbonImmutable::parse((string) $row->on_date),
            );

            $category = (string) $row->category;
            $byCategory[$category] = ($byCategory[$category] ?? 0) + 1;
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $sum->failureSummary(),
                ['state' => $state],
                $sum->failureSummaryAr(),
            );
        }

        ksort($byCategory);

        return Metric::ok($sum->total(), [
            'state' => $state,
            'state_is' => $state === LegalCostVocabulary::INCURRED
                ? 'money already spent'
                : 'money contracted or scheduled and not yet spent',
            'contributions' => $sum->contributions(),
            'rows_by_category' => $byCategory,
            'dated_on' => $dateColumn,
            // Said on the figure itself: §4 requires the conversion basis beside every monetary
            // indicator, and the oldest rate is the one that limits how current the total is.
            'oldest_rate_age_days' => $sum->oldestRateAgeDays(),
        ]);
    }
}
