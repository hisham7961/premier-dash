<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Support\ReadOnce;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which approved rules speak on a date — the one walk from a jurisdiction to the rule versions
 * that may decide something, shared by every engine that needs it.
 *
 * Two conditions, and they are different questions that both have to be answered yes.
 * **Activation** says the curators stand behind a version: somebody with the grant approved it,
 * and `LegalRuleRegistry` would not let them without a cited, accepted source text. **In force**
 * says when it applies. A version activated this morning that takes effect next quarter says
 * nothing about this quarter, and a superseded version still decides the periods it governed.
 *
 * ## One walk, for today and for history
 *
 * There used to be two. The one for today read only `active` versions, and `active` is what a
 * version becomes when it is approved rather than when it starts: publishing next year's rates in
 * December marked this year's superseded and left December with no rate at all, and approving a
 * successor inside a pack still in draft did the same before anything was published. Today is a
 * date like any other, so it is answered by the walk that answers for one.
 *
 * `$kinds` is the caller's, because what counts as a rule that can decide something depends on the
 * question. An obligation is owed by a filing requirement or a registration threshold; a tax
 * position is estimated from a rate and narrowed by an exemption. Neither list is the other's.
 */
final class RulesInForce
{
    /**
     * Which versions governed a date, and which rules nobody can settle for it.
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
     *   governing from that pack version's own first day;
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
     * A caller says so in its own answer: a rule left out in silence reads as a rule that is not
     * there.
     *
     * Every version comes back with its rule, its pack version and its pack already read.
     *
     * ## Two clocks
     *
     * `$date` is when the law speaks. `$knownAt` is when this platform is asked: given a past
     * instant, the answer is the one it would have given then, before whatever it has learned since.
     * Both are needed to explain an old filing, because "that was the law" and "that was what we
     * knew of the law" are different defences.
     *
     * @param  int|list<int>  $jurisdiction  one place, or it and what it is part of: {@see LawOfAPlace::reaching()}
     * @param  list<string>  $kinds  `RuleOutcome` kinds the caller can act on
     * @param  ?Closure(LegalRule, LegalRuleVersion): bool  $about  which of them the question is about
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    public function governingOn(int|array $jurisdiction, string $date, array $kinds, ?Closure $about = null, ?CarbonInterface $knownAt = null): array
    {
        $history = $this->historyOf($jurisdiction, $kinds, $knownAt);
        $supposed = $knownAt === null ? SupposedLaw::of($kinds) : null;
        $settled = $this->settledOn($history, $supposed->day ?? $date);

        return self::only($supposed?->over($settled, (array) $jurisdiction, $kinds) ?? $settled, self::byId($history), $about);
    }

    /**
     * One rule on one date, for a caller that was told which rule to ask.
     *
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    public function ofRule(LegalRule $rule, string $date): array
    {
        return $this->settledOn($this->historyOfRule($rule), $date);
    }

    /**
     * Whether this version is the one that governed a date.
     *
     * Its status cannot answer that: a version replaced by one that starts next year is superseded
     * and still the law, and the one replacing it is active and is not yet.
     */
    public function governs(LegalRuleVersion $version, string $date): bool
    {
        $rule = $version->rule;

        if (! $rule instanceof LegalRule) {
            return false;
        }

        foreach ($this->ofRule($rule, $date)['governing'] as [, $governing]) {
            return (int) $governing->id === (int) $version->id;
        }

        return false;
    }

    /**
     * The last day a version that governs a date goes on governing, or null where nothing on record ends it.
     *
     * Its own dates do not say. They were settled before anybody knew what would follow, so a version
     * replaced from July has no end written on it, and told by its dates alone the old rate reads as the
     * rate from then on.
     */
    public function governsUntil(LegalRuleVersion $version, string $date): ?string
    {
        $rule = $version->rule;

        if (! $rule instanceof LegalRule) {
            return $version->effective_to?->toDateString();
        }

        $history = $this->historyOfRule($rule);

        foreach (self::edgesWithin($history, $date, '9999-12-31') as $edge) {
            $governing = array_map(static fn (array $pair): int => (int) $pair[1]->id, $this->settledOn($history, $edge)['governing']);

            if (! in_array((int) $version->id, $governing, true)) {
                return CarbonImmutable::parse($edge)->subDay()->toDateString();
            }
        }

        return null;
    }

