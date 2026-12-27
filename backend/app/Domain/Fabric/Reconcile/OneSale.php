<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricAdClaim;
use App\Models\FabricTie;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one answer to how much was sold: the order, its invoice, its payment, its payout and what is claimed for it are one
 * sale. Its amount is that of the order that is counted for it; every other word stands beside it and says what it is.
 *
 * Only what is tied is in it. A tie that is only proposed is not.
 */
final class OneSale
{
    /** Inside the company. Null where it has no such order, or only as a test. */
    public static function of(int $company, Reference $order): ?Sale
    {
        $same = SameSale::of($company, $order);
        $orders = self::orders($company, $same);
        $same = array_values(array_filter($same, static fn (Reference $one): bool => isset($orders[self::ref($one)])));

        if ($same === []) {
            return null;
        }

        $counted = $orders[self::ref($same[0])];
        $invoices = self::invoices($company, $same, $orders);
        $charges = self::to($company, 'charge', [...$same, ...array_keys($invoices)]);
        [$paid, $back, $hasOwn] = self::paid($company, $charges, $invoices);

        return new Sale($company, $same[0], array_slice($same, 1), $counted->day, self::word(Word::TOLD, [[$counted->currency, $counted->total]], [$same[0]]),
            self::word(Word::TOLD, array_values(array_map(static fn (array $one): array => [$one['currency'], $one['amount']], $invoices)), array_map(self::reference(...), array_keys($invoices))),
            $paid, $back, self::paidOut($company, $same, $hasOwn ? $charges : collect()), self::claimed($company, $counted));
    }

    /**
     * @param  list<Reference>  $same
     * @return array<string, object{day: string, total: string, currency: string, name: ?string, company_id: ?int, connection: ?int, campaign: ?string}>
     */
    private static function orders(int $company, array $same): array
    {
        $found = [];

        foreach ($same as $one) {
            $row = $one->source() !== null
                ? DB::table('fabric_orders')->where('legal_entity_id', $company)->where('connect_source_id', $one->source())->where('key', $one->key)->whereNull('gone_at')->whereRaw('is_test is not true')->selectRaw('on_day::text as day, total, currency, number as name, null::bigint as company_id, null::bigint as connection, came_campaign as campaign')->first()
                : DB::table('sales_orders')->where('odoo_connection_id', (int) substr($one->origin, 5))->where('odoo_id', (int) $one->key)->whereIn('company_id', CompanyAuthority::companiesBehind($company))->whereNull('removed_at')->selectRaw('date_order::date::text as day, amount_total as total, currency_code as currency, name, company_id, odoo_connection_id as connection, null as campaign')->first();

            if ($row !== null) {
                $found[self::ref($one)] = $row;
            }
        }

        return $found;
    }

    /**
     * Each invoice once, however many of the orders that are this sale it is tied to. An order of the mirror has those
     * that name it, as its own page says.
     *
     * @param  list<Reference>  $same
     * @param  array<string, object>  $orders
     * @return array<string, array{amount: ?string, currency: ?string, books: ?object}>
     */
    private static function invoices(int $company, array $same, array $orders): array
    {
        $found = [];

        foreach (self::to($company, 'invoice', $same) as $tie) {
            $found[self::ref($tie->to())] ??= ['amount' => $tie->amount, 'currency' => $tie->currency, 'books' => null];
        }

        foreach ($orders as $order) {
            if ($order->connection === null) {
                continue;
            }

            $named = DB::table('invoices')->where('odoo_connection_id', $order->connection)->where('company_id', $order->company_id)->where('state', 'posted')->whereNull('removed_at')->whereIn('move_type', Invoice::CUSTOMER_TYPES)
                ->where('invoice_origin', 'ilike', '%'.addcslashes((string) $order->name, '%_\\').'%')->whereRaw("? = any(regexp_split_to_array(invoice_origin, '\\s*,\\s*'))", [$order->name])->get(['odoo_id', 'move_type', 'amount_total', 'currency_code']);

            foreach ($named as $one) {
                $found["invoice|odoo:{$order->connection}|{$one->odoo_id}"] ??= ['amount' => ($one->move_type === 'out_refund' ? '-' : '').$one->amount_total, 'currency' => $one->currency_code, 'books' => null];
            }
        }

        $books = collect(array_keys($found))->map(self::reference(...))->filter(static fn (Reference $one): bool => $one->source() === null);

        foreach ($books->isEmpty() ? [] : DB::table('invoices')->whereIn('company_id', CompanyAuthority::companiesBehind($company))->whereIn('odoo_id', $books->map(static fn (Reference $one): int => (int) $one->key))->get(['odoo_connection_id', 'odoo_id', 'move_type', 'amount_total', 'amount_residual', 'currency_code']) as $row) {
            $ref = "invoice|odoo:{$row->odoo_connection_id}|{$row->odoo_id}";

            if (isset($found[$ref])) {
                $found[$ref]['books'] = $row;
            }
        }

        return $found;
    }

