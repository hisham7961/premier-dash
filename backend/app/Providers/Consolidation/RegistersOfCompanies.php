<?php

declare(strict_types=1);

namespace App\Providers\Consolidation;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Consolidation\Ports\CompanyRegisters;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\FiscalCalendar;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What the registers of legal entities say of the companies of a group, through the verified link
 * between a company and its entity.
 *
 * Here because it joins two modules that may not import each other. Four facts come out of it and
 * nothing else of an entity does: when its financial year ends, whether two companies are one legal
 * person, whether two are related, and which contact in one company's books is another company of the
 * group. Whoever asks holds the companies already.
 */
final readonly class RegistersOfCompanies implements CompanyRegisters
{
    public function __construct(private LegalEntityContext $entities) {}

    public function yearEnds(array $companyIds, string $on): array
    {
        $linked = self::linked($companyIds)->pluck('l.legal_entity_id', 'l.company_id')->map(intval(...))->all();
        $ends = [];

        foreach ($companyIds as $company) {
            $ends[$company] = isset($linked[$company]) ? $this->yearEnd($linked[$company], $on) : null;
        }

        return $ends;
    }

    public function oneLegalPerson(array $companyIds): array
    {
        return self::linked($companyIds)
            ->join('legal_entity_companies as o', static fn (JoinClause $join): JoinClause => $join
                ->on('o.legal_entity_id', '=', 'l.legal_entity_id')
                ->on('o.company_id', '>', 'l.company_id')
                ->where('o.link_state', LegalEntityCompany::VERIFIED))
            ->whereIn('o.company_id', $companyIds)
            ->orderBy('l.company_id')->orderBy('o.company_id')
            ->distinct()
            ->get(['l.company_id', 'o.company_id as other_id'])
            ->map(static fn (object $pair): array => [(int) $pair->company_id, (int) $pair->other_id])
            ->all();
    }

    /**
     * A relation that has ended still says who the contact is, so its dates are not asked. One a model
     * proposed, or that a later row put right, says nothing.
     */
    public function relatedPartners(array $companyIds): array
    {
        return self::linked($companyIds)
            ->join('related_parties as r', 'r.legal_entity_id', '=', 'l.legal_entity_id')
            ->join('companies as c', 'c.id', '=', 'l.company_id')
            ->join('partners as p', static fn (JoinClause $join): JoinClause => $join
                ->on('p.id', '=', 'r.partner_id')
                ->on('p.odoo_connection_id', '=', 'c.odoo_connection_id'))
            ->join('legal_entity_companies as o', static fn (JoinClause $join): JoinClause => $join
                ->on('o.legal_entity_id', '=', 'r.counterparty_legal_entity_id')
                ->where('o.link_state', LegalEntityCompany::VERIFIED))
            ->whereIn('o.company_id', $companyIds)
            ->whereColumn('o.company_id', '<>', 'l.company_id')
            ->whereNull('r.superseded_by_id')
            ->whereIn('r.provenance', LegalFactKey::AUTHORITATIVE)
            ->orderBy('r.id')->orderBy('o.company_id')
            ->get(['l.company_id', 'p.id as partner', 'o.company_id as other_id'])
            // One contact and two companies of that legal person: nothing says which of them it is.
            ->groupBy(static fn (object $row): string => $row->company_id.':'.$row->partner)
            ->filter(static fn ($rows): bool => $rows->pluck('other_id')->unique()->count() === 1)
            ->map(static fn ($rows): array => ['company' => (int) $rows[0]->company_id, 'partner' => (int) $rows[0]->partner, 'is' => (int) $rows[0]->other_id])
            ->values()->all();
    }

    /** Whichever of the two recorded it, and as above without asking whether it has ended. */
    public function related(array $companyIds): array
    {
        return self::linked($companyIds)
            ->join('related_parties as r', 'r.legal_entity_id', '=', 'l.legal_entity_id')
            ->join('legal_entity_companies as o', static fn (JoinClause $join): JoinClause => $join
                ->on('o.legal_entity_id', '=', 'r.counterparty_legal_entity_id')
                ->where('o.link_state', LegalEntityCompany::VERIFIED))
            ->whereIn('o.company_id', $companyIds)
            ->whereColumn('o.company_id', '<>', 'l.company_id')
            ->whereNull('r.superseded_by_id')
            ->whereIn('r.provenance', LegalFactKey::AUTHORITATIVE)
            ->orderBy('l.company_id')->orderBy('o.company_id')
            ->get(['l.company_id', 'o.company_id as other_id'])
            ->map(static fn (object $pair): array => [min((int) $pair->company_id, (int) $pair->other_id), max((int) $pair->company_id, (int) $pair->other_id)])
            ->unique()->values()->all();
    }

    /** Asked inside the one entity and on nobody's behalf, and only the day comes out. */
    private function yearEnd(int $entityId, string $on): ?string
    {
        return $this->entities->runOnly($entityId, static function () use ($entityId, $on): ?string {
            $entity = LegalEntity::query()->find($entityId);

            return $entity === null ? null : FiscalCalendar::of($entity)->yearOf($on)?->to->toDateString();
        });
    }

    /** @param  list<int>  $companyIds */
    private static function linked(array $companyIds): Builder
    {
        return DB::table('legal_entity_companies as l')->where('l.link_state', LegalEntityCompany::VERIFIED)->whereIn('l.company_id', $companyIds);
    }
}
