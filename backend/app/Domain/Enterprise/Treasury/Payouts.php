<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Reconcile\AtTheBank;
use App\Domain\Intelligence\Economics\BankRecord;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\Economics\Settled;
use App\Domain\Intelligence\Economics\Settlement;
use App\Domain\Money\Money;
use App\Models\FabricCase;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The payouts of some days and every older one that has not come yet, each held against the movements it is tied to and
 * the case that hangs on it. Whether one is late or only on its way is what the cases concluded; nothing is concluded here.
 */
final class Payouts
{
    /** More than this in one question is a report and not a page. */
    public const MOST = 5_000;

    /** What a payer takes off, by the column it tells it in, and with what sign it goes off the taking. */
    private const KEPT = ['fees' => 1, 'refunds' => 1, 'held_back' => 1, 'released' => -1, 'other' => -1];

    /**
     * @param  non-empty-list<int>  $companies  those in scope
     * @param  bool  $isOfCarriers  only what carriers hand over, or only the others; null is all
     * @return list<Payout>
     */
    public function of(array $companies, string $from, string $to, ?bool $isOfCarriers = null): array
    {
        $rows = DB::select(<<<'SQL'
            select p.id, p.legal_entity_id, p.connect_source_id, p.key, p.state, p.on_day, p.expected_on, p.arrived_on, p.amount, p.currency, p.gross, p.fees, p.refunds, p.held_back, p.released, p.other, p.reference, s.name as payer,
                x.id as case_id, x.state as case_state, x.reason as case_reason, x.due_on as case_due,
                exists (select 1 from fabric_ties t where t.legal_entity_id = p.legal_entity_id and t.from_kind = 'payout' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'movement' and t.state = 'proposed' and t.valid_to is null) as is_proposed
            from fabric_payouts p join connect_sources s on s.id = p.connect_source_id
            left join fabric_cases x on x.legal_entity_id = p.legal_entity_id and x.kind = 'payout_bank' and x.about_kind = 'payout' and x.connect_source_id = p.connect_source_id and x.about_key = p.key and x.currency = p.currency
            where p.legal_entity_id = any(?::bigint[]) and p.gone_at is null and (p.on_day between ? and ? or (x.state in ('open', 'reopened', 'explained') and p.on_day < ?))
                and (?::boolean is null or (s.kind = 'carrier') = ?::boolean)
            order by p.on_day desc, p.id desc limit ?
            SQL, ['{'.implode(',', $companies).'}', $from, $to, $from, $isOfCarriers, $isOfCarriers, self::MOST]);
        $came = $this->atTheBank($companies, $rows);

        return array_map(static fn (stdClass $one): Payout => self::one($one, $came[(int) $one->id] ?? []), $rows);
    }

    /**
     * The payers of whose payouts of these days a payment stands with one of these sources, as where a shop tells the
     * payments and the payment company behind it the payouts.
     *
     * @param  list<int>  $sources
     * @return list<int>
     */
    public function whosePaymentsAreOf(int $company, array $sources, string $from, string $to): array
    {
        return $sources === [] ? [] : array_map(static fn (object $one): int => (int) $one->id, DB::select(<<<'SQL'
            select distinct p.connect_source_id as id from fabric_payouts p
            join fabric_ties x on x.legal_entity_id = p.legal_entity_id and x.to_kind = 'payout' and x.to_origin = 'source:' || p.connect_source_id and x.to_key = p.key and x.from_kind = 'charge' and x.from_origin = any(?::text[]) and x.state = 'tied' and x.valid_to is null
            where p.legal_entity_id = ? and p.gone_at is null and p.on_day between ? and ?
            SQL, ['{'.implode(',', array_map(static fn (int $one): string => 'source:'.$one, $sources)).'}', $company, $from, $to]));
    }

