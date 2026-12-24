<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * Where an entity stands on the tax on value added in a place abroad where it is registered.
 *
 * The figures {@see TaxPosition} gives at home, by that place's rules and in its currency, from the
 * documents that fall under it. They are never added to those of another place.
 */
final readonly class PositionAbroad
{
    public function __construct(private TaxPosition $position, private PlacedDocuments $documents) {}

    /**
     * @param  ?Company  $book  only this company's books, where the question is about one of them
     * @return array<string, mixed> as {@see TaxPosition::for()} gives it, with the `documents` it was read from
     */
    public function in(RegisteredPlace $place, LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure, ?Company $book = null): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $there = $this->documents->under($place, $entity, $book === null ? $companies : array_values(array_intersect($companies, [(int) $book->id])));

        return [...$this->position->for($place->seen($entity), $from, $to, $disclosure, $book, there: $there), 'documents' => $there];
    }

    /**
     * What a document handed to the authority of this place may state: the position of the entity's own
     * country where it is a part of that, and never those figures where it is not.
     *
     * @return array<string, mixed>
     */
    public function statedTo(?Jurisdiction $place, LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure, ?Company $book = null): array
    {
        if ($place === null || strtoupper((string) $place->country_code) === RegisteredPlaces::homeOf($entity)) {
            return $this->position->for($entity, $from, $to, $disclosure, $book);
        }

        $registered = RegisteredPlaces::holding(RegisteredPlaces::abroad($entity, TaxType::VAT, $from, $to), $place);

        if ($registered !== null) {
            return $this->in($registered, $entity, $from, $to, $disclosure, $book);
        }

        $position = $this->position->for($entity, $from, $to, $disclosure, $book);
        $why = RegisteredPlaces::whyNone($place);

        return [
            ...$position,
            'figures' => array_map(static fn (Metric $figure): Metric => $why, $position['figures']),
            'sales_under_another_tax' => [...$position['sales_under_another_tax'], 'rows' => []],
            'basis' => [...$position['basis'], 'rates_in_force' => []],
        ];
    }
}
