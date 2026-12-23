<?php

declare(strict_types=1);

namespace App\Domain\Legal\Exchange;

use App\Models\Approval;
use App\Models\LegalExchangeRate;
use App\Models\LegalExchangeRateList;
use App\Models\LegalSourceVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as ByList;

/** A list of published exchange rates for a reader: each rate, the text it was read from, and who decided what. */
final class RateListView
{
    /**
     * @param  Collection<int, LegalExchangeRateList>  $lists
     * @param  ByList<int, Approval>  $asked  the request open on each, by list
     * @return list<array<string, mixed>>
     */
    public static function all(Collection $lists, ByList $asked): array
    {
        $lists->loadMissing(['rates', 'sourceVersion.source', 'recorder:id,name', 'decider:id,name', 'withdrawer:id,name']);
        $compared = LegalSourceVersion::query()->whereKey($lists->pluck('legal_source_version_id')->unique())->verified()->pluck('id')->flip();

        return $lists->map(static fn (LegalExchangeRateList $list): array => [
            'id' => (int) $list->id,
            'state' => self::word('states', (string) $list->state),
            'rates' => $list->rates->map(static function (LegalExchangeRate $rate): array {
                $printed = $rate->printed();

                return [...$printed, 'said' => ExchangeRateWords::of($printed)];
            })->values()->all(),
            'text' => self::text($list->sourceVersion, $compared->has($list->legal_source_version_id)),
            'source_locator' => $list->source_locator,
            'recorded_by' => $list->recorder?->name,
            'recorded_at' => $list->created_at?->toIso8601String(),
            'decided_by' => $list->decider?->name,
            'decided_at' => $list->decided_at?->toIso8601String(),
            'decision_note' => $list->decision_note,
            'withdrawn_by' => $list->withdrawer?->name,
            'withdrawn_at' => $list->withdrawn_at?->toIso8601String(),
            'withdrawn_because' => $list->withdrawn_because,
            'request' => self::request($asked->get((int) $list->id)),
        ])->values()->all();
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function word(string $group, string $code): array
    {
        return ['code' => $code, 'en' => (string) __("legal_exchange.{$group}.{$code}", locale: 'en'), 'ar' => (string) __("legal_exchange.{$group}.{$code}", locale: 'ar')];
    }

    /** @return array<string, mixed> */
    private static function text(LegalSourceVersion $text, bool $wasCompared): array
    {
        return [
            'source_version_id' => (int) $text->id,
            'source_id' => (int) $text->legal_source_id,
            'name' => $text->source?->name,
            'name_ar' => $text->source?->name_ar ?: $text->source?->name,
            'version' => $text->version_label,
            'is_accepted' => in_array($text->status, LegalSourceVersion::CITABLE, true),
            'was_compared' => $wasCompared,
        ];
    }

    /** @return array{id: int, asked_by: ?string, asked_at: ?string}|null */
    private static function request(?Approval $asked): ?array
    {
        return $asked === null ? null : [
            'id' => (int) $asked->id, 'asked_by' => $asked->requester?->name, 'asked_at' => $asked->created_at?->toIso8601String(),
        ];
    }
}
