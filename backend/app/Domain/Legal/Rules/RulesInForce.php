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

    /**
     * Which versions **governed** a past date, superseded ones included — the historical walk, and
     * the piece V4 §11 is built on.
     *
     * {@see self::forJurisdiction()} answers "what applies now", and narrows to `active` to do it.
     * That is right for today and wrong for history: the moment a curator activates a successor,
     * `LegalRuleRegistry::activate()` marks the predecessor `superseded`, and the predecessor is the
     * version that decided every period it was in force for. Asking the live walk about 2024 after
     * the 2025 rate landed therefore answers "no rule", and a historical audit built on it would
     * report the whole of 2024 as uncheckable — or, worse, if someone later widened the filter, it
     * would judge 2024 on 2025's rate. §11's own words: *"resolve the law in force at each
     * transaction's own date"*. Both models already carry the vocabulary for it —
     * `LegalRuleVersion::READABLE` is `[active, superseded]` and its own docblock says "a superseded
     * version still decides the periods it governed" — so this is the walk that finally uses it.
     *
     * ## Why this is not just the live walk with a wider status filter
     *
     * Because widening the filter in place would change what *today* means. `activate()` sets the
     * predecessor's status and its `superseded_by_id`; it does **not** close its `effective_to`,
     * which the database has frozen on an active row and which therefore has to be set before
     * activation or not at all. So a pack whose curator superseded a version without first closing
     * its window has two readable versions covering today, and a widened live walk would hand
     * `RateDecision` two rates where it used to see one — turning a settled estimate into "several
     * rates apply" across every existing caller. The live walk keeps its meaning; this one adds the
     * other.
     *
     * ## Several versions covering one date is reported, never resolved
     *
     * Where two readable versions of the same rule both cover the date, the later `effective_from`
     * is taken **only** if it is strictly later. Where they share one, there is no fact of the
     * matter about which the curator meant and the pair is returned as ambiguous for somebody to
     * fix. Choosing between them by id, by status or by the order rows came back in would be this
     * platform deciding which law applied by an accident of storage — the same judgement
     * `RateDecision` records about two rates that disagree.
     *
     * @param  list<string>  $kinds  `RuleOutcome` kinds the caller can act on
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    public function governingOn(int $jurisdictionId, string $date, array $kinds): array
    {
        $governing = [];
        $ambiguous = [];

        foreach ($this->readablePackVersionsFor($jurisdictionId, $date) as $packVersion) {
            $versions = LegalRuleVersion::query()
                ->where('country_pack_version_id', $packVersion->id)
                ->inForceOn($date)
                ->with(['rule'])
                ->get();

            /** @var array<int, list<LegalRuleVersion>> $byRule */
            $byRule = [];

            foreach ($versions as $version) {
                $rule = $version->rule;

                if ($rule instanceof LegalRule && in_array($rule->kind, $kinds, true)) {
                    $byRule[(int) $rule->id][] = $version;
                }
            }

            foreach ($byRule as $ruleId => $candidates) {
                $rule = $candidates[0]->rule;

                if (! $rule instanceof LegalRule) {
                    continue;
                }

                // `inForceOn` already orders by `effective_from` descending, but the grouping above
                // does not preserve that promise across a relation load, so the winner is chosen
                // here rather than assumed.
                $latest = null;

                foreach ($candidates as $candidate) {
                    $from = $candidate->effective_from?->toDateString();

                    if ($from !== null && ($latest === null || $from > $latest)) {
                        $latest = $from;
                    }
                }

                $leaders = array_values(array_filter(
                    $candidates,
                    static fn (LegalRuleVersion $v): bool => $v->effective_from?->toDateString() === $latest,
                ));

                if (count($leaders) > 1) {
                    $ambiguous[] = [
                        'rule_key' => (string) $rule->key,
                        'rule_id' => $ruleId,
                        'version_ids' => array_map(static fn (LegalRuleVersion $v): int => (int) $v->id, $leaders),
                    ];

                    continue;
                }

                $governing[] = [$rule, $leaders[0]];
            }
        }

        return ['governing' => $governing, 'ambiguous' => $ambiguous];
    }

    /**
     * The dates on which a rule of these kinds started or stopped speaking, strictly inside a window.
     *
     * What a period needs in order to know the law did not move inside it. A period whose rate
     * changed on its fifteenth day has no single governing version, and the only answers available
     * are to apportion — which invents a rule the law may not state — or to say so. §11's audit says
     * so, and this is how it knows to.
     *
     * Strictly inside: a change effective on the period's own first day is the period's rate, not a
     * change within it, and a change effective the day after the period ends belongs to the next
     * one. Both boundaries are therefore excluded, and both are off-by-one errors waiting to be
     * written the other way.
     *
     * @param  list<string>  $kinds
     * @return list<array{date: string, rule_key: string, rule_version_id: int, edge: string}>
     */
    public function changesWithin(int $jurisdictionId, string $from, string $to, array $kinds): array
    {
        $changes = [];
        $seen = [];

        // Both ends of the window, because a version that governs the start may be replaced by one
        // that only appears in the walk at the end — and the pack version itself may differ between
        // the two dates.
        foreach ([$from, $to] as $probe) {
            foreach ($this->readablePackVersionsFor($jurisdictionId, $probe) as $packVersion) {
                if (in_array((int) $packVersion->id, $seen, true)) {
                    continue;
                }

                $seen[] = (int) $packVersion->id;

                $versions = LegalRuleVersion::query()
                    ->where('country_pack_version_id', $packVersion->id)
                    ->whereIn('status', LegalRuleVersion::READABLE)
                    ->with(['rule'])
                    ->get();

                foreach ($versions as $version) {
                    $rule = $version->rule;

                    if (! $rule instanceof LegalRule || ! in_array($rule->kind, $kinds, true)) {
                        continue;
                    }

                    $opens = $version->effective_from?->toDateString();
                    $closes = $version->effective_to?->toDateString();

                    if ($opens !== null && $opens > $from && $opens <= $to) {
                        $changes[] = [
                            'date' => $opens,
                            'rule_key' => (string) $rule->key,
                            'rule_version_id' => (int) $version->id,
                            'edge' => 'takes_effect',
                        ];
                    }

                    // A version whose window closes before the period's last day stops speaking
                    // inside it, which leaves the rest of the period to whatever replaced it — the
                    // same straddle seen from the other side. The day the window closes is the last
                    // day it speaks, so a close on the period's own end date is not a change within.
                    if ($closes !== null && $closes >= $from && $closes < $to) {
                        $changes[] = [
                            'date' => $closes,
                            'rule_key' => (string) $rule->key,
                            'rule_version_id' => (int) $version->id,
                            'edge' => 'ceases',
                        ];
                    }
                }
            }
        }

        usort($changes, static fn (array $a, array $b): int => [$a['date'], $a['rule_key'], $a['rule_version_id']]
            <=> [$b['date'], $b['rule_key'], $b['rule_version_id']]);

        return $changes;
    }

    /**
     * Pack versions of a jurisdiction's real packs that a past date may be answered from.
     *
     * The historical counterpart of {@see self::packVersionsFor()}, and it differs in exactly one
     * respect: a superseded pack version is readable, because the rules it carried are the rules
     * that were published while it was in force. `real()` still excludes the Country Builder's
     * sandbox packs — a draft pack is a workspace and nothing in it ever decided anything, in the
     * past or now.
     *
     * Where several readable versions of one pack cover the date, all of them are walked rather than
     * the newest taken. Narrowing here would hide the ambiguity that `governingOn()` exists to
     * report, and a pack with two versions covering one date is a defect somebody has to see.
     *
     * @return list<CountryPackVersion>
     */
    private function readablePackVersionsFor(int $jurisdictionId, string $date): array
    {
        $found = [];

        foreach (CountryPack::query()->real()->where('jurisdiction_id', $jurisdictionId)->get() as $pack) {
            foreach ($pack->versions()->inForceOn($date)->get() as $version) {
                $found[] = $version;
            }
        }

        return $found;
    }
}
