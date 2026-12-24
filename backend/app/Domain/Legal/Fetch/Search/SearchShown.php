<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Worded;
use App\Models\LegalAuthority;
use App\Models\LegalSource;
use App\Models\LegalSourceFind;
use App\Models\LegalSourceSearch;
use App\Models\User;
use Illuminate\Support\Collection;

/** What is said of the searches over a place: in a line, and whole with everything each one brought up. */
final readonly class SearchShown
{
    public function __construct(private SourceSearches $searches) {}

    /** @return array<string, mixed> */
    public static function line(LegalSourceSearch $search): array
    {
        $search->loadMissing(['finds:id,legal_source_search_id,state', 'asker:id,name']);
        $leftOut = array_filter($search->left_out ?? []);

        return [
            ...$search->only(['id', 'topic', 'language', 'model']),
            'topic_name' => RuleCitation::topics()[$search->topic] ?? null,
            'state' => ['code' => $search->state, ...self::say('state.'.$search->state)],
            'why' => $search->why === null ? null : ['code' => $search->why, ...self::say('why.'.$search->why)],
            'is_under_way' => $search->isUnderWay(),
            // Whoever asked, or whoever it was paid for by where the legal officer began it.
            'asked_by' => $search->asker?->name,
            'begun_by_officer' => $search->begun_by_officer,
            'asked_at' => $search->asked_at->toIso8601String(),
            'ended_at' => $search->ended_at?->toIso8601String(),
            // Null where it was made for a company, whose own ledger has it.
            'cost_usd' => $search->cost_usd === null ? null : (string) $search->cost_usd,
            'found' => $search->finds->count(),
            'waiting' => $search->finds->where('state', LegalSourceFind::PROPOSED)->count(),
            'not_kept' => array_map(static fn (string $why, int $count): array => ['code' => $why, 'count' => $count, ...self::say('left_out.'.$why)], array_keys($leftOut), $leftOut),
        ];
    }

    /** @return array<string, mixed> */
    public static function whole(LegalSourceSearch $search): array
    {
        $search->load(['finds.decider:id,name', 'finds.becameSource:id,name,name_ar,legal_source_find_id', 'finds.becameAuthority:id,name,name_ar,legal_source_find_id', 'asker:id,name']);
        $sources = LegalSource::query()->where('jurisdiction_id', $search->jurisdiction_id)->whereNotNull('url')
            // One that was found by itself is entered with this very find, and is no reason to put it aside.
            ->where('review_state', '<>', LegalSource::OBSERVED)->orderBy('id')->get(['id', 'name', 'name_ar', 'url']);
        $authorities = LegalAuthority::query()->where('jurisdiction_id', $search->jurisdiction_id)->whereNotNull('website')->orderBy('id')->get(['id', 'name', 'name_ar', 'website']);
        $refused = self::setAsideBefore($search);

        return [
            ...self::line($search),
            'finds' => $search->finds->map(static function (LegalSourceFind $find) use ($sources, $authorities, $refused): array {
                $became = $find->becameSource ?? $find->becameAuthority;
                // Entered and taken off the register again, it is anybody's to decide on once more.
                $state = $find->state === LegalSourceFind::TAKEN_UP && $became === null ? 'removed' : $find->state;

                return [
                    ...$find->only(['id', 'what', 'address', 'host', 'title', 'name', 'name_ar', 'note']),
                    'kind' => $find->kind === null ? null : ['code' => $find->kind, ...($find->what === LegalSourceFind::SOURCE
                        ? array_intersect_key(Worded::of('source_kind', $find->kind), ['en' => 0, 'ar' => 0])
                        : RuleWords::say('authority.'.$find->kind))],
                    'state' => ['code' => $state, ...self::say('find.'.$state)],
                    'decided_by' => $find->decider?->name,
                    'decided_at' => $find->decided_at?->toIso8601String(),
                    'became' => $became?->only(['id', 'name', 'name_ar']),
                    // Entered by somebody already, whether or not a search ever found it.
                    'on_record' => $became !== null ? null : ($find->what === LegalSourceFind::SOURCE ? self::sameSource($find, $sources) : self::sameBody($find, $authorities)),
                    'set_aside_before' => $refused[WebAddress::sameAs($find->address).' '.$find->what] ?? null,
                ];
            })->all(),
        ];
    }

    /**
     * Whether a search can be asked for here, and what is missing where it cannot.
     *
     * @return array<string, mixed>
     */
    public function offer(User $reader): array
    {
        $missing = $this->searches->missing($reader);

        return [
            'may_ask' => PlaceResearch::mayAsk($reader),
            'missing' => array_map(static fn (string $code): array => ['code' => $code, ...self::say('problems.'.$code)], $missing),
            // Who has to supply it, in the words the rest of the centre has for what it waits for.
            'needs' => array_diff($missing, [SourceSearches::PAID_RESEARCH_IS_OFF, SourceSearches::NO_SPENDING_LIMIT]) === [] ? null : Prerequisite::worded(Prerequisite::WEB_SEARCH),
            'subjects' => array_map(static fn (string $code, array $name): array => ['code' => $code, ...$name], array_keys(RuleCitation::topics()), RuleCitation::topics()),
        ];
    }

    /**
     * @param  Collection<int, LegalSource>  $sources
     * @return array<string, mixed>|null
     */
    private static function sameSource(LegalSourceFind $find, Collection $sources): ?array
    {
        $page = WebAddress::sameAs($find->address);

        return $sources->first(static fn (LegalSource $one): bool => WebAddress::sameAs((string) $one->url) === $page)?->only(['id', 'name', 'name_ar']);
    }

    /**
     * @param  Collection<int, LegalAuthority>  $authorities
     * @return array<string, mixed>|null
     */
    private static function sameBody(LegalSourceFind $find, Collection $authorities): ?array
    {
        return $authorities->first(static fn (LegalAuthority $one): bool => WebAddress::host((string) $one->website) === $find->host)?->only(['id', 'name', 'name_ar']);
    }

    /**
     * What somebody put aside in an earlier search of the same place, so that nobody decides on it unknowing.
     *
     * @return array<string, array{by: ?string, at: ?string, note: ?string}>
     */
    private static function setAsideBefore(LegalSourceSearch $search): array
    {
        return LegalSourceFind::query()
            ->with('decider:id,name')
            ->where('state', LegalSourceFind::SET_ASIDE)
            ->where('legal_source_search_id', '<', $search->id)
            ->whereIn('host', $search->finds->pluck('host')->unique()->all())
            ->whereHas('search', static fn ($earlier) => $earlier->where('jurisdiction_id', $search->jurisdiction_id))
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static fn (LegalSourceFind $find): array => [WebAddress::sameAs($find->address).' '.$find->what => [
                'by' => $find->decider?->name, 'at' => $find->decided_at?->toIso8601String(), 'note' => $find->note,
            ]])
            ->all();
    }

    /** @return array{en: string, ar: string} */
    private static function say(string $key): array
    {
        return ['en' => (string) __('legal_source_search.'.$key, locale: 'en'), 'ar' => (string) __('legal_source_search.'.$key, locale: 'ar')];
    }
}
