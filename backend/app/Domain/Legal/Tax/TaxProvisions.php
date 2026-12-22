<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\EntityBooks;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalTaxProvision;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The tax provisions a legal entity carries — V4 R10.18.
 *
 * A provision is the one figure in this module that nothing can derive. The mirror does not hold
 * it, no approved rule computes it and no authority has agreed it: it is the business stating what
 * it expects to owe for a period that is not yet settled. So every answer here is `ESTIMATED`,
 * never `OK`, and it carries the basis somebody wrote for it — a provision whose reason is blank is
 * a number somebody typed, and §7 does not let this platform publish one of those.
 *
 * ## What this class refuses to do
 *
 * It does not add a provision to a recorded tax figure. `TaxPosition` keeps `tax_collected` and
 * `tax_estimated` apart for exactly this reason, and a provision summed into either would make a
 * recorded figure unrecorded or an estimate look posted. The provision is published beside them,
 * with its own state, for a reader to put together or not.
 *
 * It also writes nothing to Odoo, and could not: these rows live in a table the mirror has no
 * knowledge of, and `ReadOnlyGuaranteeTest` holds that line for the whole platform.
 *
 * ## The approval, and what immutability means
 *
 * Approving goes through `ApprovalGate`, which is the only writer of `approvals` and the thing
 * that leaves the audit row. The approval is spent on `content_digest` — a hash of the amount,
 * currency, period, tax type and basis — so it cannot be carried to a different figure, and the
 * write is a conditional UPDATE pinned to that digest. An approved provision is never edited: a
 * revised estimate is a new row, and the old one is marked superseded, because a past set of
 * accounts cited the old figure and that figure still has to be readable.
 */
final class TaxProvisions
{
    /** Why a provision's basis has a floor: see `GovernanceRegistry`'s reason floor, same argument. */
    private const BASIS_FLOOR = 12;

    public function __construct(private readonly ApprovalGate $approvals) {}

