<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Governance\Dividend;
use App\Domain\Money\Money;
use App\Models\LegalDividendPayment;
use App\Models\User;

/**
 * What a declared dividend comes to for each owner, as one reader is shown it.
 *
 * Every part of it names somebody and what they hold, so it is asked for only where the reader may read
 * the decision itself. {@see EntityActs::isMasked()} decides that.
 *
 * @phpstan-import-type Owner from Dividend
 */
final readonly class DividendInWords
{
    private function __construct(private EntityRecords $records) {}

    public static function for(?User $reader): self
    {
        return new self(EntityRecords::for($reader));
    }

    /**
     * @param  array<string, mixed>|null  $dividend  as `Dividend::of()` answers it
     * @return array<string, mixed>|null
     */
    public function told(?array $dividend): ?array
    {
        if ($dividend === null) {
            return null;
        }

        return [
            'state' => $dividend['state'],
            'total' => Metric::ok($dividend['total']),
            'record_day' => $dividend['day'],
            'record_day_is' => $dividend['chosen'],
            'payable_on' => $dividend['payable_on'],
            'because' => $dividend['because'] === null ? null : self::said('because', $dividend['because'], ['share' => (string) $dividend['unknown']]),
            'notes' => array_map(static fn (string $note): array => self::said('notes', $note), $dividend['notes']),
            'owners' => array_map($this->owner(...), $dividend['owners']),
            'totals' => $dividend['totals'],
            // Made to somebody who was not an owner of that day, or in another currency.
            'others' => array_map($this->payment(...), $dividend['others']),
            'taken_back' => array_map($this->payment(...), $dividend['taken_back']),
        ];
    }

    /** @return array<string, mixed> */
    public function payment(LegalDividendPayment $payment): array
    {
        $money = static fn (string $amount): Metric => Metric::ok(Money::of($amount, (string) $payment->currency));

        return [
            'id' => (int) $payment->id,
            'legal_governance_act_id' => (int) $payment->legal_governance_act_id,
            'holding_id' => (int) $payment->legal_entity_fact_id,
            'to' => $payment->holding?->value['name'] ?? null,
            'paid_on' => $payment->paid_on->toDateString(),
            'amount' => $money((string) $payment->amount),
            'tax_withheld' => $payment->tax_withheld !== null ? $money((string) $payment->tax_withheld) : Metric::missing(
                Unavailable::NOBODY_RECORDED_IT,
                'Whoever wrote this down did not say how much tax was held back.',
                'لم يذكر من دوّن هذه الدفعة مقدار الضريبة المستقطعة.',
            ),
            'reference' => $payment->reference,
            'evidence' => $this->records->paper($payment->evidenceDocument),
            'recorded_by' => $payment->recordedBy?->name,
            'recorded_at' => $payment->recorded_at?->toIso8601String(),
            'withdrawn_at' => $payment->withdrawn_at?->toIso8601String(),
            'withdrawal_reason' => $payment->withdrawal_reason,
        ];
    }

    /**
     * @param  Owner  $owner
     * @return array<string, mixed>
     */
    private function owner(array $owner): array
    {
        return [
            ...$owner,
            'holding' => $this->records->fact($owner['holding']),
            'payments' => array_map($this->payment(...), $owner['payments']),
        ];
    }

    /**
     * @param  array<string, string>  $with
     * @return array{key: string, text: string, text_ar: string}
     */
    private static function said(string $group, string $key, array $with = []): array
    {
        $in = static fn (string $language): string => (string) __('legal_governance.dividend.'.$group.'.'.$key, $with, $language);

        return ['key' => $key, 'text' => $in('en'), 'text_ar' => $in('ar')];
    }
}
