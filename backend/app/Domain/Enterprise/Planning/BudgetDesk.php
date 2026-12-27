<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Budgeting\Versions\OnTheBudgetsPage;
use App\Domain\Budgeting\Versions\PlanBasis;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Budgeting\Versions\Spread;
use App\Domain\Budgeting\Versions\YearInPeriods;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Legal\EntityBooks;
use App\Http\Requests\Enterprise\Planning\WriteBudgetRequest;
use App\Models\Approval;
use App\Models\BudgetVersion;
use App\Models\BudgetVersionPeriod;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The way of a budget: somebody writes a version, asks, and another person approves it. Then it takes the place of the
 * one before, which stays as it was. Nothing is ordered, paid or changed outside by any of it.
 */
final readonly class BudgetDesk implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $trail, private EntityClock $clock, private Actuals $actuals, private MembersOffered $members, private RatesOfAPlan $rates) {}

    /**
     * @param  array<string, mixed>  $said  as {@see WriteBudgetRequest::said()} gives it
     *
     * @throws NotSettled
     */
    public function draft(LegalEntity $company, array $said, User $by): BudgetVersion
    {
        $subject = $this->subject($company, $said, $by);

        return DB::transaction(function () use ($company, $said, $by, $subject): BudgetVersion {
            $series = $subject->series($said['period_type'], $said['starts_on']);
            self::oneAtATime($company);
            $its = BudgetVersion::query()->where('legal_entity_id', $company->id)->where('series', $series)->orderBy('number')->get();
            $its->contains(static fn (BudgetVersion $one): bool => in_array($one->state, [BudgetVersion::DRAFT, BudgetVersion::ASKED], true)) && throw new NotSettled(['in_work_already']);
            $endsOn = YearInPeriods::of($said['starts_on'], 'year')[0]['end'];
            $stands = OnTheBudgetsPage::standing($subject, $said['period_type'], $said['starts_on'], $endsOn);
            $label = $this->members->called($company, $subject) ?? throw new NotSettled(['no_such_member']);
            $draft = new BudgetVersion([
                'legal_entity_id' => $company->id, 'company_id' => $subject->company, 'series' => $series, 'number' => $its->isEmpty() ? ($stands->isEmpty() ? 1 : 2) : 1 + (int) $its->max('number'),
                'measure' => $subject->measure, 'scope' => $subject->scope, 'member_key' => $subject->member, 'member_label' => $label['en'], 'member_label_ar' => $label['ar'], 'covers' => $subject->covers,
                'period_type' => $said['period_type'], 'starts_on' => $said['starts_on'], 'ends_on' => $endsOn, 'basis' => PlanBasis::of($subject->measure), 'with_tax' => PlanBasis::withTax($subject->measure), 'written_by' => $by->id, 'writers' => [$by->id],
            ]);
            $was = $its->isEmpty() ? $stands->pluck('currency_code')->map(trim(...))->unique()->values()->all() : [trim((string) $its->last()->currency_code)];
            count($was) > 1 && throw new NotSettled(['stands_in_several_currencies']);
            $was === [] || $was === [$said['currency']] || throw new NotSettled(['another_currency']);
            $this->write($draft, $company, $said, $by);
            $this->trail->log('enterprise.budget.drafted', $draft, [], self::named($draft), $by);

            return $draft->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $said
     *
     * @throws NotSettled
     */
    public function change(LegalEntity $company, BudgetVersion $draft, array $said, User $by): BudgetVersion
    {
        return DB::transaction(function () use ($company, $draft, $said, $by): BudgetVersion {
            $held = $this->held($draft, (int) $said['lock_version']);
            $held->currency_code === $said['currency'] || $held->number === 1 || throw new NotSettled(['another_currency']);
            $held->writers = array_values(array_unique([...$held->writers, (int) $by->id]));
            $held->lock_version++;
            $this->write($held, $company, $said, $by);
            $this->trail->log('enterprise.budget.changed', $held, [], self::named($held), $by);

            return $held->refresh();
        });
    }

    /** @throws NotSettled */
    public function throwAway(BudgetVersion $draft, int $seen, User $by): void
    {
        DB::transaction(function () use ($draft, $seen, $by): void {
            $held = $this->held($draft, $seen);
            $this->trail->log('enterprise.budget.thrown_away', $held, [], self::named($held), $by);
            $held->delete();
        });
    }

    /** @throws NotSettled */
    public function ask(BudgetVersion $draft, int $seen, User $by): BudgetVersion
    {
        return DB::transaction(function () use ($draft, $seen, $by): BudgetVersion {
            $held = $this->held($draft, $seen);
            $this->coveredAlready($held) && throw new NotSettled(['covered_already']);
            $held->forceFill(['state' => BudgetVersion::ASKED, 'asked_by' => $by->id, 'asked_at' => now(), 'last_answer' => null, 'lock_version' => $seen + 1])->save();
            [$request, $problems] = $this->gate->request(ApprovalOperation::ENTERPRISE_BUDGET_APPROVE, $by, self::asked($held->refresh()), legalEntityId: (int) $held->legal_entity_id, subjectType: BudgetVersion::class, subjectId: (int) $held->id, subjectVersion: (string) $held->number);
            $request === null && throw new NotSettled($problems);
            $held->forceFill(['approval_id' => $request->id])->save();

            return $held;
        });
    }

    /**
     * What is asked for. The amounts are in it as their digest: a request is seen by more people than a budget is, and
     * whoever approves reads them on its page.
     *
     * @return array<string, mixed>
     */
    public static function asked(BudgetVersion $one): array
    {
        $periods = BudgetVersionPeriod::query()->withoutGlobalScopes()->where('budget_version_id', $one->id)->orderBy('period_start')->get();

        return [
            'budget' => (int) $one->id, 'version' => $one->number, 'figure' => $one->measure, 'scope' => $one->scope, 'period' => $one->period_type, 'from' => $one->starts_on->toDateString(), 'to' => $one->ends_on->toDateString(),
            'currency' => trim($one->currency_code), 'basis' => $one->basis, 'with_tax' => $one->with_tax, 'periods' => $periods->count(), 'lock_version' => $one->lock_version,
            'amounts' => hash('sha256', json_encode([
                $one->series, $one->member_key, $one->covers, (string) $one->total, $one->alert_at_percent, $one->minds_the_pace, $one->counted_by, $one->rates, $one->why,
                $periods->map(static fn (BudgetVersionPeriod $its): array => [$its->period_start->toDateString(), (string) $its->amount, $its->pieces])->all(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ];
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $one = self::behind($request);

        return $one === null ? [] : array_values(array_unique([...array_map(intval(...), $one->writers), (int) $one->asked_by]));
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $one = self::behind($request);

        return match (true) {
            $one === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_PLAN_BUDGETS, (int) $request->legal_entity_id) || ! self::isReadBy($one, $by) => ['not_permitted'],
            $decision === Approval::APPROVED && ($one->state !== BudgetVersion::ASKED || ! ApprovalDigest::matches(self::asked($one), (string) $request->payload_digest) || $this->coveredAlready($one)) => ['state_moved'],
            default => [],
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $one = self::behind($decided, true);

        if ($one === null) {
            return;
        }

        if (! $decided->isApproved()) {
            self::backToADraft($one, BudgetVersion::REFUSED);
            $this->trail->log('enterprise.budget.refused', $one, [], self::named($one), $by);

            return;
        }

        $company = LegalEntity::query()->withoutGlobalScopes()->findOrFail($one->legal_entity_id);
        self::oneAtATime($company);
        $its = BudgetVersion::query()->withoutGlobalScopes()->where('legal_entity_id', $one->legal_entity_id)->where('series', $one->series);
        (clone $its)->whereIn('state', [BudgetVersion::APPROVED, BudgetVersion::REPLACED])->doesntExist() && $one->number > 1 && OnTheBudgetsPage::becomesTheFirst($one);
        $isTheFirst = (clone $its)->where('state', BudgetVersion::APPROVED)->doesntExist();
        (clone $its)->where('state', BudgetVersion::APPROVED)->update(['state' => BudgetVersion::REPLACED, 'replaced_at' => now()]);
        $one->forceFill(['state' => BudgetVersion::APPROVED, 'decided_by' => $by->id, 'decided_at' => now(), 'holds_from' => $isTheFirst ? $one->starts_on : $this->holdsFrom($one, $company)])->save();
        $this->gate->consume(ApprovalOperation::ENTERPRISE_BUDGET_APPROVE, (int) $decided->id, $by, (array) $decided->payload, 'budget_version:'.$one->id);
        OnTheBudgetsPage::write(self::approvedOf($one));
        $this->trail->log('enterprise.budget.approved', $one, [], self::named($one) + ['holds_from' => $one->holds_from->toDateString()], $by);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $one = self::behind($request, true);

        if ($one !== null && $one->state === BudgetVersion::ASKED) {
            self::backToADraft($one, BudgetVersion::WITHDRAWN);
            $this->trail->log('enterprise.budget.withdrawn', $one, [], self::named($one), $by);
        }
    }

    /** The versions of one budget that were approved, the first one first. @return Collection<int, BudgetVersion> */
    public static function approvedOf(BudgetVersion $one): Collection
    {
        return BudgetVersion::query()->withoutGlobalScopes()->where('legal_entity_id', $one->legal_entity_id)->where('series', $one->series)->whereIn('state', [BudgetVersion::APPROVED, BudgetVersion::REPLACED])
            ->with(['periods' => static fn ($those) => $those->withoutGlobalScopes()])->orderBy('number')->get();
    }

    public static function isReadBy(BudgetVersion $one, User $by): bool
    {
        return PlansInForce::mayBeRead(PlanSubject::ofVersion($one), static fn (string $right): bool => CompanyAuthority::holdsForEntity($by, $right, (int) $one->legal_entity_id));
    }

    /** What held when a day ended, or holds today. */
    public static function heldBy(BudgetVersion $one): ?HeldPlan
    {
        return PlansInForce::together(self::approvedOf($one));
    }

    private static function backToADraft(BudgetVersion $one, string $answer): void
    {
        $one->forceFill(['state' => BudgetVersion::DRAFT, 'last_answer' => $answer, 'approval_id' => null, 'lock_version' => $one->lock_version + 1])->save();
    }

    private static function behind(Approval $request, bool $lock = false): ?BudgetVersion
    {
        return $request->legal_entity_id === null ? null : BudgetVersion::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }

    /** The first day of the first period that is not over yet. */
    private function holdsFrom(BudgetVersion $one, LegalEntity $company): string
    {
        $today = $this->clock->today($company)->toDateString();
        $open = BudgetVersionPeriod::query()->withoutGlobalScopes()->where('budget_version_id', $one->id)->where('period_end', '>=', $today)->orderBy('period_start')->first();

        return $open === null ? $one->ends_on->addDay()->toDateString() : $open->period_start->toDateString();
    }

    private function held(BudgetVersion $draft, int $seen): BudgetVersion
    {
        $held = BudgetVersion::query()->lockForUpdate()->findOrFail($draft->id);
        $held->state === BudgetVersion::DRAFT || throw new NotSettled(['no_draft_any_more']);
        $held->lock_version === $seen || throw new NotSettled(['changed_meanwhile']);

        return $held;
    }

    private static function oneAtATime(LegalEntity $company): void
    {
        DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['budget_versions', $company->id]);
    }

    /** @param  array<string, mixed>  $said */
    private function subject(LegalEntity $company, array $said, User $by): PlanSubject
    {
        $books = EntityBooks::verifiedCompanies($company);
        $book = $said['books'] ?? (count($books) === 1 ? $books[0] : null);
        $book === null || in_array($book, $books, true) || throw new NotSettled(['no_such_books']);
        $book === null && count($books) > 1 && throw new NotSettled(['which_books']);
        $covers = $said['members'] === null ? null : $this->members->named($company, $book, $said['measure'], $said['dimension'], $said['members']);
        $member = match (true) {
            $said['scope'] === 'company' => PlanSubject::wholeKey($book),
            $covers !== null => mb_strtolower(trim((string) $said['member'])),
            default => (string) $said['member'],
        };
        $subject = new PlanSubject((int) $company->id, $book, $said['measure'], $said['scope'], $member, $covers);
        $problems = $subject->problems();
        $problems === [] || throw new NotSettled($problems);
        PlansInForce::mayBeRead($subject, static fn (string $right): bool => CompanyAuthority::holdsForEntity($by, $right, (int) $company->id)) || throw new NotSettled(['not_yours_to_read']);

        return $subject;
    }

    /** @param  array<string, mixed>  $said */
    private function write(BudgetVersion $draft, LegalEntity $company, array $said, User $by): void
    {
        $subject = PlanSubject::ofVersion($draft);
        self::isReadBy($draft, $by) || throw new NotSettled(['not_yours_to_read']);
        $periods = YearInPeriods::of($draft->starts_on->toDateString(), $draft->period_type);
        [$ground, $amounts] = [[], $said['amounts']];

        if ($said['spread'] === Spread::LAST_YEAR) {
            $before = $this->actuals->yearBefore($subject, $periods, $said['currency']);
            $ground = ['from' => $before['from'], 'to' => $before['to'], 'amounts' => $before['amounts'], 'is_estimate' => $before['is_estimate']];
            $amounts = Spread::by($said['total'], $before['amounts'], $said['currency']) ?? throw new NotSettled(['last_year_is_not_known']);
        } elseif ($said['spread'] === Spread::EVEN) {
            $amounts = Spread::evenly($said['total'], count($periods), $said['currency']);
        }

        count($amounts) === count($periods) || throw new NotSettled(['amounts_for_each_period']);
        $pieces = $said['pieces'];
        $pieces === null || count($pieces) === count($periods) || throw new NotSettled(['pieces_for_each_period']);
        $total = array_reduce($amounts, static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero());
        $total->isPositive() || throw new NotSettled(['a_plan_of_nothing']);

        $draft->fill([
            'spread' => $said['spread'], 'currency_code' => $said['currency'], 'total' => (string) $total, 'alert_at_percent' => $said['alert_at_percent'], 'minds_the_pace' => $said['minds_the_pace'], 'counted_by' => $pieces === null ? null : $said['counted_by'],
            'rates' => $this->rates->of($subject, $said['currency']), 'why' => $said['why'], 'ground' => $ground,
        ])->save();
        $draft->periods()->delete();
        BudgetVersionPeriod::query()->insert(array_map(static fn (int $at): array => [
            'legal_entity_id' => $draft->legal_entity_id, 'budget_version_id' => $draft->id, 'period_start' => $periods[$at]['start'], 'period_end' => $periods[$at]['end'], 'amount' => $amounts[$at], 'pieces' => $pieces[$at] ?? null,
        ], array_keys($periods)));
    }

    /** One cost in two departments, or in two lines of business, would be planned and measured twice. */
    private function coveredAlready(BudgetVersion $one): bool
    {
        return $one->covers !== null && BudgetVersion::query()->withoutGlobalScopes()->where('legal_entity_id', $one->legal_entity_id)->where('series', '<>', $one->series)->where('measure', $one->measure)->where('scope', $one->scope)
            ->where('company_id', $one->company_id)->where('state', BudgetVersion::APPROVED)->where('starts_on', '<=', $one->ends_on)->where('ends_on', '>=', $one->starts_on)->get()
            ->contains(static fn (BudgetVersion $other): bool => $other->member_key !== $one->member_key && $other->covers['dimension'] === $one->covers['dimension']
                && array_intersect(array_column($other->covers['members'], 'key'), array_column($one->covers['members'], 'key')) !== []);
    }

    /** @return array<string, mixed> without an amount or a member: the trail is read by more people than the budget */
    private static function named(BudgetVersion $one): array
    {
        return ['legal_entity_id' => (int) $one->legal_entity_id, 'figure' => $one->measure, 'scope' => $one->scope, 'from' => $one->starts_on->toDateString(), 'version' => $one->number];
    }
}
