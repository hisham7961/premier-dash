<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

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
     * version that decided every period it was in force for. The live walk asked about 2024 after the
     * 2025 rate landed therefore answers "no rule". It keeps that meaning; this adds the other one.
     *
     * ## The chain decides, not the calendar
     *
     * Several readable versions of one rule usually cover the same date, and that is ordinary rather
     * than a defect: nobody knows when a law will change on the day it is recorded, so a version is
     * activated with no end date, the database then freezes its dates, and it still "covers" every
     * year after its successor took over. What settles it is recorded: a version can only be
     * activated by naming the live one it supersedes, so the versions of a rule form a chain, and on
     * any date the governing version is the one nothing else covering that date has replaced.
     *
     * Comparing `effective_from` instead looks equivalent and is not. A curator who learns that a
     * rate started a year earlier than first recorded activates a successor with an *earlier* start,
     * and "the latest start wins" would hand every period back to the version they had just replaced.
     *
     * ## Across pack versions, because that is where a successor lives
     *
     * A published pack version refuses new rules, so a rule and its replacement are normally in two
     * different pack versions, both readable, both possibly covering the date. Settling each pack
     * version on its own would answer with both rates at once. Three consequences are handled here:
     *
     * - a rule the later pack version **does not carry at all** was dropped by it, and stops
     *   governing from that pack version's own first day — which is what the live walk says too;
     * - a rule it carries with a **later** start leaves the earlier version governing until then;
     * - a **withdrawn** pack version still replaces what it superseded and governs nothing itself.
     *   Bringing its predecessor back would present an answer nobody stands behind any more, for
     *   exactly the dates somebody took the answer away from.
     *
     * ## Two versions with no link between them is reported, never resolved
     *
     * The registry cannot produce that; a data repair could. The strictly later start is taken, and
     * where the starts are equal the pair is returned as ambiguous. Choosing by id or by the order
     * rows came back in would be this platform deciding which law applied by an accident of storage.
     *
     * ## Two clocks
     *
     * `$date` is when the law speaks. `$knownAt` is when this platform is asked: given a past
     * instant, the answer is the one it would have given then, before whatever it has learned since.
     * Both are needed to explain an old filing, because "that was the law" and "that was what we
     * knew of the law" are different defences.
     *
     * @param  list<string>  $kinds  `RuleOutcome` kinds the caller can act on
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    public function governingOn(int $jurisdictionId, string $date, array $kinds, ?CarbonInterface $knownAt = null): array
    {
        return $this->settledOn($this->historyOf($jurisdictionId, $kinds, $knownAt), $date);
    }

    /**
     * The dates on which a rule of these kinds started or stopped speaking, strictly inside a window.
     *
     * What a period needs in order to know the law did not move inside it. A period whose rate
     * changed on its fifteenth day has no single governing version, and the only answers available
     * are to apportion — which invents a rule the law may not state — or to say so. §11's audit says
     * so, and this is how it knows to.
     *
     * Read by asking {@see self::settledOn()} at the window's first day and again at every date
     * inside it where anything opens or closes, and comparing. Listing the windows' own edges would
     * be shorter and would report changes that never happened: a version corrected away before it
     * governed anything still has a start date.
     *
     * Two things that are not changes. One effective on the window's own first day, which is that
     * window's law. And a version restating its predecessor word for word, which happens to every
     * rule each time its pack is republished: either version gives the same answer, so there is
     * nothing to apportion, and reporting it would withhold a figure over a change of paperwork.
     *
     * @param  list<string>  $kinds
     * @return list<array{date: string, rule_key: string, rule_version_id: int, edge: string}>
     */
    public function changesWithin(int $jurisdictionId, string $from, string $to, array $kinds): array
    {
        $history = $this->historyOf($jurisdictionId, $kinds);
        $byId = [];
        $dates = [];

        foreach ([...$history['rules'], ...$history['packs']] as $row) {
            $opens = $row->effective_from?->toDateString();
            $closes = $row->effective_to?->copy()->addDay()->toDateString();

            foreach ([$opens, $closes] as $date) {
                if ($date !== null && $date > $from && $date <= $to) {
                    $dates[$date] = true;
                }
            }
        }

        foreach ($history['rules'] as $version) {
            $byId[(int) $version->id] = $version;
        }

        ksort($dates);

        $changes = [];
        $before = self::versionsByRule($this->settledOn($history, $from));

        foreach (array_keys($dates) as $date) {
            $after = self::versionsByRule($this->settledOn($history, $date));

            foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $rule) {
                $old = $before[$rule] ?? [];
                $new = $after[$rule] ?? [];

                if ($old === $new || $this->sayTheSame($old, $new, $byId)) {
                    continue;
                }

                foreach (array_diff($old, $new) as $id) {
                    // The last day it spoke, which is the day before anything changed.
                    $changes[] = $this->edge($byId[$id], CarbonImmutable::parse($date)->subDay()->toDateString(), 'ceases');
                }

                foreach (array_diff($new, $old) as $id) {
                    $changes[] = $this->edge($byId[$id], $date, 'takes_effect');
                }
            }

            $before = $after;
        }

        usort($changes, static fn (array $a, array $b): int => [$a['date'], $a['rule_key'], $a['rule_version_id']]
            <=> [$b['date'], $b['rule_key'], $b['rule_version_id']]);

        return $changes;
    }

    /**
     * Everything a past date in this jurisdiction may be answered from, read once.
     *
     * `real()` still excludes the Country Builder's sandbox packs: a draft pack is a workspace, and
     * nothing in it ever decided anything, in the past or now. The supersession links are read for
     * every version of these rules, readable or not, because a chain with a link missing in the
     * middle is two chains, and two chains is an ambiguity nobody created.
     *
     * With an instant, whatever was put in force after it is left out, and so is every replacement
     * and withdrawal made after it. A version whose day of activation nobody recorded was not known
     * on any past day this can vouch for, so it is left out as well.
     *
     * @param  list<string>  $kinds
     * @return array{
     *     packs: array<int, CountryPackVersion>,
     *     pack_replaced_by: array<int, ?int>,
     *     withdrawn: array<int, bool>,
     *     rules: list<LegalRuleVersion>,
     *     replaced_by: array<int, ?int>,
     * }
     */
    private function historyOf(int $jurisdictionId, array $kinds, ?CarbonInterface $knownAt = null): array
    {
        $known = static fn (mixed $at): bool => $knownAt === null || ($at !== null && $at <= $knownAt);
        $packs = [];

        $packVersions = CountryPackVersion::query()
            ->whereIn('country_pack_id', CountryPack::query()->real()
                ->where('jurisdiction_id', $jurisdictionId)->select('id'))
            ->whereIn('status', CountryPackVersion::READABLE)
            ->get();

        foreach ($packVersions as $packVersion) {
            if ($known($packVersion->activated_at)) {
                $packs[(int) $packVersion->id] = $packVersion;
            }
        }

        $rules = [];

        $versions = LegalRuleVersion::query()
            ->whereIn('country_pack_version_id', array_keys($packs))
            ->whereIn('status', LegalRuleVersion::READABLE)
            ->with(['rule'])
            ->orderBy('id')
            ->get();

        foreach ($versions as $version) {
            if ($version->rule instanceof LegalRule && in_array($version->rule->kind, $kinds, true) && $known($version->activated_at)) {
                $rules[] = $version;
            }
        }

        $chain = LegalRuleVersion::query()
            ->whereIn('legal_rule_id', array_unique(array_map(
                static fn (LegalRuleVersion $version): int => (int) $version->legal_rule_id,
                $rules,
            )))
            ->get(['id', 'superseded_by_id', 'activated_at'])
            ->keyBy('id');

        $replacedBy = [];

        foreach ($chain as $link) {
            $successor = $link->superseded_by_id === null ? null : (int) $link->superseded_by_id;
            $replacedBy[(int) $link->id] = $successor !== null && $known($chain->get($successor)?->activated_at) ? $successor : null;
        }

        $packReplacedBy = $withdrawn = [];

        foreach ($packs as $id => $pack) {
            $successor = $pack->superseded_by_id === null ? null : (int) $pack->superseded_by_id;
            $packReplacedBy[$id] = $successor !== null && ($knownAt === null || isset($packs[$successor])) ? $successor : null;
            $withdrawn[$id] = $pack->wasWithdrawn() && $known($pack->withdrawn_at);
        }

        return [
            'packs' => $packs,
            'pack_replaced_by' => $packReplacedBy,
            'withdrawn' => $withdrawn,
            'rules' => $rules,
            'replaced_by' => $replacedBy,
        ];
    }

    /**
     * One date, answered from a history already read.
     *
     * @param  array{packs: array<int, CountryPackVersion>, pack_replaced_by: array<int, ?int>, withdrawn: array<int, bool>, rules: list<LegalRuleVersion>, replaced_by: array<int, ?int>}  $history
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    private function settledOn(array $history, string $date): array
    {
        /** @var array<int, array<int, true>> $carried which rules each pack version carries */
        $carried = [];

        foreach ($history['rules'] as $version) {
            $carried[(int) $version->country_pack_version_id][(int) $version->legal_rule_id] = true;
        }

        /** @var array<int, list<LegalRuleVersion>> $byRule */
        $byRule = [];

        foreach ($history['rules'] as $version) {
            $pack = $history['packs'][(int) $version->country_pack_version_id];
            $rule = (int) $version->legal_rule_id;

            if (! $version->spokeOn($date) || ! $pack->spokeOn($date)) {
                continue;
            }

            foreach (self::successorsOf((int) $pack->id, $history['pack_replaced_by']) as $later) {
                $replacement = $history['packs'][$later] ?? null;

                if ($replacement?->spokeOn($date) === true && ! isset($carried[$later][$rule])) {
                    continue 2;
                }
            }

            $byRule[$rule][] = $version;
        }

        $governing = [];
        $ambiguous = [];

        foreach ($byRule as $ruleId => $candidates) {
            $ids = array_map(static fn (LegalRuleVersion $version): int => (int) $version->id, $candidates);

            $standing = array_values(array_filter(
                $candidates,
                static fn (LegalRuleVersion $version): bool => array_intersect(
                    self::successorsOf((int) $version->id, $history['replaced_by']),
                    $ids,
                ) === [],
            ));

            $latest = max(array_map(
                static fn (LegalRuleVersion $version): string => (string) $version->effective_from?->toDateString(),
                $standing,
            ));

            $leaders = array_values(array_filter(
                $standing,
                static fn (LegalRuleVersion $version): bool => $version->effective_from?->toDateString() === $latest,
            ));

            /** @var LegalRule $rule */
            $rule = $leaders[0]->rule;

            if (count($leaders) > 1) {
                $ambiguous[] = [
                    'rule_key' => (string) $rule->key,
                    'rule_id' => $ruleId,
                    'version_ids' => array_map(static fn (LegalRuleVersion $version): int => (int) $version->id, $leaders),
                ];

                continue;
            }

            if (! $history['withdrawn'][(int) $leaders[0]->country_pack_version_id]) {
                $governing[] = [$rule, $leaders[0]];
            }
        }

        return ['governing' => $governing, 'ambiguous' => $ambiguous];
    }

    /**
     * Everything that replaced this row, directly or through a chain of replacements.
     *
     * The visited check is not decoration: nothing in the schema forbids a cycle through three rows,
     * and an endless walk inside a sweep is a request that never answers.
     *
     * @param  array<int, ?int>  $links
     * @return list<int>
     */
    private static function successorsOf(int $id, array $links): array
    {
        $found = [];
        $next = $links[$id] ?? null;

        while ($next !== null && $next !== $id && ! in_array($next, $found, true)) {
            $found[] = $next;
            $next = $links[$next] ?? null;
        }

        return $found;
    }

    /**
     * @param  array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>}  $settled
     * @return array<int, list<int>>
     */
    private static function versionsByRule(array $settled): array
    {
        $found = [];

        foreach ($settled['governing'] as [$rule, $version]) {
            $found[(int) $rule->id] = [(int) $version->id];
        }

        foreach ($settled['ambiguous'] as $clash) {
            $found[$clash['rule_id']] = $clash['version_ids'];
        }

        return $found;
    }

    /**
     * Whether one version replaced another without changing what the rule says.
     *
     * @param  list<int>  $old
     * @param  list<int>  $new
     * @param  array<int, LegalRuleVersion>  $byId
     */
    private function sayTheSame(array $old, array $new, array $byId): bool
    {
        if (count($old) !== 1 || count($new) !== 1) {
            return false;
        }

        return $byId[$old[0]]->saysTheSameAs($byId[$new[0]]);
    }

    /** @return array{date: string, rule_key: string, rule_version_id: int, edge: string} */
    private function edge(LegalRuleVersion $version, string $date, string $edge): array
    {
        return [
            'date' => $date,
            'rule_key' => (string) $version->rule?->key,
            'rule_version_id' => (int) $version->id,
            'edge' => $edge,
        ];
    }
}
