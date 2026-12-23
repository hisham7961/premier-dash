<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Rules\LawOnADay;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Rules\ShareOf;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use Illuminate\Support\Collection;

/**
 * How far the law of a place has got here, subject by subject.
 *
 * A place on the list is a place somebody typed in. What can be relied on is the subjects whose
 * pack is in force, and everything else is said for what it is: being written, waiting for a
 * signature, looked for and not found, or never looked at. There is no percentage, because a share
 * of a list of subjects says nothing about how much of the law is covered.
 */
final class PlaceCoverage
{
    /** @var list<string> */
    public const STANDINGS = [
        LawOnADay::IN_FORCE, LawOnADay::STARTS_LATER, LawOnADay::REVIEWED, LawOnADay::VERIFIED, LawOnADay::DRAFTED, LawOnADay::RESEARCHED,
        LawOnADay::NO_LONGER, LawOnADay::UNAVAILABLE, LawOnADay::UNSUPPORTED, LawOnADay::NOTHING,
    ];

    /** Work somebody has begun and nobody has finished. */
    private const IN_PREPARATION = [LawOnADay::REVIEWED, LawOnADay::VERIFIED, LawOnADay::DRAFTED, LawOnADay::RESEARCHED];

    /**
     * Every place, with how many of its subjects stand where.
     *
     * @return array<int, array{topics: array<string, int>, in_force: int, in_preparation: int, nothing: int, invented: int, summary: array{code: string, en: string, ar: string}}>
     */
    public static function ofEveryPlace(string $on): array
    {
        $packs = CountryPack::query()->real()->with('versions')->get()->groupBy('jurisdiction_id');
        $invented = CountryPack::query()->synthetic()->pluck('jurisdiction_id')->countBy();
        $places = [];

        foreach (Jurisdiction::query()->pluck('id') as $id) {
            $counts = array_fill_keys(self::STANDINGS, 0);
            $own = $packs->get($id, collect())->groupBy('topic');

            foreach (CountryPack::TOPICS as $topic) {
                $counts[LawOnADay::of($own->get($topic)?->first(), $on)->standing]++;
            }

            $places[(int) $id] = self::counted($counts, (int) $invented->get($id, 0));
        }

        return $places;
    }

