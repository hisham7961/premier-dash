<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Legal\Fetch\ReadOnRequest;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Worded;
use App\Models\LegalDiscovery;
use App\Models\LegalDiscoveryFind;
use App\Models\LegalHostRule;
use App\Models\LegalObservedSource;
use App\Models\LegalResearchErrand;
use App\Models\LegalResearchPreference;
use App\Models\LegalSource;
use App\Models\LegalSourceText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Research into the law, in the words of the people who read about it. */
final class LawResearchShown
{
    /** @return array{code: string, en: string, ar: string} */
    public static function say(string $group, string $code): array
    {
        return ['code' => $code, 'en' => (string) __("law_research.{$group}.{$code}", locale: 'en'), 'ar' => (string) __("law_research.{$group}.{$code}", locale: 'ar')];
    }

    /** @return list<array{code: string, en: string, ar: string}> */
    public static function subjects(): array
    {
        return array_map(static fn (string $code, array $name): array => ['code' => $code, ...$name], array_keys(RuleCitation::topics()), RuleCitation::topics());
    }

    /** @return array<string, mixed> */
    public static function limits(): array
    {
        $now = LawLimits::now();
        $used = DB::table('legal_research_usage')->where('day', CarbonImmutable::now('UTC')->toDateString())->pluck('used', 'unit');

        return [
            'is_unattended' => $now->isUnattended,
            'limits' => array_map(static fn (string $name): array => [
                ...self::say('limit', $name), 'is' => $now->limits[$name], 'usual' => LawLimits::SHIPPED[$name]['usual'], 'most' => LawLimits::SHIPPED[$name]['most'],
            ], array_keys(LawLimits::SHIPPED)),
            'used_today' => [
                'pages' => (int) ($used['pages'] ?? 0), 'megabytes' => round((int) ($used['bytes'] ?? 0) / 1_048_576, 1),
                'renders' => (int) ($used['renders'] ?? 0), 'searches' => (int) ($used['searches'] ?? 0),
            ],
            // Where the operator named hosts, the law is read on no other, whatever is listed below.
            'only_these_hosts' => array_values((array) config('premier.legal.fetch.allowed_hosts', [])),
        ];
    }

