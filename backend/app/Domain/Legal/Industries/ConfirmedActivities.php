<?php

declare(strict_types=1);

namespace App\Domain\Legal\Industries;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleReach;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Illuminate\Support\Collection;

/**
 * What somebody confirmed that each of several companies does, as of the day it is there.
 *
 * {@see BusinessScope} answers for one company, with the licence kept apart from the practice. Here
 * it is only what a rule may be answered from: coded, and checked by somebody.
 */
final class ConfirmedActivities
{
    /**
     * @param  Collection<int, LegalEntity>|null  $companies  with the place of each, or null for every one in scope
     * @return array<int, list<string>> by the company's number. One with nothing confirmed is not in it
     */
    public static function of(?Collection $companies = null): array
    {
        $clock = new EntityClock;
        $days = ($companies ?? LegalEntity::query()->with('jurisdiction')->get())->mapWithKeys(
            static fn (LegalEntity $company): array => [(int) $company->id => $clock->today($company)->toDateString()],
        )->all();
        $held = [];

        foreach (LegalEntityFact::query()
            ->whereIn('legal_entity_id', array_keys($days))
            ->whereIn('fact_key', RuleReach::ACTIVITY_FACTS)
            ->where('provenance', LegalFactKey::VERIFIED)
            ->whereNull('withdrawn_at')
            ->get(['id', 'legal_entity_id', 'fact_key', 'value', 'effective_from', 'effective_to']) as $fact) {
            $company = (int) $fact->legal_entity_id;
            $code = is_array($fact->value) && is_string($fact->value['code'] ?? null) ? trim($fact->value['code']) : '';

            if ($code !== '' && $fact->effective_from->toDateString() <= $days[$company]
                && ($fact->effective_to === null || $fact->effective_to->toDateString() >= $days[$company])) {
                $held[$company][$code] = $code;
            }
        }

        return array_map(static function (array $codes): array {
            sort($codes);

            return $codes;
        }, $held);
    }
}
