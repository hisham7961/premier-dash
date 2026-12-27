<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\Versions\HeldPeriod;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Money\Money;
use App\Models\BudgetOutlook;
use App\Models\BudgetOutlookPeriod;
use App\Models\BudgetVersion;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Where a budget is going. A period that is over is told by what happened, one that is not by the one engine of forecasts out
 * of the months on record, or by a person who wrote it. The approved budget stands beside it and is never changed by it.
 */
final readonly class Outlooks
{
    /** So many months are read back to see how the coming ones may go. */
    private const int MONTHS_BACK = 36;

    public function __construct(private Actuals $actuals, private DatedNumbers $numbers, private EntityClock $clock, private AuditLogger $trail) {}

    /**
     * @param  array<string, string>  $byHand  amounts a person wrote, by the first day of a period that is not over
     * @return list<SeenPeriod>
     */
    public function of(LegalEntity $company, HeldPlan $plan, array $byHand = []): array
    {
        $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
        $running = $today->startOfMonth();
        $from = min($plan->startsOn, $running->subMonths(self::MONTHS_BACK)->toDateString());
        $read = array_filter($this->actuals->months($plan->subject, $plan->subject->measure, $from, $today->toDateString(), $plan->currency), static fn (Metric $one): bool => $one->isAvailable());
        $ahead = $this->ahead($read, $plan, $running, $today);
        $spans = array_map(static fn (HeldPeriod $one): array => ['start' => $one->start, 'end' => $one->end], $plan->periods);
        $happened = $this->actuals->of($plan->subject, $spans, $plan->currency);

        return array_map(static function (HeldPeriod $one) use ($plan, $byHand, $today, $running, $read, $ahead, $happened): SeenPeriod {
            if ($one->end < $today->toDateString()) {
                return new SeenPeriod($one, $happened[$one->start]->isAvailable() ? BudgetOutlookPeriod::ACTUAL : BudgetOutlookPeriod::UNKNOWN, $happened[$one->start]);
            }

            if (isset($byHand[$one->start])) {
                return new SeenPeriod($one, BudgetOutlookPeriod::BY_HAND, Metric::estimated(Money::of($byHand[$one->start], $plan->currency), 'Written by hand.', [], 'مكتوب باليد.'));
            }

            return self::seen($one, $plan->currency, $running, $read, $ahead);
        }, $plan->periods);
    }

    /**
     * The whole of the budget as it is seen to end, with the range the forecast leaves open.
     *
     * @param  list<SeenPeriod>  $seen
     */
    public static function total(array $seen, string $currency): SeenPeriod
    {
        $known = array_filter($seen, static fn (SeenPeriod $one): bool => $one->amount->isAvailable());
        $add = static fn (callable $which): Money => array_reduce($known, static fn (Money $sum, SeenPeriod $one): Money => $sum->plus($which($one)), Money::zero($currency));
        $whole = new HeldPeriod($seen[0]->planned->start, end($seen)->planned->end, (string) array_reduce($seen, static fn (BigDecimal $sum, SeenPeriod $one): BigDecimal => $sum->plus($one->planned->amount), BigDecimal::zero()));

        if (count($known) !== count($seen)) {
            return new SeenPeriod($whole, BudgetOutlookPeriod::UNKNOWN, Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'For some of its periods nothing can be worked out ahead. Write them by hand to see where the year is going.', 'لا يمكن حساب شيء مقدماً لبعض فتراتها. اكتبها باليد لترى إلى أين يتجه العام.'));
        }

        $isOver = array_all($known, static fn (SeenPeriod $one): bool => $one->kind === BudgetOutlookPeriod::ACTUAL);
        $sum = $add(static fn (SeenPeriod $one): Money => $one->amount->money());
        // One month ahead without a range leaves the whole without one: a narrower one would promise too much.
        $ahead = array_filter($known, static fn (SeenPeriod $one): bool => $one->kind === BudgetOutlookPeriod::FORECAST);
        $hasRange = $ahead !== [] && array_all($ahead, static fn (SeenPeriod $one): bool => $one->low !== null);

        return new SeenPeriod($whole, $isOver ? BudgetOutlookPeriod::ACTUAL : BudgetOutlookPeriod::FORECAST,
            $isOver ? Metric::ok($sum)->asSureAs(...array_map(static fn (SeenPeriod $one): Metric => $one->amount, array_values($known)))
                : Metric::estimated($sum, 'What happened so far, and what is seen to come. It is no promise and does not change the budget.', [], 'ما حدث حتى الآن وما يُتوقع أن يأتي. ليس وعداً ولا يغيّر الميزانية.'),
            $hasRange ? $add(static fn (SeenPeriod $one): Money => $one->low ?? $one->amount->money()) : null, $hasRange ? $add(static fn (SeenPeriod $one): Money => $one->high ?? $one->amount->money()) : null);
    }

    /**
     * Keeps where it is going, with its day.
     *
     * @param  array{amounts?: array<string, string>, why?: ?string}  $said
     */
    public function keep(LegalEntity $company, BudgetVersion $of, array $said, User $by): BudgetOutlook
    {
        $plan = BudgetDesk::heldBy($of);

        if ($of->state !== BudgetVersion::APPROVED || $plan === null) {
            throw new NotSettled(['outlook_of_an_approved_one']);
        }

        $today = $this->clock->today($company)->toDateString();
        $hand = array_filter($said['amounts'] ?? [], static fn (?string $one): bool => $one !== null && $one !== '');
        $open = array_column(array_filter($plan->periods, static fn (HeldPeriod $one): bool => $one->end >= $today), 'start');
        array_diff(array_keys($hand), $open) === [] || throw new NotSettled(['only_what_is_to_come']);
        $seen = $this->of($company, $plan, $hand);

        return DB::transaction(function () use ($of, $plan, $said, $by, $today, $seen, $hand): BudgetOutlook {
            $kept = BudgetOutlook::query()->create(['legal_entity_id' => $of->legal_entity_id, 'budget_version_id' => $of->id, 'made_on' => $today, 'currency_code' => $plan->currency, 'why' => $said['why'] ?? null, 'made_by' => $by->id, 'made_at' => now()]);

            foreach ($seen as $one) {
                BudgetOutlookPeriod::query()->create([
                    'legal_entity_id' => $of->legal_entity_id, 'budget_outlook_id' => $kept->id, 'period_start' => $one->planned->start, 'period_end' => $one->planned->end, 'kind' => $one->kind, 'amount' => $one->amount->money()?->toDecimalString(),
                    'low' => $one->low?->toDecimalString(), 'high' => $one->high?->toDecimalString(), 'missing' => $one->amount->isAvailable() ? null : mb_substr((string) $one->amount->reason, 0, 48), 'is_estimate' => $one->amount->isEstimated(),
                ]);
            }

            // The trail says that it was kept and by whom, and no amount.
            $this->trail->log('enterprise.budget.outlook_kept', $of, [], ['outlook_id' => (int) $kept->id, 'made_on' => $today, 'by_hand' => count($hand)], $by);

            return $kept;
        });
    }

    /**
     * @param  array<string, Metric>  $read
     * @return array<string, array{value: string, lower: ?string, upper: ?string, method: array{en: string, ar: string}}> by month, as `2026-05`
     */
    private function ahead(array $read, HeldPlan $plan, CarbonImmutable $running, CarbonImmutable $today): array
    {
        $months = (int) $running->diffInMonths(CarbonImmutable::parse($plan->endsOn)->startOfMonth()) + 1;

        if ($plan->endsOn < $today->toDateString() || $read === []) {
            return [];
        }

        $told = $this->numbers->project(array_map(static fn (string $month, Metric $one): array => ['on' => $month.'-28', 'value' => $one->money()?->toDecimalString()], array_keys($read), $read), 'month', max(1, $months + 1), $today->toDateString(), DatedNumbers::LAST, $plan->total()->isPositive());

        if (! $told->isAvailable()) {
            return [];
        }

        $method = ForecastMethod::named((string) $told->projection->method, $told->projection->methodVersion());

        return array_column(array_map(static fn (array $one): array => ['month' => substr((string) $one['bucket'], 0, 7), 'told' => ['value' => (string) $one['value'], 'lower' => isset($one['lower']) ? (string) $one['lower'] : null, 'upper' => isset($one['upper']) ? (string) $one['upper'] : null, 'method' => $method]], $told->projection->points), 'told', 'month');
    }

    /**
     * @param  array<string, Metric>  $read
     * @param  array<string, array{value: string, lower: ?string, upper: ?string, method: array{en: string, ar: string}}>  $ahead
     */
    private static function seen(HeldPeriod $one, string $currency, CarbonImmutable $running, array $read, array $ahead): SeenPeriod
    {
        $sum = $low = $high = Money::zero($currency);
        $method = null;
        $hasRange = true;

        for ($month = CarbonImmutable::parse($one->start)->startOfMonth(); $month->toDateString() <= $one->end; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $was = $month->lessThan($running) ? ($read[$key] ?? null)?->money() : null;
            $its = $was === null && ! $month->lessThan($running) ? ($ahead[$key] ?? null) : null;

            if ($was === null && $its === null) {
                return new SeenPeriod($one, BudgetOutlookPeriod::UNKNOWN, Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'There are too few months on record to work anything out ahead.', 'الأشهر المسجلة أقل من أن يُحسب منها شيء مقدماً.'));
            }

            $sum = $sum->plus($was ?? Money::of($its['value'], $currency));
            $low = $low->plus($was ?? Money::of($its['lower'] ?? $its['value'], $currency));
            $high = $high->plus($was ?? Money::of($its['upper'] ?? $its['value'], $currency));
            $method = $its['method'] ?? $method;
            $hasRange = $hasRange && ($its === null || isset($its['lower'], $its['upper']));
        }

        return new SeenPeriod($one, BudgetOutlookPeriod::FORECAST, Metric::estimated($sum, "Worked out from the months on record as if they went on the same way ({$method['en']}).", [], "محسوب من الأشهر المسجلة كأنها تمضي على حالها ({$method['ar']})."), $hasRange ? $low : null, $hasRange ? $high : null);
    }
}
