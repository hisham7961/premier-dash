<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\FactField;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\LegalDividendPayment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was paid of a dividend, written down by a person once it was paid.
 *
 * Nothing here pays, and nothing outside this database could notice that it was called. A payment names
 * one owner of the day the dividend goes by, and no more than that owner still has to come. One written
 * down wrongly is taken back with a reason and written again.
 */
final readonly class DividendPayments
{
    public const RECORDED = 'legal.governance.dividend_paid';

    public const WITHDRAWN = 'legal.governance.dividend_payment_withdrawn';

    private const LONGEST_REFERENCE = 160;

    public function __construct(private EntityClock $clock = new EntityClock) {}

    /**
     * @param  array<string, mixed>  $input  holding_id, paid_on, amount, tax_withheld, reference, evidence_document_id
     * @return array{0: ?LegalDividendPayment, 1: list<string>}
     */
    public function record(LegalGovernanceAct $act, LegalEntity $entity, array $input, User $by): array
    {
        return DB::transaction(function () use ($act, $entity, $input, $by): array {
            // Two people writing down payments of one dividend are judged one after the other, each on what
            // is then left.
            $act = LegalGovernanceAct::query()->whereKey($act->id)->lockForUpdate()->firstOrFail();
            $split = DividendSplit::of($act, $this->clock->today($entity)->toDateString());
            $problem = match (true) {
                $split === null => 'that_decision_declares_no_dividend:act',
                $act->record_state !== LegalGovernanceAct::RECORDED || $act->superseded_by_act_id !== null => 'act_is_not_recorded:act',
                default => null,
            };

            if ($problem !== null || $split === null) {
                return [null, [$problem ?? 'that_decision_declares_no_dividend:act']];
            }

            $currency = $split->total->currency;
            $paidOn = is_string($input['paid_on'] ?? null) ? trim($input['paid_on']) : '';
            $reference = is_string($input['reference'] ?? null) ? trim($input['reference']) : '';
            $paper = is_numeric($input['evidence_document_id'] ?? null) ? (int) $input['evidence_document_id'] : null;
            $said = static fn (string $field): bool => ($input[$field] ?? null) !== null && $input[$field] !== '';
            [$owner, $whose] = self::ownerIn($split, $act, $input['holding_id'] ?? null);

            $problems = array_values(array_filter([
                $whose,
                match (true) {
                    $paidOn === '' => 'missing:paid_on',
                    ! Statement::isDate($paidOn) => 'not_a_date:paid_on',
                    $this->clock->isYetToCome($entity, $paidOn) => 'not_yet:paid_on',
                    $act->decided_on !== null && $paidOn < $act->decided_on->toDateString() => 'before_it_was_decided:paid_on',
                    default => null,
                },
                $said('amount') ? self::aboutAnAmount('amount', $input['amount'], $currency, isSomething: true) : 'missing:amount',
                $said('tax_withheld') ? self::aboutAnAmount('tax_withheld', $input['tax_withheld'], $currency, isSomething: false) : null,
                match (true) {
                    $reference === '' => 'missing:reference',
                    mb_strlen($reference) > self::LONGEST_REFERENCE => 'too_long:reference',
                    default => null,
                },
                $paper !== null && ! LegalDocument::query()->where('legal_entity_id', $entity->id)->whereKey($paper)->exists() ? 'unknown:evidence_document_id' : null,
            ]));

            if ($problems !== [] || $owner === null) {
                return [null, $problems];
            }

            $amount = Money::of((string) FactField::decimal($input['amount']), $currency);
            $tax = $said('tax_withheld') ? Money::of((string) FactField::decimal($input['tax_withheld']), $currency) : null;
            $made = Dividend::paymentsOf($act)->whereNull('withdrawn_at')->where('currency', $currency);
            // A payment made on a row that was corrected since is the owner's all the same.
            $theirs = $made->filter(static fn (LegalDividendPayment $one): bool => $one->holding !== null
                && (int) DividendSplit::asItIsNow($one->holding)->id === (int) $owner['holding']->id);
            $isThere = $theirs->contains(static fn (LegalDividendPayment $one): bool => $one->paid_on->toDateString() === $paidOn
                && Money::of((string) $one->amount, $currency)->compareTo($amount) === 0
                && mb_strtolower(trim((string) $one->reference)) === mb_strtolower($reference));

            if ($isThere) {
                return [null, ['already_recorded:reference']];
            }

            $paying = $tax === null ? $amount : $amount->plus($tax);
            $isMoreThan = static fn (Money $asked, Collection $paid): bool => $paying->compareTo($asked->minus(Dividend::settled($currency, $paid))) > 0;
            $problem = match (true) {
                $owner['due'] !== null && $isMoreThan($owner['due'], $theirs) => 'more_than_is_left:amount',
                // Where nobody was given a part, the whole is still the most that can have been paid.
                $isMoreThan($split->total, $made) => 'more_than_was_declared:amount',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            /** @var LegalDividendPayment $payment */
            $payment = LegalDividendPayment::query()->create([
                'legal_entity_id' => $entity->id,
                'legal_governance_act_id' => $act->id,
                'legal_entity_fact_id' => $owner['holding']->id,
                'paid_on' => $paidOn,
                'amount' => $amount->toDecimalString(),
                'tax_withheld' => $tax?->toDecimalString(),
                'currency' => $currency,
                'reference' => $reference,
                'evidence_document_id' => $paper,
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            return [$payment->refresh(), []];
        });
    }

    /**
     * It was written down wrongly. The row stays, with the reason, and what it paid is open again.
     *
     * @return array{0: ?LegalDividendPayment, 1: list<string>}
     */
    public function withdraw(LegalDividendPayment $payment, ?string $reason, User $by): array
    {
        return DB::transaction(static function () use ($payment, $reason, $by): array {
            $held = LegalDividendPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($held->withdrawn_at !== null) {
                return [null, ['already_withdrawn:reason']];
            }

            if ($reason === null || trim($reason) === '') {
                return [null, ['missing:reason']];
            }

            $held->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'withdrawal_reason' => trim($reason)])->save();

            return [$held->refresh(), []];
        });
    }

    /**
     * The owner a payment names, among those of the day the dividend goes by.
     *
     * @return array{0: array{holding: LegalEntityFact, percentage: ?string, due: ?Money}|null, 1: ?string}
     */
    private static function ownerIn(DividendSplit $split, LegalGovernanceAct $act, mixed $holding): array
    {
        if (! is_numeric($holding)) {
            return [null, 'missing:holding_id'];
        }

        foreach ($split->owners as $owner) {
            if ((int) $owner['holding']->id === (int) $holding) {
                return [$owner, null];
            }
        }

        $isTheirs = LegalEntityFact::query()->where('legal_entity_id', $act->legal_entity_id)->whereKey((int) $holding)->exists();

        return [null, $isTheirs ? 'not_an_owner_that_day:holding_id' : 'unknown:holding_id'];
    }

    private static function aboutAnAmount(string $field, mixed $given, string $currency, bool $isSomething): ?string
    {
        $problem = FactField::problemOfType(FactField::AMOUNT, $given);
        $amount = FactField::decimal($given);

        return match (true) {
            $problem !== null => $problem.':'.$field,
            $amount === null || ($isSomething && $amount->isZero()) => 'not_an_amount:'.$field,
            $amount->isGreaterThanOrEqualTo(Money::TOO_LARGE) => 'out_of_range:'.$field,
            $amount->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for($currency) => 'too_precise:'.$field,
            default => null,
        };
    }
}
