<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Intelligence\Audit\RegistrationNumbers;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * The related parties recorded on a company's legal entity, found among its Odoo contacts.
 *
 * Here because it joins two modules that may not import each other. A party counts only when a
 * person recorded it (a model's proposal does not) and only for the days it was recorded for, and
 * it is matched to a contact by registration number alone. The entity is reached through its
 * verified link to the company, which is the same link that lets a reader of the company reach it.
 */
final class RecordedRelatedParties implements RelatedParties
{
    public function of(int $companyId, string $from, string $to): ?array
    {
        $connectionId = Company::query()->whereKey($companyId)->value('odoo_connection_id');

        $facts = DB::table('legal_entity_facts as f')
            ->whereIn('f.legal_entity_id', DB::table('legal_entity_companies')
                ->where('company_id', $companyId)
                ->where('link_state', 'verified')
                ->select('legal_entity_id'))
            ->where('f.fact_key', LegalFactKey::RELATED_PARTY)
            ->whereIn('f.provenance', LegalFactKey::AUTHORITATIVE)
            ->whereNull('f.superseded_by_id')
            ->where('f.effective_from', '<=', $to)
            ->where(static fn ($until) => $until->whereNull('f.effective_to')->orWhere('f.effective_to', '>=', $from))
            ->orderBy('f.id')
            ->selectRaw("f.effective_from, f.effective_to, f.value->>'identifier' as identifier, f.value->>'relationship' as relationship")
            ->get();

        if ($connectionId === null || $facts->isEmpty()) {
            return null;
        }

        $numbers = $facts->map(static fn (object $fact): ?string => RegistrationNumbers::plain($fact->identifier));
        $contacts = RegistrationNumbers::contacts((int) $connectionId, $numbers->filter()->unique()->values()->all());

        return $facts->map(static fn (object $fact, int $place): RelatedParty => new RelatedParty(
            $numbers[$place] === null ? [] : $contacts[$numbers[$place]],
            trim((string) $fact->relationship) === '' ? null : trim((string) $fact->relationship),
            substr((string) $fact->effective_from, 0, 10),
            $fact->effective_to === null ? null : substr((string) $fact->effective_to, 0, 10),
        ))->all();
    }
}
