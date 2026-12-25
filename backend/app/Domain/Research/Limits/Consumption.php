<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Research\Allowance;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchCeiling;
use App\Models\ResearchUsage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What research took in pages, bytes, time, browser and searches, and whether there is room for more.
 *
 * Everything that is taken for a company passes one lock, so that two runs never both take the last page.
 * It counts at once and is not given back.
 */
final readonly class Consumption
{
    public function __construct(
        private EntityClock $clock,
        private BudgetsInForce $budgets,
        private FreeLimits $free,
        private Ceilings $ceilings,
    ) {}

    /** Takes it, or says why not. Inside the scope of the company. */
    public function take(Errand $errand, string $unit, int $amount): ?UsedUp
    {
        return DB::transaction(function () use ($errand, $unit, $amount): ?UsedUp {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['research.usage.'.$errand->companyId]);
            $company = LegalEntity::query()->findOrFail($errand->companyId);
            $today = $this->clock->today($company);
            $binding = $this->budgets->binding($errand);
            $counted = in_array($unit, Unit::KNOWN_AFTERWARDS, true);

            $no = $this->overWhich($errand, $unit, $amount, $binding, $today);

            // The next page is not asked for when what the last one weighed was the end of it.
            foreach ($unit === Allowance::PAGES ? Unit::KNOWN_AFTERWARDS : [] as $weight) {
                $no ??= $this->overWhich($errand, $weight, 1, $binding, $today);
            }

            if ($unit === Allowance::PAGES) {
                $no ??= $this->overACeiling($errand, $amount, $today);
            }

            // Whose work it is may have a limit of its own over what the company allows. Counted there in the same step.
            if ($no === null && ! $counted && app()->bound(CountsPagesToo::class)) {
                $no = app(CountsPagesToo::class)->take($unit, $amount);
            }

            if ($no === null || $counted) {
                $this->count($errand, $unit, $amount, $today->toDateString());
            }

            return $no;
        });
    }

    /** Counts what bounds nothing and is only told. */
    public function told(Errand $errand, string $what, int $amount = 1, string $provider = ''): void
    {
        $this->count($errand, $what, $amount, $this->clock->today(LegalEntity::query()->findOrFail($errand->companyId))->toDateString(), $provider);
    }

    /**
     * What binds one kind of work of a company in one unit: the budget of the company or the common limits in
     * its place, and beside it every narrower budget.
     *
     * @param  Collection<int, ResearchBudget>  $binding
     * @return list<array{budget: ResearchBudget|null, windows: array<string, int>}>
     */
    public function boundsOf(string $unit, Collection $binding): array
    {
        $whole = $binding->first(static fn (ResearchBudget $one): bool => $one->isForAllOfIt());
        $bounds = [['budget' => $whole, 'windows' => [...($this->free->now()[$unit] ?? []), ...($whole?->limits[$unit] ?? [])]]];

        foreach ($binding as $one) {
            // A budget for one provider is about money. Who answers is not known before a page is read.
            if (! $one->isForAllOfIt() && $one->provider === null && ($one->limits[$unit] ?? []) !== []) {
                $bounds[] = ['budget' => $one, 'windows' => $one->limits[$unit]];
            }
        }

        return $bounds;
    }

    /** @param  Collection<int, ResearchBudget>  $binding */
    private function overWhich(Errand $errand, string $unit, int $amount, Collection $binding, CarbonImmutable $today): ?UsedUp
    {
        $rows = $this->rowsOf($errand->companyId, $unit, $today, $errand->runKey);

        foreach ($this->boundsOf($unit, $binding) as ['budget' => $budget, 'windows' => $windows]) {
            foreach ($windows as $window => $most) {
                if (self::sumOf($rows, $budget, $window) + $amount > $most) {
                    return new UsedUp($unit, UsedUp::LIMIT, $window, $budget?->id, $budget?->when_used_up ?? ResearchBudget::QUEUE, self::again($window, $today));
                }
            }
        }

        return null;
    }

    private function overACeiling(Errand $errand, int $amount, CarbonImmutable $today): ?UsedUp
    {
        foreach ($this->ceilings->over($errand->companyId) as $ceiling) {
            if ($ceiling->month_pages === null || $ceiling->provider !== null || ($ceiling->module !== null && $ceiling->module !== $errand->module)) {
                continue;
            }

            // The companies under it queue here, each holding only its own lock and then this row.
            ResearchCeiling::query()->whereKey($ceiling->id)->lockForUpdate()->first();

            if ($this->pagesUnder($ceiling, $today) + $amount > $ceiling->month_pages) {
                return new UsedUp(Allowance::PAGES, UsedUp::LIMIT, Unit::MONTH, null, ResearchBudget::QUEUE, self::again(Unit::MONTH, $today));
            }
        }

        return null;
    }

    /** What the companies under a ceiling read this month, together. */
    public function pagesUnder(ResearchCeiling $ceiling, CarbonImmutable $today): int
    {
        $under = $this->ceilings->companiesUnder($ceiling);

        return app(LegalEntityContext::class)->runUnscoped(static fn (): int => (int) ResearchUsage::query()
            ->when($under !== null, static fn ($rows) => $rows->whereIn('legal_entity_id', $under))
            ->where('unit', Allowance::PAGES)->where('day', '>=', $today->startOfMonth()->toDateString())
            ->when($ceiling->module !== null, static fn ($rows) => $rows->where('module', $ceiling->module))
            ->sum('amount'));
    }

    /**
     * What was taken of a unit this month and in one run, in as few rows as the windows need.
     *
     * @return Collection<int, object{module: string, watchlist_id: int, is_today: bool, is_month: bool, is_run: bool, amount: int}>
     */
    public function rowsOf(int $companyId, string $unit, CarbonImmutable $today, ?string $runKey = null): Collection
    {
        $month = $today->startOfMonth()->toDateString();

        return ResearchUsage::query()->where('legal_entity_id', $companyId)->where('unit', $unit)
            ->where(static fn ($rows) => $rows->where('day', '>=', $month)->when($runKey !== null, static fn ($or) => $or->orWhere('run_key', $runKey)))
            ->selectRaw('module, watchlist_id, day = ? as is_today, day >= ? as is_month, run_key = ? as is_run, sum(amount) as amount', [$today->toDateString(), $month, (string) $runKey])
            ->groupByRaw('1, 2, 3, 4, 5')->toBase()->get();
    }

    /** @param  Collection<int, object>  $rows  of one unit, from {@see self::rowsOf()} */
    public static function sumOf(Collection $rows, ?ResearchBudget $budget, string $window): int
    {
        return (int) $rows
            ->filter(static fn (object $row): bool => (bool) match ($window) {
                Unit::RUN => $row->is_run,
                Unit::DAY => $row->is_today,
                default => $row->is_month,
            })
            ->filter(static fn (object $row): bool => ($budget?->module === null || $row->module === $budget->module)
                && ($budget?->watchlist_id === null || (int) $row->watchlist_id === (int) $budget->watchlist_id))
            ->sum('amount');
    }

    private static function again(string $window, CarbonImmutable $today): ?CarbonImmutable
    {
        return match ($window) {
            Unit::DAY => $today->addDay(),
            Unit::MONTH => $today->startOfMonth()->addMonth(),
            default => null,
        };
    }

    private function count(Errand $errand, string $unit, int $amount, string $day, string $provider = ''): void
    {
        if ($amount <= 0) {
            return;
        }

        ResearchUsage::query()->upsert([[
            'legal_entity_id' => $errand->companyId, 'module' => $errand->module, 'watchlist_id' => (int) $errand->watchlistId, 'run_key' => $errand->runKey,
            'day' => $day, 'unit' => $unit, 'provider' => $provider, 'amount' => $amount,
        ]], ['legal_entity_id', 'day', 'unit', 'run_key', 'module', 'watchlist_id', 'provider'], ['amount' => DB::raw('research_usage.amount + excluded.amount'), 'updated_at' => now()]);
    }
}
