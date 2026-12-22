<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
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
    /** Nobody has recorded anything about the subject. */
    public const NOTHING = 'nothing';

    public const IN_FORCE = 'in_force';

    /** Approved, and it applies from a day still to come. */
    public const STARTS_LATER = 'starts_later';

    /** Its last version was withdrawn or came to its end, and nothing took its place. */
    public const NO_LONGER = 'no_longer';

    public const REVIEWED = 'reviewed';

    public const VERIFIED = 'verified';

    public const DRAFTED = 'drafted';

    public const RESEARCHED = 'researched';

    /** Somebody looked, and the law could not be obtained. */
    public const UNAVAILABLE = 'unavailable';

    /** Somebody looked, and it is written in a way this platform cannot hold. */
    public const UNSUPPORTED = 'unsupported';

    /** @var list<string> */
    public const STANDINGS = [
        self::IN_FORCE, self::STARTS_LATER, self::REVIEWED, self::VERIFIED, self::DRAFTED, self::RESEARCHED,
        self::NO_LONGER, self::UNAVAILABLE, self::UNSUPPORTED, self::NOTHING,
    ];

    /** Work somebody has begun and nobody has finished. */
    private const IN_PREPARATION = [self::REVIEWED, self::VERIFIED, self::DRAFTED, self::RESEARCHED];

    /**
     * Every place, with how many of its subjects stand where.
     *
     * @return array<int, array{topics: array<string, int>, in_force: int, in_preparation: int, nothing: int, summary: array{code: string, en: string, ar: string}}>
     */
    public static function ofEveryPlace(string $on): array
    {
        $packs = CountryPack::query()->real()->with('versions')->get()->groupBy('jurisdiction_id');
        $places = [];

        foreach (Jurisdiction::query()->pluck('id') as $id) {
            $counts = array_fill_keys(self::STANDINGS, 0);
            $own = $packs->get($id, collect())->groupBy('topic');

            foreach (CountryPack::TOPICS as $topic) {
                $counts[self::standingOf($own->get($topic)?->first(), $on)]++;
            }

            $places[(int) $id] = self::counted($counts);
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
        $rules = LegalRule::query()->whereIn('country_pack_id', $packs->modelKeys())->pluck('country_pack_id', 'id');
        $versions = LegalRuleVersion::query()
            ->whereIn('legal_rule_id', $rules->keys())
            ->get(['id', 'legal_rule_id', 'country_pack_version_id', 'status', 'provenance'])
            ->groupBy(static fn (LegalRuleVersion $version): int => (int) $rules[$version->legal_rule_id]);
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
            $standing = self::standingOf($real, $on);
            $counts[$standing]++;
            $live = self::live($pack);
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
                // No active version is not a figure of zero. Nothing is held for this topic.
                'has_content' => $live !== null && $real !== null,
                'waiting' => self::waiting($real, $live),
                'rules' => self::rulesByStatus($own, $published),
                'proposed_by_a_model' => $own->where('provenance', LegalRuleVersion::AI_PROPOSED)
                    ->whereNotIn('status', LegalRuleVersion::READABLE)->count(),
                ...$reads,
            ];
        }

        return ['summary' => self::counted($counts), 'topics' => $topics];
    }

    /** Where the pack of one subject has got to. */
    public static function standingOf(?CountryPack $pack, string $on): string
    {
        $live = self::live($pack);

        if ($live !== null) {
            return match (true) {
                $live->spokeOn($on) => self::IN_FORCE,
                $live->effective_from !== null && $live->effective_from->toDateString() > $on => self::STARTS_LATER,
                default => self::NO_LONGER,
            };
        }

        $versions = $pack === null ? collect() : $pack->versions;
        $open = $versions->sortByDesc('id')->first(static fn (CountryPackVersion $version): bool => ! $version->isReadable());

        if ($open === null) {
            return $versions->isEmpty() ? self::NOTHING : self::NO_LONGER;
        }

        return $open->status === CountryPackVersion::DRAFT ? self::DRAFTED : $open->status;
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function worded(string $standing): array
    {
        return ['code' => $standing, ...RuleWords::say('standing.'.$standing)];
    }

    private static function live(?CountryPack $pack): ?CountryPackVersion
    {
        return $pack?->versions->first(static fn (CountryPackVersion $version): bool => $version->isActive());
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{topics: array<string, int>, in_force: int, in_preparation: int, nothing: int, summary: array{code: string, en: string, ar: string}}
     */
    private static function counted(array $counts): array
    {
        $inForce = $counts[self::IN_FORCE];
        $code = $inForce > 0 ? 'some_in_force' : 'added_not_certified';

        return [
            'topics' => $counts,
            'in_force' => $inForce,
            'in_preparation' => array_sum(array_intersect_key($counts, array_flip(self::IN_PREPARATION))),
            'nothing' => $counts[self::NOTHING],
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
                    'verified_on' => $source['verification_state'] === 'human_verified' ? $source['reviewed_at'] : null,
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
