<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleReach;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whose law may reach a legal entity on a date: where it is, and where it only deals.
 *
 * An entity registered in an emirate answers to the emirate and to the country above it, so each
 * jurisdiction brings its lineage. Establishments count while they are open and registrations while
 * they are in force: a branch closed last year does not create this year's obligations.
 *
 * One walk, because "which law applies here" and "whose rules are missing here" have to be asked of
 * the same list. If they were not, a country could be in neither.
 */
final class EntityJurisdictions
{
    /** @return list<int> the nearest first, then what is above it */
    public static function idsOn(LegalEntity $entity, string $date): array
    {
        $ids = [];

        foreach (self::on($entity, $date) as $jurisdiction) {
            $ids[] = (int) $jurisdiction->id;
        }

        return $ids;
    }

    /** @return list<Jurisdiction> */
    public static function on(LegalEntity $entity, string $date): array
    {
        $direct = [];

        if ($entity->jurisdiction_id !== null) {
            $direct[] = (int) $entity->jurisdiction_id;
        }

        $inView = app(LegalEntityContext::class);
        $establishments = $inView->once("where {$entity->id} has a place on {$date}", static fn (): Collection => $entity->establishments()
            ->whereNotNull('jurisdiction_id')
            ->where(fn ($q) => $q->whereNull('opened_on')->orWhereDate('opened_on', '<=', $date))
            ->where(fn ($q) => $q->whereNull('closed_on')->orWhereDate('closed_on', '>=', $date))
            ->pluck('jurisdiction_id'));

        $registrations = $inView->once("where {$entity->id} is registered on {$date}", static fn (): Collection => $entity->registrations()
            ->whereNotNull('jurisdiction_id')
            // One that was given up since was in force until the day it ended, where that day is known.
            ->where(fn ($q) => $q->where('status', 'active')
                ->orWhere(fn ($over) => $over->whereIn('status', ['deregistered', 'expired'])->whereNotNull('effective_to')))
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->pluck('jurisdiction_id'));

        foreach ([$establishments, $registrations] as $set) {
            foreach ($set as $id) {
                $direct[] = (int) $id;
            }
        }

        $found = [];

        foreach (array_values(array_unique($direct)) as $id) {
            foreach (LawOfAPlace::upFrom($id) as $node) {
                $found[(int) $node->id] ??= $node;
            }
        }

        return array_values($found);
    }

    /**
     * The jurisdictions this entity is not in and is recorded as dealing with, and the facts that
     * say so.
     *
     * An asserted market makes the question askable and never answerable: the rule is put, and
     * answers `unknown` until somebody has verified the fact. What a model proposed is not read.
     *
     * @param  list<int>  $present  what {@see self::idsOn()} answered with
     * @param  array<int, list<string>>  $recorded  countries reached by a shipment or a presence on record
     * @return array<int, list<string>>
     */
    public static function dealtWith(LegalEntity $entity, CarbonImmutable $asOf, array $present, array $recorded = []): array
    {
        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('fact_key', RuleReach::MARKET_FACTS)
            ->authoritative()
            ->effectiveOn($asOf)
            ->orderBy('id')
            ->get(['id', 'legal_entity_id', 'fact_key', 'value']);

        $found = array_diff_key($recorded, array_flip($present));

        foreach ($facts as $fact) {
            $value = is_array($fact->value) ? $fact->value : [];
            $within = fn () => Jurisdiction::query()->where('country_code', (string) ($value['country'] ?? ''));

            // A region the registry does not hold in that country falls back to the country, which
            // is what the fact says for certain.
            $jurisdiction = $within()->where('code', (string) ($value['jurisdiction_code'] ?? ''))->first()
                ?? $within()->where('level', 'country')->first();

            foreach ($jurisdiction?->lineage() ?? [] as $node) {
                if (! in_array((int) $node->id, $present, true)) {
                    $found[(int) $node->id][] = (string) $fact->fact_key;
                }
            }
        }

        return array_map(static fn (array $keys): array => array_values(array_unique($keys)), $found);
    }
}
