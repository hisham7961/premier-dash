<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Intelligence\Audit\LinkedCompanies;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\IntercompanyMatching;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The approved links between the owner's entities, as they stand when they are asked for.
 *
 * Here because it joins two modules that may not import each other. What answers what is decided by
 * the same rules as on the page that shows two entities' ledgers side by side, so that the checks and
 * that page never say two things of one document.
 */
final class ApprovedCompanyLinks implements LinkedCompanies
{
    /** Every day there is: the caller has already chosen which documents to ask about. */
    private const EVER = ['0001-01-01', '9999-12-31'];

    private const STATES = ['posted' => RelatedDealings::POSTED, 'cancel' => RelatedDealings::CANCELLED];

    public function joinedTo(int $companyId, array $others): array
    {
        $entities = self::entities([$companyId, ...$others]);
        $own = $entities[$companyId] ?? null;

        if ($own === null) {
            return [];
        }

        $joined = self::inForceOf($own)
            ->get(['legal_entity_id', 'counterparty_legal_entity_id'])
            ->flatMap(static fn (object $link): array => [(int) $link->legal_entity_id, (int) $link->counterparty_legal_entity_id])
            ->push($own)->all();

        return array_values(array_filter(
            $others,
            static fn (int $other): bool => $other !== $companyId && in_array($entities[$other] ?? null, $joined, true),
        ));
    }

    public function paired(int $companyId, int $otherId): array
    {
        $entities = self::entities([$companyId, $otherId]);
        [$ours, $theirs] = [$entities[$companyId] ?? null, $entities[$otherId] ?? null];

        if ($ours === null || $theirs === null || $ours === $theirs) {
            return [];
        }

        // Under the link that stands today. What was paired under one that was taken back went with it.
        return DB::table('intercompany_links')
            ->whereIn('intercompany_relationship_id', self::inForceOf($ours)
                ->where('legal_entity_id', min($ours, $theirs))
                ->where('counterparty_legal_entity_id', max($ours, $theirs))
                ->select('id'))
            ->whereNotNull('invoice_id')
            ->get(['legal_entity_id', 'invoice_id', 'counterparty_invoice_id'])
            ->mapWithKeys(static fn (object $pair): array => (int) $pair->legal_entity_id === $ours
                ? [(int) $pair->invoice_id => (int) $pair->counterparty_invoice_id]
                : [(int) $pair->counterparty_invoice_id => (int) $pair->invoice_id])
            ->all();
    }

    public function answers(array $ours, array $theirs, array $paired): array
    {
        $links = array_map(
            static fn (int $one, int $other): array => [self::key($one), self::key($other), 0],
            array_keys($paired),
            array_values($paired),
        );
        $answers = [];

        // What one sold the other bought, so each is looked for among the other kind.
        foreach ([[Invoice::CUSTOMER_TYPES, Invoice::SUPPLIER_TYPES], [Invoice::SUPPLIER_TYPES, Invoice::CUSTOMER_TYPES]] as [$here, $there]) {
            foreach (IntercompanyMatching::of(self::rows($ours, $here), self::rows($theirs, $there), $links, ...self::EVER) as $row) {
                if ($row['ours'] !== null && ($row['theirs'] !== null || in_array('several_could_be_it', $row['why'], true))) {
                    $answers[$row['ours']['id']] = $row['theirs']['id'] ?? null;
                }
            }
        }

        return $answers;
    }

    /**
     * The entity whose books each of these companies keeps, where somebody has verified that it does.
     *
     * @param  list<int>  $companyIds
     * @return array<int, int> company => entity
     */
    private static function entities(array $companyIds): array
    {
        return DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->whereIn('company_id', $companyIds)
            ->pluck('legal_entity_id', 'company_id')
            ->map(intval(...))->all();
    }

    /** The links in force that this entity is one side of. */
    private static function inForceOf(int $entity): Builder
    {
        return DB::table('intercompany_relationships')
            ->where('state', CrossBorderVocabulary::RELATIONSHIP_IN_FORCE)
            ->where(static fn (Builder $either): Builder => $either->where('legal_entity_id', $entity)->orWhere('counterparty_legal_entity_id', $entity));
    }

    private static function key(int $record): string
    {
        return 'document:'.$record;
    }

    /**
     * @param  array<int, object>  $documents
     * @param  list<string>  $types
     * @return list<array<string, mixed>>
     */
    private static function rows(array $documents, array $types): array
    {
        return array_values(array_map(static fn (object $document): array => [
            'key' => self::key((int) $document->record_id),
            'id' => (int) $document->record_id,
            'name' => $document->name,
            'reference' => $document->ref,
            'on' => substr((string) $document->on_date, 0, 10),
            'state' => self::STATES[$document->state] ?? RelatedDealings::DRAFT,
            'reverses' => in_array($document->type, ['out_refund', 'in_refund'], true),
            'currency' => (string) $document->currency,
            'total' => $document->total,
            'untaxed' => $document->untaxed,
        ], array_filter($documents, static fn (object $document): bool => in_array($document->type, $types, true))));
    }
}
