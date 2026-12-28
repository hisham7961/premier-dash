<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Papers\Papers;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Domain\Legal\Advisers\EngagementDesk;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\DataRooms\RoomReleases;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Http\Controllers\Api\V1\AccountKindController;
use App\Http\Controllers\Api\V1\Legal\BookCompletenessController;
use App\Http\Controllers\Api\V1\TaxChangeController;
use App\Http\Support\AskedEngagement;
use App\Models\Approval;
use App\Models\CashFlowAssumption;
use App\Models\ClosingPeriod;
use App\Models\ConsolidationGroup;
use App\Models\LegalAccountingImport;
use App\Models\LegalAdviceReview;
use App\Models\LegalDataRoom;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\ReorderDecision;
use App\Models\ResearchBudget;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use App\Models\WorkforceBudget;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Providers\Intelligence\BuyingDecisions;
use App\Providers\Intelligence\PlannedCashDecisions;
use Closure;
use Illuminate\Http\Request;
use LogicException;

/**
 * An approval somebody is about to grant, wherever they grant it.
 *
 * Most are granted on the approvals page. A few are granted on the page of the record they are
 * about, because that is what the person deciding is looking at: the evidence for a duty, a status
 * put by hand, the two signatures on a close and on a filing, an adviser's engagement, their name
 * under a version, the papers of a room, how a company's tax is set up, what the reports of a group
 * rest on, money somebody plans for and what to buy. It is the same grant, so it meets the same policy.
 *
 * Null where nothing would be granted, or not by this person. The controller then answers.
 */
