<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What the warehouse holds of an offer, and how much of it could go to another market before the one at home runs
 * short. The engine that plans what to buy says how long it lasts and what home needs until new goods arrive;
 * this only takes that away from what is there.
 *
 * The lower figure keeps back what home is expected to take until then and the reserve of the engine, and counts
 * nothing that is on the way. The higher one counts what is on the way and keeps no reserve.
 */
final readonly class StockAtHand
{
    /** Offers looked at in one answer. */
    public const MOST = 12;

    private const READ_FROM = [FactSource::INVENTORY, FactSource::SALES_LINES, FactSource::PURCHASE_LINES];

    public function __construct(private CompanyFigures $figures) {}

    /**
     * @param  list<OfferAtHand>  $offers
     * @return list<array{offer: array<string, mixed>, why: Metric|null, looked_at: int, in_all: int, books: list<array<string, mixed>>}> `looked_at` of the products `in_all` that the profile names for it
     */
    public function of(Knowledge $who, array $offers): array
    {
        $all = array_values(array_unique(array_merge(...array_map(static fn (OfferAtHand $one): array => $one->productIds(), $offers))));
        $ids = array_slice($all, 0, ReorderEngine::MAX_PRODUCTS);
        $shelves = $ids === [] ? null : $this->figures->shelvesOfEach($who->company, $ids);

        return array_map(static function (OfferAtHand $offer) use ($ids, $shelves): array {
            [$books, $named] = [[], array_values(array_unique($offer->productIds()))];
            $looked = array_values(array_intersect($named, $ids));

            foreach ($shelves['each'] ?? [] as $one) {
                $its = array_values(array_intersect_key($one['products'], array_flip($looked)));

                if ($its !== []) {
                    $books[] = [
                        'company_id' => $one['company_id'], 'name' => $one['name'], 'read_at' => ($one['sources'][FactSource::INVENTORY] ?? null)?->lastRead?->toIso8601String(),
                        'sources' => array_map(static fn (string $source): array => [
                            'source' => $source, 'name' => Said::of('strategy_markets.stock.sources.'.$source), 'is_old' => self::isOld($one['sources'][$source] ?? null),
                            'read_at' => ($one['sources'][$source] ?? null)?->lastRead?->toIso8601String(),
                        ], self::READ_FROM),
                        'products' => array_map(static fn (ReorderRecommendation $its): array => self::shelf($its, $one['sources'], in_array($its->productId, $shelves['counted'], true)), $its),
                    ];
                }
            }

            return ['offer' => $offer->told(), 'why' => match (true) {
                $books !== [] => null,
                $looked !== [] && $shelves['why'] !== null => $shelves['why'],
                $looked === [] && $named !== [] => self::unknown(Unavailable::DATA_NOT_AVAILABLE, Said::of('strategy_markets.stock.not_looked_at', ['most' => ReorderEngine::MAX_PRODUCTS])),
                default => self::unknown(Unavailable::DATA_NOT_AVAILABLE, Said::of('strategy_markets.stock.in_no_book')),
            }, 'looked_at' => count($looked), 'in_all' => count($named), 'books' => $books];
        }, $offers);
    }

    /** Read once, and not lately: what it said then is told with its day, and not as today's. */
    private static function isOld(?SourceStanding $of): bool
    {
        return $of !== null && $of->lastRead !== null && in_array($of->state, [SourceStanding::FAILED, SourceStanding::STALE], true);
    }

    /**
     * @param  array<string, SourceStanding>  $sources
     * @return array<string, mixed>
     */
    private static function shelf(ReorderRecommendation $one, array $sources, bool $isCounted): array
    {
        $isRead = static fn (string $source): bool => ($sources[$source] ?? null)?->state === SourceStanding::READ || self::isOld($sources[$source] ?? null);
        $never = static fn (string $source): Metric => self::unknown(Unavailable::NEVER_SYNCED, Said::of('strategy_markets.stock.never_read.'.$source));
        [$shelf, $sales, $buying] = [$isRead(FactSource::INVENTORY), $isRead(FactSource::SALES_LINES), $isRead(FactSource::PURCHASE_LINES)];
        // What each figure owes to a source that was not read lately.
        $old = static fn (string ...$from): array => array_values(array_map(
            static fn (string $source): Said => Said::of('strategy_markets.stock.last_read.'.$source, ['day' => $sources[$source]->lastRead->setTimezone(BusinessTime::zone())->toDateString()]),
            array_filter($from, static fn (string $source): bool => self::isOld($sources[$source] ?? null)),
        ));
        $told = static fn (BigDecimal $value, string $source): Metric => $old($source) === [] ? Metric::ok($value) : self::estimated($value, $old($source));
        [$at, $demand, $free] = [$one->position, $one->demand, $one->position->free()];
        $unlike = $at->convertible ? null : Metric::missing(Unavailable::UNITS_DO_NOT_CONVERT, (string) $at->reason, (string) $at->reasonAr);
        $uncounted = $isCounted ? null : self::unknown(Unavailable::DATA_NOT_AVAILABLE, Said::of('strategy_markets.stock.not_counted'));
        $quiet = $demand->isQuiet() ? self::unknown(Unavailable::NO_ACTIVITY, Said::of('strategy_markets.stock.nothing_sold')) : null;
        $pace = $unlike ?? match (true) {
            ! $sales => $never(FactSource::SALES_LINES),
            ! $demand->available => Metric::missing(Unavailable::INSUFFICIENT_HISTORY, (string) $demand->reason, (string) $demand->reasonAr),
            default => $quiet,
        };
        $onHand = $uncounted ?? $unlike ?? ($shelf ? $told($at->onHand, FactSource::INVENTORY) : $never(FactSource::INVENTORY));
        $lasts = $uncounted ?? ($shelf ? $pace : $never(FactSource::INVENTORY));
        $today = CarbonImmutable::now(BusinessTime::zone());
        $days = $lasts !== null ? null : $demand->daysToConsume($free, $today);
        $elsewhere = $lasts ?? ($one->reorderPoint === null ? Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) $one->reason, (string) $one->reasonAr) : null);

        return [
            'product_id' => $one->productId, 'name' => $one->productName, 'unit' => $at->unit,
            'on_hand' => $onHand,
            'promised' => $unlike ?? ($sales ? $told($at->outstandingDemand, FactSource::SALES_LINES) : $never(FactSource::SALES_LINES)),
            'on_the_way' => $unlike ?? ($buying ? $told($at->incoming, FactSource::PURCHASE_LINES) : $never(FactSource::PURCHASE_LINES)),
            'next_arrives_on' => $buying && $unlike === null ? $at->nextIncomingDate : null,
            'lasts_days' => $lasts ?? ($days === null
                ? self::unknown(Unavailable::DATA_NOT_AVAILABLE, Said::of('strategy_markets.stock.longer_than_told'))
                : self::estimated($days, [Said::of('strategy_markets.stock.by_the_pace'), ...$old(FactSource::INVENTORY, FactSource::SALES_LINES)])),
            'runs_out_on' => $days === null ? null : $today->addDays($days)->toDateString(),
            'elsewhere' => $elsewhere ?? self::range(
                $free->minus($one->reorderPoint), $free->plus($buying ? $at->incoming : 0)->minus($one->demandOverCover),
                [Said::of('strategy_markets.stock.by_what_home_needs'), ...$old(...self::READ_FROM)],
            ),
            'supposes' => $elsewhere !== null ? [] : self::supposes($one, $buying),
        ];
    }

    /** What the range rests on, each as a sentence. @return list<Said> */
    private static function supposes(ReorderRecommendation $one, bool $buying): array
    {
        $unit = $one->position->unit;
        $say = static fn (string $key, array $with = []): Said => Said::of('strategy_markets.stock.supposes.'.$key, $with);
        $wait = $one->leadTime->jsonSerialize();

        return array_values(array_filter([
            $say('pace', ['quantity' => self::plain($one->demand->perDay(), $unit), 'months' => ReorderEngine::HISTORY_MONTHS]),
            $say('home', ['quantity' => self::plain($one->demandOverCover, $unit), 'days' => $one->coverDays]),
            $say('wait', ['days' => self::plain($one->leadTime->days), 'basis' => ['en' => $wait['basis'], 'ar' => $wait['basis_ar']]]),
            $one->safetyStock === null ? $say('no_reserve') : ($one->safetyStock->isZero() ? null : $say('reserve', ['quantity' => self::plain($one->safetyStock, $unit)])),
            ! $buying ? $say('way_unknown') : ($one->position->incoming->isPositive() ? $say('on_the_way', ['quantity' => self::plain($one->position->incoming, $unit)]) : null),
        ]));
    }

    /**
     * Whole pieces that can go: a part of one cannot, and none is no less than none.
     *
     * @param  list<Said>  $basis
     */
    private static function range(BigDecimal $low, BigDecimal $high, array $basis): Metric
    {
        $least = static fn (BigDecimal $one): BigDecimal => $one->isNegative() ? BigDecimal::zero() : $one->toScale(0, RoundingMode::Down);

        return Metric::range($least($low), $least($high), self::all($basis, 'en'), basisAr: self::all($basis, 'ar'));
    }

    /** @param  list<Said>  $basis */
    private static function estimated(BigDecimal|int $value, array $basis): Metric
    {
        return Metric::estimated($value, self::all($basis, 'en'), basisAr: self::all($basis, 'ar'));
    }

    /** @param  list<Said>  $said */
    private static function all(array $said, string $language): string
    {
        return implode(' ', array_map(static fn (Said $one): string => $one->in($language), $said));
    }

    private static function unknown(string $reason, Said $why): Metric
    {
        return Metric::missing($reason, $why->in('en'), $why->in('ar'));
    }

    private static function plain(?BigDecimal $of, ?string $unit = null): string
    {
        return trim(MarketFacts::plain((string) ($of ?? BigDecimal::zero())->toScale(2, RoundingMode::HalfUp)).' '.$unit);
    }
}