    /**
     * Two versions of one rule claiming one date, as a sentence somebody can act on.
     *
     * @param  non-empty-list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>  $ambiguous
     * @return array{0: string, 1: string} in English and in Arabic
     */
    public static function whyAmbiguous(array $ambiguous): array
    {
        [$named, $namedAr] = RuleName::several($ambiguous);

        return [
            'Two approved versions of '.$named.' claim the same dates and neither replaces the other, so which of them is the law is not settled.',
            'نسختان معتمدتان من '.$namedAr.' تشملان التواريخ نفسها ولا تحلّ إحداهما محلّ الأخرى، فلا يُحسم أيُّهما القانون.',
        ];
    }

    /**
     * Whether any approved pack spoke for this jurisdiction on a date.
     *
     * Not whether the law is fully covered: one topic's pack is coverage of that topic. It is the
     * question behind "nothing is held here", which has to be asked before an empty list of rules
     * can be read as anything.
     */
    public function covers(int $jurisdictionId, string $date): bool
    {
        return CountryPack::query()->real()->where('jurisdiction_id', $jurisdictionId)->with('versions')->get()
            ->contains(static fn (CountryPack $pack): bool => LawOnADay::of($pack, $date)->isInForce());
    }

    /**
     * A period cut where the law moved, each stretch with what governed it.
     *
     * A period whose rate changed on its fifteenth day has no single governing version. Taking the
     * one in force at either end puts the wrong rate on part of it, and dividing the total by days
     * invents an apportionment the law may not make. Each stretch here has one state of the law from
     * its first day to its last, so what happened in it can be judged by the rule of its own date.
     *
     * A period the law did not move in comes back as one stretch. A version that restates its
     * predecessor word for word does not cut it, and the stretch names the version that opened it.
     * So does every period while a law is supposed: {@see SupposedLaw} takes that of one day for all of it.
     *
     * @param  int|list<int>  $jurisdiction  as for {@see self::governingOn()}
     * @param  list<string>  $kinds
     * @param  ?Closure(LegalRule, LegalRuleVersion): bool  $about  which of them the question is about,
     *                                                              so that a change to another tax does
     *                                                              not cut this one's period
     * @return non-empty-list<array{
     *     from: string,
     *     to: string,
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
     * }>
     */
    public function stretchesOf(int|array $jurisdiction, string $from, string $to, array $kinds, ?Closure $about = null): array
    {
        if (SupposedLaw::of($kinds) !== null) {
            return [['from' => $from, 'to' => $to, ...$this->governingOn($jurisdiction, $from, $kinds, $about)]];
        }

        $history = $this->historyOf($jurisdiction, $kinds);
        $byId = self::byId($history);
        $starts = [$from];
        $settled = [self::only($this->settledOn($history, $from), $byId, $about)];

        foreach (self::edgesWithin($history, $from, $to) as $date) {
            $next = self::only($this->settledOn($history, $date), $byId, $about);
            $last = array_key_last($settled);

            if ($this->sameLaw(self::versionsByRule($settled[$last]), self::versionsByRule($next), $byId)) {
                continue;
            }

            $starts[] = $date;
            $settled[] = $next;
        }

        $stretches = [];

        foreach ($starts as $index => $start) {
            $after = $starts[$index + 1] ?? null;

            $stretches[] = [
                'from' => $start,
                'to' => $after === null ? $to : CarbonImmutable::parse($after)->subDay()->toDateString(),
                ...$settled[$index],
            ];
        }

        return $stretches;
    }

