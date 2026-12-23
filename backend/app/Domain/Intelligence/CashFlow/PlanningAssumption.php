<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Models\CashFlowAssumption;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * One cash event somebody expects, with the two names that are its whole evidence.
 *
 * V3 §35 asks for the assumptions to be exposed, and a figure is not exposed by being added to a
 * total. Every field a person entered is published, together with who entered it, who decided on
 * it and when — because the only reason to believe this money is coming is that those people say
 * so, and a reader deciding how much weight to put on it needs to know which people.
 */
final class PlanningAssumption implements JsonSerializable
{
    private function __construct(
        public readonly int $id,
        public readonly int $companyId,
        public readonly string $direction,
        public readonly string $label,
        public readonly string $amount,
        public readonly string $currency,
        public readonly CarbonImmutable $expectedOn,
        public readonly string $status,
        public readonly ?string $note,
        public readonly ?string $enteredBy,
        public readonly ?CarbonImmutable $enteredAt,
        public readonly ?string $decidedBy,
        public readonly ?CarbonImmutable $decidedAt,
        public readonly ?string $paysFor = null,
    ) {}

    /** @param  bool  $mayNameTaxes  whether the reader may know which tax a plan pays */
    public static function fromRow(object $row, bool $mayNameTaxes = false): self
    {
        return new self(
            id: (int) $row->id,
            companyId: (int) $row->company_id,
            direction: (string) $row->direction,
            label: (string) $row->label,
            amount: (string) $row->amount,
            currency: (string) $row->currency,
            expectedOn: CarbonImmutable::parse((string) $row->expected_on)->startOfDay(),
            status: (string) $row->status,
            note: $row->note === null ? null : (string) $row->note,
            enteredBy: isset($row->entered_by_name) && $row->entered_by_name !== null
                ? (string) $row->entered_by_name
                : null,
            enteredAt: $row->created_at === null
                ? null
                : CarbonImmutable::parse((string) $row->created_at),
            decidedBy: isset($row->decided_by_name) && $row->decided_by_name !== null
                ? (string) $row->decided_by_name
                : null,
            decidedAt: $row->decided_at === null
                ? null
                : CarbonImmutable::parse((string) $row->decided_at),
            paysFor: $mayNameTaxes && $row->pays_for !== null ? (string) $row->pays_for : null,
        );
    }

    /** Whether this plan is in the statement's assumed chain, as opposed to merely recorded here. */
    public function counted(): bool
    {
        return $this->status === CashFlowAssumption::APPROVED;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->companyId,
            'direction' => $this->direction,
            'label' => $this->label,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'expected_on' => $this->expectedOn->toDateString(),
            'status' => $this->status,
            'counted_in_the_statement' => $this->counted(),
            'note' => $this->note,
            // The tax it pays, named as the statement names it: company, place, tax and period.
            'pays_for' => $this->paysFor,
            'entered_by' => $this->enteredBy,
            'entered_at' => $this->enteredAt?->toIso8601String(),
            'decided_by' => $this->decidedBy,
            'decided_at' => $this->decidedAt?->toIso8601String(),
        ];
    }
}
