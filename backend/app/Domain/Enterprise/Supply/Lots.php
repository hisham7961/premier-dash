<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Intelligence\Supply\Expiry;
use App\Domain\Intelligence\Supply\LotLying;
use App\Domain\Intelligence\Supply\LotOutlook;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Support\ReadOnce;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** The lots that lie anywhere, each with how it will fare, and the way one of them went. */
final readonly class Lots
{
    /** A state of ours beside those of `LotOutlook`: a case about its safety is open, and nothing is proposed for it. */
    public const HELD = 'held';

    /** A kind of defect that says something of the whole lot: a broken or a missing piece says nothing of the others. */
    private const UNSAFE = ['faulty'];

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

            [$pace, $held, $today] = [Pace::of($companies, $withBooks), self::held($companies), BusinessTime::today()->toDateString()];
            $soon = self::soon($companies);
            $found = [];

            foreach ($by as $these) {
                $its = $pace[$these[0]->article] ?? null;
                $lying = array_combine(array_keys($these), $these);
                $row = array_map(static fn (int $at, Lying $one): LotLying => new LotLying(str_pad((string) $at, 6, '0', STR_PAD_LEFT), $one->onHand, $one->free, $one->expiresOn), array_keys($lying), $lying);

                foreach (Expiry::of($row, $its['a_day'] ?? null, $today, $soon[$these[0]->company] ?? Expiry::SOON) as $outlook) {
                    $one = $lying[(int) $outlook->lot->key];
                    $isHeld = $outlook->state !== LotOutlook::EXPIRED && isset($held[$one->company.'|'.mb_strtolower((string) $one->lot)]) && array_intersect($held[$one->company.'|'.mb_strtolower((string) $one->lot)], ['book:'.$one->book, 'sku:'.mb_strtolower((string) $one->sku)]) !== [];
                    $found[] = ['lying' => $one, 'outlook' => $outlook, 'state' => $isHeld ? self::HELD : $outlook->state, 'by' => $its['by'] ?? null];
                }
            }

            $order = array_flip([LotOutlook::EXPIRED, self::HELD, LotOutlook::LEFT_OVER, LotOutlook::SOON, LotOutlook::NO_DAY, LotOutlook::NO_PACE, LotOutlook::FINE]);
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
     * Which way a lot went, as far as it can be known. No source says from which lot a parcel was packed: the orders of the
     * article between the first and the last day it was counted are those it can have gone to, and never fewer.
     *
     * @return array{first: string, last: string, most: string, now: string, orders: int, pieces: string, countries: array<string, int>, customers: int}|null
     */
    public static function wentTo(Lying $lot): ?array
    {
        if ($lot->isOfTheBooks() || $lot->lot === null) {
            return null;
        }

        $its = DB::table('fabric_stock as f')->where('f.legal_entity_id', $lot->company)->whereNull('f.gone_at')->where('f.connect_source_id', (int) substr($lot->origin, 7))->where('f.lot', $lot->lot)->whereRaw('f.sku is not distinct from ?', [$lot->sku])
            ->groupBy('f.on_day')->orderBy('f.on_day')->selectRaw('f.on_day::text as day, sum(f.on_hand) as pieces')->get();

        if ($its->isEmpty()) {
            return null;
        }

        [$first, $last] = [(string) $its->first()->day, (string) $its->last()->day];
        $sold = $lot->thing === null ? null : DB::table('fabric_order_lines as f')->join('fabric_orders as o', 'o.id', '=', 'f.parent_id')
            ->join('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'product')->on('l.connect_source_id', '=', 'f.connect_source_id')
                ->whereRaw('l.key = '.Keys::sql('product', 'order_lines', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->where('o.legal_entity_id', $lot->company)->where('l.fabric_entity_id', $lot->thing)->whereNull('o.gone_at')->whereRaw('(o.is_test is not true)')->whereNotIn('o.state', ['cancelled', 'failed'])->whereBetween('o.on_day', [$first, $last]);
        $by = $sold === null ? collect() : (clone $sold)->groupByRaw("coalesce(o.country, '')")->selectRaw("coalesce(o.country, '') as country, count(distinct o.id) as orders, sum(f.quantity) as pieces, count(distinct o.customer) as customers")->orderByDesc('orders')->get();

        return [
            'first' => $first, 'last' => $last, 'most' => (string) $its->reduce(static fn (BigDecimal $most, object $one): BigDecimal => BigDecimal::max($most, (string) $one->pieces), BigDecimal::zero()), 'now' => (string) $its->last()->pieces,
            'orders' => (int) $by->sum('orders'), 'pieces' => (string) $by->reduce(static fn (BigDecimal $sum, object $one): BigDecimal => $sum->plus((string) $one->pieces), BigDecimal::zero()),
            'countries' => $by->mapWithKeys(static fn (object $one): array => [trim((string) $one->country) => (int) $one->orders])->all(), 'customers' => (int) $by->sum('customers'),
        ];
    }

    /**
     * Lots somebody has doubts about: named in a case that is not over, or told as faulty.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, list<string>> by company and lot, the articles it is said of
     */
    private static function held(array $companies): array
    {
        $over = [ProductSafetyVocabulary::RECALL_CLOSED, ProductSafetyVocabulary::RECALL_NOT_NEEDED];
        $cases = DB::table('product_recall_batches as b')->join('product_recalls as r', 'r.id', '=', 'b.product_recall_id')->whereIn('r.legal_entity_id', $companies)->whereNotIn('r.state', $over)
            ->selectRaw("r.legal_entity_id || '|' || lower(b.batch) as lot, 'book:' || r.product_id as article");
        $told = DB::table('fabric_defects')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereNotNull('lot')->whereNotNull('sku')->whereIn('kind', self::UNSAFE)->where('on_day', '>=', BusinessTime::today()->subYear()->toDateString())
            ->selectRaw("legal_entity_id || '|' || lower(lot) as lot, 'sku:' || lower(sku) as article")->distinct();
        $found = [];

        foreach ($cases->unionAll($told)->get() as $one) {
            $found[$one->lot][] = $one->article;
        }

        return $found;
    }
}