    /**
     * Everything a date in this jurisdiction may be answered from, read once.
     *
     * `real()` excludes the Country Builder's sandbox packs: a draft pack is a workspace, and
     * nothing in it ever decided anything, in the past or now.
     *
     * @param  int|list<int>  $jurisdiction
     * @param  list<string>  $kinds
     * @return array{
     *     packs: array<int, CountryPackVersion>,
     *     pack_replaced_by: array<int, ?int>,
     *     withdrawn: array<int, bool>,
     *     rules: list<LegalRuleVersion>,
     *     replaced_by: array<int, ?int>,
     * }
     */
    private function historyOf(int|array $jurisdiction, array $kinds, ?CarbonInterface $knownAt = null): array
    {
        $read = fn (): array => $this->read(
            CountryPack::query()->whereIn('jurisdiction_id', (array) $jurisdiction),
            LegalRule::query()->whereIn('kind', $kinds),
            $knownAt,
        );

        // What was known on an earlier day is asked for one answer at a time.
        return $knownAt === null
            ? ReadOnce::of('rules of '.implode(',', (array) $jurisdiction).': '.implode(',', $kinds), $read)
            : $read();
    }

    /**
     * The same for one rule, whatever its kind.
     *
     * @return array{
     *     packs: array<int, CountryPackVersion>,
     *     pack_replaced_by: array<int, ?int>,
     *     withdrawn: array<int, bool>,
     *     rules: list<LegalRuleVersion>,
     *     replaced_by: array<int, ?int>,
     * }
     */
    private function historyOfRule(LegalRule $rule): array
    {
        return ReadOnce::of('rule '.$rule->country_pack_id.': '.$rule->id, fn (): array => $this->read(
            CountryPack::query()->whereKey($rule->country_pack_id),
            LegalRule::query()->whereKey($rule->id),
        ));
    }

    /**
     * The supersession links are read for every version of these rules, readable or not, because a
     * chain with a link missing in the middle is two chains, and two chains is an ambiguity nobody
     * created.
     *
     * With an instant, whatever was put in force after it is left out, and so is every replacement
     * and withdrawal made after it. A version whose day of activation nobody recorded was not known
     * on any past day this can vouch for, so it is left out as well.
     *
     * @param  Builder<CountryPack>  $among
     * @param  Builder<LegalRule>  $asked
     * @return array{
     *     packs: array<int, CountryPackVersion>,
     *     pack_replaced_by: array<int, ?int>,
     *     withdrawn: array<int, bool>,
     *     rules: list<LegalRuleVersion>,
     *     replaced_by: array<int, ?int>,
     * }
     */
    private function read(Builder $among, Builder $asked, ?CarbonInterface $knownAt = null): array
    {
        $known = static fn (mixed $at): bool => $knownAt === null || ($at !== null && $at <= $knownAt);
        $packs = $among->real()->get()->keyBy('id');
        $rules = $asked->whereIn('country_pack_id', $packs->modelKeys())->get()->keyBy('id');
        $packVersions = [];

        foreach (CountryPackVersion::query()
            ->whereIn('country_pack_id', $packs->modelKeys())
            ->whereIn('status', CountryPackVersion::READABLE)
            ->get() as $packVersion) {
            if ($known($packVersion->activated_at)) {
                $packVersions[(int) $packVersion->id] = $packVersion->setRelation('pack', $packs[$packVersion->country_pack_id]);
            }
        }

        $versions = [];

        foreach (LegalRuleVersion::query()
            ->whereIn('legal_rule_id', $rules->modelKeys())
            ->whereIn('country_pack_version_id', array_keys($packVersions))
            ->whereIn('status', LegalRuleVersion::READABLE)
            ->orderBy('id')
            ->get() as $version) {
            if (! $known($version->activated_at)) {
                continue;
            }

            /** @var LegalRule $rule */
            $rule = $rules[$version->legal_rule_id];
            $version->setRelation('rule', $rule);
            $version->setRelation('packVersion', $packVersions[(int) $version->country_pack_version_id]);
            $versions[] = $version;
        }

        $chain = LegalRuleVersion::query()
            ->whereIn('legal_rule_id', array_unique(array_map(
                static fn (LegalRuleVersion $version): int => (int) $version->legal_rule_id,
                $versions,
            )))
            ->get(['id', 'superseded_by_id', 'activated_at'])
            ->keyBy('id');

        $replacedBy = [];

        foreach ($chain as $link) {
            $successor = $link->superseded_by_id === null ? null : (int) $link->superseded_by_id;
            $replacedBy[(int) $link->id] = $successor !== null && $known($chain->get($successor)?->activated_at) ? $successor : null;
        }

        $packReplacedBy = $withdrawn = [];

        foreach ($packVersions as $id => $pack) {
            $successor = $pack->superseded_by_id === null ? null : (int) $pack->superseded_by_id;
            $packReplacedBy[$id] = $successor !== null && ($knownAt === null || isset($packVersions[$successor])) ? $successor : null;
            $withdrawn[$id] = $pack->wasWithdrawn() && $known($pack->withdrawn_at);
        }

        return [
            'packs' => $packVersions,
            'pack_replaced_by' => $packReplacedBy,
            'withdrawn' => $withdrawn,
            'rules' => $versions,
            'replaced_by' => $replacedBy,
        ];
    }