final class GuardedGrant
{
    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly EngagementDesk $engagements,
        private readonly RoomReleases $rooms,
        private readonly ReadableBooks $books,
        private readonly Papers $papers,
        private readonly CompanyContext $companies,
        private readonly BuyingDecisions $buying,
        private readonly ApprovalCenter $center,
    ) {}

    /** @param  string|null  $operation  what is granted, where the route is about a record and not an approval */
    public function attempt(Request $request, User $user, ?string $operation): ?GuardrailAttempt
    {
        if ($operation === ApprovalOperation::EVIDENCE_ACCEPT) {
            return $this->ofEvidence($request, $user);
        }

        if ($operation === ApprovalOperation::ADVISER_ENGAGE) {
            return $this->ofAnEngagement($request, $user);
        }

        if ($operation === ApprovalOperation::DOCUMENT_SHARE_EXTERNAL) {
            return $this->ofARoom($request, $user);
        }

        if ($operation === ApprovalOperation::PLANNED_CASH_APPROVE) {
            return $this->ofAPlan($request, $user);
        }

        if ($operation === ApprovalOperation::REORDER_APPROVE) {
            return $this->ofAPurchase($request, $user);
        }

        if ($operation === ApprovalOperation::RESEARCH_BUDGET_APPROVE && $request->route('budget') === null) {
            return $this->ofABudgetInOneStep($request, $user);
        }

        if ($operation === ApprovalOperation::WORKFORCE_BUDGET_RAISE && $request->route('budget') === null) {
            return $this->ofAnOfficeBudgetInOneStep($request, $user);
        }

        $approval = match ($operation) {
            /*
             * The address of an office names it by its number, and finds what that office asks and nothing else.
             * The center's own tower names no office: its requests belong to the company in the address, and are
             * found the way its page finds them. Asking an office for them looked for office nought and answered
             * "no such thing" to every attempt to decide one of them.
             */
            null => self::askedFor($request, $user, fn (int $id): ?Approval => $request->route('office') === null
                ? app(RequestsOfTheCenter::class)->one($id, app(EnterpriseScope::class)->company(), $user)
                : $this->center->of(self::officeIn($request), $user)->find($id)),
            ApprovalOperation::STATUS_OVERRIDE => self::behindAnOverride($request),
            ApprovalOperation::CLOSING_REVIEW, ApprovalOperation::CLOSING_APPROVE => self::behindAClose($request, $operation),
            FilingApproval::REVIEW, FilingApproval::APPROVE => self::behindAFiling($request, $operation),
            ApprovalOperation::ADVISER_RULE_SIGN_OFF, ApprovalOperation::ADVISER_REPORT_APPROVAL => self::behindAReview($request, $operation),
            ApprovalOperation::OWN_BOOKS_RECORD => self::behindABookRecord($request),
            ApprovalOperation::OWN_BOOKS_COMPLETE => BookCompletenessController::waiting((int) $request->route('entity'), (string) $request->route('month'))?->approval,
            // The page of settings lists every company its reader holds, whichever are in view.
            ApprovalOperation::EXPENSE_KIND_APPROVE => $this->books->opened(null, static fn (): ?Approval => AccountKindController::behind(
                (int) $request->route('company'), (int) $request->route('classification'))),
            ApprovalOperation::TAX_SETTINGS_CHANGE => $this->books->opened(null, static fn (): ?Approval => TaxChangeController::one((int) $request->route('approval'))),
            ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE, ApprovalOperation::CONSOLIDATION_POLICY_APPROVE,
            ApprovalOperation::CONSOLIDATION_CHART_APPROVE, ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => $this->behindAGroup($request, $operation),
            ApprovalOperation::RESEARCH_BUDGET_APPROVE => ResearchBudget::query()->where('legal_entity_id', self::companyIn($request))->with('approval')
                ->find($request->route('budget') instanceof ResearchBudget ? $request->route('budget')->id : (int) $request->route('budget'))?->approval,
            ApprovalOperation::WORKFORCE_VERSION_APPROVE => self::behindAVersion($request),
            ApprovalOperation::WORKFORCE_BUDGET_RAISE => WorkforceBudget::query()->where('office_id', self::officeIn($request)->id)->with('approval')
                ->find($request->route('budget') instanceof WorkforceBudget ? $request->route('budget')->id : (int) $request->route('budget'))?->approval,
            // What waits is the step, and it names the version of the paper that was read.
            ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE => StrategyOpportunityMove::query()->where('legal_entity_id', self::companyIn($request))->with('approval')
                ->find($request->route('move') instanceof StrategyOpportunityMove ? $request->route('move')->id : (int) $request->route('move'))?->approval,
            ApprovalOperation::STRATEGY_OFFICER_MANDATE => StrategyOfficerMandate::query()->where('legal_entity_id', self::companyIn($request))->with('approval')
                ->find($request->route('mandate') instanceof StrategyOfficerMandate ? $request->route('mandate')->id : (int) $request->route('mandate'))?->approval,
            ApprovalOperation::STRATEGY_PLAN_APPROVE => StrategyPlanVersion::query()->where('legal_entity_id', self::companyIn($request))->where('strategy_plan_id', (int) $request->route('plan'))
                ->where('version', (int) $request->route('version'))->with('approval')->first()?->approval,
            // A guard that reads nothing would let everything past.
            default => throw new LogicException('No request is read for a grant of '.$operation),
        };

        if (! $approval instanceof Approval
            || $approval->status !== Approval::PENDING
            || ! GuardrailGate::coversApproval($approval)
            || ! $this->mayGrant($user, (string) $approval->operation, $approval)) {
            return null;
        }

        return self::grant(
            $user,
            (string) $approval->operation,
            'approval:'.$approval->id,
            (string) $approval->payload_digest,
            self::companiesOf($approval),
            match (true) {
                $approval->workforce_office_id !== null => WorkforceOffice::query()->find($approval->workforce_office_id)?->companyIds() ?? [],
                default => $approval->legal_entity_id === null ? [] : [(int) $approval->legal_entity_id],
            },
            (int) $approval->id,
        );
    }

    /** @return list<int> what is decided for a group is decided for each company in it */
    private static function companiesOf(Approval $approval): array
    {
        return $approval->consolidation_group_id !== null
            ? ConsolidationGroup::query()->find($approval->consolidation_group_id)?->companyIds() ?? []
            : ($approval->company_id === null ? [] : [(int) $approval->company_id]);
    }

    /** What was brought into the books the address names, by the company it is in. */
    private static function behindABookRecord(Request $request): ?Approval
    {
        return LegalAccountingImport::query()->where('legal_entity_id', (int) $request->route('entity'))->with('approval')
            ->find((int) $request->route('import'))?->approval;
    }

    /** What the version of an employee waits for, where the office of the address has that version. */
    private static function behindAVersion(Request $request): ?Approval
    {
        $named = $request->route('version');
        $version = $named instanceof WorkforceDeploymentVersion ? $named : WorkforceDeploymentVersion::query()->where('office_id', self::officeIn($request)->id)->find((int) $named);

        return $version === null ? null : Approval::query()->pending()->forOperation(ApprovalOperation::WORKFORCE_VERSION_APPROVE)->forSubject($version->getMorphClass(), (int) $version->id)->first();
    }

    /** The structure, policy, accounts or entry of a group that the address names. */
    private function behindAGroup(Request $request, string $operation): ?Approval
    {
        $group = $request->route('group');
        $paper = $this->papers->for($operation);

        return ! $group instanceof ConsolidationGroup || $paper === null ? null : $paper->model()::query()
            ->where('consolidation_group_id', $group->id)->with('approval')
            ->find((int) $request->route($paper->called()))?->approval;
    }

    /**
     * Read from the evidence and not from its request, which may not be there: the one raised with
     * the evidence runs out after a week, and accepting it then raises the next one and grants it.
     */
    private function ofEvidence(Request $request, User $user): ?GuardrailAttempt
    {
        $evidence = LegalObligationEvidence::query()
            ->where('legal_obligation_id', (int) $request->route('obligation'))
            ->find((int) $request->route('evidence'));

        if (! $evidence instanceof LegalObligationEvidence || $evidence->review_state !== LegalObligationEvidence::AWAITING) {
            return null;
        }

        $asked = Approval::query()->pending()
            ->forOperation(ApprovalOperation::EVIDENCE_ACCEPT)
            ->forSubject(EvidenceRegister::SUBJECT, (int) $evidence->id)
            ->first();

        if (! $this->mayGrant($user, ApprovalOperation::EVIDENCE_ACCEPT, $asked)) {
            return null;
        }

        return self::grant(
            $user,
            ApprovalOperation::EVIDENCE_ACCEPT,
            'evidence:'.$evidence->id,
            ApprovalDigest::of(EvidenceRegister::payload($evidence)),
            [],
            [(int) $evidence->legal_entity_id],
            $asked instanceof Approval ? (int) $asked->id : null,
        );
    }

    /**
     * Read from what was typed, because nothing has been raised yet: whoever engages an adviser asks and
     * grants in one act. Where the business wants a second person this grants nothing, and the
     * approvals page holds the one who does.
     */
    private function ofAnEngagement(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        $asked = AskedEngagement::in($request, $user);

        if (! $entity instanceof LegalEntity || $asked === null || ! $this->mayGrant($user, ApprovalOperation::ADVISER_ENGAGE, null)) {
            return null;
        }

        [$adviser, $terms] = $asked;

        if ($this->engagements->problems($user, $entity, $terms) !== []) {
            return null;
        }

        return self::grant(
            $user,
            ApprovalOperation::ADVISER_ENGAGE,
            'engagement:'.$entity->id.':'.$adviser->id,
            ApprovalDigest::of($terms->payload((int) $entity->id, (string) $adviser->name)),
            [],
            [(int) $entity->id],
            null,
        );
    }

    /** What is in a room now, going out until the day that was asked for. The same act asks and grants. */
    private function ofARoom(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        $room = $request->route('dataRoom');
        $until = $request->input('until');

        if (! $entity instanceof LegalEntity
            || ! $room instanceof LegalDataRoom
            || (int) $room->legal_entity_id !== (int) $entity->id
            || ! ($until === null || (is_string($until) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) === 1))
            || ! $this->rooms->mayAgreeAlone($user)) {
            return null;
        }

        [$payload, $problems] = $this->rooms->whatGoesOut($room, $until);

        return $problems !== [] ? null : self::grant(
            $user,
            ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
            'data_room:'.$room->id,
            ApprovalDigest::of($payload),
            [],
            [(int) $entity->id],
            null,
        );
    }

    /**
     * Read from the plan and not from its request, which one entered before plans were asked for has
     * not got: approving it raises that and grants it.
     */
    private function ofAPlan(Request $request, User $user): ?GuardrailAttempt
    {
        $plan = $request->input('status') !== CashFlowAssumption::APPROVED ? null : CashFlowAssumption::query()
            ->whereIn('company_id', $this->companies->ids())->where('status', CashFlowAssumption::PROPOSED)
            ->find((int) $request->route('assumption'));
        $asked = $plan?->approval_id === null ? null : Approval::query()->pending()->find($plan->approval_id);

        return $plan === null || ! $this->mayGrant($user, ApprovalOperation::PLANNED_CASH_APPROVE, $asked) ? null : self::grant(
            $user,
            ApprovalOperation::PLANNED_CASH_APPROVE,
            'planned_cash:'.$plan->id,
            ApprovalDigest::of(PlannedCashDecisions::asked($plan)),
            [(int) $plan->company_id],
            [],
            $asked === null ? null : (int) $asked->id,
        );
    }

    /** A budget of research that an owner asks for and approves at once: there is no request yet, and what was typed is what they say yes to. */
    private function ofABudgetInOneStep(Request $request, User $user): ?GuardrailAttempt
    {
        $company = self::companyIn($request);

        return ! $user->actsAsOwner() || ! $this->mayGrant($user, ApprovalOperation::RESEARCH_BUDGET_APPROVE, null) ? null : self::grant(
            $user,
            ApprovalOperation::RESEARCH_BUDGET_APPROVE,
            'research_budget:'.$company,
            ApprovalDigest::of($request->only(['module', 'watchlist_id', 'provider', 'currency', 'month_money', 'day_money', 'run_money', 'paid_sources', 'limits', 'when_used_up', 'until'])),
            [],
            [$company],
            null,
        );
    }

    /** The same of what somebody in an office of the workforce may spend. */
    private function ofAnOfficeBudgetInOneStep(Request $request, User $user): ?GuardrailAttempt
    {
        $office = self::officeIn($request);

        return ! $user->actsAsOwner() || ! $this->mayGrant($user, ApprovalOperation::WORKFORCE_BUDGET_RAISE, null) ? null : self::grant(
            $user,
            ApprovalOperation::WORKFORCE_BUDGET_RAISE,
            'workforce_budget:'.$office->id,
            ApprovalDigest::of($request->only(['scope', 'target', 'provider', 'currency', 'month_money', 'day_money', 'run_money', 'paid_sources', 'limits', 'when_near', 'until'])),
            [],
            $office->companyIds(),
            null,
        );
    }

    /**
     * The approval the address names, by whichever way the caller knows how to find one.
     *
     * @param  Closure(int): ?Approval  $find
     */
    private static function askedFor(Request $request, User $user, Closure $find): ?Approval
    {
        $named = $request->route('approval');

        return $named instanceof Approval ? $named : (is_string($named) ? $find((int) $named) : null);
    }

    /** The office the door was opened for, whose companies are in scope. */
    private static function officeIn(Request $request): WorkforceOffice
    {
        $office = $request->route('office');

        return $office instanceof WorkforceOffice ? $office : WorkforceOffice::query()->findOrFail((int) $office);
    }

    private static function companyIn(Request $request): int
    {
        $company = $request->route('entity');

        return $company instanceof LegalEntity ? (int) $company->id : (int) $company;
    }

    /**
     * What waits on this product, or what was typed where nothing does: whoever decides alone asks and
     * grants in one act. Marking something as ordered approves it too, where nobody did before.
     */
    private function ofAPurchase(Request $request, User $user): ?GuardrailAttempt
    {
        $typed = $request->only(['company', 'product', 'status', 'against_quantity', 'reference']);
        [$company, $product] = [(int) ($typed['company'] ?? 0), (int) ($typed['product'] ?? 0)];

        if (! in_array($typed['status'] ?? null, [ReorderDecision::APPROVED, ReorderDecision::ORDERED], true)
            || $product < 1 || ! in_array($company, $this->companies->ids(), true)) {
            return null;
        }

        $asked = $this->buying->waitingAt([$company], [$product])->first();

        return ! $this->mayGrant($user, ApprovalOperation::REORDER_APPROVE, $asked) ? null : self::grant(
            $user,
            ApprovalOperation::REORDER_APPROVE,
            $asked === null ? 'reorder:'.$company.':'.$product : 'approval:'.$asked->id,
            $asked === null ? ApprovalDigest::of(array_map(static fn (mixed $one): string => is_scalar($one) ? (string) $one : '', $typed)) : (string) $asked->payload_digest,
            [$company],
            [],
            $asked === null ? null : (int) $asked->id,
        );
    }

    /** The signature an adviser was asked for, which waits on the question itself. */
    private static function behindAReview(Request $request, string $operation): ?Approval
    {
        $entity = $request->route('entity');
        $review = $request->route('review');

        return $entity instanceof LegalEntity
            && $review instanceof LegalAdviceReview
            && (int) $review->legal_entity_id === (int) $entity->id
            && $review->approval?->operation === $operation
            ? $review->approval
            : null;
    }

    private static function behindAnOverride(Request $request): ?Approval
    {
        $override = LegalObligationOverride::query()
            ->where('legal_obligation_id', (int) $request->route('obligation'))
            ->where('state', LegalObligationOverride::AWAITING)
            ->find((int) $request->route('override'));

        return $override instanceof LegalObligationOverride ? $override->approval : null;
    }

    private static function behindAClose(Request $request, string $stage): ?Approval
    {
        $period = $request->route('period');

        return $period instanceof ClosingPeriod && $request->input('decision') === 'approve'
            ? ClosingApproval::waitingOn($period, $stage)
            : null;
    }

    private static function behindAFiling(Request $request, string $stage): ?Approval
    {
        $filing = $request->route('filing');

        return $filing instanceof LegalFiling && $request->input('decision') === 'approve'
            ? FilingApproval::waiting($filing, $stage)
            : null;
    }

    /**
     * Whoever could not say yes to it is told what stops them, and nothing of a policy. With no request
     * there yet, whoever grants it is also the one who asks.
     */
    private function mayGrant(User $user, string $operation, ?Approval $asked): bool
    {
        return $asked === null
            ? $this->approvals->mayDecide($user, $operation) && ! ApprovalOperation::needsASecondPerson($operation)
            : $this->approvals->mayAnswer($user, $asked);
    }

    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     */
    private static function grant(User $user, string $operation, string $subject, string $digest, array $companyIds, array $legalEntityIds, ?int $approvalId): GuardrailAttempt
    {
        return new GuardrailAttempt(
            operation: GuardedOperation::APPROVAL,
            actor: $user,
            companyIds: $companyIds,
            legalEntityIds: $legalEntityIds,
            subjectKey: $subject,
            request: ['digest' => $digest],
            summary: ['approval' => $approvalId, 'approved_operation' => $operation],
        );
    }
}
