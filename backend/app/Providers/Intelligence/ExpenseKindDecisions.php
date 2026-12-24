<?php

declare(strict_types=1);

namespace App\Providers\Intelligence;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Business\ExpenseKinds\ExpenseKind;
use App\Domain\Business\ExpenseKinds\KindsSaid;
use App\Domain\Business\ExpenseKinds\UnknownKinds;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Jobs\ApplyExpenseKinds;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\ExpenseKindClassification;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Two people say what kind of expense an account is for, where Odoo does not say it.
 *
 * One proposes and another approves. It counts from the approval on and never before, and never on a
 * day of a period whose close was approved: such a period is reopened first.
 */
final readonly class ExpenseKindDecisions implements DecisionRule, HearsWhenDropped
{
    public const ODOO_SAYS_IT = 'odoo_says_the_kind_itself';

    public const CLOSED = 'some_of_these_days_are_closed';

    public const NOTHING_TO_TAKE_BACK = 'no_kind_stands_on_these_days';

    public function __construct(
        private ApprovalGate $gate,
        private KindsSaid $said,
    ) {}

    /** @return array<string, mixed> everything that was proposed and counts for anything */
    public static function asked(ExpenseKindClassification $one): array
    {
        // The account is named by its number. Its name may be of salaries, and is looked up for whoever may read it.
        return [
            'classification_id' => (int) $one->id,
            'company_id' => (int) $one->company_id,
            'account_id' => (int) $one->accounting_account_id,
            'kind' => (string) $one->kind,
            'valid_from' => $one->valid_from->toDateString(),
            'valid_to' => $one->valid_to?->toDateString(),
            'reason' => (string) $one->reason,
            'evidence' => $one->evidence,
        ];
    }

    /**
     * Propose a kind, and ask for it.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function ask(int $companyId, int $accountId, string $kind, string $from, ?string $to, string $reason, ?string $evidence, User $by): array
    {
        return DB::transaction(function () use ($companyId, $accountId, $kind, $from, $to, $reason, $evidence, $by): array {
            // Two people proposing for one account at once are taken one after the other.
            Company::query()->whereKey($companyId)->lockForUpdate()->first(['id']);
            $problems = array_keys(array_filter([
                self::ODOO_SAYS_IT => KindsSaid::odooSaysIt($accountId),
                self::CLOSED => self::closedDays($companyId, $from, $to)->isNotEmpty(),
                WaitingChange::ALREADY_WAITING => KindsSaid::isWaiting($companyId, $accountId),
                self::NOTHING_TO_TAKE_BACK => $kind === ExpenseKind::NOT_KNOWN && ! KindsSaid::standsOn($companyId, $accountId, $from, $to),
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $proposed = $this->said->propose($companyId, $accountId, $kind, $from, $to, $reason, $evidence, $by);
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::EXPENSE_KIND_APPROVE,
                $by,
                self::asked($proposed),
                companyId: $companyId,
                subjectType: ExpenseKindClassification::class,
                subjectId: (int) $proposed->id,
            );

            if ($request === null) {
                $proposed->delete();

                return [null, $problems];
            }

            $proposed->forceFill(['approval_id' => $request->id])->save();

            return [$request, []];
        });
    }

    /**
     * The approved closes that hold a day of these.
     *
     * @return Collection<int, array{from: string, to: string}> the latest first
     */
    public static function closedDays(int $companyId, ?string $from = null, ?string $to = null): Collection
    {
        return ClosingPeriod::query()->withoutGlobalScopes()->where('status', ClosingLifecycle::APPROVED)
            ->where(static fn ($its) => $its->where('company_id', $companyId)->orWhere(static fn ($entity) => $entity
                ->whereNull('company_id')->whereIn('legal_entity_id', LegalEntityCompany::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)->where('link_state', LegalEntityCompany::VERIFIED)->select('legal_entity_id'))))
            ->when($from !== null, static fn ($one) => $one->where('period_end', '>=', $from))
            ->when($to !== null, static fn ($one) => $one->where('period_start', '<=', $to))
            ->orderByDesc('period_end')->get(['period_start', 'period_end'])
            ->map(static fn (ClosingPeriod $one): array => ['from' => $one->period_start->toDateString(), 'to' => $one->period_end->toDateString()])
            ->toBase();
    }

    /**
     * @param  list<int>  $companyIds
     * @return Collection<int, Approval> what waits for an answer at these companies
     */
    public function waitingAt(array $companyIds): Collection
    {
        return Approval::query()->withoutGlobalScopes()->pending()->forOperation(ApprovalOperation::EXPENSE_KIND_APPROVE)
            ->whereIn('company_id', $companyIds)->with('requester:id,name')->get()->toBase();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $one = $this->behind($request);

        // An account of salaries is decided on by somebody who may see what is paid.
        if (($one !== null && UnknownKinds::isKeptFrom($by, (int) $one->accounting_account_id))
            || ! CompanyAuthority::holds($by, Permissions::FINANCE_VIEW_EXPENSES, (int) $request->company_id)) {
            return ['not_permitted'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ($one?->state !== ExpenseKindClassification::PROPOSED || ! ApprovalDigest::matches(self::asked($one), (string) $request->payload_digest)) {
            return [WaitingChange::MOVED_SINCE];
        }

        return array_keys(array_filter([
            self::ODOO_SAYS_IT => KindsSaid::odooSaysIt((int) $one->accounting_account_id),
            self::CLOSED => self::closedDays((int) $one->company_id, $one->valid_from->toDateString(), $one->valid_to?->toDateString())->isNotEmpty(),
        ]));
    }

    public function decided(Approval $decided, User $by): void
    {
        $one = $this->behind($decided);

        if ($one === null) {
            return;
        }

        if (! $decided->isApproved()) {
            $this->said->close((int) $one->id, ExpenseKindClassification::REFUSED, $by);

            return;
        }

        $this->said->stands($one, $by);
        $this->gate->consume(ApprovalOperation::EXPENSE_KIND_APPROVE, (int) $decided->id, $by, (array) $decided->payload, 'expense_kind:'.$one->id);
        ApplyExpenseKinds::dispatch((int) $one->company_id, (int) $one->accounting_account_id)->afterCommit();
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $one = $this->behind($request);

        if ($one !== null) {
            $this->said->close((int) $one->id, ExpenseKindClassification::WITHDRAWN, $by);
        }
    }

    private function behind(Approval $request): ?ExpenseKindClassification
    {
        return $request->company_id === null ? null : KindsSaid::ofCompany((int) $request->company_id, (int) $request->subject_id);
    }
}
