<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Intelligence\Supply\Expiry;
use App\Domain\Intelligence\Supply\LotLying;
use App\Domain\Intelligence\Supply\LotOutlook;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The lots that lie anywhere, each with how it will fare, and the way one of them went. */
final readonly class Lots
{
    /** Days back in which an order that does not say when it was sent is counted as one that may have waited. */
    public const WAITED = 30;

    public function __construct(private Stock $stock) {}

    /**
     * Lots only: an article that is kept without any has no day either, and is no lot without one.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{lying: Lying, outlook: LotOutlook, state: string, by: ?string}> the most pressing first; `by` is what its pace is known from
     */
    public function of(array $companies, bool $withBooks): array
    {
        sort($companies);

        return ReadOnce::of('lots of '.implode(',', $companies).($withBooks ? ' with books' : ''), function () use ($companies, $withBooks): array {
            $by = [];

            foreach ($this->stock->of($companies, $withBooks) as $one) {
                if ($one->isSold() && ($one->lot !== null || $one->expiresOn !== null) && BigDecimal::of($one->onHand)->isPositive()) {
                    $by[$one->company.'|'.$one->article][] = $one;
                }
            }

            [$pace, $today] = [Pace::of($companies, $withBooks), BusinessTime::today()->toDateString()];
            $soon = self::soon($companies);
            $found = [];

            foreach ($by as $these) {
                $its = $pace[$these[0]->article] ?? null;
                $lying = array_combine(array_keys($these), $these);
                $row = array_map(static fn (int $at, Lying $one): LotLying => new LotLying(str_pad((string) $at, 6, '0', STR_PAD_LEFT), $one->onHand, $one->free, $one->expiresOn, $one->isDoubted), array_keys($lying), $lying);

                foreach (Expiry::of($row, $its['a_day'] ?? null, $today, $soon[$these[0]->company] ?? Expiry::SOON) as $outlook) {
                    $found[] = ['lying' => $lying[(int) $outlook->lot->key], 'outlook' => $outlook, 'state' => $outlook->state, 'by' => $its['by'] ?? null];
                }
            }

            $order = array_flip([LotOutlook::EXPIRED, LotOutlook::HELD, LotOutlook::LEFT_OVER, LotOutlook::SOON, LotOutlook::NO_DAY, LotOutlook::NO_PACE, LotOutlook::FINE]);
            usort($found, static fn (array $one, array $other): int => [$order[$one['state']], $one['outlook']->daysLeft ?? PHP_INT_MAX, $one['lying']->name] <=> [$order[$other['state']], $other['outlook']->daysLeft ?? PHP_INT_MAX, $other['lying']->name]);

            return $found;
        });
    }

    /**
     * From how many days on a lot is near its end: the widest rule somebody set for the company in the books, as the
     * notices about expiring stock use it.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, int>
     */
    public static function soon(array $companies): array
    {
        $found = [];

        foreach ($companies as $company) {
            $books = Stock::booksOf($company);
            $days = $books === [] ? null : DB::table('inventory_thresholds')->where('is_active', true)->whereNotNull('expiry_warning_days')->where(static fn (object $any): object => $any->whereNull('company_id')->orWhereIn('company_id', $books))->max('expiry_warning_days');
            $found[$company] = $days === null ? Expiry::SOON : (int) $days;
        }

        return $found;
    }

    /**
     * Which way a lot went, as far as it can be known. No source says from which lot a parcel was packed, and nobody saw the
     * store between two counts: it can have lain there from the last count without it to the first one after it that no
     * longer has it, or to today. The orders of the article that were placed or sent in these days are those it can have
     * gone to, and never fewer.
     *
     * @return array{first: string, last: string, from: string, to: string, is_begun: bool, is_gone: bool, most: string, now: string, orders: int, pieces: string, countries: array<string, int>, customers: int, waited: int, unlinked: int}|null `is_begun` that a count before it had none, `waited` orders of before that do not say when they were sent, `unlinked` lines of these days that name no article
     */
    public function wentTo(Lying $lot): ?array
    {
        if ($lot->isOfTheBooks() || $lot->lot === null) {
            return null;
        }

        $lay = $this->stock->courseOf($lot);

        if ($lay === null) {
            return null;
        }

        [$from, $to] = [$lay['from'], $lay['to']];
        $sent = BusinessTime::localDate('o.shipped_at');
        // An order of before that was sent in these days can have had a piece of it as well.
        $parcel = "exists (select 1 from fabric_parcels p where p.legal_entity_id = o.legal_entity_id and p.gone_at is null and p.direction = 'out' and p.state <> 'cancelled' and ((p.order_key = o.key and p.connect_source_id = o.connect_source_id) or (o.number is not null and lower(btrim(p.order_number, ' #')) = lower(btrim(o.number, ' #'))))%s)";
        $isSent = sprintf($parcel, ' and '.BusinessTime::localDate('coalesce(p.picked_at, p.made_at)').' >= ?');
        $lines = static fn (): Builder => DB::table('fabric_order_lines as f')->join('fabric_orders as o', 'o.id', '=', 'f.parent_id')
            ->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 'f.connect_source_id')
                ->whereRaw('l.key = '.Keys::sql('product', 'order_lines', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->where('o.legal_entity_id', $lot->company)->whereNull('o.gone_at')->whereRaw('(o.is_test is not true)')->whereNotIn('o.state', ['cancelled', 'failed'])->whereRaw(Pace::toldOnce('o'))->where('o.on_day', '<=', $to);
        $in = static fn (Builder $some): Builder => $some->where(static fn (Builder $any): Builder => $any->where('o.on_day', '>=', $from)->orWhereRaw("{$sent} >= ?", [$from])->orWhereRaw($isSent, [$from]));
        $by = $lot->thing === null ? collect() : $in($lines()->where('l.fabric_entity_id', $lot->thing))->groupByRaw("coalesce(o.country, '')")
            ->selectRaw("coalesce(o.country, '') as country, count(distinct o.id) as orders, sum(f.quantity) as pieces, count(distinct o.customer) as customers")->orderByDesc('orders')->get();
        $waited = $lot->thing === null ? 0 : $lines()->where('l.fabric_entity_id', $lot->thing)->where('o.on_day', '<', $from)->where('o.on_day', '>=', CarbonImmutable::parse($from)->subDays(self::WAITED)->toDateString())->whereNull('o.shipped_at')->whereNull('o.delivered_at')
            ->whereRaw('not '.sprintf($parcel, ''))->distinct()->count('o.id');

        return [
            ...$lay, 'orders' => (int) $by->sum('orders'), 'pieces' => (string) $by->reduce(static fn (BigDecimal $sum, object $one): BigDecimal => $sum->plus((string) $one->pieces), BigDecimal::zero()),
            'countries' => $by->mapWithKeys(static fn (object $one): array => [trim((string) $one->country) => (int) $one->orders])->all(), 'customers' => (int) $by->sum('customers'),
            'waited' => $waited, 'unlinked' => $in($lines()->whereNull('l.fabric_entity_id'))->count(),
        ];
    }
}