    /**
     * What those who take the payments say. Where none of them is connected, what the books say was paid on the invoices:
     * the same money told by both is one payment.
     *
     * @param  Collection<int, FabricTie>  $ties
     * @param  array<string, array{amount: ?string, currency: ?string, books: ?object}>  $invoices
     * @return array{0: Word, 1: Word, 2: bool}
     */
    private static function paid(int $company, Collection $ties, array $invoices): array
    {
        $refs = $ties->map(static fn (FabricTie $one): Reference => $one->to())->filter(static fn (Reference $one): bool => $one->source() !== null)->unique(self::ref(...));

        if ($refs->isNotEmpty()) {
            $rows = $refs->map(static fn (Reference $one): ?object => DB::table('fabric_charges')->where('legal_entity_id', $company)->where('connect_source_id', $one->source())->where('key', $one->key)->whereNull('gone_at')->whereIn('state', ['captured', 'partly_captured'])->first(['currency', 'captured', 'amount', 'refunded', 'state']))->filter();
            $back = self::to($company, 'refund', $refs->values()->all())->map(static fn (FabricTie $one): ?object => DB::table('fabric_refunds')->where('legal_entity_id', $company)->where('connect_source_id', $one->to_source_id)->where('key', $one->to_key)->where('state', 'done')->whereNull('gone_at')->first(['currency', 'amount']))->filter();
            $given = $back->isNotEmpty() ? $back->map(static fn (object $one): array => [$one->currency, $one->amount]) : $rows->filter(static fn (object $one): bool => BigDecimal::of($one->refunded ?? '0')->isPositive())->map(static fn (object $one): array => [$one->currency, $one->refunded]);

            return [
                $rows->isEmpty() ? new Word(Word::NONE, [], $refs->values()->all()) : self::word(Word::TOLD, $rows->map(static fn (object $one): array => [$one->currency, $one->captured ?? ($one->state === 'captured' ? $one->amount : null)])->values()->all(), $refs->values()->all()),
                self::word(Word::TOLD, $given->values()->all(), $back->isEmpty() ? [] : self::to($company, 'refund', $refs->values()->all())->map(static fn (FabricTie $one): Reference => $one->to())->values()->all()), true,
            ];
        }

        $books = array_filter($invoices, static fn (array $one): bool => $one['books']?->move_type === 'out_invoice');

        return [
            self::word(Word::TOLD, array_values(array_filter(array_map(static fn (array $one): array => [$one['books']->currency_code, (string) BigDecimal::of($one['books']->amount_total)->minus($one['books']->amount_residual)], $books), static fn (array $one): bool => ! BigDecimal::of($one[1])->isZero())), array_map(self::reference(...), array_keys($books))),
            new Word(Word::NONE), false,
        ];
    }

    /**
     * What comes to the company of it: from the payouts it is tied to, seen where the bank shows each of them, and
     * otherwise what is still expected of the payments that are in none.
     *
     * @param  list<Reference>  $same
     * @param  Collection<int, FabricTie>  $charges
     */
    private static function paidOut(int $company, array $same, Collection $charges): Word
    {
        $of = $charges->map(static fn (FabricTie $one): Reference => $one->to())->filter(static fn (Reference $one): bool => $one->source() !== null)->unique(self::ref(...))->values();
        $around = [...$of->all(), ...self::to($company, 'refund', $of->all())->map(static fn (FabricTie $one): Reference => $one->to()), ...self::to($company, 'dispute', $of->all())->map(static fn (FabricTie $one): Reference => $one->to()), ...self::to($company, 'parcel', $same)->map(static fn (FabricTie $one): Reference => $one->to()), ...$same];
        $payouts = self::to($company, 'payout', $around)->unique('id');
        $amounts = $payouts->map(static fn (FabricTie $one): array => [$one->to_currency, $one->to_amount])->all();
        $isIn = $payouts->map(static fn (FabricTie $one): string => self::ref($one->from()))->flip();

        foreach ($of->reject(static fn (Reference $one): bool => $isIn->has(self::ref($one))) as $one) {
            $row = DB::table('fabric_charges')->where('legal_entity_id', $company)->where('connect_source_id', $one->source())->where('key', $one->key)->whereNull('gone_at')->whereIn('state', ['captured', 'partly_captured'])->selectRaw('currency, coalesce(net, captured - fee - coalesce(fee_tax, 0)) as net')->first();

            if ($row !== null) {
                $amounts[] = [$row->currency, $row->net];
            }
        }

        $refs = $payouts->map(static fn (FabricTie $one): Reference => $one->to())->unique(self::ref(...))->values();
        $isSeen = $refs->isNotEmpty() && count($amounts) === $payouts->count() && $refs->every(static fn (Reference $one): bool => self::isAtTheBank($company, $one));

        return self::word($isSeen ? Word::SEEN : Word::EXPECTED, array_values($amounts), $refs->all());
    }

