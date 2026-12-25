<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\Breaker;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\BudgetsInForce;
use App\Domain\Research\Limits\Consumption;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\Unit;
use App\Domain\Research\Search\AdapterStates;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Spend\BudgetDesk;
use App\Models\AiBudget;
use App\Models\AiProvider;
use App\Models\AiSpend;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\ResearchUsage;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What the research of one company took and cost this month, what is left, and what is to be expected.
 *
 * Providers charge in US dollars, and that is what stands here. The company's own currency is put beside the
 * two figures a person decides by, at the rate of the day, and is told as missing where there is no rate.
 */
final readonly class ResearchSpendView
{
    /** The days an average is taken over, and the fewest it says anything from. */
    private const OVER_DAYS = 28;

    private const LEAST_DAYS = 7;

    public function __construct(
        private Consumption $consumption,
        private BudgetsInForce $budgets,
        private ResearchPauses $pauses,
        private BudgetKeeper $keeper,
        private BooksOfACompany $books,
        private EntityClock $clock,
        private AdapterStates $ways,
    ) {}

    /** @return array<string, mixed> */
    public function of(LegalEntity $company, User $reader): array
    {
        $zone = $this->clock->zoneOf($company)['zone'];
        $today = $this->clock->today($company);
        $month = $today->startOfMonth();
        $spend = $this->spendSince($company, $today->subDays(self::OVER_DAYS)->min($month), $zone);
        $thisMonth = $spend->filter(static fn (object $row): bool => $row->day >= $month->toDateString());
        $inForce = $this->budgets->of((int) $company->id);
        $usage = $this->usageSince($company, $today->subDays(self::OVER_DAYS)->min($month));

        return [
            'as_of' => now()->toIso8601String(),
            'today' => $today->toDateString(),
            'month' => $month->format('Y-m'),
            'days_left' => $today->daysInMonth - $today->day,
            'money' => $this->money($company, $thisMonth, $spend, $inForce, $today),
            'units' => $this->units($company, $inForce, $usage, $today),
            'told' => $this->told($usage, $month),
            'by_module' => $this->byModule($thisMonth, $usage, $month),
            'by_day' => $this->byDay($thisMonth, $usage, $month, $today),
            'sources' => $this->sources($company, $thisMonth, $usage, $inForce, $month),
            'pauses' => $this->pausesOf($company),
            'budgets' => $this->budgetsOf($company, $inForce, $reader),
            // How each way to the public web stands, for every company the same.
            'ways' => array_map(ResearchView::adapter(...), $this->ways->all()),
            'choices' => [
                'modules' => array_map(self::module(...), ResearchModule::ALL), 'sources' => $this->sourcesToChoose(),
                'watchlists' => StrategyWatchlist::query()->where('legal_entity_id', $company->id)->where('state', '<>', StrategyWatchlist::STOPPED)->orderBy('id')->get()->map(self::list(...))->all(),
                'currencies' => array_values(array_unique(array_filter(['USD', $this->books->of($company)->currency]))),
            ],
            'may' => [
                'manage' => $reader->hasPermission(Permissions::STRATEGY_MANAGE_RESEARCH),
                'at_once' => $reader->actsAsOwner(),
                'administer' => $reader->hasPermission(Permissions::STRATEGY_ADMINISTER),
            ],
        ];
    }

    /**
     * One company among several: the few figures that can be compared.
     *
     * @return array<string, mixed>
     */
    public function beside(LegalEntity $company): array
    {
        $today = $this->clock->today($company);
        $spend = $this->spendSince($company, $today->startOfMonth(), $this->clock->zoneOf($company)['zone']);
        $inForce = $this->budgets->of((int) $company->id);

        return [
            'company' => ['id' => (int) $company->id, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar')],
            ...array_intersect_key($this->money($company, $spend, $spend, $inForce, $today), array_flip(['is_allowed', 'limit', 'left', 'fraction', 'spent'])),
            'pages' => $this->units($company, $inForce, collect(), $today)[0]['month'],
            'is_paused' => $this->pauses->everywhere() !== null || $this->pauses->open((int) $company->id)->whereNull('provider')->exists(),
            'waiting' => ResearchBudget::query()->where('legal_entity_id', $company->id)->where('state', ResearchBudget::WAITING)->count(),
        ];
    }

    /**
     * The state of one budget, for the page and as the answer to an act.
     *
     * @return array<string, mixed>
     */
    public function budget(ResearchBudget $budget, User $reader): array
    {
        $budget->loadMissing(['askedBy', 'decidedBy', 'approval', 'watchlist']);
        $row = AiBudget::query()->where('research_budget_id', $budget->id)->where('period', AiBudget::MONTHLY)->where('is_enabled', true)->first();
        $standing = $budget->state === ResearchBudget::IN_FORCE && $row !== null ? $this->keeper->standing($row) : null;
        $waits = $budget->state === ResearchBudget::WAITING;

        return [
            'id' => (int) $budget->id,
            'version' => (int) $budget->version,
            'state' => $budget->state,
            'module' => $budget->module === null ? null : self::module($budget->module),
            'watchlist_id' => $budget->watchlist_id === null ? null : (int) $budget->watchlist_id,
            // Null as well for a list this reader may not see.
            'watchlist' => $budget->watchlist === null ? null : self::list($budget->watchlist),
            'provider' => $budget->provider,
            'currency' => $budget->currency,
            'month_money' => self::plain($budget->month_money),
            'day_money' => self::plain($budget->day_money),
            'run_money' => self::plain($budget->run_money),
            'month_usd' => self::plain($budget->month_usd),
            'rate_on' => $budget->rate_on?->toDateString(),
            'left' => $standing === null ? null : self::usd(BigDecimal::of($standing['remaining'])),
            'fraction' => $standing === null ? null : round($standing['fraction'], 4),
            'paid_sources' => $budget->paid_sources,
            'limits' => $budget->limits === [] ? new \stdClass : $budget->limits,
            'max_age_seconds' => $budget->max_age_seconds,
            'priority' => $budget->priority,
            'from_hour' => $budget->from_hour,
            'until_hour' => $budget->until_hour,
            'when_used_up' => $budget->when_used_up,
            'until' => $budget->until?->toDateString(),
            'because' => $budget->because,
            'asked_by' => $budget->askedBy?->name,
            'asked_at' => $budget->created_at?->toIso8601String(),
            'decided_by' => $budget->decidedBy?->name,
            'decided_at' => $budget->decided_at?->toIso8601String(),
            'approval' => ! $waits || $budget->approval === null ? null : [
                'id' => (int) $budget->approval->id,
                'digest' => $budget->approval->payload_digest,
                'until' => $budget->approval->expires_at?->toIso8601String(),
                'may_answer' => $reader->hasPermission(Permissions::STRATEGY_MANAGE_RESEARCH) && ($reader->actsAsOwner() || (int) $budget->asked_by !== (int) $reader->id),
                'may_take_back' => (int) $budget->asked_by === (int) $reader->id,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function money(LegalEntity $company, Collection $thisMonth, Collection $spend, Collection $inForce, CarbonImmutable $today): array
    {
        $spent = self::sum($thisMonth, 'charged');
        $reported = self::sum($thisMonth, 'reported');
        $held = self::sum($thisMonth, 'held');
        $whole = $inForce->first(static fn (ResearchBudget $one): bool => $one->isForAllOfIt() && $one->month_usd !== null);
        $limit = $whole === null ? null : BigDecimal::of((string) $whole->month_usd);
        $left = $limit === null ? null : BigDecimal::max($limit->minus($spent), 0);

        return [
            'is_allowed' => $inForce->contains(static fn (ResearchBudget $one): bool => $one->month_usd !== null),
            'limit' => $limit === null ? null : self::usd($limit),
            'left' => $left === null ? null : self::usd($left),
            'fraction' => $limit === null ? null : $spent->dividedBy($limit, 4, RoundingMode::HalfUp)->toFloat(),
            'spent' => self::spent($spent, $spent->minus($reported)),
            // Told by the provider, worked out by us from a price list, and held for calls still under way.
            'reported' => self::usd($reported),
            'estimated' => self::usd($spent->minus($reported)->minus($held)),
            'held' => self::usd($held),
            'spent_here' => $this->inOwnCurrency($company, $spent, $today),
            'left_here' => $left === null ? null : $this->inOwnCurrency($company, $left, $today),
            'expected' => $this->expected($spend, 'charged', $spent, $today, static fn (BigDecimal $one): Money => Money::of($one->toScale(6, RoundingMode::HalfUp), 'USD')),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function units(LegalEntity $company, Collection $inForce, Collection $usage, CarbonImmutable $today): array
    {
        return array_map(function (string $unit) use ($company, $inForce, $usage, $today): array {
            $windows = $this->consumption->boundsOf($unit, $inForce->filter(static fn (ResearchBudget $one): bool => $one->isForAllOfIt()))[0];
            $rows = $this->consumption->rowsOf((int) $company->id, $unit, $today);
            $month = Consumption::sumOf($rows, null, Unit::MONTH);

            return [
                'unit' => $unit,
                'from_budget' => $windows['budget'] !== null && isset($windows['budget']->limits[$unit]),
                'run_most' => $windows['windows'][Unit::RUN] ?? null,
                'day' => self::taken(Consumption::sumOf($rows, null, Unit::DAY), $windows['windows'][Unit::DAY] ?? null),
                'month' => self::taken($month, $windows['windows'][Unit::MONTH] ?? null),
                'expected' => $this->expected(
                    $usage->where('unit', $unit)->map(static fn (object $row): object => (object) ['day' => $row->day, 'charged' => $row->amount]),
                    'charged', BigDecimal::of($month), $today, static fn (BigDecimal $one): int => $one->toScale(0, RoundingMode::HalfUp)->toInt(),
                ),
            ];
        }, Unit::IN_KIND);
    }

    /**
     * What the month comes to if the days that are left are like those behind.
     *
     * @param  \Closure(BigDecimal): (Money|int)  $as
     */
    private function expected(Collection $rows, string $column, BigDecimal $soFar, CarbonImmutable $today, \Closure $as): Metric
    {
        $behind = $rows->filter(static fn (object $row): bool => $row->day < $today->toDateString());
        $first = $behind->min('day');
        $days = $first === null ? 0 : (int) CarbonImmutable::parse($first)->diffInDays(CarbonImmutable::parse($today->toDateString()));

        if ($days < self::LEAST_DAYS) {
            return Metric::missing(
                Unavailable::INSUFFICIENT_HISTORY,
                (string) __('strategy_spend.expected.too_short', ['days' => self::LEAST_DAYS], 'en'),
                (string) __('strategy_spend.expected.too_short', ['days' => self::LEAST_DAYS], 'ar'),
            );
        }

        $left = $today->daysInMonth - $today->day;
        $expected = $soFar->plus(self::sum($behind, $column)->multipliedBy($left)->dividedBy($days, 6, RoundingMode::HalfUp));
        $basis = static fn (string $locale): string => (string) __('strategy_spend.expected.basis', ['days' => $days, 'left' => $left], $locale);

        return Metric::estimated($as($expected), $basis('en'), ['days_behind' => $days, 'days_left' => $left], $basis('ar'));
    }

    /** @return array<string, int> */
    private function told(Collection $usage, CarbonImmutable $month): array
    {
        $told = [];

        foreach (Unit::TOLD as $what) {
            $told[$what] = (int) $usage->where('unit', $what)->where('day', '>=', $month->toDateString())->sum('amount');
        }

        return $told;
    }

    /** @return list<array<string, mixed>> */
    private function byModule(Collection $thisMonth, Collection $usage, CarbonImmutable $month): array
    {
        $rows = [];

        foreach (ResearchModule::ALL as $module) {
            $paid = $thisMonth->where('module', $module);
            $took = $usage->where('module', $module)->where('day', '>=', $month->toDateString());

            if ($paid->isEmpty() && $took->isEmpty()) {
                continue;
            }

            $rows[] = [
                'module' => self::module($module),
                'cost' => self::spent(self::sum($paid, 'charged'), self::sum($paid, 'charged')->minus(self::sum($paid, 'reported'))),
                'calls' => (int) $paid->sum('calls'),
                'tokens' => (int) $paid->sum('tokens'),
                'pages' => (int) $took->where('unit', Allowance::PAGES)->sum('amount'),
                'searches' => (int) $took->where('unit', Allowance::SEARCHES)->sum('amount'),
            ];
        }

        return $rows;
    }

    /** Every day of the month so far, also one on which nothing was done. @return list<array<string, mixed>> */
    private function byDay(Collection $thisMonth, Collection $usage, CarbonImmutable $month, CarbonImmutable $today): array
    {
        $days = [];

        for ($day = $month; $day->toDateString() <= $today->toDateString(); $day = $day->addDay()) {
            $date = $day->toDateString();
            $days[] = [
                'day' => $date,
                'cost' => self::sum($thisMonth->where('day', $date), 'charged')->toScale(6)->__toString(),
                'pages' => (int) $usage->where('unit', Allowance::PAGES)->where('day', $date)->sum('amount'),
            ];
        }

        return $days;
    }

    /** @return list<array<string, mixed>> */
    private function sources(LegalEntity $company, Collection $thisMonth, Collection $usage, Collection $inForce, CarbonImmutable $month): array
    {
        $allowed = $inForce->flatMap(static fn (ResearchBudget $one): array => $one->paid_sources)->unique()->all();
        $rests = Breaker::opensIn();
        $failures = $usage->where('unit', Unit::FAILURES)->where('day', '>=', $month->toDateString());

        $rows = array_map(static function (array $source) use ($thisMonth, $allowed, $rests, $failures): array {
            $paid = $thisMonth->where('provider', $source['key']);

            return [
                ...$source,
                'is_allowed' => in_array($source['key'], $allowed, true),
                'cost' => self::spent(self::sum($paid, 'charged'), self::sum($paid, 'charged')->minus(self::sum($paid, 'reported'))),
                'calls' => (int) $paid->sum('calls'),
                'last_used_on' => $paid->max('day'),
                'rests_seconds' => $source['is_model'] ? $rests : null,
                'failures' => $source['is_model'] ? null : (int) $failures->where('provider', 'service')->sum('amount'),
            ];
        }, $this->sourcesToChoose());

        // Reading and the free lists cost nothing, and stand here so that nobody looks for them in vain.
        array_unshift($rows, [
            'key' => 'free', 'name' => __('strategy_spend.free_source', locale: 'en'), 'name_ar' => __('strategy_spend.free_source', locale: 'ar'), 'is_model' => false, 'is_on' => true, 'is_allowed' => true,
            'cost' => null, 'calls' => (int) $usage->where('unit', Allowance::PAGES)->where('day', '>=', $month->toDateString())->sum('amount'),
            'last_used_on' => $usage->where('unit', Allowance::PAGES)->max('day'), 'rests_seconds' => null,
            'failures' => (int) $failures->where('provider', '')->sum('amount'),
        ]);

        return $rows;
    }

    /** @return list<array{key: string, name: string, name_ar: string, is_model: bool, is_on: bool|null}> */
    private function sourcesToChoose(): array
    {
        return [
            ['key' => RunAllowance::PAID_SEARCH, 'name' => (string) __('strategy_spend.paid_search', locale: 'en'), 'name_ar' => (string) __('strategy_spend.paid_search', locale: 'ar'), 'is_model' => false, 'is_on' => null],
            ...AiProvider::query()->where('kind', '<>', AiProvider::KIND_MOCK)->orderBy('id')->get()->map(static fn (AiProvider $one): array => [
                'key' => $one->key, 'name' => $one->name, 'name_ar' => $one->name_ar, 'is_model' => true, 'is_on' => (bool) $one->is_enabled,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function pausesOf(LegalEntity $company): array
    {
        $everywhere = $this->pauses->everywhere();
        $open = $this->pauses->open((int) $company->id)->with(['pausedBy', 'watchlist'])->orderBy('id')->get();
        $told = static fn (ResearchPause $one): array => [
            'id' => (int) $one->id, 'what' => $one->what, 'cause' => $one->cause, 'module' => $one->module === null ? null : self::module($one->module),
            'work' => ['name' => BudgetDesk::workOf($one, 'en'), 'name_ar' => BudgetDesk::workOf($one, 'ar')], 'watchlist' => $one->watchlist === null ? null : self::list($one->watchlist), 'because' => $one->because, 'by' => $one->pausedBy?->name, 'since' => $one->paused_at->toIso8601String(),
        ];

        return [
            'everywhere' => $everywhere === null ? null : ['what' => $everywhere['what'], 'since' => $everywhere['since'], 'because' => $everywhere['because'], 'by' => $everywhere['by'] === null ? null : User::query()->withTrashed()->find($everywhere['by'])?->name],
            'company' => ($by = $open->firstWhere('cause', ResearchPause::BY_A_PERSON)) === null ? null : $told($by),
            'used_up' => $open->where('cause', '<>', ResearchPause::BY_A_PERSON)->map($told)->values()->all(),
        ];
    }

    /** @return array{id: int, name: string, name_ar: string|null} */
    private static function list(StrategyWatchlist $one): array
    {
        return ['id' => (int) $one->id, ...$one->called()];
    }

    /** @return array<string, mixed> */
    private function budgetsOf(LegalEntity $company, Collection $inForce, User $reader): array
    {
        $of = ResearchBudget::query()->where('legal_entity_id', $company->id)->with(['askedBy', 'decidedBy', 'approval', 'watchlist']);
        $told = fn (ResearchBudget $one): array => $this->budget($one, $reader);

        return [
            'in_force' => $inForce->map($told)->values()->all(),
            'waiting' => (clone $of)->where('state', ResearchBudget::WAITING)->orderBy('id')->get()->map($told)->all(),
            // One whose last day has passed is over, although nobody ended it.
            'earlier' => (clone $of)->where('state', '<>', ResearchBudget::WAITING)->whereNotIn('id', $inForce->modelKeys())->orderByDesc('id')->limit(12)->get()
                ->map(fn (ResearchBudget $one): array => [...$told($one), 'state' => $one->state === ResearchBudget::IN_FORCE ? ResearchBudget::ENDED : $one->state])->all(),
        ];
    }

    /** @return Collection<int, object{module: string, provider: string, day: string, charged: string, reported: string, held: string, calls: int, tokens: int}> */
    private function spendSince(LegalEntity $company, CarbonImmutable $from, string $zone): Collection
    {
        return AiSpend::query()->where('legal_entity_id', $company->id)->counted()
            ->where('reserved_at', '>=', $from->utc())
            ->selectRaw("module, provider, to_char((reserved_at at time zone 'UTC') at time zone ?, 'YYYY-MM-DD') as day, sum(".AiSpend::CHARGE.') as charged,
                sum(case when cost_known then coalesce(actual_cost, estimated_cost) else 0 end) as reported, sum(case when state = ? and reserved_at >= ? then estimated_cost else 0 end) as held,
                count(*) as calls, sum('.AiSpend::TOKENS.') as tokens', [$zone, AiSpend::RESERVED, AiSpend::givenUpBefore()])
            ->groupByRaw('1, 2, 3')->toBase()->get();
    }

    /** @return Collection<int, object{module: string, provider: string, day: string, unit: string, amount: int}> */
    private function usageSince(LegalEntity $company, CarbonImmutable $from): Collection
    {
        return ResearchUsage::query()->where('legal_entity_id', $company->id)->where('day', '>=', $from->toDateString())
            ->selectRaw("module, provider, to_char(day, 'YYYY-MM-DD') as day, unit, sum(amount) as amount")->groupByRaw('1, 2, 3, 4')->toBase()->get();
    }

    private function inOwnCurrency(LegalEntity $company, BigDecimal $usd, CarbonImmutable $today): ?Metric
    {
        $books = $this->books->of($company);

        if ($books->currency === null || $books->currency === 'USD') {
            return null;
        }

        try {
            return Metric::ok(CurrencyConverter::make()->convertAtOneTable(Money::of($usd->toScale(6, RoundingMode::HalfUp), 'USD'), $books->currency, $today, WhoseRates::of((int) $company->id)));
        } catch (Throwable) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, 'USD to '.$books->currency, [], 'من USD إلى '.$books->currency);
        }
    }

    /** @return array{taken: int, most: int|null, left: int|null} */
    private static function taken(int $taken, ?int $most): array
    {
        return ['taken' => $taken, 'most' => $most, 'left' => $most === null ? null : max(0, $most - $taken)];
    }

    /** What was spent, said to be an estimate as far as nobody reported it. @return array<string, mixed> */
    private static function spent(BigDecimal $spent, BigDecimal $unreported): array
    {
        if ($unreported->isZero()) {
            return self::usd($spent);
        }

        $basis = static fn (string $locale): string => (string) __('strategy_spend.partly_estimated', ['amount' => $unreported->toScale(4, RoundingMode::HalfUp)->__toString()], $locale);

        return self::usd($spent, $basis('en'), $basis('ar'));
    }

    /** One call can cost less than a cent, and that is not nothing. @return array<string, mixed> */
    private static function usd(BigDecimal $amount, ?string $basis = null, ?string $basisAr = null): array
    {
        $decimals = $amount->isZero() || ! $amount->isLessThan(1) ? 2 : 4;
        $money = Money::of($amount->toScale(6, RoundingMode::HalfUp), 'USD');

        return [
            ...($basis === null ? Metric::ok($money) : Metric::estimated($money, $basis, [], $basisAr))->jsonSerialize(),
            'value' => $amount->toScale($decimals, RoundingMode::HalfUp)->__toString(),
            'decimals' => $decimals,
        ];
    }

    private static function sum(Collection $rows, string $column): BigDecimal
    {
        return $rows->reduce(static fn (BigDecimal $sum, object $row): BigDecimal => $sum->plus((string) $row->{$column}), BigDecimal::zero());
    }

    private static function plain(?string $amount): ?string
    {
        return $amount === null ? null : BigDecimal::of($amount)->toScale(max(2, BigDecimal::of($amount)->strippedOfTrailingZeros()->getScale()))->__toString();
    }

    /** @return array{key: string, name: string, name_ar: string} */
    public static function module(string $key): array
    {
        return ['key' => $key, 'name' => (string) __('strategy_spend.modules.'.$key, locale: 'en'), 'name_ar' => (string) __('strategy_spend.modules.'.$key, locale: 'ar')];
    }
}