    /** @return array<string, mixed> */
    public static function rule(LegalHostRule $rule): array
    {
        return [
            ...$rule->only(['id', 'host', 'with_subdomains', 'start_address', 'note']),
            'standing' => self::say('site', $rule->standing),
            'jurisdiction' => $rule->jurisdiction?->only(['id', 'name', 'name_ar']),
            'set_by' => $rule->setter?->name, 'set_at' => $rule->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function site(OfficialHost $site): array
    {
        return ['host' => $site->host, 'known_by' => self::say('known_by', $site->knownBy), 'start_address' => $site->start];
    }

    /** @return array<string, mixed> */
    public static function walk(LegalDiscovery $walk): array
    {
        $became = $walk->finds->countBy('state');
        $sites = collect($walk->sites ?? []);

        return [
            ...$walk->only(['id', 'topic', 'pages', 'searches']),
            'jurisdiction' => $walk->jurisdiction?->only(['id', 'name', 'name_ar']),
            'topic_name' => RuleCitation::topics()[$walk->topic] ?? null,
            'state' => self::say('state', $walk->state),
            'why' => $walk->why === null ? null : self::say('why', $walk->why),
            'is_under_way' => $walk->isUnderWay(),
            'cause' => self::say('cause', $walk->cause),
            'asked_by' => $walk->asker?->name,
            'asked_at' => $walk->asked_at->toIso8601String(),
            'ended_at' => $walk->ended_at?->toIso8601String(),
            'observed' => $became[LegalDiscoveryFind::OBSERVED] ?? 0, 'known' => $became[LegalDiscoveryFind::KNOWN] ?? 0, 'refused' => $became[LegalDiscoveryFind::REFUSED] ?? 0,
            // What a finished walk did not come to: sites it knows of and could not read, and pages that were named and not opened.
            'sites_known' => $sites->count(), 'sites_not_read' => $sites->whereNotIn('state', ['read', 'unchanged'])->count(), 'left_over' => $walk->left_over,
            // Sites whose page was read and whose own lists were not, so that nobody knows what else they publish.
            'lists_not_read' => $sites->whereIn('state', ['read', 'unchanged'])->where('is_listed_whole', '===', false)->count(),
        ];
    }

    /** @return array<string, mixed> */
    public static function whole(LegalDiscovery $walk): array
    {
        $walk->loadMissing(['finds.source:id,name,name_ar,review_state', 'jurisdiction', 'asker:id,name']);

        return [
            ...self::walk($walk),
            'sites' => array_map(static fn (array $site): array => [
                'host' => $site['host'], 'known_by' => self::say('known_by', $site['known_by']), 'pages' => $site['pages'], 'is_listed_whole' => $site['is_listed_whole'] ?? null,
                // Null where the site was read. Otherwise why it was not, and what was read elsewhere still stands.
                'not_read' => in_array($site['state'], ['read', 'unchanged'], true) ? null : self::why($site['state']),
            ], $walk->sites ?? []),
            'finds' => $walk->finds->map(static fn (LegalDiscoveryFind $find): array => [
                ...$find->only(['id', 'address', 'host', 'title']),
                'how' => self::say('how', $find->how), 'state' => self::say('find', $find->state),
                'why' => $find->why === null ? null : self::why($find->why),
                'source' => $find->source === null ? null : [...$find->source->only(['id', 'name', 'name_ar']), 'review_state' => Worded::of('review_state', $find->source->review_state)],
            ])->all(),
        ];
    }

    /**
     * One source that was found. Its standing goes with it wherever it is shown.
     *
     * @return array<string, mixed>
     */
    public static function observed(LegalObservedSource $seen): array
    {
        $source = $seen->source->setRelation('observation', $seen);

        return [
            'id' => (int) $source->id,
            ...$source->only(['name', 'name_ar', 'url', 'original_language']),
            'title' => $seen->title,
            'review_state' => Worded::of('review_state', $source->review_state),
            // The sentence a page puts beside the text, or null once somebody has taken it up.
            'standing' => $source->isObserved() ? self::say('standing', LegalSource::OBSERVED) : null,
            'kind' => Worded::of('source_kind', $source->kind),
            'jurisdiction' => $source->jurisdiction?->only(['id', 'name', 'name_ar']),
            'authority' => $source->authority?->only(['id', 'name', 'name_ar']),
            'publisher_known_by' => self::say('known_by', $seen->publisher_known_by),
            'topic' => $seen->topic, 'topic_name' => RuleCitation::topics()[$seen->topic] ?? null,
            'how' => self::say('how', $seen->how),
            'language_was_said' => $seen->language_was_said,
            // Three days that are never one: when it was published, when it takes effect, and when it was read here.
            'published_on' => $seen->published_on?->toDateString(), 'modified_on' => $seen->modified_on?->toDateString(),
            'effective_on' => $seen->effective_on?->toDateString(), 'effective_quote' => $seen->effective_quote,
            'effective_doubt' => $seen->effective_doubt === null ? null : self::say('doubt', $seen->effective_doubt),
            'found_at' => $seen->found_at->toIso8601String(), 'read_at' => $seen->read_at?->toIso8601String(), 'next_look_at' => ObservedReading::watches($source) ? $seen->next_look_at->toIso8601String() : null,
            'not_read' => $seen->last_reason === null ? null : self::why($seen->last_reason),
            'open_changes' => (int) ($source->open_changes_count ?? 0),
            'taken_up_by' => $seen->taker?->name, 'taken_up_at' => $seen->taken_up_at?->toIso8601String(),
            'set_aside' => $source->review_state !== LegalSource::REJECTED ? null : ['by' => $source->reviewer?->name, 'at' => $source->reviewed_at?->toIso8601String(), 'why' => $source->review_note],
        ];
    }

    /** @return array<string, mixed> */
    public static function observedWhole(LegalObservedSource $seen): array
    {
        $texts = LegalSourceText::query()->with('pageVersion')->where('legal_source_id', $seen->legal_source_id)->latest('id')->limit(20)->get();
        $words = $texts->first()?->words();

        return [
            ...self::observed($seen),
            'words' => $words === null ? null : mb_substr($words, 0, 20_000),
            'words_are_cut' => $words !== null && mb_strlen($words) > 20_000,
            'versions' => $texts->map(static fn (LegalSourceText $text): array => [
                'id' => (int) $text->id, 'read_at' => $text->obtained_at?->toIso8601String(), 'has_words' => $text->words() !== null,
                'published_on' => $text->pageVersion?->published_on?->toDateString(),
            ])->all(),
            'changes' => $seen->source->changes()->latest('id')->limit(20)->get()->map(static fn ($change): array => [
                'id' => (int) $change->id, 'detected_at' => $change->detected_at?->toIso8601String(), 'is_open' => $change->isOpen(),
            ])->all(),
            'reading' => ReadOnRequest::standing($seen->source),
            'page_id' => $seen->research_page_id,
            // The walks that came upon it, the latest first. Which company one was for is not said here.
            'walks' => LegalDiscovery::query()->whereHas('finds', static fn ($find) => $find->where('legal_source_id', $seen->legal_source_id))
                ->latest('id')->limit(5)->get()->map(static fn (LegalDiscovery $walk): array => [
                    ...$walk->only(['id', 'jurisdiction_id', 'topic']), 'topic_name' => RuleCitation::topics()[$walk->topic] ?? null, 'asked_at' => $walk->asked_at->toIso8601String(),
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function preferences(LegalResearchPreference $row): array
    {
        return [
            'is_on' => $row->is_on, 'may_pay' => $row->may_pay,
            // Null is every one of them.
            'topics' => $row->topics, 'languages' => $row->languages, 'left_out_places' => $row->left_out_places,
            'updated_by' => $row->changer?->name, 'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function errand(LegalResearchErrand $errand): array
    {
        $work = $errand->discovery ?? $errand->search;

        return [
            'id' => (int) $errand->id,
            'kind' => $errand->discovery === null ? 'search' : 'walk',
            'work_id' => (int) $work?->id,
            'jurisdiction' => $work?->jurisdiction?->only(['id', 'name', 'name_ar']),
            'topic' => $work?->topic, 'topic_name' => RuleCitation::topics()[$work?->topic] ?? null,
            // A search of the web walks through no site, and has words of its own.
            'state' => match (true) {
                $errand->discovery !== null => self::say('state', $errand->discovery->state),
                $errand->search !== null => ['code' => $errand->search->state, 'en' => (string) __('legal_source_search.state.'.$errand->search->state, locale: 'en'), 'ar' => (string) __('legal_source_search.state.'.$errand->search->state, locale: 'ar')],
                default => null,
            },
            'asked_by' => $errand->asker?->name, 'by_officer' => $errand->by_officer, 'asked_at' => $errand->asked_at->toIso8601String(), 'ended_at' => $work?->ended_at?->toIso8601String(),
        ];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function why(string $code): array
    {
        return trans()->has('law_research.refused.'.$code, 'en') ? self::say('refused', $code) : self::outcome($code);
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function outcome(string $code): array
    {
        return $code === 'put_off' ? self::say('refused', 'put_off') : Worded::of('why_asked', $code);
    }
}
