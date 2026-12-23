<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Models\IntercompanyLink;
use App\Models\IntercompanyRelationship;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/**
 * The one door between two of the owner's entities.
 *
 * It opens while the two have an approved link and the reader holds both of them, companies
 * included. Every read comes back here, so taking the link away closes the next one and not the
 * next save. A closed door gives one answer: naming what is missing would say that there is
 * something on the other side.
 */
final readonly class TwoSides
{
    public function __construct(private LegalEntityContext $entities, private CompanyContext $companies) {}

    /** An entity this reader holds whole: the grant to it, and to every company whose books it has. */
    public function held(?int $entityId): ?LegalEntity
    {
        if ($entityId === null || ! $this->entities->isGranted($entityId)) {
            return null;
        }

        $entity = LegalEntity::query()->withoutLegalEntityScope()->find($entityId);

        return $entity instanceof LegalEntity
            && array_diff(EntityBooks::verifiedCompanies($entity), $this->companies->grantedIds()) === []
                ? $entity : null;
    }

    /**
     * Every entity this reader holds whole. What they have selected to look at does not matter: a
     * link is between two entities, and their companies are seldom selected together.
     *
     * @return list<LegalEntity>
     */
    public function everyHeld(): array
    {
        return array_values(array_filter(array_map($this->held(...), $this->entities->grantedIds())));
    }

    /**
     * What stands between two entities this reader holds both of: asked for, in force, or nothing.
     * One pair is one row whichever side asks, with the lower id first.
     */
    public function between(int $one, int $other): ?IntercompanyRelationship
    {
        if (! $this->entities->isGranted($one) || $this->held($one) === null || $this->held($other) === null) {
            return null;
        }

        return IntercompanyRelationship::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', min($one, $other))
            ->where('counterparty_legal_entity_id', max($one, $other))
            ->where('state', '<>', CrossBorderVocabulary::RELATIONSHIP_REVOKED)
            ->first();
    }

    /**
     * Both sides, or null whatever the reason.
     *
     * @return array{relationship: IntercompanyRelationship, theirs: LegalEntity, links: Collection<int, IntercompanyLink>}|null
     */
    public function open(LegalEntity $ours, ?int $otherId): ?array
    {
        if ($otherId === null || ! $this->entities->isGranted($otherId)) {
            return null;
        }

        $relationship = $this->between((int) $ours->id, $otherId);

        return $relationship?->state !== CrossBorderVocabulary::RELATIONSHIP_IN_FORCE ? null : [
            'relationship' => $relationship,
            'theirs' => $this->held($otherId),
            'links' => IntercompanyLink::query()->withoutLegalEntityScope()
                ->where('intercompany_relationship_id', $relationship->id)->get(),
        ];
    }

    /**
     * A paper in the other side's file that this reader could open there. Asked for only once
     * {@see self::open()} has said that the two are open to each other.
     */
    public function document(int $theirEntity, int $id): ?LegalDocument
    {
        return ! $this->entities->isGranted($theirEntity) ? null : LegalDocument::query()->withoutLegalEntityScope()
            ->openToWhoeverAsks()->where('legal_entity_id', $theirEntity)->find($id);
    }

    /**
     * Every link between two entities this reader holds both of, in any state.
     *
     * @return Collection<int, IntercompanyRelationship>
     */
    public function relationships(): Collection
    {
        return IntercompanyRelationship::query()->withoutLegalEntityScope()
            ->orderByDesc('id')->get()
            ->filter(fn (IntercompanyRelationship $row): bool => $this->entities->isGranted((int) $row->legal_entity_id)
                && $this->held((int) $row->legal_entity_id) !== null
                && $this->held((int) $row->counterparty_legal_entity_id) !== null)
            ->values();
    }
}
