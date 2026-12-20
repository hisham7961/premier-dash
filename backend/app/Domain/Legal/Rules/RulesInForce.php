<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * Which approved rules speak on a date — the one walk from a jurisdiction to the rule versions
 * that may decide something, shared by every engine that needs it.
 *
 * Two conditions, and they are different questions that both have to be answered yes.
 * **Activation** says the curators stand behind a version: somebody with the grant approved it,
 * and `LegalRuleRegistry` would not let them without a cited, accepted source text. **In force**
 * says when it applies. A version activated this morning that takes effect next quarter says
 * nothing about this quarter, and a superseded version still decides the periods it governed —
 * which is why an obligation filed last year names the version it was decided under and that
 * version stays readable.
 *
 * ## Why this is a class rather than two private methods
 *
 * It was two private methods, in `ObligationEngine`, and the tax engine needed the same walk. The
 * owner's standing instruction is that there are to be no duplicate systems, and a second copy of
 * "which rules apply" is the worst thing to have two of: the copies drift, one of them starts
 * admitting a version the other refuses, and the symptom is two screens disagreeing about what the
 * business owes with nothing in either to say why.
 *
 * `$kinds` is the caller's, because what counts as a rule that can decide something depends on the
 * question. An obligation is owed by a filing requirement or a registration threshold; a tax
 * position is estimated from a rate and narrowed by an exemption. Neither list is the other's.
 */
final class RulesInForce
{
    /**
     * The real packs of a jurisdiction whose active version speaks on a date.
     *
     * `real()` excludes the sandbox packs the Country Builder writes while a curator is still
     * drafting: a draft pack is a workspace, and nothing in it may decide anything.
     *
     * @return list<array{0: CountryPack, 1: CountryPackVersion}>
     */
    public function packVersionsFor(int $jurisdictionId, string $date): array
    {
        $found = [];

        foreach (CountryPack::query()->real()->where('jurisdiction_id', $jurisdictionId)->get() as $pack) {
            $version = $pack->versions()
                ->where('status', CountryPackVersion::ACTIVE)
                ->whereNotNull('effective_from')
                ->whereDate('effective_from', '<=', $date)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
                ->orderByDesc('effective_from')
                ->first();

            if ($version instanceof CountryPackVersion) {
                $found[] = [$pack, $version];
            }
        }

        return $found;
    }

    /**
     * The rule versions in this pack version, of these kinds, in force on a date.
     *
     * @param  list<string>  $kinds  `RuleOutcome` kinds the caller can act on
     * @return list<array{0: LegalRule, 1: LegalRuleVersion}>
     */
    public function ruleVersionsIn(CountryPackVersion $packVersion, string $date, array $kinds): array
    {
        $found = [];

        $versions = LegalRuleVersion::query()
            ->where('country_pack_version_id', $packVersion->id)
            ->where('status', LegalRuleVersion::ACTIVE)
            ->inForceOn($date)
            ->with(['rule'])
            ->get();

        foreach ($versions as $version) {
            $rule = $version->rule;

            if ($rule instanceof LegalRule && in_array($rule->kind, $kinds, true)) {
                $found[] = [$rule, $version];
            }
        }

        return $found;
    }

    /**
     * Both walks at once: every rule version of these kinds that speaks for this jurisdiction on
     * this date, whichever pack it came from.
     *
     * @param  list<string>  $kinds
     * @return list<array{0: LegalRule, 1: LegalRuleVersion}>
     */
    public function forJurisdiction(int $jurisdictionId, string $date, array $kinds): array
    {
        $found = [];

        foreach ($this->packVersionsFor($jurisdictionId, $date) as [, $packVersion]) {
            foreach ($this->ruleVersionsIn($packVersion, $date, $kinds) as $pair) {
                $found[] = $pair;
            }
        }

        return $found;
    }
}
