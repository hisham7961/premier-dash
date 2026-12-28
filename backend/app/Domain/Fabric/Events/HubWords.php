<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Money\CurrencyPrecision;

/** The words of the hub in both languages: codes go out with the sentence that belongs to them, and no page has to know one. */
final class HubWords
{
    /** @return array{code: string, en: string, ar: string} */
    public static function of(string $list, string $code): array
    {
        return ['code' => $code] + self::both("enterprise_hub.{$list}.{$code}");
    }

    /** @return ?array{code: string, en: string, ar: string} why something did not happen, whichever part of the center said so */
    public static function why(?string $why, ?string $detail = null): ?array
    {
        if ($why === null) {
            return null;
        }

        foreach (array_filter([$detail, $why]) as $code) {
            $state = str_starts_with($code, 'state_') ? substr($code, 6) : null;

            foreach (["enterprise_hub.why.{$code}", "enterprise_runs.why.{$code}", "enterprise_wire.problems.{$code}", "enterprise_facts.refused.{$code}", ...($state === null ? [] : ["enterprise_connect.account.state.{$state}"])] as $key) {
                if (trans()->has($key, 'en', false)) {
                    return ['code' => $code] + self::both($key);
                }
            }
        }

        return self::of('why', 'other');
    }

    /**
     * What came of a turn, with its numbers.
     *
     * @param  array<string, int|string>  $came
     * @return ?array{code: string, en: string, ar: string}
     */
    public static function came(array $came): ?array
    {
        $code = $came['came'] ?? null;

        if (! is_string($code)) {
            return null;
        }

        $numbers = array_map(strval(...), array_diff_key($came, ['came' => 1]));
        $key = trans()->has("enterprise_hub.came.{$code}", 'en', false) ? "enterprise_hub.came.{$code}" : null;

        return ['code' => $code, 'en' => $key === null ? $code : (string) __($key, $numbers, 'en'), 'ar' => $key === null ? $code : (string) __($key, $numbers, 'ar')];
    }

    /**
     * The facts of an event as they are read: each with its name, and a code of ours in words.
     *
     * @param  array<string, mixed>  $facts
     * @return list<array{key: string, name: array{en: string, ar: string}, kind: string, value: mixed, currency: ?string, decimals: ?int, words: ?array{en: string, ar: string}}>
     */
    public static function facts(EventType $type, array $facts): array
    {
        $told = [];

        foreach ($type->facts as $key => $kind) {
            if (! isset($facts[$key]) || $key === 'account' || $key === 'currency') {
                continue;
            }

            $currency = $kind === EventType::AMOUNT ? ($facts['currency'] ?? null) : null;
            $told[] = ['key' => $key, 'name' => self::both("enterprise_hub.facts.{$key}"), 'kind' => $kind, 'value' => $facts[$key], 'currency' => $currency, 'decimals' => $currency === null ? null : CurrencyPrecision::for((string) $currency), 'words' => $kind === EventType::CODE ? self::word($key, (string) $facts[$key]) : null];
        }

        return $told;
    }

    /** @return ?array{en: string, ar: string} */
    public static function dataset(?string $dataset): ?array
    {
        return $dataset === null ? null : self::first("enterprise_facts.datasets.{$dataset}", "enterprise_hub.about.{$dataset}");
    }

    /** @return ?array{en: string, ar: string} */
    private static function word(string $fact, string $code): ?array
    {
        if ($fact === 'dataset') {
            return self::dataset($code);
        }

        if ($fact === 'why') {
            $why = self::why($code);

            return $why === null ? null : ['en' => $why['en'], 'ar' => $why['ar']];
        }

        // Of the kinds, a case has some of its own, and only a case has a reason.
        return $fact === 'reason' ? self::first("enterprise_ties.reasons.{$code}") : self::first("enterprise_facts.words.{$code}", "enterprise_ties.kinds.{$code}");
    }

    /** @return ?array{en: string, ar: string} the first of these that is written */
    private static function first(string ...$keys): ?array
    {
        $key = array_find($keys, static fn (string $one): bool => trans()->has($one, 'en', false));

        return $key === null ? null : self::both($key);
    }

    /** @return array{en: string, ar: string} */
    public static function both(string $key): array
    {
        return ['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }
}
