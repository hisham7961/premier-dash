<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;

/**
 * Which records stand behind each line of {@see WantsAttention}, by company, each with the day it is late since, was found
 * on or passed: so that whoever put a line off is told when another record joins it, and how long the oldest waits.
 *
 * What a figure names no more than some of is told as far as it goes. Whoever reads this holds the count against it.
 */
final class WhichOnes
{
    /** Where a line is not counted by company. */
    public const OF_ALL = 0;

    /** @return array<string, array<int, list<array{id: int|string, on: ?string}>>> by the key of the line and the company */
    public static function of(DutiesInScope $duties, Metric $licences, Metric $cases, Metric $risks, Metric $changes, Metric $crossings): array
    {
        $papers = static function (string $state, bool $isOfProducts, bool $hasDay) use ($licences): array {
            $by = [];

            foreach ($licences->meta['rows'] ?? [] as $row) {
                if ($row['state'] === $state && in_array($row['kind'], LicencesInScope::OF_PRODUCTS, true) === $isOfProducts) {
                    // The papers of a company, of its products and of a site are numbered each for themselves.
                    $by[(int) $row['company']['id']][] = ['id' => $row['kind'].'-'.$row['id'], 'on' => $hasDay ? $row['expires_on'] ?? null : null];
                }
            }

            return $by;
        };
        $late = [];

        foreach ($cases->meta['cases'] ?? [] as $row) {
            $row['is_late'] && $late[(int) $row['company']['id']][] = ['id' => (int) $row['id'], 'on' => $row['next_on']];
        }

        return array_filter([
            'duties_late' => $duties->which($duties->isLate(...)),
            'licences_expired' => $papers(LicencesInScope::EXPIRED, false, true),
            'product_papers_expired' => $papers(LicencesInScope::EXPIRED, true, true),
            'cases_late' => $late,
            'risks_suspected' => $risks->meta['suspected'] ?? [],
            // A day that has not come is no day since when it waits.
            'licences_due' => $papers(LicencesInScope::DUE, false, false),
            'product_papers_due' => $papers(LicencesInScope::DUE, true, false),
            'changes' => [self::OF_ALL => array_values(array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'on' => $row['found_on']], array_filter($changes->meta['changes'] ?? [], static fn (array $row): bool => ! $row['reviewed'])))],
            'cross_border' => [self::OF_ALL => array_map(static fn (int $id): array => ['id' => $id, 'on' => null], $crossings->meta['ids'] ?? [])],
        ]);
    }
}
