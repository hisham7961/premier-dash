<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Intelligence\Audit\RegistrationNumbers;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The related parties recorded for a company's legal entity, found among its Odoo contacts.
 *
 * Here because it joins two modules that may not import each other. A person may have recorded one in
 * two places: on the register, where they chose the contact, or among the facts of the entity, where
 * they wrote a registration number to find it by. Either way it counts only when a person recorded it
 * (a model's proposal does not) and only for the days it was recorded for. The entity is reached
 * through its verified link to the company, the same link that lets a reader of the company reach it.
 */
final class RecordedRelatedParties implements RelatedParties
{
    /** What the register calls a relationship, in words. */
    private const BASES = [
        CrossBorderVocabulary::COMMON_OWNERSHIP => ['Common ownership', 'ملكية مشتركة'],
        CrossBorderVocabulary::CONTROL => ['Control', 'سيطرة'],
        CrossBorderVocabulary::COMMON_KEY_MANAGEMENT => ['The same people run both', 'الإدارة العليا نفسها'],
        CrossBorderVocabulary::GROUP_MEMBERSHIP => ['Same group', 'مجموعة واحدة'],
    ];

    public function of(int $companyId, string $from, string $to): ?array
    {
        $connectionId = Company::query()->whereKey($companyId)->value('odoo_connection_id');

        if ($connectionId === null) {
            return null;
        }

        // The register first: where both name a contact, the words shown are the register's.
        $parties = [
            ...self::onTheRegister($companyId, (int) $connectionId, $from, $to),
            ...self::amongTheFacts($companyId, (int) $connectionId, $from, $to),
        ];

        return $parties === [] ? null : $parties;
    }

    /** @return list<RelatedParty> */
    private static function onTheRegister(int $companyId, int $connectionId, string $from, string $to): array
    {
        $rows = self::standing('related_parties', 'superseded_by_id', $companyId, $from, $to)
            ->leftJoin('partners as chosen', static fn (JoinClause $join): JoinClause => $join
                ->on('chosen.id', '=', 'r.partner_id')
                ->where('chosen.odoo_connection_id', $connectionId))
            ->selectRaw('r.basis, r.effective_from, r.effective_to, r.counterparty_legal_entity_id as entity, chosen.odoo_id as contact')
            ->get();

        // Whoever answers for the business is the business: its people and its addresses. One that Odoo
        // has since removed is still who the older documents were with.
        $under = DB::table('partners')
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('commercial_partner_odoo_id', $rows->pluck('contact')->filter()->unique()->values()->all())
            ->orderBy('odoo_id')
            ->get(['odoo_id', 'commercial_partner_odoo_id'])
            ->groupBy('commercial_partner_odoo_id');

        $companies = DB::table('legal_entity_companies')
            ->where('odoo_connection_id', $connectionId)
            ->where('link_state', 'verified')
            ->whereIn('legal_entity_id', $rows->pluck('entity')->filter()->unique()->values()->all())
            ->orderBy('company_id')
            ->get(['legal_entity_id', 'company_id'])
            ->groupBy('legal_entity_id');

        return $rows->map(static fn (object $row): RelatedParty => new RelatedParty(
            $row->contact === null ? [] : array_values(array_unique([
                (int) $row->contact, ...$under->get($row->contact, collect())->map(static fn (object $contact): int => (int) $contact->odoo_id)->all(),
            ])),
            self::BASES[$row->basis][0] ?? (string) $row->basis,
            substr((string) $row->effective_from, 0, 10),
            $row->effective_to === null ? null : substr((string) $row->effective_to, 0, 10),
            self::BASES[$row->basis][1] ?? null,
            $companies->get((int) $row->entity, collect())->map(static fn (object $company): int => (int) $company->company_id)->all(),
        ))->all();
    }

    /** @return list<RelatedParty> */
    private static function amongTheFacts(int $companyId, int $connectionId, string $from, string $to): array
    {
        $facts = self::standing('legal_entity_facts', 'withdrawn_at', $companyId, $from, $to)
            ->where('r.fact_key', LegalFactKey::RELATED_PARTY)
            ->selectRaw("r.effective_from, r.effective_to, r.value->>'identifier' as identifier, r.value->>'relationship' as relationship")
            ->get();

        $numbers = $facts->map(static fn (object $fact): ?string => RegistrationNumbers::plain($fact->identifier));
        $contacts = RegistrationNumbers::contacts($connectionId, $numbers->filter()->unique()->values()->all());

        return $facts->map(static fn (object $fact, int $place): RelatedParty => new RelatedParty(
            $numbers[$place] === null ? [] : $contacts[$numbers[$place]],
            trim((string) $fact->relationship) === '' ? null : trim((string) $fact->relationship),
            substr((string) $fact->effective_from, 0, 10),
            $fact->effective_to === null ? null : substr((string) $fact->effective_to, 0, 10),
        ))->all();
    }

    /**
     * What a person recorded for the company's entity that held on some day of the period.
     *
     * One that something else followed held until then, and its dates say so. One recorded in error never did:
     * the register marks it with the row that put it right, and a fact with the day it was taken back.
     */
    private static function standing(string $table, string $mistaken, int $companyId, string $from, string $to): Builder
    {
        return DB::table($table.' as r')
            ->whereIn('r.legal_entity_id', DB::table('legal_entity_companies')
                ->where('company_id', $companyId)
                ->where('link_state', 'verified')
                ->select('legal_entity_id'))
            ->whereIn('r.provenance', LegalFactKey::AUTHORITATIVE)
            ->whereNull('r.'.$mistaken)
            ->where('r.effective_from', '<=', $to)
            ->where(static fn (Builder $until): Builder => $until->whereNull('r.effective_to')->orWhere('r.effective_to', '>=', $from))
            ->orderBy('r.id');
    }
}
