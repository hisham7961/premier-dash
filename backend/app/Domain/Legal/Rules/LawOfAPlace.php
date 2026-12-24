<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Support\ReadOnce;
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
        $up = self::upFrom($jurisdictionId);

        return $up === [] ? [$jurisdictionId] : array_map(static fn (Jurisdiction $one): int => (int) $one->id, $up);
    }

    /**
     * A place and every place above it, the nearest first; none where it is not on record.
     *
     * @return list<Jurisdiction>
     */
    public static function upFrom(int $jurisdictionId): array
    {
        return ReadOnce::of(
            'up from '.$jurisdictionId,
            static fn (): array => Jurisdiction::query()->find($jurisdictionId)?->lineage() ?? [],
        );
    }

    /**
     * Whether somebody approved a pack for this place or for what it is part of, up to its country. A bloc of
     * countries does not speak for one of them: its customs say nothing of whether anybody read the country's law.
     */
    public function covers(int $jurisdictionId, string $date): bool
    {
        foreach (self::upFrom($jurisdictionId) as $one) {
            if ((int) $one->id !== $jurisdictionId && $one->level === JurisdictionRegistry::BLOC) {
                continue;
            }

            if ($this->rules->covers((int) $one->id, $date)) {
                return true;
            }
        }

        return false;
    }

    /**
     * As {@see RulesInForce::governingOn()} answers for one jurisdiction, for all that reach this one.
     *
     * @param  list<string>  $kinds
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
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

    /**
     * Why a version is not the law of this place on this day, or nothing where it is.
     *
     * Each reason is a different thing to do next, so none of them is folded into another. A rule
     * nobody approved is named with the state it is in: "cannot be used" would leave a reader
     * wondering whether the law was wrong or merely unread.
     *
     * @return list<string>
     */
    public function whyItDoesNotGovern(int $jurisdictionId, LegalRuleVersion $version, string $date): array
    {
        if (! in_array((string) $version->status, [LegalRuleVersion::ACTIVE, LegalRuleVersion::SUPERSEDED], true)) {
            return ['not_an_approved_rule:'.$version->status];
        }

        $found = $this->governingOn($jurisdictionId, $date, [(string) $version->rule?->kind]);

        foreach ($found['ambiguous'] as $contested) {
            if (in_array((int) $version->id, array_map(intval(...), $contested['version_ids']), true)) {
                return ['two_versions_claim_the_day'];
            }
        }

        foreach ($found['governing'] as [, $governing]) {
            if ((int) $governing->id === (int) $version->id) {
                return [];
            }
        }

        return [in_array((int) $version->packVersion?->pack?->jurisdiction_id, self::reaching($jurisdictionId), true)
            ? 'not_in_force_on:'.$date
            : 'another_jurisdictions_rule'];
    }
}
