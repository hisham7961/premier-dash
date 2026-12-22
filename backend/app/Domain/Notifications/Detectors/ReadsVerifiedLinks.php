<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use Illuminate\Support\Facades\DB;

/**
 * Which company an alert about a legal entity is filed under.
 *
 * A check on a schedule runs as nobody, so it cannot read the links through anybody's reach and
 * asks for all of them. Only numbers come out. Who hears of it is decided afterwards, by the
 * dispatcher, for the one company and the one entity each alert names.
 */
trait ReadsVerifiedLinks
{
    /**
     * The lowest of each entity's companies, so tomorrow answers with the same one.
     *
     * An alert is recognised again by its company among other things, and an entity verified against
     * three would otherwise be announced a second time under another of them.
     *
     * @return array<int, int>
     */
    private function companiesByEntity(): array
    {
        $companies = [];

        foreach ($this->verifiedLinks() as [$entity, $company]) {
            $companies[$entity] = min($companies[$entity] ?? $company, $company);
        }

        return $companies;
    }

    /** @return array<string, true> "entity:company" for every link in force */
    private function verifiedPairs(): array
    {
        return array_fill_keys(array_map(static fn (array $link): string => implode(':', $link), $this->verifiedLinks()), true);
    }

    /** @return list<array{0: int, 1: int}> */
    private function verifiedLinks(): array
    {
        return DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->get(['legal_entity_id', 'company_id'])
            ->map(static fn (object $link): array => [(int) $link->legal_entity_id, (int) $link->company_id])
            ->all();
    }
}