    private static function isAtTheBank(int $company, Reference $payout): bool
    {
        return DB::table('fabric_ties as t')->join('fabric_movements as m', static fn ($join) => $join->on('m.connect_source_id', 't.to_source_id')->on('m.key', 't.to_key'))->where('t.legal_entity_id', $company)
            ->where('t.from_kind', 'payout')->where('t.from_origin', $payout->origin)->where('t.from_key', $payout->key)->where('t.to_kind', 'movement')->where('t.state', FabricTie::TIED)->whereNull('t.valid_to')->where('m.state', 'booked')->whereNull('m.gone_at')
            ->whereRaw("not exists (select 1 from fabric_movements back where back.connect_source_id = m.connect_source_id and back.reverses_key = m.key and back.state = 'booked' and back.gone_at is null)")->exists();
    }

    private static function claimed(int $company, object $order): Word
    {
        if ($order->campaign === null) {
            return new Word(Word::NONE);
        }

        $rows = DB::table('fabric_ad_claims as c')->join('fabric_ad_days as d', 'd.id', 'c.parent_id')->where('d.legal_entity_id', $company)->where('d.campaign_key', $order->campaign)->where('d.on_day', $order->day)->whereNull('d.gone_at')->where('c.action', 'purchase')->whereRaw(FabricAdClaim::counted('c'))
            ->groupByRaw('1')->selectRaw('coalesce(c.currency, d.currency) as currency, sum(c.value) as amount')->get();

        return self::word(Word::CLAIMED, $rows->map(static fn (object $one): array => [$one->currency, $one->amount])->all());
    }

    /**
     * The ties that hold from any of these to a kind.
     *
     * @param  list<Reference|string>  $from
     * @return Collection<int, FabricTie>
     */
    private static function to(int $company, string $kind, array $from): Collection
    {
        $pairs = array_map(static fn (Reference|string $one): array => explode('|', $one instanceof Reference ? self::ref($one) : $one, 3), $from);

        if ($pairs === []) {
            return collect();
        }

        return FabricTie::query()->where('legal_entity_id', $company)->where('to_kind', $kind)->where('state', FabricTie::TIED)->whereNull('valid_to')
            ->whereRaw('(from_kind, from_origin, from_key) in ('.implode(', ', array_fill(0, count($pairs), '(?, ?, ?)')).')', array_merge(...$pairs))->orderBy('id')->get()->toBase();
    }

    /**
     * @param  list<array{0: ?string, 1: ?string}>  $amounts
     * @param  list<Reference>  $of
     */
    private static function word(string $state, array $amounts, array $of = []): Word
    {
        if ($amounts === []) {
            return new Word(Word::NONE, [], $of);
        }

        $sums = [];

        foreach ($amounts as [$currency, $amount]) {
            // One part nobody tells makes the whole of it unknown, and not smaller.
            if ($currency === null || $amount === null) {
                return new Word(Word::UNKNOWN, [], $of);
            }

            $sums[$currency] = (string) BigDecimal::of($sums[$currency] ?? '0')->plus($amount)->toScale(6);
        }

        ksort($sums);

        return new Word($state, array_map(static fn (string $currency, string $amount): array => ['currency' => $currency, 'amount' => $amount], array_keys($sums), $sums), $of);
    }

    private static function ref(Reference $one): string
    {
        return "{$one->kind}|{$one->origin}|{$one->key}";
    }

    private static function reference(string $ref): Reference
    {
        return new Reference(...explode('|', $ref, 3));
    }
}
