<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\ChargedTo;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\CountsPagesToo;
use App\Domain\Research\Limits\UsedUp;
use App\Domain\Support\ReadOnce;
use App\Models\ResearchBudget;
use App\Models\WorkforceBudget;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePurse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * What the budgets of an office limit besides money and words: pages that are read outside, and how many work at
 * the same time. A page is counted where it is taken, in the purse that is open, and never given back.
 */
final readonly class PagesAndPlaces implements CountsPagesToo
{
    public function __construct(private AccountInView $account, private OfficeDay $days, private WorkLimits $limits, private OfficeLedger $ledger) {}

    public function take(string $unit, int $amount): ?UsedUp
    {
        $column = match ($unit) {
            Allowance::PAGES => 'pages',
            Allowance::SEARCHES => 'searches',
            default => null,
        };
        $purse = $column === null ? null : $this->account->purse();
        $account = $purse === null ? null : $this->account->now();

        if ($purse === null || $account === null) {
            return null;
        }

        self::oneAfterTheOther($account->office);

        if ($column === 'pages' && $this->why($account, $purse, $amount) !== null) {
            // It ends this reading and pauses nothing of the company.
            return new UsedUp($unit, UsedUp::LIMIT, 'run', then: ResearchBudget::GO_ON_FREE);
        }

        WorkforcePurse::query()->whateverTheOffice()->whereKey($purse->id)->update([$column => DB::raw($column.' + '.$amount), 'heard_at' => now()]);

        return null;
    }

    /** Which limit leaves no room for so many pages more, by a key of {@see WhyNot}. */
    public function why(ChargedTo $account, WorkforcePurse $purse, int $pages): ?string
    {
        $most = $purse->most['pages'] ?? null;
        $taken = (int) WorkforcePurse::query()->whateverTheOffice()->whereKey($purse->id)->value('pages');

        if ($most !== null && $taken + $pages > $most) {
            return WhyNot::OUT_OF_PAGES;
        }

        // An order has its pages once: for every run of it and for everything cut from it together.
        $office = WorkforceOffice::query()->whateverTheOffice()->findOrFail($account->office);

        foreach ($this->limits->pagesOf($office, $account->orders) as $order => $limit) {
            if ((int) $this->ledger->purses($office, 'order', $order)->sum('pages') + $pages > $limit) {
                return WhyNot::OUT_OF_PAGES;
            }
        }

        foreach ($this->over($account) as $budget) {
            foreach ($budget->limits['pages'] ?? [] as $window => $limit) {
                if (($window === 'run' ? $taken : (int) $this->pursesUnder($budget, $window)->sum('pages')) + $pages > $limit) {
                    return WhyNot::OUT_OF_PAGES;
                }
            }
        }

        return null;
    }

    /** Whether as many work already as may at once. Those that began before it come first. */
    public function isFull(ChargedTo $account, WorkforcePurse $purse): bool
    {
        return array_any($this->over($account), fn (WorkforceBudget $budget): bool => isset($budget->limits['at_once'])
            && $this->pursesUnder($budget)->whereNull('closed_at')->where('heard_at', '>=', now()->subMinutes(WorkforcePurse::SILENT_AFTER_MINUTES))
                ->where(static fn (Builder $earlier): Builder => $earlier->where('opened_at', '<', $purse->opened_at)->orWhere(static fn (Builder $same): Builder => $same->where('opened_at', $purse->opened_at)->where('id', '<', $purse->id)))
                ->count() >= (int) $budget->limits['at_once']);
    }

    /** The time one run may take, by the budgets over it. */
    public function mostSeconds(ChargedTo $account): ?int
    {
        $all = array_filter(array_map(static fn (WorkforceBudget $one): ?int => $one->limits['seconds']['run'] ?? null, $this->over($account)), is_int(...));

        return $all === [] ? null : min($all);
    }

    /** @return list<WorkforceBudget> in force over this work today, whatever the provider */
    public function over(ChargedTo $account): array
    {
        return ReadOnce::of('budgets over '.json_encode([$account->office, $account->department, $account->deployment, $account->role, $account->projects]), fn (): array => $this->budgetsOver($account));
    }

    /** @return list<WorkforceBudget> */
    private function budgetsOver(ChargedTo $account): array
    {
        $today = $this->days->now(WorkforceOffice::asItIs($account->office) ?? throw (new ModelNotFoundException)->setModel(WorkforceOffice::class, [$account->office]))->toDateString();
        $budgets = WorkforceBudget::query()->whateverTheOffice()->where('office_id', $account->office)->where('state', WorkforceBudget::IN_FORCE)
            ->where(static fn (Builder $any): Builder => $any->whereNull('until')->orWhere('until', '>=', $today));

        foreach (['department_id' => [$account->department], 'deployment_id' => [$account->deployment], 'role' => [$account->role], 'project_id' => $account->projects] as $column => $of) {
            $budgets->where(static fn (Builder $either): Builder => $either->whereNull($column)->orWhereIn($column, array_filter($of, static fn (int|string|null $one): bool => $one !== null)));
        }

        return $budgets->orderBy('id')->get()->all();
    }

    /** @return Builder<WorkforcePurse> a run is counted in the window in which it was opened */
    public function pursesUnder(WorkforceBudget $budget, ?string $window = null): Builder
    {
        $purses = WorkforcePurse::query()->whateverTheOffice()->where('office_id', $budget->office_id);

        if ($budget->scope === WorkforceBudget::PROJECT) {
            $purses->whereRaw('projects @> ?::jsonb', [json_encode([$budget->target()])]);
        } elseif ($budget->scope !== WorkforceBudget::OFFICE) {
            $purses->where(WorkforceBudget::TARGETS[$budget->scope], $budget->target());
        }

        if ($window !== null) {
            $now = $this->days->now(WorkforceOffice::query()->whateverTheOffice()->findOrFail($budget->office_id));
            $purses->where('created_at', '>=', ($window === 'day' ? $now->startOfDay() : $now->startOfMonth())->utc());
        }

        return $purses;
    }

    private static function oneAfterTheOther(int $office): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['workforce.pages.'.$office]);
    }
}
