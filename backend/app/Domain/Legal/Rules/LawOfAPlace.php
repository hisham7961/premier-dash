<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * The approved rules that reach a place: its own, and those of everything it is part of.
 *
 * A company in an emirate answers to the emirate and to the country above it, and that is how its
 * obligations are worked out. A plan or a comparison that read the emirate's own rules alone would
 * say that nothing is asked there, about a place whose national law is on file.
 */
final class LawOfAPlace
{
    public function __construct(private readonly RulesInForce $rules = new RulesInForce) {}

    /**
     * The place, then what it is part of, nearest first.
     *
     * @return list<int>
     */
    public static function reaching(int $jurisdictionId): array
    {
        $place = Jurisdiction::query()->find($jurisdictionId);

        return $place === null
            ? [$jurisdictionId]
            : array_map(static fn (Jurisdiction $one): int => (int) $one->id, $place->lineage());
    }

    /**
     * As {@see RulesInForce::governingOn()} answers for one jurisdiction, for all that reach this one.
     *
     * @param  list<string>  $kinds
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    public function governingOn(int $jurisdictionId, string $date, array $kinds): array
    {
        $found = ['governing' => [], 'ambiguous' => []];

        foreach (self::reaching($jurisdictionId) as $id) {
            $here = $this->rules->governingOn($id, $date, $kinds);
            $found['governing'] = [...$found['governing'], ...$here['governing']];
            $found['ambiguous'] = [...$found['ambiguous'], ...$here['ambiguous']];
        }

        return $found;
    }
}
