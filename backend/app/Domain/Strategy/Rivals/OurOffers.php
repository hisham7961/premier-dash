<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\User;

/** What we offer, in which money it is compared, and what customers really paid for it. */
final readonly class OurOffers
{
    public function __construct(private BooksOfACompany $books, private CompanyFigures $figures) {}

    /** @return array<string, OurOffer> by their keys in the profile */
    public function of(Knowledge $who): array
    {
        $offers = $brands = [];

        foreach ($who->brands() as $brand) {
            $brands[(int) substr((string) strrchr($brand->key, ':'), 1)] = (string) ($brand->name('en') ?? $brand->name('ar'));
        }

        $places = [...OurMarkets::of($who, 'present'), ...OurMarkets::of($who)];

        foreach ($who->offers() as $said) {
            $offer = OurOffer::of($said, array_filter($brands), $places);
            $offer === null || $offers[$offer->key] = $offer;
        }

        return $offers;
    }

    /**
     * The money prices are compared in, and whose books hold its rates.
     *
     * @return array{?string, ?int}
     */
    public function money(Knowledge $who): array
    {
        $books = $this->books->of($who->company);

        return [$books->currency ?? $books->inOdoo[0]['currency'] ?? null, WhoseRates::of((int) $who->company->id)];
    }

    /**
     * What customers paid on average for one piece over these days: a realized price and no price of ours
     * that anybody could look up.
     *
     * @return list<array{company_id: ?int, name: ?string, figure: Metric}>
     */
    public function realized(Knowledge $who, OurOffer $offer, DateRange $days): array
    {
        return array_map(
            static fn (array $one): array => ['company_id' => $one['company_id'], 'name' => $one['name'], 'figure' => $one['figures']['average_selling_price']],
            $this->ofTheProduct($who, $offer, ['average_selling_price'], $days),
        );
    }

    /**
     * Figures of one offer alone. Each account of the company by itself, because a product of one is not a
     * product of the other.
     *
     * @param  non-empty-list<string>  $metrics
     * @return non-empty-list<array{company_id: ?int, name: ?string, figures: array<string, Metric>}>
     */
    public function ofTheProduct(Knowledge $who, OurOffer $offer, array $metrics, DateRange $days): array
    {
        if ($offer->productIds === []) {
            $why = Said::of('strategy_rivals.effect.offer_is_in_no_book');

            return [['company_id' => null, 'name' => null, 'figures' => array_fill_keys($metrics, Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $why->in('en'), $why->in('ar')))]];
        }

        $query = ['metrics' => $metrics, 'filters' => ['product' => $offer->productIds]];
        $each = $this->figures->askEach($who->company, $query, $days);

        return $each === []
            ? [['company_id' => null, 'name' => null, 'figures' => $this->figures->ask($who->company, $query, $days)->totals]]
            : array_map(static fn (array $one): array => ['company_id' => $one['company_id'], 'name' => $one['name'], 'figures' => $one['result']->totals], $each);
    }

    /** @return list<string> what a reader of such a figure has to hold */
    public function needs(Knowledge $who, string ...$metrics): array
    {
        return $this->figures->needs($who->company, $metrics, ['product']);
    }

    public function figure(Knowledge $who, string $metric, DateRange $days): Figure
    {
        return $this->figures->metric($who->company, $metric, $days);
    }

    public function mayRead(User $reader, Knowledge $who, OurOffer $offer): bool
    {
        return array_all($offer->needs, static fn (string $one): bool => CompanyAuthority::holdsForEntity($reader, $one, (int) $who->company->id));
    }
}
