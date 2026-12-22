<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a jurisdiction or an authority is holding up, as far as this reader may know.
 *
 * {@see JurisdictionRetention} counts every row there is, because a removal has to be refused for a
 * record nobody present may open. Told to a reader, the same count says how much another company has
 * on file in a country. So a reader is given the numbers for what they reach, and whoever is refused
 * a removal is told that there is something else, and not how much of it.
 */
final readonly class DependentsInReach
{
    /** What is known about a country, with no company's facts in it. */
    private const NOBODYS = [...JurisdictionRetention::KNOWLEDGE_TABLES, 'expansion_facts'];

    public function __construct(
        private LegalEntityContext $entities,
        private CompanyContext $companies,
    ) {}

    /** @return array<string, mixed> */
    public function ofJurisdiction(Jurisdiction $jurisdiction): array
    {
        $all = JurisdictionRetention::inventory($jurisdiction);
        $told = [];

        foreach (['records', 'authorisations'] as $group) {
            $counts = [];

            foreach (array_keys($all[$group]) as $table) {
                $counts[$table] = $this->count($table, 'jurisdiction_id', (int) $jurisdiction->id);
            }

            $told[$group] = array_filter($counts);
            $told[$group.'_total'] = array_sum($counts);
        }

        return [...$all, ...$told];
    }

    /** @return array<string, int> */
    public function ofAuthority(LegalAuthority $authority): array
    {
        $told = [];

        foreach (JurisdictionRetention::AUTHORITY_TABLES as $table => [$key]) {
            $told[$key] = $this->count($table, 'authority_id', (int) $authority->id);
        }

        return [...$told, 'total' => array_sum($told)];
    }

    private function count(string $table, string $column, int $id): int
    {
        $rows = DB::table($table)->where($column, $id);

        if (in_array($table, self::NOBODYS, true) || $this->entities->user()?->is_owner) {
            return $rows->count();
        }

        if ($table === 'legal_entities') {
            return $rows->whereIn('id', $this->entities->grantedIds())->count();
        }

        $says = array_intersect(['legal_entity_id', 'company_id', 'scope_kind'], Schema::getColumnListing($table));

        return $rows->where(function (Builder $mine) use ($says): void {
            // A table that does not say whose its rows are is one nothing is told from.
            $mine->whereRaw('1 = 0');

            if (in_array('legal_entity_id', $says, true)) {
                $mine->orWhereIn('legal_entity_id', $this->entities->grantedIds());
            }

            if (in_array('company_id', $says, true)) {
                // One that also names an entity is reached through the entity and not around it.
                $mine->orWhere(fn (Builder $rest) => $rest
                    ->whereIn('company_id', $this->companies->grantedIds())
                    ->when(in_array('legal_entity_id', $says, true), fn (Builder $q) => $q->whereNull('legal_entity_id')));
            }

            if (in_array('scope_kind', $says, true)) {
                $mine->orWhere('scope_kind', 'global');
            }
        })->count();
    }
}
