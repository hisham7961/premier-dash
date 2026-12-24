<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Research\Observation;
use App\Domain\Research\SourceKind;
use App\Models\ResearchHost;
use App\Models\ResearchList;
use App\Models\ResearchPage;
use App\Models\ResearchPageVersion;
use App\Models\ResearchVisit;

/** The public web as it was read, for a person: each code with its sentence in both languages. */
final class ResearchView
{
    /** @return array{code: string, en: string, ar: string}|null */
    public static function said(string $group, ?string $code): ?array
    {
        return $code === null ? null : [
            'code' => $code, 'en' => (string) __("strategy_fetch.{$group}.{$code}", locale: 'en'), 'ar' => (string) __("strategy_fetch.{$group}.{$code}", locale: 'ar'),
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

    /**
     * @param  array<string, mixed>  $one  of `AdapterStates::all()`
     * @return array<string, mixed>
     */
    public static function adapter(array $one): array
    {
        $why = static fn (?string $code): ?array => self::said(trans()->has('strategy_fetch.search.'.$code, 'en') ? 'search' : 'why', $code);

        return [...$one, 'reason' => $why($one['reason']), 'last_error' => $why($one['last_error']),
            'last_success_at' => $one['last_success_at']?->toIso8601String(), 'last_error_at' => $one['last_error_at']?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public static function list(ResearchList $one): array
    {
        return [
            'id' => $one->id, 'kind' => $one->kind, 'name' => $one->name, 'address' => $one->address, 'language' => $one->language, 'country' => $one->country, 'finds' => $one->finds,
            'is_on' => $one->is_on, 'read_at' => $one->read_at?->toIso8601String(), 'state' => self::said('states', $one->state),
            'reason' => self::said(trans()->has('strategy_fetch.search.'.$one->reason, 'en') ? 'search' : (trans()->has('strategy_fetch.used_up.'.$one->reason, 'en') ? 'used_up' : 'why'), $one->reason),
        ];
    }

    /** @return array<string, mixed> */
    public static function host(ResearchHost $one): array
    {
        return [
            'id' => $one->id, 'host' => $one->host, 'kind' => self::said('kinds', $one->kind), 'publisher' => $one->publisher,
            'standing' => self::said('standings', $one->standing), 'because' => self::said('closed_because', $one->standing_because), 'standing_since' => $one->standing_since?->toIso8601String(),
            'robots' => $one->robots, 'pages' => $one->pages_count,
            'last_success_at' => $one->last_success_at?->toIso8601String(), 'last_error_at' => $one->last_error_at?->toIso8601String(), 'last_error' => self::said('why', $one->last_error),
            'rests_until' => $one->rests_until?->isFuture() === true ? $one->rests_until->toIso8601String() : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function hostInFull(ResearchHost $one): array
    {
        return [...self::host($one), 'limits' => self::all('limits', SourceKind::limitsOf($one->kind)),
            ...$one->only(['with_subdomains', 'closed_paths', 'may_render', 'licence', 'terms_address', 'excerpt_length', 'keep_days', 'keeps_wording', 'seconds_between', 'pages_a_day'])];
    }

    /** @return array<string, mixed> */
    public static function visit(ResearchVisit $one): array
    {
        return ['id' => $one->id, 'what' => $one->what, 'state' => self::said('states', $one->state), 'reason' => self::reason($one->reason), 'status' => $one->status > 1 ? $one->status : null, 'bytes' => $one->bytes, 'milliseconds' => $one->milliseconds, 'at' => $one->at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public static function page(ResearchPage $one): array
    {
        return [
            'id' => $one->id, 'address' => $one->address, 'canonical_address' => $one->canonical_address, 'title' => $one->title, 'language' => $one->language, 'market' => $one->market,
            'state' => self::said('states', $one->state), 'reason' => self::reason($one->reason), 'access' => $one->access,
            'visited_at' => $one->visited_at?->toIso8601String(), 'read_at' => $one->read_at?->toIso8601String(), 'changed_at' => $one->changed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(ResearchPageVersion $one): array
    {
        return ['number' => $one->number, 'because' => $one->because, 'kind' => $one->kind, 'access' => $one->access, 'signs' => self::all('signs', (array) $one->signs),
            'published_on' => $one->published_on?->toDateString(), 'modified_on' => $one->modified_on?->toDateString(), 'observed_at' => $one->observed_at->toIso8601String(), 'digest' => substr((string) $one->wording_digest, 0, 12)];
    }

    /** @return array<string, mixed> */
    public static function fact(Observation $one): array
    {
        return [
            'id' => $one->id, 'item' => $one->item, 'attribute' => self::known('attributes', $one->kind), 'about' => $one->about, 'value' => $one->value, 'unit' => $one->unit, 'currency' => $one->currency, 'place' => $one->place,
            'language' => $one->language, 'excerpt' => $one->excerpt, 'method' => self::known('methods', $one->method), 'nature' => self::said('natures', $one->nature), 'doubts' => self::all('doubts', $one->doubts),
            'happened_on' => $one->happenedOn, 'published_on' => $one->publishedOn, 'observed_on' => $one->observedOn, 'valid_until' => $one->validUntil, 'translations' => $one->translations,
        ];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function known(string $group, string $code): array
    {
        return trans()->has("strategy_fetch.{$group}.{$code}", 'en') ? self::said($group, $code) : ['code' => $code, 'en' => $code, 'ar' => $code];
    }

    /** A page was not read for a reason, or because an allowance ran out of something. */
    private static function reason(?string $code): ?array
    {
        return self::said(trans()->has('strategy_fetch.used_up.'.$code, 'en') ? 'used_up' : 'why', $code);
    }
}
