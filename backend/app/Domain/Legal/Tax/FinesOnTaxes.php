<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Risk\FinePayments;
use App\Domain\Legal\Risk\RiskFines;
use App\Domain\Legal\Risk\RiskRegister;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where the fine of a risk is owed: on the register of a tax, or on the risk itself.
 *
 * A fine on a tax is a penalty of that tax, and one amount on record is enough. The decision is put on
 * the register as an event there, and a later decision as what it adds or takes off, so that the two
 * registers always come to the same amount.
 */
final readonly class FinesOnTaxes
{
    public function __construct(
        private RiskFines $fines,
        private TaxLiabilityEvents $events,
        private OutstandingTax $owed,
        private ReadableBooks $books,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $given  the decision, as {@see RiskFines::decide()} takes it
     * @param  array{company_id?: ?int, jurisdiction_id: int, authority_id?: ?int, tax: string, period_from: string, period_to: string}|null  $tax  the tax it is a fine on
     * @param  int|null  $penalty  or the penalty that is on the register of a tax already
     * @return array{0: ?LegalRiskFine, 1: list<string>}
     */
    public function decide(LegalRisk $risk, array $given, ?array $tax, ?int $penalty, User $by): array
    {
        $now = $this->fines->standing($risk);

        return match (true) {
            // Where it is owed was settled by the decision before, and a later one follows it there.
            $now?->on_tax_register === true => $this->fines->decide($risk, $given, $by, fn (LegalRiskFine $row): array => $this->move($now, $row, $by)),
            $now !== null && ($tax !== null || $penalty !== null) => [null, ['put_it_on_its_tax_first']],
            $penalty !== null => $this->onAPenalty($risk, $given, $penalty, $by),
            $tax !== null => $this->fines->decide($risk, $given, $by, fn (LegalRiskFine $row): array => $this->put($row, $tax, LegalTaxLiabilityEvent::PENALTY, (string) $row->amount, $by)),
            default => $this->fines->decide($risk, $given, $by),
        };
    }

    /**
     * A fine that stands on a risk turns out to be on a tax: it moves to the register of that tax.
     *
     * @param  array{company_id?: ?int, jurisdiction_id: int, authority_id?: ?int, tax: string, period_from: string, period_to: string}|null  $tax
     * @return array{0: ?LegalRiskFine, 1: list<string>}
     */
    public function carry(LegalRisk $risk, ?array $tax, ?int $penalty, User $by): array
    {
        return DB::transaction(function () use ($risk, $tax, $penalty, $by): array {
            LegalRisk::query()->whereKey($risk->id)->lockForUpdate()->first(['id']);
            $fine = $this->fines->standing($risk);
            $problems = match (true) {
                $fine === null => ['no_fine_stands'],
                $fine->on_tax_register => ['it_is_on_its_tax_already'],
                $this->fines->waiting($risk) !== null => ['a_change_of_the_fine_is_waiting'],
                FinePayments::of($fine)->isNotEmpty() => ['it_was_paid_as_a_cost'],
                default => [],
            };

            if ($fine === null || $problems !== []) {
                return [null, $problems];
            }

            [$event, $problems] = $penalty === null
                ? $this->put($fine, (array) $tax, LegalTaxLiabilityEvent::PENALTY, (string) $fine->amount, $by)
                : $this->penalty((int) $risk->legal_entity_id, $penalty);

            if ($event !== null && ($event->currency_code !== $fine->currency || ! BigDecimal::of((string) $event->amount)->isEqualTo((string) $fine->amount))) {
                return [null, ['the_penalty_is_of_another_amount']];
            }

            if ($event === null) {
                return [null, $problems];
            }

            $fine->forceFill(['on_tax_register' => true, 'legal_tax_liability_event_id' => (int) $event->id])->save();
            $this->audit->log(RiskRegister::FINE_ON_ITS_TAX, $risk, [], [
                'legal_entity_id' => (int) $risk->legal_entity_id,
                'legal_risk_fine_id' => (int) $fine->id,
                'legal_tax_liability_event_id' => (int) $event->id,
                'tax' => (string) $event->tax_domain,
            ], $by);

            return [$fine, []];
        });
    }

    /**
     * The penalties on the registers of taxes that no risk names yet, of the companies this reader holds.
     *
     * @return Collection<int, LegalTaxLiabilityEvent>
     */
    public function loose(LegalEntity $entity): Collection
    {
        return $this->books->opened(null, static fn (): Collection => LegalTaxLiabilityEvent::query()->standing()
            ->where('legal_entity_id', $entity->id)->where('kind', LegalTaxLiabilityEvent::PENALTY)->whereNull('take_back_approval_id')
            ->whereNotIn('id', LegalRiskFine::query()->where('legal_entity_id', $entity->id)->whereNotNull('legal_tax_liability_event_id')->select('legal_tax_liability_event_id'))
            ->orderByDesc('happened_on')->orderByDesc('id')->limit(50)->get());
    }

    /**
     * The event by which a fine on a tax is on the register, for whoever reaches the books it is in. A
     * decision that changed no amount has none of its own, and the one before it is named.
     */
    public function eventOf(LegalRiskFine $fine): ?LegalTaxLiabilityEvent
    {
        for ($row = $fine; $row !== null; $row = $row->replaces) {
            if ($row->legal_tax_liability_event_id !== null) {
                return $this->books->opened(null, static fn (): ?LegalTaxLiabilityEvent => LegalTaxLiabilityEvent::query()->find($row->legal_tax_liability_event_id));
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: ?LegalRiskFine, 1: list<string>}
     */
    private function onAPenalty(LegalRisk $risk, array $given, int $penalty, User $by): array
    {
        [$event, $problems] = $this->penalty((int) $risk->legal_entity_id, $penalty);

        if ($event === null) {
            return [null, $problems];
        }

        // What it comes to and when it was decided are on the register already, and are not typed again.
        return $this->fines->decide($risk, [
            ...$given,
            'amount' => (string) $event->amount,
            'currency' => (string) $event->currency_code,
            'decided_on' => $event->happened_on->toDateString(),
            'due_on' => $event->due_on?->toDateString(),
            'reference' => $event->reference ?? ($given['reference'] ?? null),
            'document_id' => $event->document_id ?? ($given['document_id'] ?? null),
            'correspondence_id' => $event->correspondence_id ?? ($given['correspondence_id'] ?? null),
        ], $by, static fn (): array => [$event, []]);
    }

    /** @return array{0: ?LegalTaxLiabilityEvent, 1: list<string>} a penalty that counts and that no risk names */
    private function penalty(int $entityId, int $id): array
    {
        $entity = LegalEntity::query()->findOrFail($entityId);
        $event = $this->loose($entity)->firstWhere('id', $id);

        return $event === null ? [null, ['unknown:legal_tax_liability_event_id']] : [$event, []];
    }

    /**
     * What a later decision adds to the tax, or takes off it.
     *
     * What was paid already is not there to be taken off. As much is taken off as is left, and the rest is
     * claimed back on the register of the tax. Where nothing is left there is no event, and the lower
     * amount waits for a second person here.
     *
     * @return array{0: ?LegalTaxLiabilityEvent, 1: list<string>}
     */
    private function move(LegalRiskFine $now, LegalRiskFine $row, User $by): array
    {
        $first = $this->eventOf($now);
        $change = BigDecimal::of((string) $row->amount)->minus((string) $now->amount);

        if ($first === null) {
            return [null, ['not_these_books']];
        }

        if ($row->currency !== $now->currency) {
            return [null, ['a_fine_on_a_tax_keeps_its_currency']];
        }

        if ($change->isZero()) {
            return [null, []];
        }

        $tax = [
            'company_id' => $first->book()->companyId,
            'jurisdiction_id' => (int) $first->jurisdiction_id,
            'authority_id' => $first->authority_id === null ? null : (int) $first->authority_id,
            'tax' => (string) $first->tax_domain,
            'period_from' => $first->period_from->toDateString(),
            'period_to' => $first->period_to->toDateString(),
        ];

        if ($change->isPositive()) {
            return $this->put($row, $tax, LegalTaxLiabilityEvent::PENALTY, (string) $change, $by);
        }

        [$event, $problems] = $this->put($row, $tax, LegalTaxLiabilityEvent::CANCELLED, (string) $change->abs(), $by);

        if ($problems !== ['more_than_is_owed']) {
            return [$event, $problems];
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($row->legal_entity_id);
        $left = $this->owed->left($entity, $first->book(), $tax['jurisdiction_id'], $tax['tax'], $tax['period_from'], $tax['period_to'], $by)->money();

        if ($left === null || $left->currency !== $row->currency || ! $left->isPositive()) {
            return [null, []];
        }

        [$event, $problems] = $this->put($row, $tax, LegalTaxLiabilityEvent::CANCELLED, $left->toDecimalString(), $by);

        return $problems === ['more_than_is_owed'] ? [null, []] : [$event, $problems];
    }

    /**
     * @param  array<string, mixed>  $tax
     * @return array{0: ?LegalTaxLiabilityEvent, 1: list<string>}
     */
    private function put(LegalRiskFine $row, array $tax, string $kind, string $amount, User $by): array
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($row->legal_entity_id);

        return $this->events->record($entity, [
            'company_id' => isset($tax['company_id']) ? (int) $tax['company_id'] : null,
            'jurisdiction_id' => (int) $tax['jurisdiction_id'],
            'authority_id' => $tax['authority_id'] ?? null,
            'tax' => (string) $tax['tax'],
            'period_from' => (string) $tax['period_from'],
            'period_to' => (string) $tax['period_to'],
            'kind' => $kind,
            'amount' => $amount,
            'currency' => (string) $row->currency,
            'happened_on' => $row->decided_on->toDateString(),
            'due_on' => $row->due_on?->toDateString(),
            'reference' => $row->reference,
            'reason' => (string) $row->reason,
            'document_id' => $row->document_id === null ? null : (int) $row->document_id,
            'correspondence_id' => $row->correspondence_id === null ? null : (int) $row->correspondence_id,
        ], $by, $row);
    }
}
