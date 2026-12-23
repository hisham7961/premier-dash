<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\SalesTaxedAbroad;
use App\Domain\Legal\Tax\TaxCredits;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use stdClass;

/**
 * Tax that customers in other countries held back, waiting to be put on the register of credits.
 *
 * One country at a time, because that is how a law gives it back and how an authority proves it. Nothing
 * here counts for anything: a person puts a country's documents on the register with the paper that
 * proves them, and somebody else approves it there.
 */
final readonly class TaxWithheldAbroad
{
    /** More documents than anybody goes through on one page. The period is then to be shorter. */
    public const MOST = 500;

    public function __construct(private SalesTaxedAbroad $books) {}

    /**
     * @param  Company|LegalEntity  $book  a company on Odoo, or the entity itself where its books are its own
     * @return array<string, mixed>
     */
    public function of(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, bool $mayReadNames): array
    {
        $companies = $book instanceof Company ? [(int) $book->id] : [];
        $home = self::homeOf($entity);
        $why = EntityBooks::whyNothingCanBeAdded($companies, EntityBooks::currencyOf($book), $from, of: $entity, unsaid: OwnBooks::DEALINGS) ?? ($home !== '' ? null : Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'This legal entity records no country, so there is nothing to measure a customer against.',
            [],
            'لا يسجّل هذا الكيان القانوني دولة، فلا يوجد ما يُقاس العميل عليه.',
        ));
        $rows = $why === null ? $this->books->heldBack($companies, $home, $from, $to) : collect();
        $placed = $rows->filter(static fn (stdClass $row): bool => $row->country !== '');
        $listed = $placed->take(self::MOST);

        return [
            'period' => ['from' => $from, 'to' => $to, 'name' => PeriodName::between($from, $to, 'en'), 'name_ar' => PeriodName::between($from, $to, 'ar')],
            // Where nothing can be read at all, and why.
            'why' => $why,
            // The taxes on a profit it could come off. The first is meant where nobody says another.
            'claimed_in' => array_map(static fn (Jurisdiction $place): array => self::named($place), $this->claimedIn($entity, $to)),
            'countries' => $listed->groupBy('country')->map(fn ($of, string $code): array => $this->country($entity, (string) $code, $of->all(), $mayReadNames))->values()->all(),
            'not_listed' => $placed->count() - $listed->count(),
            // Their customer has no country on record, so nobody can say whose tax it was.
            'unplaced' => $rows->count() - $placed->count(),
            'unsorted' => $why === null ? $this->books->unsorted($companies, $home, $from, $to) : 0,
            'incomplete' => $why === null ? PostedTax::whyIncomplete($companies, $from, $to, true) : null,
        ];
    }

    /**
     * The chosen documents of one country, or null where one of them is not such a document of these books and days.
     *
     * @param  list<int>  $documents
     * @return list<stdClass>|null
     */
    public function chosen(LegalEntity $entity, Company $book, string $country, string $from, string $to, array $documents): ?array
    {
        $found = $this->books->heldBack([(int) $book->id], self::homeOf($entity), $from, $to, $documents)
            ->filter(static fn (stdClass $row): bool => $row->country === strtoupper($country));

        return $found->count() === count(array_unique($documents)) ? $found->values()->all() : null;
    }

    /**
     * Where a credit for it can be claimed: the places at home whose rules tax the profit, or the entity's own.
     *
     * @return list<Jurisdiction>
     */
    public function claimedIn(LegalEntity $entity, string $on): array
    {
        $places = ProfitTaxPlaces::of($entity, $on);
        $home = array_values(array_filter($places->taxing, static fn (Jurisdiction $place): bool => ! $places->isAbroad($place)));

        return $home !== [] ? $home : array_values(array_filter([Jurisdiction::query()->find($entity->jurisdiction_id)]));
    }

    /**
     * @param  list<stdClass>  $documents
     * @return array<string, mixed>
     */
    private function country(LegalEntity $entity, string $code, array $documents, bool $mayReadNames): array
    {
        $place = Jurisdiction::query()->where('level', 'country')->where('country_code', $code)->first();
        $on = TaxCredits::documentsOnTheRegister($entity);
        $waiting = array_values(array_filter($documents, static fn (stdClass $one): bool => ! isset($on[TaxCredits::nameOf($one)])));
        $added = static fn (string $which): Metric => Metric::ok(array_reduce(
            $waiting, static fn (Money $sum, stdClass $one): Money => $sum->plus(Money::fromDatabase($one->{$which}, (string) $one->code)), Money::zero((string) $documents[0]->code),
        )->rounded());

        return [
            'code' => $code,
            'name' => (string) ($place->name ?? (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code)),
            'name_ar' => (string) ($place->name_ar ?? $place->name ?? (\Locale::getDisplayRegion('-'.$code, 'ar') ?: $code)),
            // A credit names the country among the places on record, so one that is not there is added first.
            'is_on_record' => $place !== null,
            'waiting' => count($waiting),
            'held_back' => $waiting === [] ? null : $added('held_back'),
            'income' => $waiting === [] ? null : $added('income'),
            'documents' => array_map(static fn (stdClass $one): array => [
                'id' => (int) $one->id,
                'name' => (string) $one->name,
                'on' => (string) $one->invoice_date,
                'customer' => ['name' => $mayReadNames ? $one->customer : null, 'name_withheld' => ! $mayReadNames],
                'held_back' => Money::fromDatabase($one->held_back, (string) $one->code)->toResponseString(),
                'income' => Money::fromDatabase($one->income, (string) $one->code)->toResponseString(),
                'currency' => (string) $one->code,
                'credit_id' => $on[TaxCredits::nameOf($one)] ?? null,
            ], $documents),
        ];
    }

    /** @return array{id: int, name: string, name_ar: string} */
    private static function named(Jurisdiction $place): array
    {
        return ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => (string) ($place->name_ar ?? $place->name)];
    }

    private static function homeOf(LegalEntity $entity): string
    {
        return strtoupper(trim((string) $entity->country_code));
    }
}
