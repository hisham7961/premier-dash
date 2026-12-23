<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\CrossBorderPresence;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use Carbon\CarbonImmutable;

/**
 * What an entity has on the ground, whichever of the two registers it is written in: a presence that
 * somebody described, or a place on the entity's own register that no presence names.
 *
 * One reader, so that a warehouse entered among the places of a company answers a rule about
 * warehouses without being entered a second time. An address says that there is a place and of what
 * kind. How many people work in it, and for how long, is a question it does not answer.
 */
final class OnTheGround
{
    /** Two lists of kinds, and a rule may ask for one of either. */
    public const KINDS = [...CrossBorderVocabulary::PRESENCE_KINDS, 'branch', 'establishment', 'representative_office'];

    /** @return list<array{table: string, id: int, name: string|null, jurisdiction: Jurisdiction, values: array<string, mixed>}> */
    public static function recordedOn(LegalEntity $entity, CarbonImmutable $on): array
    {
        $presences = CrossBorderPresence::query()->with('jurisdiction')
            ->where('legal_entity_id', $entity->id)
            ->authoritative()->standingOn($on)
            ->orderBy('id')->get();

        $places = LegalEntityEstablishment::query()->with('jurisdiction')
            ->where('legal_entity_id', $entity->id)
            ->whereKeyNot($presences->pluck('legal_entity_establishment_id')->filter()->all())
            ->openOn($on)
            ->orderBy('id')->get();

        $found = [];

        foreach ($presences as $presence) {
            $found[] = [
                'table' => 'cross_border_presences', 'id' => (int) $presence->id, 'name' => $presence->description,
                'jurisdiction' => $presence->jurisdiction, 'values' => $presence->attributesForRules(),
            ];
        }

        foreach ($places as $place) {
            $where = $place->jurisdiction ?? Jurisdiction::query()->where('country_code', $place->country_code)->where('level', 'country')->first();

            // One nobody placed anywhere is in no country a rule could ask about.
            if ($where === null) {
                continue;
            }

            $found[] = [
                'table' => 'legal_entity_establishments', 'id' => (int) $place->id, 'name' => $place->name, 'jurisdiction' => $where,
                'values' => [
                    RecordAttribute::PRESENCE_KIND => $place->kind,
                    RecordAttribute::HAS_PREMISES => true,
                    RecordAttribute::PERSONNEL_COUNT => null,
                    RecordAttribute::DAYS_PRESENT => null,
                    RecordAttribute::AGENT_CONCLUDES_CONTRACTS => null,
                ],
            ];
        }

        return $found;
    }
}
