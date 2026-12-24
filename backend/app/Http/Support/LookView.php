<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Watching\ChangeInASentence;
use App\Domain\Strategy\Watching\HowItStands;
use App\Models\StrategyFind;
use App\Models\StrategyResearchExclusion;
use App\Models\StrategyResearchRun;
use App\Models\StrategyResearchStep;
use App\Models\StrategyScore;
use App\Models\StrategySearch;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** What was looked for, found and followed, for a person: each code with its sentence in both languages. */
final class LookView
{
    /** @return array{code: string, en: string, ar: string}|null */
    public static function said(string $group, ?string $code): ?array
    {
        return $code === null ? null : [
            'code' => $code, 'en' => (string) __("strategy_look.{$group}.{$code}", locale: 'en'), 'ar' => (string) __("strategy_look.{$group}.{$code}", locale: 'ar'),
        ];
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function all(string $group, array $codes): array
    {
        return array_values(array_filter(array_map(static fn (string $one): ?array => self::said($group, $one), $codes)));
    }

    /** Why something was not done. The reader of pages has its own words for why a page was not read. @return array{code: string, en: string, ar: string}|null */
    public static function why(?string $code): ?array
    {
        return match (true) {
            $code === null => null,
            trans()->has('strategy_look.reasons.'.$code, 'en', false) => self::said('reasons', $code),
            trans()->has('strategy_fetch.search.'.$code, 'en', false) => ResearchView::said('search', $code),
            trans()->has('strategy_fetch.why.'.$code, 'en', false) => ResearchView::said('why', $code),
            default => ['code' => $code, 'en' => (string) __('strategy_look.came_to.failed', locale: 'en'), 'ar' => (string) __('strategy_look.came_to.failed', locale: 'ar')],
        };
    }

    /** @return array<string, mixed> */
    public static function run(StrategyResearchRun $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => self::said('kinds', $one->kind), 'state' => self::said('run_states', $one->state), 'reason' => self::why($one->reason), 'again_at' => $one->again_at?->toIso8601String(),
            'is_exploratory' => $one->is_exploratory, 'asked_on' => $one->asked_on->toDateString(), 'asked_by' => self::person($one->askedBy), 'started_at' => $one->started_at?->toIso8601String(), 'ended_at' => $one->ended_at?->toIso8601String(),
            'limits' => $one->limits, 'taken' => (object) $one->taken, 'steps' => (int) ($one->steps_count ?? 0), 'steps_over' => (int) ($one->over_count ?? 0), 'finds' => (int) ($one->finds_count ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public static function step(StrategyResearchStep $one): array
    {
        return [
            'position' => $one->position, 'kind' => self::said('step_kinds', $one->kind), 'state' => self::said('step_states', $one->state), 'came_to' => self::said('came_to', self::known('came_to', $one->came_to)),
            'reason' => self::why($one->reason), 'address' => $one->address, 'search' => $one->search === null ? null : self::search($one->search), 'told' => (object) $one->told, 'done_at' => $one->done_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> with the words that left, and where each of them came from */
    public static function search(StrategySearch $one): array
    {
        return [
            'id' => (int) $one->id, 'words' => $one->words, 'origin' => self::origin($one->origin ?? []), 'language' => $one->language, 'country' => $one->country, 'state' => self::said('search_states', $one->state), 'reason' => self::why($one->reason),
            'adapter' => $one->adapter, 'adapters_asked' => $one->asked ?? [], 'hits' => $one->hits ?? [], 'cost' => $one->cost, 'currency' => $one->currency, 'asked_at' => $one->asked_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<array{text: string, from: string, key: string|null}>  $words
     * @return list<array{text: string, from: array<string, string>|null, key: string|null}>
     */
    public static function origin(array $words): array
    {
        return array_map(static fn (array $one): array => ['text' => $one['text'], 'from' => self::said('from', $one['from']), 'key' => $one['key'] ?? null], $words);
    }

    /** @return array<string, mixed> */
    public static function find(StrategyFind $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => self::said('kinds', $one->kind), 'name' => $one->party->name ?? $one->name, 'name_ar' => $one->party?->name_ar, 'name_from' => $one->name_from, 'address' => $one->address, 'host' => $one->host,
            'strength' => self::said('strengths', $one->strength), 'closeness' => self::said('closeness', $one->closeness), 'relevance' => $one->relevance, 'coverage' => $one->coverage,
            'confidence' => Confidence::fromKept($one->confidence), 'why' => Said::allFromKept($one->why), 'against' => Said::allFromKept($one->against), 'is_exploratory' => $one->is_exploratory, 'places' => $one->places,
            'decision' => self::said('decisions', $one->decision()), 'party_id' => $one->strategy_party_id, 'found_on' => $one->found_on->toDateString(), 'seen_on' => $one->seen_on->toDateString(),
        ];
    }

    /**
     * What several pages say of the same thing, side by side.
     *
     * @param  list<array<string, mixed>>  $claims
     * @return list<array<string, mixed>>
     */
    public static function claims(array $claims): array
    {
        return array_map(static fn (array $one): array => [
            ...$one, 'what' => self::attribute($one['what']), 'state' => self::said('claims', $one['state']),
            'values' => array_map(static fn (array $value): array => [...$value, 'said' => ChangeInASentence::wordFor((string) $one['what'], $value['value'] === null ? null : (string) $value['value']), 'decimals' => ChangeInASentence::decimals($value['value'] === null ? null : (string) $value['value'], $value['currency']), 'sources' => array_map(static fn (array $source): array => [...$source, 'kind' => ResearchView::said('kinds', $source['kind'])], $value['sources'])], $one['values']),
        ], $claims);
    }

    /** @return array<string, mixed>|null */
    public static function score(?StrategyScore $one): ?array
    {
        return $one === null ? null : [
            'value' => $one->value, 'coverage' => $one->coverage, 'model_version' => $one->model_version, 'worked_on' => $one->worked_on->toDateString(), 'blockers' => Said::allFromKept($one->blockers),
            'parts' => array_map(static fn (array $part): array => [
                ...$part, 'title' => Said::of('strategy_look.relevance.parts.'.$part['key']), 'missing' => $part['missing'] === null ? null : Said::fromKept($part['missing']),
            ], $one->parts),
        ];
    }

    /** @return array<string, mixed> */
    public static function exclusion(StrategyResearchExclusion $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => self::said('exclusions', $one->kind), 'name' => $one->name, 'because' => $one->because, 'added_by' => self::person($one->addedBy), 'added_on' => $one->created_at?->toDateString(),
            'from' => 'research', 'lifted_at' => $one->lifted_at?->toIso8601String(), 'lifted_by' => self::person($one->liftedBy),
        ];
    }

    /**
     * @param  list<StrategyWatchItem>  $items  of the list, as far as this reader may know of them
     * @param  Knowledge  $who  whose list it is, for the name of what it is about
     * @return array<string, mixed>
     */
    public static function list(StrategyWatchlist $one, array $items, Knowledge $who): array
    {
        $now = CarbonImmutable::now();
        // The pages of a month are counted by the days of the company.
        $month = app(EntityClock::class)->today($who->company)->format('Y-m');
        $lively = array_filter($items, static fn (StrategyWatchItem $item): bool => in_array($item->state, [StrategyWatchItem::WATCHED, StrategyWatchItem::SNOOZED], true));

        return [
            'id' => (int) $one->id, ...self::named($one),
            'is_the_centers' => $one->isTheCenters(), 'about' => self::said('list_about', $one->about), 'about_key' => $one->about_key, ...self::subject($one, $who), 'party' => $one->party === null ? null : ['id' => (int) $one->party->id, 'name' => $one->party->name],
            'state' => self::said('list_states', $one->state), 'paused_because' => $one->paused_because, 'priority' => self::said('priorities', $one->priority), 'tells_from' => self::said('tells_from', $one->tells_from),
            'threshold' => $one->threshold, 'pages_a_month' => $one->pages_a_month, 'pages_this_month' => array_sum(array_map(static fn (StrategyWatchItem $item): int => ($item->cost['month'] ?? null) === $month ? (int) ($item->cost['month_pages'] ?? 0) : 0, $items)),
            'pages_expected' => array_sum(array_map(HowItStands::pagesAMonth(...), $lively)), 'countries' => $one->countries, 'languages' => $one->languages, 'left_out' => $one->left_out, 'follows_suggestions' => $one->follows_suggestions,
            'owner' => self::person($one->owner), 'version' => $one->version, 'items' => count(array_filter($items, static fn (StrategyWatchItem $item): bool => $item->state !== StrategyWatchItem::STOPPED)),
            'stands' => (object) array_count_values(array_map(static fn (StrategyWatchItem $item): string => HowItStands::of($item, $one, $now), $items)),
            'changed_at' => collect($items)->max('changed_at')?->toIso8601String(),
        ];
    }

    /** The words that left are for whoever may see the sources. */
    public static function mayReadWords(User $reader, int $entityId): bool
    {
        return CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW_SOURCES, $entityId);
    }

    /** @return array<string, mixed> */
    public static function item(StrategyWatchItem $one, User $reader): array
    {
        $mayReadWords = $one->words === null || self::mayReadWords($reader, (int) $one->legal_entity_id);
        $list = $one->watchlist;

        return [
            'id' => (int) $one->id, 'watchlist_id' => (int) $list->id, 'list' => ['id' => (int) $list->id, ...self::named($list), 'state' => self::said('list_states', $list->state)],
            'kind' => self::said('watched', $one->kind), 'way' => self::said('ways', $one->way), 'name' => $one->name, 'address' => $one->address, 'words' => $mayReadWords ? $one->words : null, 'withheld' => $mayReadWords ? null : self::said('reasons', 'words_need_the_sources'), 'country' => $one->country, 'language' => $one->language, 'only' => $one->only,
            'party_id' => $one->strategy_party_id, 'find_id' => $one->strategy_find_id, 'origin' => self::said('origins', $one->origin), 'because' => Said::allFromKept($one->because), 'state' => self::said('item_states', $one->state), 'snoozed_until' => $one->snoozed_until?->toDateString(), 'paused_because' => $one->paused_because,
            'stands' => self::said('stands', HowItStands::of($one, $list, CarbonImmutable::now())), 'last' => ['came_to' => self::said('came_to', self::known('came_to', $one->last_state)), 'reason' => self::why($one->last_reason), 'asked_at' => $one->asked_at?->toIso8601String(), 'failures' => $one->failures],
            'seen_at' => $one->seen_at?->toIso8601String(), 'changed_at' => $one->changed_at?->toIso8601String(), 'next_at' => $one->state === StrategyWatchItem::WATCHED && $list->state === StrategyWatchlist::WATCHED ? $one->next_at?->toIso8601String() : null, 'every_hours' => $one->every_hours, 'asked_hours' => $one->asked_hours,
            'priority' => self::said('priorities', $one->priority ?? $list->priority), 'own_priority' => $one->priority, 'threshold' => $one->threshold ?? $list->threshold, 'own_threshold' => $one->threshold, 'owner' => self::person($one->owner),
            'visits' => $one->visits, 'changes' => $one->changes, 'cost' => ['pages' => (int) ($one->cost['pages'] ?? 0), 'searches' => (int) ($one->cost['searches'] ?? 0), 'renders' => (int) ($one->cost['renders'] ?? 0), 'paid' => (object) ($one->cost['paid'] ?? []), 'pages_expected' => HowItStands::pagesAMonth($one)],
        ];
    }

    /**
     * What it was and what it is, as far as it can be put into rows.
     *
     * @param  array<string, mixed>|null  $value
     * @return array<string, mixed>|null
     */
    public static function value(StrategyWatchItem $one, ?array $value): ?array
    {
        if ($value === null) {
            return null;
        }

        return match ($one->way) {
            StrategyWatchItem::PAGE => ['title' => $value['title'], 'unclear' => $value['unclear'], 'facts' => array_map(static fn (array $fact): array => [
                'attribute' => self::attribute($fact['what']), 'about' => $fact['about'], 'value' => $fact['value'], 'said' => ChangeInASentence::wordFor((string) $fact['what'], $fact['value'] === null ? null : (string) $fact['value']), 'decimals' => ChangeInASentence::decimals($fact['value'] === null ? null : (string) $fact['value'], $fact['currency']), 'unit' => $fact['unit'], 'currency' => $fact['currency'], 'place' => $fact['place'], 'valid_until' => $fact['until'],
                'published_on' => $fact['published'], 'doubts' => ResearchView::all('doubts', $fact['doubts']),
            ], array_values($value['facts']))],
            StrategyWatchItem::SEARCH => ['found' => $value['found'], 'new' => $value['new'], 'read' => $value['read'], 'waiting' => count($value['waiting'] ?? []), 'pages' => array_slice(array_values($value['addresses']), 0, 30)],
            default => ['law' => ['code' => $value['state'], 'said' => Said::of('strategy_core.law.'.$value['state'])], 'references' => count($value['references']), 'as_of' => $value['as_of']],
        };
    }

    /** @return array<string, mixed> */
    public static function change(StrategyWatchChange $one, ?string $address = null): array
    {
        return [
            'id' => (int) $one->id, 'item_id' => (int) $one->strategy_watch_item_id, 'item' => $one->relationLoaded('item') ? $one->item?->name : null, 'watched' => $one->relationLoaded('item') ? self::said('watched', $one->item?->kind) : null, 'kind' => self::said('change_kinds', $one->kind), 'weight' => self::said('weights', $one->weight),
            'said' => ChangeInASentence::of($one), 'about' => $one->about, 'before' => $one->before, 'now' => $one->now, 'unit' => $one->unit, 'currency' => $one->currency, 'decimals' => ChangeInASentence::decimals($one->now ?? $one->before, $one->currency), 'place' => $one->place, 'percent' => $one->percent, 'how_many' => $one->how_many, 'names' => $one->names,
            'doubts' => ResearchView::all('doubts', $one->doubts), 'happened_on' => $one->happened_on?->toDateString(), 'published_on' => $one->published_on?->toDateString(), 'seen_before_at' => $one->seen_before_at?->toIso8601String(), 'observed_at' => $one->observed_at->toIso8601String(), 'address' => $address,
        ];
    }

    /**
     * Everything the forms of a watchlist and of what stands on it let somebody choose from.
     *
     * @param  list<array{id: int, name: string}>  $owners
     * @return array<string, list<array<string, mixed>>>
     */
    public static function choices(array $owners): array
    {
        return [
            'owners' => $owners, 'about' => self::all('list_about', StrategyWatchlist::ABOUT), 'kinds' => self::all('watched', StrategyWatchItem::KINDS), 'states' => self::all('list_states', StrategyWatchlist::STATES),
            'priorities' => self::all('priorities', StrategyWatchlist::PRIORITIES), 'tells_from' => self::all('tells_from', StrategyWatchlist::TELLS_FROM), 'stands' => self::all('stands', HowItStands::ALL),
        ];
    }

    /** @return array{id: int, name: string}|null */
    public static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function attribute(string $code): array
    {
        return trans()->has('strategy_fetch.attributes.'.$code, 'en', false) ? (array) ResearchView::said('attributes', $code) : ['code' => $code, 'en' => Str::headline($code), 'ar' => Str::headline($code)];
    }

    /** The list the center keeps for itself has no name of its own. @return array{name: string, name_ar: string|null} */
    private static function named(StrategyWatchlist $one): array
    {
        return $one->isTheCenters()
            ? ['name' => (string) __('strategy_look.list_of_the_center', locale: 'en'), 'name_ar' => (string) __('strategy_look.list_of_the_center', locale: 'ar')]
            : ['name' => (string) $one->name, 'name_ar' => null];
    }

    /** What a list is about, by its name. A category is its own name, and what the profile holds no more has none. @return array{about_name: string|null, about_name_ar: string|null} */
    private static function subject(StrategyWatchlist $one, Knowledge $who): array
    {
        $its = match ($one->about) {
            'brand' => $who->brands(), 'product' => $who->offers(), 'market' => $who->markets(), default => [],
        };
        $its = array_values(array_filter($its, static fn (Statement $any): bool => $any->key === $one->about_key));

        return match (true) {
            $one->about === 'category' => ['about_name' => $one->about_key, 'about_name_ar' => null],
            $its === [] => ['about_name' => null, 'about_name_ar' => null],
            default => ['about_name' => $its[0]->name('en') ?? $its[0]->name('ar'), 'about_name_ar' => $its[0]->name('ar')],
        };
    }

    private static function known(string $group, ?string $code): ?string
    {
        return $code !== null && trans()->has("strategy_look.{$group}.{$code}", 'en', false) ? $code : null;
    }
}
