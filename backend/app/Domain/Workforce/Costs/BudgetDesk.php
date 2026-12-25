<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Money\Money;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\AiBudget;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceBudget;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * How an office comes to a budget: somebody asks for it, and somebody who may says yes to exactly that, through the
 * shared gate. An owner may do both at once. Until the office itself has one, nothing is paid in it. To end one takes
 * no yes, because it only narrows.
 */
final readonly class BudgetDesk implements DecisionRule, HearsWhenDropped, HoldsItsRecord, NamesWhoPrepared
{
    public const TABLE = 'workforce_budgets';

    private const PERIODS = ['month' => AiBudget::MONTHLY, 'day' => AiBudget::DAILY, 'run' => AiBudget::PER_RUN];

    public function __construct(private ApprovalGate $gate, private InDollars $dollars, private OfficeDay $days, private AuditLogger $audit, private Named $named) {}

    /**
     * @param  array<string, mixed>  $says  scope, target, provider, currency, month_money, day_money, run_money, limits, paid_sources, when_near, until, because
     * @return array{0: WorkforceBudget|null, 1: list<string>} and what stands in the way
     */
    public function ask(WorkforceOffice $office, array $says, User $by, bool $atOnce = false): array
    {
        if (! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_MANAGE_BUDGETS, $office) || ($atOnce && ! $by->actsAsOwner())) {
            return [null, ['not_permitted']];
        }

        $row = array_diff_key($says, ['target' => true]);

        if ($says['scope'] !== WorkforceBudget::OFFICE) {
            $row[WorkforceBudget::TARGETS[$says['scope']]] = $says['target'];
        }

        $problems = $this->problems($office, $says);
        $usd = $problems === [] ? $this->inDollars($office, $says) : [];

        if ($usd === null) {
            $problems[] = 'no_rate';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $budget = null;

        try {
            DB::transaction(function () use ($office, $row, $usd, $by, $atOnce, &$budget, &$problems): void {
                // Two who ask at once settle it one after the other, and the later one is what stands.
                WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->firstOrFail();
                $waits = self::sameWork($office, $row)->where('state', WorkforceBudget::WAITING)->lockForUpdate()->first();

                if ($waits !== null) {
                    $this->gate->supersede((int) $waits->approval_id, $by);
                    $this->withdrawn($waits, $by);
                }

                $budget = WorkforceBudget::query()->create([...$row, ...$usd, 'office_id' => $office->id, 'version' => (int) self::sameWork($office, $row)->max('version') + 1, 'asked_by' => $by->id])->refresh();
                // The yes is given to the names of this moment. A department that is called otherwise later is the same one.
                $budget->update(['words' => $this->words($budget)]);
                [$request, $problems] = $this->gate->request(
                    ApprovalOperation::WORKFORCE_BUDGET_RAISE, $by, $this->whatIsApproved($budget)->payload(),
                    legalEntityId: $office->isOfAGroup() ? null : (int) $office->legal_entity_id,
                    subjectType: self::TABLE, subjectId: (int) $budget->id, subjectVersion: (string) $budget->version, note: $budget->because,
                    workforceOfficeId: $office->isOfAGroup() ? (int) $office->id : null,
                );

                if ($request !== null) {
                    $budget->update(['approval_id' => $request->id]);
                    [, $problems] = $atOnce ? $this->gate->approve((int) $request->id, $by, (string) $request->payload_digest) : [null, $problems];
                }

                if ($problems !== []) {
                    throw new RuntimeException('taken back');
                }
            });
        } catch (RuntimeException $e) {
            return $problems === [] ? throw $e : [null, $problems];
        }

        return [$budget?->refresh(), []];
    }

    /** @return list<string> what stands in the way of the answer */
    public function answer(WorkforceBudget $budget, bool $yes, User $by, string $seenDigest, ?string $note = null): array
    {
        return $budget->state !== WorkforceBudget::WAITING || $budget->approval_id === null ? ['not_waiting']
            : ($yes ? $this->gate->approve((int) $budget->approval_id, $by, $seenDigest, $note) : $this->gate->reject((int) $budget->approval_id, $by, $seenDigest, $note))[1];
    }

    /** @return list<string> */
    public function takeBack(WorkforceBudget $budget, User $by): array
    {
        return $budget->state !== WorkforceBudget::WAITING || $budget->approval_id === null ? ['not_waiting'] : $this->gate->withdraw((int) $budget->approval_id, $by)[1];
    }

    /** Nothing more is paid under it from this moment. One for a part of the office gives that part back to the limits above it. */
    public function end(WorkforceBudget $budget, User $by): bool
    {
        return DB::transaction(function () use ($budget, $by): bool {
            $held = WorkforceBudget::query()->whereKey($budget->id)->lockForUpdate()->first();

            if ($held?->state !== WorkforceBudget::IN_FORCE) {
                return false;
            }

            $held->update(['state' => WorkforceBudget::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            AiBudget::query()->where('workforce_budget_id', $held->id)->update(['is_enabled' => false]);
            $companies = $held->office()->firstOrFail()->companyIds();

            foreach ($companies as $company) {
                $this->audit->log('workforce.budget.ended', $held, [], ['legal_entity_id' => $company, 'version' => $held->version] + (count($companies) === 1 ? [] : ['legal_entity_ids' => $companies]), $by);
            }

            return true;
        });
    }

    public function whatIsApproved(WorkforceBudget $budget): WhatIsApproved
    {
        // The same whoever reads it and whenever, because the yes is given to these very words.
        $words = $budget->words ?? $this->words($budget);

        return new WhatIsApproved(
            title: $words['title'],
            version: $budget->version,
            contentDigest: $budget->contentDigest(),
            budget: Money::of((string) $budget->month_money, (string) $budget->currency),
            assumptions: $words['lines'],
            responsibleId: (int) $budget->asked_by,
            until: $budget->until?->toDateString(),
        );
    }

    /** @return array{title: string, lines: list<string>} */
    private function words(WorkforceBudget $budget): array
    {
        return ['title' => (string) __('workforce_cost.approval.title', ['work' => $this->named->budget($budget)['ar']], 'ar'), 'lines' => $this->inLines($budget)];
    }

    /** Nobody is named to decide one of these. The permission is the only way in. */
    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $budget = ApprovalOperation::needsASecondPerson((string) $request->operation) ? $this->of($request) : null;

        return $budget === null ? [] : [(int) $budget->asked_by];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $budget = $this->of($request);

        return match (true) {
            $decision !== Approval::APPROVED => [],
            $budget === null => ['unknown:record'],
            ! $this->isWhatWasAsked($budget, $request) => ['state_moved'],
            default => array_values(array_filter([
                (int) $budget->asked_by === (int) $by->id && ! $by->actsAsOwner() ? 'asked_by_the_same' : null,
                $budget->isOverOn($this->days->now(self::officeOf($budget))->toDateString()) ? 'until_is_past' : null,
            ])),
        };
    }

    public function hold(Approval $request): void
    {
        $this->of($request, lock: true);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        $budget = $this->of($request);

        return $act !== Approval::APPROVED || ($budget !== null && $this->isWhatWasAsked($budget, $request)) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $budget = $this->of($decided);

        if ($budget === null || $budget->state !== WorkforceBudget::WAITING) {
            return;
        }

        $says = ['approval_id' => $decided->id, 'decided_by' => $by->id, 'decided_at' => now()];

        if ($decided->status !== Approval::APPROVED) {
            $budget->update(['state' => WorkforceBudget::REFUSED, ...$says]);

            return;
        }

        $before = self::sameWork(self::officeOf($budget), $budget->getAttributes())->where('state', WorkforceBudget::IN_FORCE)->lockForUpdate()->first();

        if ($before !== null) {
            $before->update(['state' => WorkforceBudget::REPLACED, 'ended_by' => $by->id, 'ended_at' => now()]);
            AiBudget::query()->where('workforce_budget_id', $before->id)->update(['is_enabled' => false]);
        }

        $budget->update(['state' => WorkforceBudget::IN_FORCE, ...$says]);
        $this->putInForce($budget);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $budget = $this->of($request);

        if ($budget !== null) {
            $this->withdrawn($budget, $by);
        }
    }

    /** The windows calls are held to. {@see BudgetKeeper} reads them at every call. */
    private function putInForce(WorkforceBudget $budget): void
    {
        foreach (self::PERIODS as $window => $period) {
            $money = $budget->getAttribute($window.'_usd');
            [$tokens, $calls] = [$budget->limits['tokens'][$window] ?? null, $budget->limits['calls'][$window] ?? null];

            if ($money === null && $tokens === null && $calls === null) {
                continue;
            }

            AiBudget::query()->create([
                'scope' => AiBudget::WORKFORCE, 'workforce_office_id' => $budget->office_id, 'workforce_department_id' => $budget->department_id, 'workforce_deployment_id' => $budget->deployment_id,
                'workforce_role' => $budget->role, 'workforce_project_id' => $budget->project_id, 'workforce_budget_id' => $budget->id, 'provider' => $budget->provider, 'period' => $period,
                'limit_usd' => $money ?? $budget->month_usd, 'limit_tokens' => $tokens, 'limit_calls' => $calls, 'paid_sources' => $budget->paid_sources, 'ends_on' => $budget->until?->toDateString(),
                'warn_at_fraction' => WorkforceBudget::NEAR, 'rest_for_urgent' => $budget->when_near === WorkforceBudget::URGENT_ONLY && $period !== AiBudget::PER_RUN,
            ]);
        }
    }

    private function withdrawn(WorkforceBudget $budget, ?User $by): void
    {
        WorkforceBudget::query()->whereKey($budget->id)->where('state', WorkforceBudget::WAITING)->update(['state' => WorkforceBudget::WITHDRAWN, 'ended_by' => $by?->id, 'ended_at' => now()]);
    }

    /**
     * Every version of the budget for the same work and the same provider.
     *
     * @param  array<string, mixed>  $row
     * @return Builder<WorkforceBudget>
     */
    private static function sameWork(WorkforceOffice $office, array $row): Builder
    {
        $same = WorkforceBudget::query()->whateverTheOffice()->where('office_id', $office->id)->where('scope', $row['scope']);

        foreach ([...WorkforceBudget::TARGETS, 'provider'] as $column) {
            $same->where($column, $row[$column] ?? null);
        }

        return $same;
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    private function problems(WorkforceOffice $office, array $says): array
    {
        $month = BigDecimal::of($says['month_money']);
        $isMore = static fn (?string $part, BigDecimal|string|null $whole): bool => $part !== null && $whole !== null && BigDecimal::of($part)->isGreaterThan($whole);
        $isThere = match ($says['scope']) {
            WorkforceBudget::OFFICE => true,
            WorkforceBudget::DEPARTMENT => WorkforceDepartment::query()->where('office_id', $office->id)->whereKey($says['target'])->exists(),
            WorkforceBudget::DEPLOYMENT => WorkforceDeployment::query()->where('office_id', $office->id)->whereKey($says['target'])->whereNot('state', WorkforceDeployment::RETIRED)->exists(),
            WorkforceBudget::ROLE => in_array($says['target'], $this->named->rolesIn($office), true),
            default => in_array((int) $says['target'], $this->named->projectsIn($office), true),
        };

        return array_keys(array_filter([
            'not_in_this_office' => ! $isThere,
            'until_is_past' => ($says['until'] ?? null) !== null && $says['until'] < $this->days->now($office)->toDateString(),
            'nothing_to_pay_for' => ! $month->isZero() && $says['paid_sources'] === [],
            'more_than_the_month' => $isMore($says['day_money'] ?? null, $month) || $isMore($says['run_money'] ?? null, $month),
            'more_than_the_day' => $isMore($says['run_money'] ?? null, $says['day_money'] ?? null),
            'provider_is_not_paid' => ($says['provider'] ?? null) !== null && $says['paid_sources'] !== [] && $says['paid_sources'] !== [$says['provider']],
        ]));
    }

    /**
     * @param  array<string, mixed>  $says
     * @return array<string, string|null>|null null where no rate is on record
     */
    private function inDollars(WorkforceOffice $office, array $says): ?array
    {
        $currency = (string) $says['currency'];
        $usd = ['rate_on' => $this->dollars->rateOn($office, $currency)];

        foreach (array_keys(self::PERIODS) as $window) {
            $amount = $says[$window.'_money'] ?? null;

            if ($amount !== null && ($usd[$window.'_usd'] = $this->dollars->of($office, (string) $amount, $currency)) === null) {
                return null;
            }

            // A sum too small for its rate would have become a budget of nothing.
            if ($amount !== null && ! BigDecimal::of($amount)->isZero() && BigDecimal::of((string) $usd[$window.'_usd'])->isZero()) {
                return null;
            }
        }

        return $usd;
    }

    /**
     * What it allows, line by line in Arabic and English, because whoever is asked may read either.
     *
     * @return list<string>
     */
    private function inLines(WorkforceBudget $budget): array
    {
        $lines = [];

        foreach (['ar', 'en'] as $locale) {
            $say = static fn (string $key, array $with = []): string => (string) __('workforce_cost.approval.'.$key, $with, $locale);

            foreach (['day', 'run'] as $window) {
                if ($budget->getAttribute($window.'_money') !== null) {
                    $lines[] = $say('money', ['amount' => Money::of((string) $budget->getAttribute($window.'_money'), (string) $budget->currency)->toResponseString().' '.$budget->currency, 'window' => $say('windows.'.$window)]);
                }
            }

            foreach ($budget->limits as $unit => $windows) {
                foreach (is_array($windows) ? $windows : ['at_once' => $windows] as $window => $most) {
                    $lines[] = $say('limit', ['unit' => (string) __('workforce_cost.units.'.$unit, [], $locale), 'most' => (string) preg_replace('/\\B(?=(\\d{3})+$)/', ',', (string) $most), 'window' => $say('windows.'.$window)]);
                }
            }

            $sources = array_map(fn (string $one): string => $this->named->provider($one)[$locale], $budget->paid_sources);
            $lines[] = $sources === [] ? $say('nothing_paid') : $say('paid', ['sources' => implode($locale === 'ar' ? '، ' : ', ', $sources)]);
            $lines[] = (string) __('workforce_cost.when_near.'.$budget->when_near, [], $locale);
        }

        return $lines;
    }

    private function isWhatWasAsked(WorkforceBudget $budget, Approval $request): bool
    {
        return hash_equals((string) $request->payload_digest, ApprovalDigest::of($this->whatIsApproved($budget)->payload()));
    }

    /** The budget a request is about. Decided on another page than that of its office it is found all the same, and only for the office the request names. */
    private function of(Approval $request, bool $lock = false): ?WorkforceBudget
    {
        $budget = $request->subject_type !== self::TABLE ? null
            : WorkforceBudget::query()->whateverTheOffice()->when($lock, static fn (Builder $budgets): Builder => $budgets->lockForUpdate())->find($request->subject_id);
        $office = $budget === null ? null : self::officeOf($budget);

        return $office !== null && ($office->isOfAGroup() ? $request->workforce_office_id === (int) $office->id : (int) $request->legal_entity_id === (int) $office->legal_entity_id) ? $budget : null;
    }

    private static function officeOf(WorkforceBudget $budget): WorkforceOffice
    {
        return WorkforceOffice::query()->whateverTheOffice()->findOrFail($budget->office_id);
    }
}
