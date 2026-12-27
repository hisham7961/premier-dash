<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Fabric\Identity\Keys;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** What came back and what was found to be bad, as shops, carriers and stores tell it. */
final readonly class CameBack
{
    /** Kinds of a return with which goods come back. A refund alone brings nothing. */
    private const WITH_GOODS = ['return', 'exchange'];

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{company: int, reason: ?string, currency: ?string, day: string, n: int, amount: string, back: string, fee: string, back_told: int, restocked: int, restock_told: int, closed: int}>
     */
    public static function returns(array $companies, DateRange $days): array
    {
        return DB::table('fabric_returns')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereIn('kind', self::WITH_GOODS)->where('stage', '<>', 'refused')->whereBetween('on_day', [$days->startDate(), $days->endDate()])
            ->groupBy('legal_entity_id', 'reason', 'currency')->selectRaw('legal_entity_id as company, reason, currency, max(on_day)::text as day, count(*) as n, coalesce(sum(amount), 0) as amount, coalesce(sum(shipping_back), 0) as back, coalesce(sum(fee), 0) as fee, count(shipping_back) as back_told,
                count(*) filter (where is_restocked) as restocked, count(is_restocked) as restock_told, count(closed_at) as closed')->orderByRaw('count(*) desc')->limit(500)->get()
            ->map(static fn (object $one): array => ['company' => (int) $one->company, 'reason' => $one->reason, 'currency' => $one->currency === null ? null : trim($one->currency), 'day' => (string) $one->day, 'n' => (int) $one->n, 'amount' => (string) $one->amount, 'back' => (string) $one->back, 'fee' => (string) $one->fee,
                'back_told' => (int) $one->back_told, 'restocked' => (int) $one->restocked, 'restock_told' => (int) $one->restock_told, 'closed' => (int) $one->closed])->all();
    }

    /**
     * Pieces that came back by article and by the state they were in.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{company: int, source: int, sku: ?string, thing: ?int, sellable: string, damaged: string, unknown: string}>
     */
    public static function pieces(array $companies, DateRange $days): array
    {
        return DB::table('fabric_return_lines as f')->join('fabric_returns as h', 'h.id', '=', 'f.parent_id')->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 'f.connect_source_id')
            ->whereRaw('l.key = '.Keys::sql('product', 'return_lines', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->whereIn('f.legal_entity_id', $companies)->whereIn('h.legal_entity_id', $companies)->whereNull('h.gone_at')->whereIn('h.kind', self::WITH_GOODS)->whereIn('h.stage', ['received', 'refunded'])->whereBetween('h.on_day', [$days->startDate(), $days->endDate()])
            ->groupBy('f.legal_entity_id', 'f.connect_source_id', 'f.sku', 'l.fabric_entity_id')->selectRaw("f.legal_entity_id as company, f.connect_source_id as source, f.sku, l.fabric_entity_id as thing, coalesce(sum(f.quantity) filter (where f.condition = 'sellable'), 0) as sellable,
                coalesce(sum(f.quantity) filter (where f.condition = 'damaged'), 0) as damaged, coalesce(sum(f.quantity) filter (where f.condition is null or f.condition = 'unknown'), 0) as unknown")->orderByRaw('sum(f.quantity) desc nulls last')->limit(500)->get()
            ->map(static fn (object $one): array => ['company' => (int) $one->company, 'source' => (int) $one->source, 'sku' => $one->sku, 'thing' => $one->thing === null ? null : (int) $one->thing, 'sellable' => (string) $one->sellable, 'damaged' => (string) $one->damaged, 'unknown' => (string) $one->unknown])->all();
    }

    /**
     * Parcels on their way back now, and what the way back of those in these days cost.
     *
     * @param  non-empty-list<int>  $companies
     * @return array{coming: int, long: int, oldest: ?string, charged: list<array{company: int, currency: string, amount: string, day: string}>}
     */
    public static function parcels(array $companies, DateRange $days): array
    {
        $back = "((f.direction = 'out' and f.state = 'returning') or (f.direction = 'back' and f.state in ('made', 'picked_up', 'in_transit', 'out_for_delivery')))";
        $long = BusinessTime::today()->subDays(14)->toDateString();
        $now = DB::table('fabric_parcels as f')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.on_day', '>=', BusinessTime::today()->subDays(180)->toDateString())->whereRaw($back)->selectRaw('count(*) as coming, count(*) filter (where f.on_day < ?) as long, min(f.on_day)::text as oldest', [$long])->first();
        $charged = DB::table('fabric_parcels as f')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')->where('f.direction', 'back')->whereNotNull('f.price')->whereNotNull('f.currency')->whereBetween('f.on_day', [$days->startDate(), $days->endDate()])
            ->groupBy('f.legal_entity_id', 'f.currency')->selectRaw('f.legal_entity_id as company, f.currency, sum(f.price) as amount, max(f.on_day)::text as day')->get();

        return ['coming' => (int) $now?->coming, 'long' => (int) $now?->long, 'oldest' => $now?->oldest, 'charged' => $charged->map(static fn (object $one): array => ['company' => (int) $one->company, 'currency' => trim((string) $one->currency), 'amount' => (string) $one->amount, 'day' => (string) $one->day])->all()];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{company: int, source: int, sku: ?string, lot: ?string, kind: string, stage: string, pieces: string, times: int, amount: ?string, currency: ?string, claim: ?string, claimed: int, first: string, last: string}>
     */
    public static function defects(array $companies, DateRange $days): array
    {
        return DB::table('fabric_defects')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereBetween('on_day', [$days->startDate(), $days->endDate()])->groupBy('legal_entity_id', 'connect_source_id', 'sku', 'lot', 'kind', 'stage', 'currency', 'claim_state')
            ->selectRaw('legal_entity_id as company, connect_source_id as source, sku, lot, kind, stage, currency, claim_state, sum(quantity) as pieces, count(*) as times, sum(amount) as amount, count(claim_state) as claimed, min(on_day)::text as first, max(on_day)::text as last')->orderByRaw('sum(quantity) desc')->limit(500)->get()
            ->map(static fn (object $one): array => ['company' => (int) $one->company, 'source' => (int) $one->source, 'sku' => $one->sku, 'lot' => $one->lot, 'kind' => (string) $one->kind, 'stage' => (string) $one->stage, 'pieces' => (string) BigDecimal::of((string) $one->pieces)->strippedOfTrailingZeros(), 'times' => (int) $one->times,
                'amount' => $one->amount === null ? null : (string) $one->amount, 'currency' => $one->currency === null ? null : trim($one->currency), 'claim' => $one->claim_state, 'claimed' => (int) $one->claimed, 'first' => (string) $one->first, 'last' => (string) $one->last])->all();
    }
}
