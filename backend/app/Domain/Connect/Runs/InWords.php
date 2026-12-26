<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

/** Why something is as it is, in both languages. A code without a sentence is told as one that has none, and never as the code. */
final class InWords
{
    /** The more exact of two reasons speaks. @return ?array{code: string, en: string, ar: string} */
    public static function why(?string $why, ?string $detail = null): ?array
    {
        if ($why === null) {
            return null;
        }

        foreach (array_filter([$detail, $why]) as $code) {
            foreach (["enterprise_runs.why.{$code}", "enterprise_wire.detail.{$code}", "enterprise_wire.why.{$code}", "enterprise_facts.refused.{$code}", ...(str_starts_with($code, 'state_') ? ['enterprise_connect.account.state.'.substr($code, 6)] : [])] as $key) {
                if (trans()->has($key, 'en', false)) {
                    return ['code' => $code] + self::both($key);
                }
            }
        }

        return ['code' => 'other'] + self::both('enterprise_runs.why.other');
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function of(string $list, string $code): array
    {
        return ['code' => $code] + self::both("enterprise_runs.{$list}.{$code}");
    }

    /** @return array{en: string, ar: string} */
    public static function both(string $key): array
    {
        return ['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }
}