    /**
     * The provisions this entity carries, as a reader sees them.
     *
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now();
        $currency = EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity));

        $rows = LegalTaxProvision::query()
            ->where('legal_entity_id', $entity->id)
            ->with(['jurisdiction:id,code,name,name_ar'])
            ->orderByDesc('period_to')
            ->orderBy('tax_type')
            ->get();

        $current = $rows->filter(static fn (LegalTaxProvision $r): bool => $r->isApproved() && $r->superseded_by_id === null);

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => (string) $entity->name],
            'as_of' => $asOf->toDateString(),
            'currency' => $currency,
            'provisions' => $rows->map(fn (LegalTaxProvision $r): array => $this->publish($r))->all(),

            /*
             * The total of what is currently carried, and only of that.
             *
             * Proposals are excluded: a figure nobody has approved is not carried in anybody's
             * accounts, and adding it here would publish an unapproved estimate as a total.
             * Superseded rows are excluded too — summing an estimate with its own replacement
             * doubles it, which is the easiest mistake this table makes available.
             *
             * Refused outright where the entity's books have no settled currency, rather than
             * added across currencies: two provisions in two currencies have no total until
             * somebody chooses a rate and a date, and this class is not the place that does.
             */
            'carried_total' => $this->total($current->all(), $currency),
            'counts' => [
                'carried' => $current->count(),
                'awaiting_decision' => $rows->filter(static fn (LegalTaxProvision $r): bool => $r->isOpen())->count(),
                'superseded' => $rows->filter(static fn (LegalTaxProvision $r): bool => $r->superseded_by_id !== null)->count(),
            ],
        ];
    }

    /**
     * Propose a provision. Nothing is carried until it is approved.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalTaxProvision, 1: list<string>}
     */
    public function propose(LegalEntity $entity, array $input, User $by): array
    {
        $problems = $this->problemsWith($input);

        if ($problems !== []) {
            return [null, $problems];
        }

        $amount = (string) BigDecimal::of((string) $input['amount'])->toScale(6);
        $currency = strtoupper((string) $input['currency_code']);

        $provision = new LegalTaxProvision([
            'legal_entity_id' => (int) $entity->id,
            'jurisdiction_id' => (int) $input['jurisdiction_id'],
            'tax_type' => (string) $input['tax_type'],
            'period_from' => (string) $input['period_from'],
            'period_to' => (string) $input['period_to'],
            'amount' => $amount,
            'currency_code' => $currency,
            'basis' => trim((string) $input['basis']),
            'basis_ar' => trim((string) $input['basis_ar']),
            'status' => LegalTaxProvision::PROPOSED,
            'content_digest' => LegalTaxProvision::digestFor(
                (string) $input['tax_type'],
                (string) $input['period_from'],
                (string) $input['period_to'],
                $amount,
                $currency,
                trim((string) $input['basis']),
            ),
            'proposed_by' => (int) $by->id,
            'proposed_at' => CarbonImmutable::now(),
        ]);

        $provision->save();

        return [$provision, []];
    }

    /**
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestApproval(LegalTaxProvision $provision, User $by): array
    {
        if (! $provision->isOpen()) {
            return [null, ['already_settled']];
        }

        return $this->approvals->request(
            ApprovalOperation::TAX_PROVISION_APPROVE,
            $by,
            $this->payload($provision),
            legalEntityId: (int) $provision->legal_entity_id,
            jurisdictionId: (int) $provision->jurisdiction_id,
            subjectType: 'legal_tax_provision',
            subjectId: (int) $provision->id,
            subjectVersion: (string) $provision->content_digest,
            idempotencyKey: 'tax_provision:'.$provision->id.':approve:'.$provision->content_digest,
        );
    }

    /**
     * The one-way door, as `GovernanceRegistry` built it.
     *
     * Consume outside the transaction, because `ApprovalGate` owns its own; then a conditional
     * UPDATE pinned to the digest the approval was spent on. Nought rows affected means the figure
     * moved between the two, and the approval is spent — correctly, because it was granted for an
     * estimate that no longer exists.
     *
     * @return array{0: ?LegalTaxProvision, 1: list<string>}
     */
    public function approve(LegalTaxProvision $provision, User $by, int $approvalId): array
    {
        if (! $provision->isOpen()) {
            return [null, ['already_settled']];
        }

        $signedDigest = (string) $provision->content_digest;

        [$consumed, $approvalProblems] = $this->approvals->consume(
            $approvalId,
            $by,
            $this->payload($provision),
            reference: 'legal_tax_provision:'.$provision->id,
        );

        if ($consumed === null) {
            return [null, $approvalProblems];
        }

        /*
         * The conditional write, pinned to the digest the approval was signed over.
         *
         * Two guards stand here and it is worth being precise about which does what, because the
         * stronger one is not this clause. A figure that changes before `consume()` is caught by
         * the gate: the payload carries the amount, so a moved figure no longer matches the
         * approval that was granted (negative check 243 proves it — taking the amount out of the
         * payload lets a changed figure through). This clause guards the narrower window the gate
         * cannot see: the row moving between the consume and the write. Removing it breaks no test
         * (negative check 242), which is a statement about how hard that race is to provoke in a
         * feature test, not about whether it can happen under load.
         *
         * Zero rows affected therefore means the subject moved underneath a spent approval, and the
         * approval is correctly spent — the same one-way door `GovernanceRegistry::record()` uses.
         */
        $written = LegalTaxProvision::query()
            ->whereKey($provision->id)
            ->where('status', LegalTaxProvision::PROPOSED)
            ->where('content_digest', $signedDigest)
            ->update([
                'status' => LegalTaxProvision::APPROVED,
                'decided_by' => $by->id,
                'decided_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);

        if ($written === 0) {
            return [null, ['the_provision_changed_while_it_was_being_approved']];
        }

        return [$provision->fresh(), []];
    }

    /**
     * Refuse a proposal. No approval is needed to decline one: declining carries nothing.
     *
     * @return array{0: ?LegalTaxProvision, 1: list<string>}
     */
    public function reject(LegalTaxProvision $provision, User $by, string $note): array
    {
        return $this->close($provision, $by, LegalTaxProvision::REJECTED, $note);
    }

    /**
     * Take back a proposal before it is decided.
     *
     * @return array{0: ?LegalTaxProvision, 1: list<string>}
     */
    public function withdraw(LegalTaxProvision $provision, User $by, string $note): array
    {
        return $this->close($provision, $by, LegalTaxProvision::WITHDRAWN, $note);
    }

    /**
     * Replace a carried provision with a revised estimate.
     *
     * The old row is not edited and not deleted — it is pointed at the new one. An approved figure
     * that could be edited would make every past set of accounts citing it unverifiable, and the
     * partial unique index would in any case refuse a second approved row for the period until the
     * first is superseded, which is the same rule enforced where it cannot be bypassed.
     *
     * The replacement arrives as a proposal, because a revised estimate is as much a claim as the
     * first one and is approved the same way.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalTaxProvision, 1: list<string>}
     */
    public function supersede(LegalTaxProvision $provision, array $input, User $by): array
    {
        if (! $provision->isApproved() || $provision->superseded_by_id !== null) {
            return [null, ['only_a_carried_provision_can_be_superseded']];
        }

        /** @var LegalEntity|null $entity */
        $entity = LegalEntity::query()->whereKey($provision->legal_entity_id)->first();

        if ($entity === null) {
            return [null, ['unknown:legal_entity']];
        }

        [$replacement, $problems] = $this->propose($entity, $input, $by);

        if ($replacement === null) {
            return [null, $problems];
        }

        // Pinned to the row as it was read: if it was superseded in between, this writes nothing
        // and the replacement is left as an ordinary proposal rather than orphaning a chain.
        $written = LegalTaxProvision::query()
            ->whereKey($provision->id)
            ->where('status', LegalTaxProvision::APPROVED)
            ->whereNull('superseded_by_id')
            ->update(['superseded_by_id' => $replacement->id, 'updated_at' => CarbonImmutable::now()]);

        if ($written === 0) {
            return [null, ['the_provision_changed_while_it_was_being_superseded']];
        }

        return [$replacement, []];
    }

    /**
     * What an approval is bound to.
     *
     * The basis is digested rather than carried. `approvals.payload` is readable by whoever can
     * read an approval, and a basis sentence can name a dispute, an adviser or a counterparty —
     * the same problem `GovernanceRegistry` solves the same way for a withdrawal reason.
     *
     * @return array<string, mixed>
     */
    private function payload(LegalTaxProvision $provision): array
    {
        return [
            'legal_tax_provision_id' => (int) $provision->id,
            'legal_entity_id' => (int) $provision->legal_entity_id,
            'jurisdiction_id' => (int) $provision->jurisdiction_id,
            'tax_type' => (string) $provision->tax_type,
            'period_from' => $provision->period_from?->toDateString(),
            'period_to' => $provision->period_to?->toDateString(),
            'amount' => (string) $provision->amount,
            'currency_code' => (string) $provision->currency_code,
            'content_digest' => (string) $provision->content_digest,
        ];
    }

    /**
     * @return array{0: ?LegalTaxProvision, 1: list<string>}
     */
    private function close(LegalTaxProvision $provision, User $by, string $status, string $note): array
    {
        if (! $provision->isOpen()) {
            return [null, ['already_settled']];
        }

        $note = trim($note);

        if ($note === '') {
            return [null, ['missing:note']];
        }

        $written = LegalTaxProvision::query()
            ->whereKey($provision->id)
            ->where('status', LegalTaxProvision::PROPOSED)
            ->update([
                'status' => $status,
                'decided_by' => $by->id,
                'decided_at' => CarbonImmutable::now(),
                'decision_note' => $note,
                'updated_at' => CarbonImmutable::now(),
            ]);

        if ($written === 0) {
            return [null, ['already_settled']];
        }

        return [$provision->fresh(), []];
    }

    /**
     * @return list<string>
     */
    private function problemsWith(array $input): array
    {
        $problems = [];

        foreach (['jurisdiction_id', 'tax_type', 'period_from', 'period_to', 'amount', 'currency_code', 'basis', 'basis_ar'] as $key) {
            if (($input[$key] ?? null) === null || trim((string) $input[$key]) === '') {
                $problems[] = 'missing:'.$key;
            }
        }

        if ($problems !== []) {
            return $problems;
        }

        if (! in_array((string) $input['tax_type'], TaxType::ALL, true)) {
            $problems[] = 'unknown:tax_type';
        }

        try {
            $amount = BigDecimal::of((string) $input['amount']);

            // A negative provision is not an estimate of what is owed; it is a refund position,
            // which R10.29 holds and which this table would publish under the wrong name.
            if ($amount->isNegative()) {
                $problems[] = 'negative:amount';
            }
        } catch (\Throwable) {
            $problems[] = 'unreadable:amount';
        }

        if (CarbonImmutable::parse((string) $input['period_to'])->lessThan(CarbonImmutable::parse((string) $input['period_from']))) {
            $problems[] = 'period_ends_before_it_begins';
        }

        foreach (['basis', 'basis_ar'] as $key) {
            if (mb_strlen(trim((string) $input[$key])) < self::BASIS_FLOOR) {
                $problems[] = 'too_short:'.$key;
            }
        }

        return $problems;
    }

    /**
     * @param  list<LegalTaxProvision>  $rows
     */
    private function total(array $rows, ?string $currency): Metric
    {
        if ($currency === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        $mixed = array_filter($rows, static fn (LegalTaxProvision $r): bool => strtoupper((string) $r->currency_code) !== $currency);

        if ($mixed !== []) {
            // Not converted, for the reason `ThresholdPosition` does not convert a limit: the rate
            // would have to be chosen for a date and a source that nobody here has named.
            return Metric::unavailable(Unavailable::UNITS_DO_NOT_CONVERT);
        }

        $total = BigDecimal::zero();

        foreach ($rows as $row) {
            $total = $total->plus((string) $row->amount);
        }

        return Metric::estimated($total->toScale(6), 'The provisions currently carried, added.',
            basisAr: 'إجمالي المخصصات المحمولة حاليًا.');
    }

    /**
     * @return array<string, mixed>
     */
    private function publish(LegalTaxProvision $provision): array
    {
        return [
            'id' => (int) $provision->id,
            'jurisdiction' => [
                'id' => (int) $provision->jurisdiction_id,
                'code' => $provision->jurisdiction?->code,
                'name' => $provision->jurisdiction?->name,
                'name_ar' => $provision->jurisdiction?->name_ar,
            ],
            'tax_type' => (string) $provision->tax_type,
            'period' => [
                'from' => $provision->period_from?->toDateString(),
                'to' => $provision->period_to?->toDateString(),
            ],

            // Always estimated, never `OK`. Nothing here was read from a record or agreed by an
            // authority, and a provision rendered as a measurement is the misreading §7 names.
            'amount' => Metric::estimated(
                BigDecimal::of((string) $provision->amount),
                (string) $provision->basis,
                basisAr: (string) $provision->basis_ar,
            ),
            'currency' => (string) $provision->currency_code,
            'status' => (string) $provision->status,
            'is_carried' => $provision->isApproved() && $provision->superseded_by_id === null,
            'superseded_by_id' => $provision->superseded_by_id === null ? null : (int) $provision->superseded_by_id,
            'decided_at' => $provision->decided_at?->toIso8601String(),
            'decision_note' => $provision->decision_note,
        ];
    }
}
