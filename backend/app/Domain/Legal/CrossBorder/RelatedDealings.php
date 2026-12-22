<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Money\Money;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\Payment as MirroredPayment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a legal entity's books hold with the parties it is related to: documents and payments, in
 * one shape, each beside the party the register named on its own day.
 */
final class RelatedDealings
{
    /** What we invoiced, what we were invoiced, what came in and what went out. */
    public const SOLD = 'sold';

    public const BOUGHT = 'bought';

    public const RECEIVED = 'received';

    public const PAID = 'paid';

    /** @var list<string> */
    public const FLOWS = [self::SOLD, self::BOUGHT, self::RECEIVED, self::PAID];

    public const POSTED = 'posted';

    public const DRAFT = 'draft';

    public const CANCELLED = 'cancelled';

    /**
     * One page of a period's transactions with related parties, newest first.
     *
     * @param  list<int>  $companies  the entity's companies this reader may open
     * @return LengthAwarePaginator<int, object>
     */
    public function page(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, ?int $party, ?string $flow, int $perPage): LengthAwarePaginator
    {
        return self::rows((int) $entity->id, $companies, $from, $to, $party)
            ->where('state', self::POSTED)
            ->when($flow !== null, static fn (Builder $q) => $q->where('flow', $flow))
            ->orderByDesc('on_day')->orderByDesc('what')->orderByDesc('id')
            ->paginate($perPage);
    }

    /** What one of those rows was for, in its own currency. */
    public static function amountOf(object $row): Money
    {
        return Money::fromDatabase($row->total, (string) $row->currency_code);
    }

    /**
     * What a period came to with each party, by what kind of movement and currency.
     *
     * A party is one contact of one Odoo account, so nothing here is added across accounts. A
     * credit note takes away from what was invoiced.
     *
     * @param  list<int>  $companies
     * @return array<int, list<array{flow: string, currency: string, count: int, amount: Money}>>
     */
    public function totals(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $totals = [];

        foreach (self::rows((int) $entity->id, $companies, $from, $to)
            ->where('state', self::POSTED)
            ->groupBy('party_id', 'flow', 'currency_code')
            ->orderBy('party_id')->orderBy('currency_code')
            ->selectRaw('party_id, flow, currency_code, count(*) as documents, sum(CASE WHEN reverses THEN -total ELSE total END) as amount')
            ->get() as $row) {
            $totals[(int) $row->party_id][] = [
                'flow' => (string) $row->flow,
                'currency' => (string) $row->currency_code,
                'count' => (int) $row->documents,
                'amount' => Money::fromDatabase($row->amount, (string) $row->currency_code),
            ];
        }

        return $totals;
    }

    /**
     * Every row there is, in any state, with the party the register named on its day.
     *
     * @param  list<int>  $companies
     */
    public static function rows(int $entityId, array $companies, CarbonImmutable $from, CarbonImmutable $to, ?int $party = null, ?int $otherEntity = null): Builder
    {
        $period = [$from->toDateString(), $to->toDateString()];
        $day = 'coalesce(moved.invoice_date, moved.date)';
        $quoted = static fn (array $words): string => "'".implode("', '", $words)."'";

        [$named, $binds] = NamedCounterparty::id(
            'moved.odoo_connection_id', 'coalesce(moved.commercial_partner_odoo_id, moved.partner_odoo_id)', $day,
            $entityId, $party, $otherEntity,
        );

        $documents = DB::table('invoices as moved')
            ->whereIn('moved.company_id', $companies)
            ->whereNull('moved.removed_at')
            ->whereIn('moved.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->whereBetween(DB::raw($day), $period)
            ->selectRaw("'document' as what, moved.id, moved.name, moved.ref as reference, {$day} as on_day")
            ->selectRaw("CASE WHEN moved.move_type IN ({$quoted(Invoice::CUSTOMER_TYPES)}) THEN 'sold' ELSE 'bought' END as flow")
            ->selectRaw("moved.move_type IN ('out_refund', 'in_refund') as reverses")
            ->selectRaw("CASE moved.state WHEN 'posted' THEN 'posted' WHEN 'cancel' THEN 'cancelled' ELSE 'draft' END as state")
            ->selectRaw('moved.company_id, moved.odoo_connection_id, moved.currency_code')
            ->selectRaw('moved.amount_total as total, moved.amount_untaxed as untaxed')
            ->selectRaw("{$named} as party_id", $binds);

        [$named, $binds] = NamedCounterparty::id(
            'moved.odoo_connection_id', 'coalesce(contact.commercial_partner_odoo_id, moved.partner_odoo_id)', 'moved.date',
            $entityId, $party, $otherEntity,
        );

        $payments = DB::table('payments as moved')
            ->leftJoin('partners as contact', 'contact.id', '=', 'moved.partner_id')
            ->whereIn('moved.company_id', $companies)
            ->whereNull('moved.removed_at')
            // Money between a company's own accounts is with nobody.
            ->whereRaw('moved.is_internal_transfer IS NOT TRUE')
            ->whereBetween('moved.date', $period)
            ->selectRaw("'payment' as what, moved.id, moved.name, moved.memo as reference, moved.date as on_day")
            ->selectRaw("CASE moved.payment_type WHEN 'inbound' THEN 'received' ELSE 'paid' END as flow, false as reverses")
            ->selectRaw("CASE WHEN moved.state IN ({$quoted(MirroredPayment::SETTLED_STATES)}) THEN 'posted'
                WHEN moved.state IN ('canceled', 'cancelled', 'cancel', 'rejected') THEN 'cancelled' ELSE 'draft' END as state")
            ->selectRaw('moved.company_id, moved.odoo_connection_id, moved.currency_code')
            ->selectRaw('moved.amount as total, NULL::numeric as untaxed')
            ->selectRaw("{$named} as party_id", $binds);

        return DB::query()->fromSub($documents->unionAll($payments), 'dealing')->whereNotNull('party_id');
    }
}