    /** @param  list<BankRecord>  $came */
    private static function one(stdClass $row, array $came): Payout
    {
        $settled = self::settled($row, $came);

        return new Payout(
            (int) $row->id, (int) $row->legal_entity_id, (int) $row->connect_source_id, (string) $row->payer, (string) $row->key, (string) $row->state, (string) $row->on_day,
            $row->case_due ?? $row->expected_on ?? $row->arrived_on, $row->reference, $settled, $row->case_id === null ? null : (int) $row->case_id, $row->case_reason, self::state($row, $settled),
        );
    }

    /**
     * 300 taken less 6 is 294 to be expected. Where the payer does not say what it took, what it says it paid out is all there is.
     *
     * @param  list<BankRecord>  $came
     */
    private static function settled(stdClass $row, array $came): Settled
    {
        $money = static fn (string $amount): Money => Money::fromDatabase($amount, $row->currency);
        $told = $row->amount === null ? null : $money($row->amount);

        if ($row->gross === null || $row->fees === null) {
            return Settlement::of($told === null ? Metric::unavailable('no_source_tells_it') : Metric::ok($told), [], $told, $came);
        }

        $kept = [];

        foreach (self::KEPT as $part => $sign) {
            if ($row->{$part} !== null) {
                $kept[] = Part::known($part, (string) __('enterprise_treasury.kept.'.$part, [], 'en'), (string) __('enterprise_treasury.kept.'.$part, [], 'ar'), $sign > 0 ? $money($row->{$part}) : $money($row->{$part})->negated());
            }
        }

        return Settlement::of(Metric::ok($money($row->gross)), $kept, $told, $came);
    }

    private static function state(stdClass $row, Settled $settled): string
    {
        $isOpen = in_array($row->case_state, [FabricCase::OPEN, FabricCase::REOPENED], true);

        return match (true) {
            $row->state === 'cancelled' => Payout::CANCELLED,
            $row->state === 'failed' => Payout::FAILED,
            $row->case_state === FabricCase::ACCEPTED => Payout::LET_STAND,
            $settled->state === Settled::VERIFIED, $settled->link !== null && $row->case_state === FabricCase::SETTLED => Payout::ARRIVED,
            // Less came, and what is missing is known to be the fee of the bank, or a part that is still on its way.
            $settled->link !== null && $row->case_state === FabricCase::EXPLAINED => $row->case_reason === 'split' ? Payout::ON_ITS_WAY : Payout::ARRIVED,
            $settled->state === Settled::SHORT => Payout::SHORT,
            $settled->state === Settled::OVER => Payout::OVER,
            $settled->link !== null => Payout::NOT_KNOWN,
            $row->state === 'held' => Payout::HELD,
            $isOpen && (bool) $row->is_proposed => Payout::TO_CONFIRM,
            $isOpen && $row->case_reason === 'not_enough_evidence' => Payout::NOT_KNOWN,
            $isOpen => Payout::LATE,
            default => Payout::ON_ITS_WAY,
        };
    }

    /**
     * What the bank booked and did not take back, by payout.
     *
     * @param  non-empty-list<int>  $companies
     * @param  list<stdClass>  $payouts
     * @return array<int, list<BankRecord>>
     */
    private function atTheBank(array $companies, array $payouts): array
    {
        $found = [];

        foreach ($payouts === [] ? [] : DB::select(<<<'SQL'
            select p.id, t.amount, t.currency, t.to_day, coalesce(t.rule, 'person') as link from fabric_payouts p
            join fabric_ties t on t.legal_entity_id = p.legal_entity_id and t.from_kind = 'payout' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'movement' and t.state = 'tied' and t.valid_to is null
            where p.id = any(?::bigint[]) and p.legal_entity_id = any(?::bigint[]) and t.amount is not null and t.currency is not null and
            SQL.' '.AtTheBank::hasArrived('t').' order by t.to_day, t.id', ['{'.implode(',', array_map(static fn (stdClass $one): int => (int) $one->id, $payouts)).'}', '{'.implode(',', $companies).'}']) as $one) {
            $found[(int) $one->id][] = new BankRecord(Money::fromDatabase($one->amount, $one->currency), (string) $one->to_day, (string) $one->link);
        }

        return $found;
    }
}
