<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Spend;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Research\Limits\Ceilings;
use App\Domain\Research\Limits\PaysForResearch;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Models\ResearchCeiling;
use App\Models\ResearchCeilingCompany;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What several companies may spend and read together. It is set and read by whoever holds every one of
 * them, and one over all companies by an owner alone.
 */
final readonly class CeilingDesk
{
    public const PERMISSIONS = [Permissions::STRATEGY_VIEW_PORTFOLIO, Permissions::REPORTS_VIEW_COMBINED];

    public function __construct(private Ceilings $ceilings, private PaysForResearch $ledger, private AuditLogger $audit) {}

    /** @return Collection<int, ResearchCeiling> */
    public function openTo(User $reader): Collection
    {
        if (array_filter(self::PERMISSIONS, static fn (string $one): bool => ! $reader->hasPermission($one)) !== []) {
            return new Collection;
        }

        return ResearchCeiling::query()->with('setBy')->orderBy('id')->get()
            ->filter(fn (ResearchCeiling $one): bool => $this->isOpenTo($one, $reader))->values();
    }

    /** @return list<int>|null */
    public function companiesUnder(ResearchCeiling $ceiling): ?array
    {
        return $this->ceilings->companiesUnder($ceiling);
    }

    /**
     * @param  array{name: string, reaches_all: bool, companies: list<int>, module: ?string, provider: ?string, month_usd: ?string, month_pages: ?int, because: ?string, is_on: bool}  $says
     * @return array{0: ResearchCeiling|null, 1: list<string>}
     */
    public function set(?ResearchCeiling $ceiling, array $says, User $by): array
    {
        $companies = $says['reaches_all'] ? [] : array_values(array_unique($says['companies']));
        $problems = array_values(array_unique(array_filter([
            $says['reaches_all'] && ! $by->is_owner ? 'not_permitted' : null,
            ! $says['reaches_all'] && count($companies) < 2 ? 'two_companies_at_least' : null,
            $says['month_usd'] === null && $says['month_pages'] === null ? 'bounds_nothing' : null,
            // Who answers is known of a payment and not of a page.
            $says['provider'] !== null && $says['month_pages'] !== null ? 'pages_have_no_provider' : null,
            ...array_map(static fn (int $id): ?string => CompaniesInReach::whyNot($by, $id) === null ? null : 'unknown_company', $companies),
        ])));

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($ceiling, $says, $companies, $by): ResearchCeiling {
            $row = $ceiling === null ? new ResearchCeiling : ResearchCeiling::query()->whereKey($ceiling->id)->lockForUpdate()->firstOrFail();
            $before = $row->exists ? [...$row->getAttributes(), 'companies' => $this->companiesUnder($row)] : [];
            $row->fill([...array_diff_key($says, ['companies' => 0]), 'set_by' => $by->id])->save();
            ResearchCeilingCompany::query()->where('research_ceiling_id', $row->id)->whereNotIn('legal_entity_id', $companies)->delete();

            foreach ($companies as $id) {
                ResearchCeilingCompany::query()->firstOrCreate(['research_ceiling_id' => $row->id, 'legal_entity_id' => $id]);
            }

            $this->ledger->keepUnder($row);
            $this->audit->log('research.ceiling_set', $row, ['before' => $before, 'after' => [...$row->getAttributes(), 'companies' => $companies]], [], $by);

            return $row->refresh();
        }), []];
    }

    public function isOpenTo(ResearchCeiling $ceiling, User $reader): bool
    {
        return $ceiling->reaches_all
            ? (bool) $reader->is_owner
            : array_filter((array) $this->companiesUnder($ceiling), static fn (int $id): bool => CompaniesInReach::whyNot($reader, $id) !== null) === [];
    }
}