    /**
     * One place, subject by subject: what is in force, what is being written, how many rules stand
     * where, the sources behind them and the day each was last read against its text.
     *
     * @return array{summary: array<string, mixed>, topics: list<array<string, mixed>>}
     */
    public static function of(Jurisdiction $place, string $on): array
    {
        $packs = CountryPack::query()->where('jurisdiction_id', $place->id)->with('versions')->get();
        $rules = LegalRule::query()->whereIn('country_pack_id', $packs->modelKeys())->get(['id', 'country_pack_id', 'kind', 'title', 'title_ar'])->keyBy('id');
        $versions = LegalRuleVersion::query()
            ->whereIn('legal_rule_id', $rules->keys())
            ->get(['id', 'legal_rule_id', 'country_pack_version_id', 'status', 'provenance', 'outcome'])
            ->groupBy(static fn (LegalRuleVersion $version): int => (int) $rules[$version->legal_rule_id]->country_pack_id);
        $trust = RuleProvenance::of($versions->flatten()->whereNotIn('status', [LegalRuleVersion::SUPERSEDED])->pluck('id'));

        $published = $packs->flatMap->versions
            ->filter(static fn (CountryPackVersion $version): bool => $version->isReadable())
            ->map(static fn (CountryPackVersion $version): int => (int) $version->id)->values()->all();
        $topics = [];
        $counts = array_fill_keys(self::STANDINGS, 0);
        $names = RuleCitation::topics();

        foreach (CountryPack::TOPICS as $topic) {
            $of = $packs->where('topic', $topic);
            $real = $of->first(static fn (CountryPack $pack): bool => ! $pack->isSynthetic());
            // A pack made to try things out is shown where there is no other, and says what it is.
            $pack = $real ?? $of->first();
            $standing = LawOnADay::of($real, $on)->standing;
            $counts[$standing]++;
            $law = LawOnADay::of($pack, $on);
            // The version that governs the day. Where none does, the one to speak of: it starts
            // later, or it was the last there was.
            $live = $law->version ?? $law->nearest;
            $own = $pack === null ? collect() : $versions->get((int) $pack->id, collect());
            $reads = self::sourcesOf($own, $live, $trust);

            $topics[] = [
                'topic' => $topic,
                'name' => $names[$topic],
                'standing' => self::worded($standing),
                'pack_id' => $pack === null ? null : (int) $pack->id,
                'pack' => $pack?->only(['id', 'code', 'title', 'title_ar']),
                'test_only' => $pack?->isSynthetic() ?? false,
                'status' => $live?->status,
                'version_label' => $live?->version_label,
                'effective_from' => $live?->effective_from?->toDateString(),
                'effective_to' => $live?->effective_to?->toDateString(),
                // No version in force is not a figure of zero. Nothing is held for this topic.
                'has_content' => $law->isInForce() && $real !== null,
                'waiting' => self::waiting($real, $live),
                'rules' => self::rulesByStatus($own, $published),
                'unread_shares' => self::unreadShares($own, $rules),
                'proposed_by_a_model' => $own->where('provenance', LegalRuleVersion::AI_PROPOSED)
                    ->whereNotIn('status', LegalRuleVersion::READABLE)->count(),
                ...$reads,
            ];
        }

        $invented = $packs->filter(static fn (CountryPack $pack): bool => $pack->isSynthetic())->count();

        return ['summary' => self::counted($counts, $invented), 'topics' => $topics];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function worded(string $standing): array
    {
        return ['code' => $standing, ...RuleWords::say('standing.'.$standing)];
    }

    /**
     * @param  array<string, int>  $counts  of the packs that hold law
     * @param  int  $invented  of those made up to try the software out, which add to nothing else here
     * @return array{topics: array<string, int>, in_force: int, in_preparation: int, nothing: int, invented: int, summary: array{code: string, en: string, ar: string}}
     */
    private static function counted(array $counts, int $invented): array
    {
        $inForce = $counts[LawOnADay::IN_FORCE];
        $code = $inForce > 0 ? 'some_in_force' : 'added_not_certified';

        return [
            'topics' => $counts,
            'in_force' => $inForce,
            'in_preparation' => array_sum(array_intersect_key($counts, array_flip(self::IN_PREPARATION))),
            'nothing' => $counts[LawOnADay::NOTHING],
            'invented' => $invented,
            'of' => count(CountryPack::TOPICS),
            'summary' => ['code' => $code, ...RuleWords::counted('place.'.$code, $inForce)],
        ];
    }

    /**
     * The newest version that is not in force, which is the one somebody is working on.
     *
     * @return ?array{version_id: int, version_label: string, standing: array{code: string, en: string, ar: string}}
     */
    private static function waiting(?CountryPack $pack, ?CountryPackVersion $live): ?array
    {
        $next = $pack?->versions->sortByDesc('id')->first(static fn (CountryPackVersion $version): bool => ! $version->isReadable()
            && ($live === null || $version->id > $live->id));

        return $next === null ? null : [
            'version_id' => (int) $next->id,
            'version_label' => (string) $next->version_label,
            'standing' => ['code' => (string) $next->status, ...RuleWords::say('status.'.$next->status)],
        ];
    }

    /**
     * A rule approved inside a pack nobody has published decides nothing yet, so it is counted apart.
     *
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @param  list<int>  $published
     * @return list<array{status: string, en: string, ar: string, count: int}>
     */
    private static function rulesByStatus(Collection $versions, array $published): array
    {
        $found = $versions->countBy(static fn (LegalRuleVersion $version): string => $version->isActive()
            && ! in_array((int) $version->country_pack_version_id, $published, true) ? 'awaits_its_pack' : $version->status);

        return array_values(array_map(
            static fn (string $status): array => ['status' => $status, ...RuleWords::say('status.'.$status), 'count' => $found[$status]],
            array_filter([...LegalRuleVersion::STATUSES, 'awaits_its_pack'], static fn (string $status): bool => $found->has($status)),
        ));
    }

    /**
     * The rules that say their percentage is a share of something nobody here can read. Each is still
     * used as it was approved, with the rate taken as the one of the tax, until a next version of it
     * says so in one of the words there are.
     *
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @param  Collection<int, LegalRule>  $rules  by their own number
     * @return list<array{version_id: int, title: string, title_ar: string|null, words: string}>
     */
    private static function unreadShares(Collection $versions, Collection $rules): array
    {
        $found = [];

        foreach ($versions->whereNotIn('status', [LegalRuleVersion::SUPERSEDED])->sortBy('id') as $version) {
            $rule = $rules[$version->legal_rule_id];
            $words = ShareOf::unread((string) $rule->kind, (array) $version->outcome);

            if ($words !== null) {
                $found[] = ['version_id' => (int) $version->id, 'title' => (string) $rule->title, 'title_ar' => $rule->title_ar, 'words' => str_replace('_', ' ', $words)];
            }
        }

        return $found;
    }

    /**
     * What the rules in force rest on, or what the ones being written do where none is in force.
     *
     * The day is the earliest of them: a subject was last read against its texts on the day the
     * most neglected of them was. Where one was never read by a person there is no such day, and
     * none is given.
     *
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @param  array<int, array<string, mixed>>  $trust
     * @return array{sources: list<array<string, mixed>>, last_verified_on: ?string, not_verified: int, rules_without_a_source: int}
     */
    private static function sourcesOf(Collection $versions, ?CountryPackVersion $live, array $trust): array
    {
        $asked = $live === null
            ? $versions->whereNotIn('status', LegalRuleVersion::READABLE)
            : $versions->where('country_pack_version_id', $live->id);
        $sources = [];
        $without = 0;

        foreach ($asked as $version) {
            $behind = $trust[(int) $version->id]['sources'] ?? [];
            $without += $behind === [] ? 1 : 0;

            foreach ($behind as $source) {
                $sources[$source['id'].'.'.$source['version_id']] = [
                    'id' => $source['id'],
                    'name' => $source['name'],
                    'name_ar' => $source['name_ar'],
                    'version_label' => $source['version_label'],
                    // A text accepted before comparisons were kept has the day it was accepted.
                    'verified_on' => $source['verification_state'] === LegalSourceVersion::HUMAN_VERIFIED ? ($source['compared_on'] ?? $source['reviewed_at']) : null,
                    'health' => $source['health'],
                    'is_stale' => $source['is_stale'],
                    'undecided_change_id' => $source['undecided_change_id'],
                ];
            }
        }

        $sources = array_values($sources);
        $days = array_column($sources, 'verified_on');
        $unread = count(array_filter($days, is_null(...)));

        return [
            'sources' => $sources,
            'last_verified_on' => $sources === [] || $unread > 0 ? null : min($days),
            'not_verified' => $unread,
            'rules_without_a_source' => $without,
        ];
    }
}
