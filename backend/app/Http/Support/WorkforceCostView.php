<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Workforce\Costs\Division;
use App\Domain\Workforce\Costs\InDollars;
use App\Domain\Workforce\Costs\Load;
use App\Domain\Workforce\Costs\Named;
use App\Domain\Workforce\Costs\OfficeDay;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Costs\Outlook;
use App\Domain\Workforce\Costs\PagesAndPlaces;
use App\Domain\Workforce\Costs\Savings;
use App\Domain\Workforce\Costs\WhyNot;
use App\Domain\Workforce\Costs\WorkLimits;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSpend;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceBudget;
use App\Models\WorkforceCostShare;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePurse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the pages of cost show of one office. Money is in US dollars, as providers charge it, and always in three
 * parts: charged, estimated, held for calls under way. The currency of the company stands beside the total at the
 * rate of the day, or is left out with a reason.
 */
final readonly class WorkforceCostView
{
    public function __construct(
        private OfficeLedger $ledger,
        private BudgetKeeper $keeper,
        private ApprovalGate $gate,
        private Named $named,
        private OfficeDay $days,
        private InDollars $dollars,
        private Outlook $outlook,
        private Division $division,
        private Load $load,
        private Savings $savings,
        private BooksOfACompany $books,
        private PagesAndPlaces $places,
        private WorkLimits $workLimits,
    ) {}

    /** @return array<string, mixed> */
    public function overview(WorkforceOffice $office, User $reader, ?string $month): array
    {
        $between = $this->month($office, $month);
        $sum = $this->ledger->sum($this->ledger->rows($office, between: $between), $this->ledger->purses($office, between: $between));

        return [
            'period' => $this->period($office, $between),
            'currency' => InDollars::CURRENCY,
            'spent' => [...self::money($sum), 'beside' => $this->beside($office, $sum['total'])],
            'used' => self::used($sum),
            'limits' => $this->limits($office),
            'pays_for_something' => $this->paysForSomething($office),
            'waits_for_a_budget' => $this->load->waitsForABudget($office), 'waits_for_a_budget_in_all' => $this->load->howManyWaitForABudget($office), 'may_be_more' => self::mayBeMore($reader),
            'outlook' => $this->ahead($office),
            'savings' => $this->savings->of($office, $between),
            'division' => $office->isOfAGroup() ? $this->divided($office, $between) : null,
            'not_measured' => ['storage', 'computing'],
            'watching' => self::said('watching'),
            'may' => $this->may($office, $reader),
        ];
    }

    /** @return array<string, mixed> what the month is likely to come to, or in words why nobody can say */
    private function ahead(WorkforceOffice $office): array
    {
        $its = $this->outlook->ofTheMonth($office);

        return [...$its, 'said' => isset($its['why']) ? WhyNot::says($its['why']) : null];
    }

    /** @return array<string, mixed> one part of the work, for the page it belongs to */
    public function part(WorkforceOffice $office, string $what, int $id): array
    {
        $sum = $this->ledger->sum($this->ledger->rows($office, $what, $id), $this->ledger->purses($office, $what, $id));

        return ['of' => ['kind' => $what, 'id' => $id], 'currency' => InDollars::CURRENCY, 'spent' => self::money($sum), 'used' => self::used($sum),
            'limits' => [...array_values(array_filter($this->limits($office), static fn (array $one): bool => $one['scope'] === $what && $one['target'] === $id)), ...$this->onTheWork($office, $what, $id, $sum)],
            // An order and a project count what was cut from them as well.
            'with_what_is_under_it' => in_array($what, ['order', 'project'], true)];
    }

    /** @return array<string, mixed> */
    public function by(WorkforceOffice $office, string $what, ?string $month): array
    {
        $between = $this->month($office, $month);
        $rows = $this->ledger->by($office, $what, $between);
        $names = $this->named->all($what, array_values(array_filter(array_column($rows, 'of'), static fn (mixed $one): bool => $one !== null)));

        return ['period' => $this->period($office, $between), 'by' => $what, 'currency' => InDollars::CURRENCY,
            'rows' => array_map(static fn (array $row): array => [
                'of' => $row['of'], 'name' => $names[$row['of'] ?? '']['en'] ?? null, 'name_ar' => $names[$row['of'] ?? '']['ar'] ?? null,
                'spent' => self::money($row), 'calls' => $row['calls'], 'tokens' => $row['tokens'], 'entries' => $row['entries'],
            ], $rows)];
    }

    /**
     * @param  Collection<int, AiSpend>  $rows
     * @return list<array<string, mixed>>
     */
    public function entries(Collection $rows): array
    {
        $names = [];

        foreach (['deployment' => 'workforce_deployment_id', 'order' => 'workforce_order_id', 'model' => 'ai_model_id', 'provider' => 'provider', 'skill' => 'workforce_skill', 'source' => 'module'] as $what => $column) {
            $names[$what] = [$column, $this->named->all($what, $rows->pluck($column)->filter()->unique()->values()->all())];
        }

        return $rows->map(static function (AiSpend $row) use ($names): array {
            $of = [];

            foreach ($names as $what => [$column, $known]) {
                $key = $row->getAttribute($column);
                $of[$what] = $key === null ? null : ['id' => $key, 'name' => $known[$key]['en'] ?? null, 'name_ar' => $known[$key]['ar'] ?? null];
            }

            return [
                'id' => (int) $row->id, 'at' => $row->reserved_at->toIso8601String(), 'run' => $row->workforce_run_id === null ? null : (int) $row->workforce_run_id, ...$of,
                'state' => $row->state === AiSpend::RESERVED ? 'held' : ($row->cost_known ? 'charged' : 'estimated'),
                'amount' => $row->charge(), 'currency' => InDollars::CURRENCY, 'expected' => (string) $row->estimated_cost,
                'calls' => $row->calls, 'tokens' => $row->prompt_tokens === null && $row->completion_tokens === null ? null : (int) $row->prompt_tokens + (int) $row->completion_tokens,
                'takes_a_bill' => $row->takesABill(), 'billed_at' => $row->billed_at?->toIso8601String(), 'receipt' => $row->receipt ?? $row->call_id,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function budgets(WorkforceOffice $office, User $reader): array
    {
        $all = WorkforceBudget::query()->where('office_id', $office->id)->with(['approval', 'askedBy', 'decidedBy', 'held'])->orderByDesc('id')->limit(200)->get();
        $this->lookUp($all);
        $today = $this->days->now($office)->toDateString();
        $in = fn (string ...$states): array => $all->filter(static fn (WorkforceBudget $one): bool => in_array($one->stateOn($today), $states, true))->map(fn (WorkforceBudget $one): array => $this->budget($one, $office, $reader, $today))->values()->all();

        return ['in_force' => $in(WorkforceBudget::IN_FORCE), 'waiting' => $in(WorkforceBudget::WAITING), 'before' => array_slice($in(WorkforceBudget::RAN_OUT, WorkforceBudget::REPLACED, WorkforceBudget::ENDED, WorkforceBudget::REFUSED, WorkforceBudget::WITHDRAWN), 0, 50),
            'pays_for_something' => $this->paysForSomething($office), 'may' => $this->may($office, $reader)];
    }

    /** @return array<string, mixed> */
    public function budget(WorkforceBudget $budget, WorkforceOffice $office, User $reader, ?string $today = null): array
    {
        $approval = $budget->state === WorkforceBudget::WAITING ? $budget->approval : null;
        $says = $this->named->budget($budget);
        $manages = OfficesInReach::holdsFor($reader, P::WORKFORCE_MANAGE_BUDGETS, $office);
        $today ??= $this->days->now($office)->toDateString();
        $isOver = $budget->isOverOn($today);
        $state = $budget->stateOn($today);

        return [
            'id' => (int) $budget->id, 'version' => $budget->version, 'scope' => $budget->scope, 'target' => $budget->target(), 'provider' => $budget->provider, 'name' => $says['en'], 'name_ar' => $says['ar'],
            'state' => $state, 'currency' => $budget->currency,
            'money' => ['month' => (string) $budget->month_money, 'day' => $budget->day_money, 'run' => $budget->run_money],
            'in_dollars' => ['month' => (string) $budget->month_usd, 'day' => $budget->day_usd, 'run' => $budget->run_usd, 'rate_on' => $budget->rate_on?->toDateString()],
            'limits' => (object) $budget->limits, 'paid_sources' => array_map(fn (string $key): array => ['key' => $key, 'name' => ($its = $this->named->provider($key))['en'], 'name_ar' => $its['ar']], $budget->paid_sources),
            'when_near' => $budget->when_near, 'until' => $budget->until?->toDateString(), 'because' => $budget->because,
            'asked_by' => $budget->askedBy?->name, 'asked_at' => $budget->created_at?->toIso8601String(), 'decided_by' => $budget->decidedBy?->name, 'decided_at' => $budget->decided_at?->toIso8601String(), 'ended_at' => $budget->ended_at?->toIso8601String(),
            'standing' => $state === WorkforceBudget::IN_FORCE ? $this->standing($budget) : [],
            // Why nobody can say yes to it any more, where that is so.
            'cannot_begin' => $approval !== null && $isOver ? self::said('problems.until_is_past') : null,
            'approval' => $approval === null ? null : ['id' => (int) $approval->id, 'digest' => $approval->payload_digest],
            'may' => array_keys(array_filter([
                'approve' => $approval !== null && ! $isOver && $this->gate->mayAnswer($reader, $approval) && ((int) $budget->asked_by !== (int) $reader->id || $reader->actsAsOwner()),
                'refuse' => $approval !== null && $this->gate->mayDecideThis($reader, $approval),
                'withdraw' => $approval !== null && ($manages || (int) $budget->asked_by === (int) $reader->id),
                'end' => $state === WorkforceBudget::IN_FORCE && $manages,
            ])),
        ];
    }

    /** @return array<string, mixed> */
    public function load(WorkforceOffice $office, User $reader): array
    {
        $load = $this->load->of($office);
        $names = $this->named->all('deployment', array_column($load['employees'], 'deployment'));
        $skills = $this->named->all('skill', array_values(array_unique(array_merge(...array_column($load['employees'], 'skills')))));

        return [...$load, 'may_be_more' => self::mayBeMore($reader), 'employees' => array_map(static fn (array $one): array => [...$one, 'name' => $names[$one['deployment']]['en'] ?? null, 'name_ar' => $names[$one['deployment']]['ar'] ?? null,
            'skills' => array_map(static fn (string $key): array => ['key' => $key, 'name' => $skills[$key]['en'] ?? null, 'name_ar' => $skills[$key]['ar'] ?? null], $one['skills'])], $load['employees'])];
    }

    /** @return array<string, mixed> what a budget can be set for, and what it can pay */
    public function choices(WorkforceOffice $office): array
    {
        $listed = function (string $what, array $keys): array {
            // All of them are looked up in one go.
            $names = $this->named->all($what, $keys);

            return array_map(static fn (int|string $key): array => ['id' => $key, 'name' => $names[$key]['en'] ?? null, 'name_ar' => $names[$key]['ar'] ?? null], $keys);
        };
        $priced = AiModel::query()->where('is_enabled', true)->get()->filter(static fn (AiModel $one): bool => $one->costKnown())->pluck('ai_provider_id')->unique();
        $providers = AiProvider::query()->where('kind', '<>', AiProvider::KIND_MOCK)->orderBy('id')->get()->map(static fn (AiProvider $one): array => [
            'key' => $one->key, 'name' => $one->name, 'name_ar' => $one->name_ar, 'is_on' => (bool) $one->is_enabled && $one->approved_at !== null, 'has_a_price' => $priced->contains($one->id)])->all();

        return [
            'departments' => $listed('department', WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->orderBy('position')->pluck('id')->map(intval(...))->all()),
            'roles' => $listed('role', $this->named->rolesIn($office)),
            'deployments' => $listed('deployment', WorkforceDeployment::query()->where('office_id', $office->id)->whereNot('state', WorkforceDeployment::RETIRED)->orderBy('id')->pluck('id')->map(intval(...))->all()),
            'projects' => $listed('project', $this->named->projectsIn($office)),
            'providers' => [...$providers, ['key' => RunAllowance::PAID_SEARCH, ...self::named($this->named->provider(RunAllowance::PAID_SEARCH)), 'is_on' => null, 'has_a_price' => null]],
            'currencies' => array_values(array_unique(array_filter([InDollars::CURRENCY, $this->beside($office, '1')['currency'] ?? null]))),
            'units' => WorkforceBudget::UNITS, 'when_near' => WorkforceBudget::WHEN_NEAR,
            'today' => $this->days->now($office)->toDateString(),
        ];
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return array<string, mixed>
     */
    private function divided(WorkforceOffice $office, array $between): array
    {
        $told = $this->division->of($office, $between);
        $today = $this->days->now($office)->toDateString();
        $rule = $this->division->ruleOn($office, $today);
        $says = static fn (WorkforceCostShare $one): array => ['how' => $one->how, 'parts' => (object) $one->parts, 'from_on' => $one->from_on->toDateString(), 'because' => $one->because, 'version' => $one->version, 'by' => $one->decidedBy?->name];
        $names = LegalEntity::query()->whereKey(array_keys($told['shares']))->get()->keyBy('id');

        return [
            'rule' => $rule === null ? null : $says($rule), 'ahead' => array_map($says, $this->division->rulesAhead($office, $today)),
            'currency' => InDollars::CURRENCY, 'undivided' => $told['undivided'], 'total' => $told['total'],
            'shares' => array_map(static fn (int $company, string $amount): array => ['company' => $company, 'name' => $names->get($company)?->displayName('en'), 'name_ar' => $names->get($company)?->displayName('ar'), 'amount' => $amount], array_keys($told['shares']), array_values($told['shares'])),
        ];
    }

    /** @return list<array<string, mixed>> every limit that holds now, with how much of it is left */
    private function limits(WorkforceOffice $office): array
    {
        $today = $this->days->now($office)->toDateString();

        return WorkforceBudget::query()->where('office_id', $office->id)->where('state', WorkforceBudget::IN_FORCE)->with('held')->orderBy('id')->get()->tap($this->lookUp(...))
            ->reject(static fn (WorkforceBudget $one): bool => $one->isOverOn($today))
            ->flatMap(function (WorkforceBudget $one): array {
                $its = ['budget' => (int) $one->id, 'scope' => $one->scope, 'target' => $one->target(), 'provider' => $one->provider, ...self::named($this->named->budget($one)), 'when_near' => $one->when_near];

                return array_map(static fn (array $line): array => [...$its, ...$line], $this->standing($one));
            })->values()->all();
    }

    /**
     * How much is left of everything a budget limits, money first.
     *
     * @return list<array<string, mixed>>
     */
    private function standing(WorkforceBudget $budget): array
    {
        $money = $counts = [];

        foreach (['month' => AiBudget::MONTHLY, 'day' => AiBudget::DAILY, 'run' => AiBudget::PER_RUN] as $window => $period) {
            $held = $budget->held->first(static fn (AiBudget $one): bool => $one->is_enabled && $one->period === $period);
            $limit = $budget->getAttribute($window.'_usd');
            $again = $held === null || $window === 'run' ? null : ($window === 'day' ? $held->windowStart()->addDay() : $held->windowStart()->addMonth());

            if ($limit !== null && $held !== null) {
                $its = $window === 'run' ? null : $this->keeper->standing($held);
                $money[] = self::line($window, 'money', (string) $held->limit_usd, $its['committed'] ?? null, $its['unmeasured'] ?? null, $again);
            }

            $limits = array_filter(array_map(static fn (mixed $of): ?int => is_array($of) ? ($of[$window] ?? null) : null, $budget->limits), is_int(...));
            $taken = $window === 'run' || $held === null || array_intersect_key($limits, ['tokens' => true, 'calls' => true]) === [] ? [] : $this->keeper->countedIn($held);

            foreach ($limits as $unit => $most) {
                $counts[] = self::line($window, $unit, $most, $unit === 'pages' && $window !== 'run' ? (int) $this->places->pursesUnder($budget, $window)->sum('pages') : ($taken[$unit] ?? null), again: $again);
            }
        }

        return [...$money, ...$counts];
    }

    /**
     * One limit and what was taken of it. Nothing taken is known where each run has the whole of it.
     *
     * @return array<string, mixed>
     */
    private static function line(string $window, string $unit, string|int $limit, string|int|null $taken, ?string $estimated = null, ?CarbonImmutable $again = null): array
    {
        if ($taken === null) {
            return ['window' => $window, 'unit' => $unit, 'limit' => $limit, 'taken' => null, 'left' => null, 'share' => null, 'estimated' => null, 'state' => 'for_each_run', 'begins_again' => null];
        }

        $left = BigDecimal::max(BigDecimal::of($limit)->minus($taken), 0);
        $share = BigDecimal::of($limit)->isZero() ? BigDecimal::one() : BigDecimal::of($taken)->dividedBy($limit, 6, RoundingMode::HalfUp);

        return ['window' => $window, 'unit' => $unit, 'limit' => $limit, 'taken' => $taken, 'left' => $unit === 'money' ? $left->toScale(6)->__toString() : $left->toInt(), 'share' => $share->multipliedBy(100)->toScale(1, RoundingMode::HalfUp)->__toString(), 'estimated' => $estimated,
            'state' => $left->isZero() ? 'used_up' : ($share->isGreaterThanOrEqualTo(WorkforceBudget::NEAR) ? 'near' : 'room'), 'begins_again' => $again?->toIso8601String()];
    }

    /**
     * The limits that stand on a piece of work, an employee or a run itself and are no budget: the same that
     * {@see WorkLimits} holds every call to.
     *
     * @param  array<string, mixed>  $sum  what it took so far
     * @return list<array<string, mixed>>
     */
    private function onTheWork(WorkforceOffice $office, string $what, int $id, array $sum): array
    {
        $its = static fn (string $scope, ?int $target, array $name): array => ['budget' => null, 'scope' => $scope, 'target' => $target, 'provider' => null, ...self::named($name), 'when_near' => null];

        if ($what === 'deployment') {
            $of = $its($what, $id, self::said('its_own.deployment'));
            $limits = $this->workLimits->ofAnEmployee($office, WorkforceDeployment::query()->where('office_id', $office->id)->findOrFail($id));
            $now = $this->days->now($office);
            $lines = [];

            foreach (['month' => [$now->startOfMonth(), $now->startOfMonth()->addMonth()], 'day' => [$now->startOfDay(), $now->startOfDay()->addDay()]] as $window => $between) {
                if ($limits[$window] !== null) {
                    $taken = $this->ledger->sum($this->ledger->rows($office, $what, $id, $between));
                    $lines[] = self::line($window, 'money', self::sixDigits($limits[$window]), $taken['total'], $taken['estimated'], $between[1]);
                }
            }

            return array_map(static fn (array $line): array => [...$of, ...$line], [...$lines, ...self::eachRun($limits['run'])]);
        }

        if ($what === 'run') {
            $most = WorkforcePurse::query()->where('office_id', $office->id)->where('run_id', $id)->firstOrFail()->most;

            return array_map(static fn (array $line): array => [...$its($what, $id, self::said('its_own.run')), ...$line], self::inAll(['usd' => $most['money'] ?? null] + $most, $sum));
        }

        $lines = [];

        foreach ($what === 'order' ? $this->workLimits->upwardsFrom(WorkforceOrder::query()->where('office_id', $office->id)->findOrFail($id)) : [] as $far => $order) {
            $limits = $this->workLimits->ofAnOrder($office, $order);

            if (! WorkforceOrder::query()->whereKey($order->id)->exists()) {
                // It holds this work all the same. What it says is for whoever may read it.
                array_filter($limits, static fn (mixed $one): bool => $one !== null) === [] || $lines[] = [...$its('order', null, self::said('its_own.whole')), ...self::line('whole', 'money', '0', null), 'limit' => null, 'state' => 'not_shown'];

                continue;
            }

            $taken = $far === 0 ? $sum : $this->ledger->sum($this->ledger->rows($office, 'order', (int) $order->id), $this->ledger->purses($office, 'order', (int) $order->id));
            $title = $this->named->all('order', [(int) $order->id])[(int) $order->id] ?? ['en' => '', 'ar' => ''];
            $name = $far === 0 ? self::said('its_own.order') : ['en' => (string) __('workforce_cost.its_own.under', ['name' => $title['en']], 'en'), 'ar' => (string) __('workforce_cost.its_own.under', ['name' => $title['ar']], 'ar')];
            // The time an order names is that of each run. Of those above it, that is not a limit of this one.
            $all = [...self::inAll(array_diff_key($limits, ['seconds' => true]), $taken), ...($far === 0 ? self::eachRun(array_intersect_key($limits, ['seconds' => true])) : [])];
            $lines = [...$lines, ...array_map(static fn (array $line): array => [...$its('order', (int) $order->id, $name), ...$line], $all)];
        }

        return $lines;
    }

    /**
     * @param  array<string, int|string|null>  $limits  `usd` and units
     * @param  array<string, mixed>  $taken  as the ledger adds it up
     * @return list<array<string, mixed>>
     */
    private static function inAll(array $limits, array $taken): array
    {
        $lines = ($limits['usd'] ?? null) === null ? [] : [self::line('whole', 'money', self::sixDigits((string) $limits['usd']), $taken['total'], $taken['estimated'])];

        foreach (array_intersect_key($limits, array_flip(WorkLimits::UNITS)) as $unit => $most) {
            $lines[] = self::line('whole', $unit, (int) $most, (int) $taken[$unit]);
        }

        return $lines;
    }

    /**
     * @param  array<string, int|string|null>  $limits
     * @return list<array<string, mixed>>
     */
    private static function eachRun(array $limits): array
    {
        $lines = ($limits['usd'] ?? null) === null ? [] : [self::line('run', 'money', self::sixDigits((string) $limits['usd']), null)];

        foreach (array_intersect_key($limits, array_flip(WorkLimits::UNITS)) as $unit => $most) {
            $lines[] = self::line('run', $unit, (int) $most, null);
        }

        return $lines;
    }

    private static function sixDigits(string $usd): string
    {
        return BigDecimal::of($usd)->toScale(6, RoundingMode::Down)->__toString();
    }

    /** Work that needs a right its reader lacks is in none of the counts. An owner holds them all. */
    private static function mayBeMore(User $reader): bool
    {
        return ! $reader->actsAsOwner();
    }

    /**
     * The names of many at once, so that a page of budgets does not ask for each by itself.
     *
     * @param  Collection<int, WorkforceBudget>  $budgets
     */
    private function lookUp(Collection $budgets): void
    {
        foreach ($budgets->groupBy('scope') as $scope => $its) {
            $this->named->all((string) $scope, $its->map(static fn (WorkforceBudget $one): int|string|null => $one->target())->filter()->unique()->values()->all());
        }

        $this->named->all('provider', $budgets->flatMap(static fn (WorkforceBudget $one): array => [...$one->paid_sources, $one->provider])->filter()->unique()->values()->all());
    }

    private function paysForSomething(WorkforceOffice $office): bool
    {
        return AiBudget::query()->where('scope', AiBudget::WORKFORCE)->where('workforce_office_id', $office->id)->where('is_enabled', true)->get()
            ->contains(static fn (AiBudget $one): bool => $one->isOfTheWholeOffice() && ($one->paid_sources ?? []) !== [] && BigDecimal::of((string) $one->limit_usd)->isPositive() && $one->binds(null));
    }

    /** @return array{amount: string, currency: string, rate_on: string}|null */
    private function beside(WorkforceOffice $office, string $usd): ?array
    {
        $company = $office->legal_entity_id === null ? null : LegalEntity::query()->find($office->legal_entity_id);
        $currency = $company === null ? null : $this->books->of($company)->currency;

        return $currency === null ? null : $this->dollars->beside($office, $usd, $currency);
    }

    /** @return list<string> what its reader may do with the costs of this office */
    public function may(WorkforceOffice $office, User $reader): array
    {
        $manages = OfficesInReach::holdsFor($reader, P::WORKFORCE_MANAGE_BUDGETS, $office);

        return array_keys(array_filter(['ask' => $manages, 'ask_and_approve' => $manages && $reader->actsAsOwner(), 'bill' => $manages, 'bill_less' => $manages && $reader->actsAsOwner(), 'divide' => $manages && $office->isOfAGroup(), 'file' => OfficesInReach::holdsFor($reader, P::REPORTS_EXPORT, $office)]));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function month(WorkforceOffice $office, ?string $month): array
    {
        $from = $month === null ? $this->days->now($office)->startOfMonth() : CarbonImmutable::parse($month.'-01', $this->days->zone($office));

        return [$from, $from->addMonth()];
    }

    /**
     * The month that is told, and which others can be: from the first anything was taken in to the one it is now.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return array<string, string>
     */
    public function period(WorkforceOffice $office, array $between): array
    {
        $now = $this->days->now($office);
        $first = AiSpend::query()->counted()->where('workforce_office_id', $office->id)->min('reserved_at');

        return ['month' => $between[0]->format('Y-m'), 'from' => $between[0]->toDateString(), 'to' => $between[1]->subDay()->toDateString(), 'zone' => $this->days->zone($office),
            'now' => $now->format('Y-m'), 'first' => ($first === null ? $now : CarbonImmutable::parse($first, 'UTC')->setTimezone($this->days->zone($office))->min($now))->format('Y-m')];
    }

    /**
     * What the lines of the ledger are narrowed to, by its name. A name is looked up in this office alone.
     *
     * @param  array<string, int|string>  $to
     * @return list<array{what: string, of: int|string, name: string|null, name_ar: string|null}>
     */
    public function narrowed(array $to): array
    {
        return array_map(function (string $what, int|string $of): array {
            $its = $this->named->all($what, [$of])[$of] ?? null;

            return ['what' => $what, 'of' => $of, 'name' => $its['en'] ?? null, 'name_ar' => $its['ar'] ?? null];
        }, array_keys($to), array_values($to));
    }

    /**
     * @param  array<string, mixed>  $sum
     * @return array<string, mixed>
     */
    private static function money(array $sum): array
    {
        return ['charged' => $sum['actual'], 'estimated' => $sum['estimated'], 'held' => $sum['held'], 'total' => $sum['total'], 'not_billed' => $sum['unmeasured'], 'billed_late' => $sum['billed_late']];
    }

    /**
     * @param  array<string, mixed>  $sum
     * @return array<string, int>
     */
    private static function used(array $sum): array
    {
        return array_intersect_key($sum, array_flip(['calls', 'tokens', 'pages', 'searches', 'seconds', 'runs']));
    }

    /**
     * @param  array{en: string, ar: string}  $name
     * @return array{name: string, name_ar: string}
     */
    private static function named(array $name): array
    {
        return ['name' => $name['en'], 'name_ar' => $name['ar']];
    }

    /** @return array{en: string, ar: string} */
    private static function said(string $key): array
    {
        return ['en' => (string) __('workforce_cost.'.$key, [], 'en'), 'ar' => (string) __('workforce_cost.'.$key, [], 'ar')];
    }
}
