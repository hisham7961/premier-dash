<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\RevenueCategory;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What happened of a budget, in its own currency, by the one engine of figures. Whoever calls has judged that the reader
 * may see the figure.
 */
final readonly class Actuals
{
    private const int CURRENCIES = 8;

    public function __construct(private FigureNow $figures, private EntityClock $clock) {}

    /**
     * @param  list<array{start: string, end: string}>  $periods  in their order, without a hole between them
     * @return array<string, Metric> by the first day of the period, up to today
     */
    public function of(PlanSubject $subject, array $periods, string $currency, ?string $figure = null, array $also = [], ?string $until = null): array
    {
        if ($periods === []) {
            return [];
        }

        $until ??= $this->today($subject->entity);
        $begun = array_values(array_filter($periods, static fn (array $one): bool => $one['start'] <= $until));
        $none = array_fill_keys(array_column($periods, 'start'), Metric::unavailable(Unavailable::NO_ACTIVITY, 'This period has not begun.', detailAr: 'لم تبدأ هذه الفترة بعد.'));

        if ($begun === []) {
            return $none;
        }

        [$nothing, $doubt] = $this->notClassified($subject);

        if ($nothing !== null) {
            return [...$none, ...array_fill_keys(array_column($begun, 'start'), $nothing)];
        }

        $months = $this->months($subject, $figure ?? $subject->measure, $begun[0]['start'], min($until, end($begun)['end']), $currency, $also);
        $told = [];

        foreach ($begun as $one) {
            $its = array_filter($months, static fn (string $month): bool => $month >= substr($one['start'], 0, 7) && $month <= substr($one['end'], 0, 7), ARRAY_FILTER_USE_KEY);
            $sum = $its === [] ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Pooled::sum(array_values($its));
            $told[$one['start']] = $doubt === null || ! $sum->isAvailable() ? $sum : $sum->doubted(...$doubt);
        }

        return [...$none, ...$told];
    }

    /**
     * How the same periods went a year before.
     *
     * @param  list<array{start: string, end: string}>  $periods
     * @return array{from: string, to: string, amounts: list<?string>, is_estimate: bool}
     */
    public function yearBefore(PlanSubject $subject, array $periods, string $currency): array
    {
        $before = array_map(static fn (array $one): array => [
            'start' => CarbonImmutable::parse($one['start'])->subYearNoOverflow()->toDateString(), 'end' => CarbonImmutable::parse($one['end'])->addDay()->subYearNoOverflow()->subDay()->toDateString(),
        ], $periods);
        $told = $this->of($subject, $before, $currency);
        $isOver = end($before)['end'] < $this->today($subject->entity);

        return [
            'from' => $before[0]['start'], 'to' => end($before)['end'], 'is_estimate' => array_any($told, static fn (Metric $one): bool => $one->isEstimated()),
            'amounts' => array_values(array_map(static fn (Metric $one): ?string => $isOver && $one->isAvailable() ? $one->money()?->toDecimalString() : null, $told)),
        ];
    }

    /**
     * @param  array<string, list<string>>  $also
     * @return array<string, Metric> by month, as `2026-05`
     */
    public function months(PlanSubject $subject, string $figure, string $from, string $to, string $currency, array $also = []): array
    {
        $filters = [...$subject->filters(), ...$also];

        return ReadOnce::of('plan actuals '.hash('xxh128', json_encode([$subject->entity, $figure, $filters, $from, $to, $currency], JSON_THROW_ON_ERROR)), function () use ($subject, $figure, $from, $to, $currency, $filters): array {
            $rows = $this->figures->run($subject->entity, ['metrics' => [$figure], 'dimensions' => [], 'grain' => 'month', 'filters' => $filters, 'limit' => AnalyticsQuery::MAX_LIMIT, 'totals' => false], $from, $to, $currency)->rows;
            $months = [];

            foreach ($rows as $row) {
                $row->bucket === null || $months[substr((string) $row->bucket, 0, 7)] = $row->metrics[$figure];
            }

            return $months;
        });
    }

    /**
     * The figure in each currency it came in, unconverted. Null where the figure does not know its currency.
     *
     * @return ?array<string, Metric>
     */
    public function inTheirCurrencies(PlanSubject $subject, string $from, string $to, string $currency): ?array
    {
        $figure = $subject->measure;
        $to = min($to, $this->today($subject->entity));

        if (! BudgetMeasure::definition($figure)->supportsDimension('currency') || $from > $to) {
            return null;
        }

        $ask = fn (array $filters, string $in, array $by): array => $this->figures->run($subject->entity, ['metrics' => [$figure], 'dimensions' => $by, 'filters' => [...$subject->filters(), ...$filters], 'limit' => self::CURRENCIES + 1, 'totals' => $by === []], $from, $to, $in)->rows;
        $found = array_map(static fn ($row): string => trim((string) ($row->keys['currency'] ?? '')), $ask([], $currency, ['currency']));

        if ($found === [] || count($found) > self::CURRENCIES || array_any($found, static fn (string $one): bool => preg_match('/^[A-Z]{3}$/', $one) !== 1)) {
            return null;
        }

        return array_combine($found, array_map(static fn (string $one): Metric => ($ask(['currency' => [$one]], $one, ['currency'])[0] ?? null)?->metrics[$figure] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), $found));
    }

    private function today(int $entity): string
    {
        return ReadOnce::of('today of '.$entity, fn (): string => $this->clock->today(LegalEntity::query()->withoutGlobalScopes()->findOrFail($entity))->toDateString());
    }

    /**
     * A kind of expense or revenue no account was given to is not nought. Where a department is made of several, what is
     * not known of one makes the sum short, and that is said.
     *
     * @return array{?Metric, ?array{string, string}}
     */
    private function notClassified(PlanSubject $subject): array
    {
        $kind = $subject->covers['dimension'] ?? $subject->scope;

        if ($subject->company === null || ! in_array($kind, [BudgetScope::EXPENSE_CATEGORY, BudgetScope::REVENUE_CATEGORY], true)) {
            return [null, null];
        }

        $all = $subject->covers === null ? [$subject->member] : array_column($subject->covers['members'], 'key');
        $missing = array_filter(array_combine($all, array_map(static fn (string $one): ?Metric => BudgetProgress::withoutAccounts((int) $subject->company, $kind, $one), $all)));

        if (count($missing) === count($all)) {
            return [$missing[array_key_first($missing)], null];
        }

        $names = static fn (string $key): string => implode($key === 'label' ? ', ' : '، ', array_map(static fn (string $one): string => ($kind === BudgetScope::EXPENSE_CATEGORY ? ExpenseCategory::catalogue() : RevenueCategory::catalogue())[$one][$key], array_keys($missing)));

        return [null, $missing === [] ? null : [
            'No account of the books was given to '.$names('label').' yet. What it came to is not known and not in this sum.', 'لم يُحدَّد بعد أي حساب في الدفاتر لبند '.$names('label_ar').'. ما بلغه غير معروف وغير داخل في هذا المجموع.',
        ]];
    }
}