    /**
     * Every date strictly inside a window where a version or its pack opens or has just closed.
     *
     * @param  array{packs: array<int, CountryPackVersion>, pack_replaced_by: array<int, ?int>, withdrawn: array<int, bool>, rules: list<LegalRuleVersion>, replaced_by: array<int, ?int>}  $history
     * @return list<string>
     */
    private static function edgesWithin(array $history, string $from, string $to): array
    {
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

        ksort($dates);

        return array_map(strval(...), array_keys($dates));
    }

    /**
     * What was settled, narrowed to what the question is about.
     *
     * After the rules are settled and never before: a rule that stops being about sales tax in July
     * still governed it until then, and leaving its later version out of the reading would make the
     * pack look as if it had dropped the rule.
     *
     * @param  array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}  $settled
     * @param  array<int, LegalRuleVersion>  $byId
     * @param  ?Closure(LegalRule, LegalRuleVersion): bool  $about
     * @return array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}
     */
    private static function only(array $settled, array $byId, ?Closure $about): array
    {
        if ($about === null) {
            return $settled;
        }

        return [
            'governing' => array_values(array_filter(
                $settled['governing'],
                static fn (array $pair): bool => $about($pair[0], $pair[1]),
            )),
            // One of the versions being about it is enough: which of them stands is the question.
            'ambiguous' => array_values(array_filter(
                $settled['ambiguous'],
                static fn (array $clash): bool => array_filter(
                    $clash['version_ids'],
                    static fn (int $id): bool => $about($byId[$id]->rule, $byId[$id]),
                ) !== [],
            )),
        ];
    }

    /**
     * @param  array{packs: array<int, CountryPackVersion>, pack_replaced_by: array<int, ?int>, withdrawn: array<int, bool>, rules: list<LegalRuleVersion>, replaced_by: array<int, ?int>}  $history
     * @return array<int, LegalRuleVersion>
     */
    private static function byId(array $history): array
    {
        $byId = [];

        foreach ($history['rules'] as $version) {
            $byId[(int) $version->id] = $version;
        }

        return $byId;
    }

    /**
     * One date, answered from a history already read.
     *
     * @param  array{packs: array<int, CountryPackVersion>, pack_replaced_by: array<int, ?int>, withdrawn: array<int, bool>, rules: list<LegalRuleVersion>, replaced_by: array<int, ?int>}  $history
     * @return array{
     *     governing: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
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

        // In the order the rules were written, whichever version of each answers: a caller that
        // names the first of several agreeing rules must name the same one after a republication.
        ksort($byRule);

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
                    'title' => (string) $rule->title,
                    'title_ar' => (string) ($rule->title_ar ?? $rule->title),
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
     * @param  array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}  $settled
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
     * Whether two readings of the same rules would give every question the same answer.
     *
     * @param  array<int, list<int>>  $before
     * @param  array<int, list<int>>  $after
     * @param  array<int, LegalRuleVersion>  $byId
     */
    private function sameLaw(array $before, array $after, array $byId): bool
    {
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $rule) {
            $old = $before[$rule] ?? [];
            $new = $after[$rule] ?? [];

            if ($old !== $new && ! $this->sayTheSame($old, $new, $byId)) {
                return false;
            }
        }

        return true;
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
}
