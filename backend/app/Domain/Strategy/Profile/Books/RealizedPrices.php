<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Books;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Business\ProductCards;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Models\LegalEntity;
use App\Models\StrategyOffer;

/** What an offer was sold for on average in the last quarter of a year, as the books say. It is no price list. */
final readonly class RealizedPrices
{
    private const DAYS = 90;

    public function __construct(private CompanyFigures $figures, private ProductCards $cards, private EntityClock $clock) {}

    /** @return array{days: DateRange, books: list<array{name: string, currency: string, average: Metric}>}|null null where it is not in the books */
    public function of(LegalEntity $company, StrategyOffer $offer): ?array
    {
        $ids = [];

        foreach ($offer->links as $link) {
            if ($link['of'] === 'product') {
                $ids = [...$ids, ...$this->cards->idsOf((int) $link['account'], [(int) $link['number']])];
            }
        }

        if ($ids === []) {
            return null;
        }

        $today = $this->clock->today($company);
        $days = DateRange::of($today->subDays(self::DAYS - 1)->toDateString(), $today->toDateString());

        return ['days' => $days, 'books' => array_map(static fn (array $of): array => [
            'name' => $of['name'], 'currency' => $of['currency'], 'average' => $of['result']->totals['average_selling_price'],
        ], $this->figures->askEach($company, ['metrics' => ['average_selling_price'], 'filters' => ['product' => $ids]], $days))];
    }
}
