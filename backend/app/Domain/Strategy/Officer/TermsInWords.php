<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Strategy\Said;
use App\Models\User;

/** The terms of a mandate in the words a person reads before they say yes, and nothing they would not be told. */
final class TermsInWords
{
    /** @return list<string> */
    public static function lines(Terms $terms, string $language): array
    {
        $lines = [];

        foreach (Terms::MODES as $mode) {
            $its = array_keys($terms->duties, $mode, true);

            if ($its !== []) {
                $lines[] = (string) __('strategy_cso.terms.'.$mode, ['duties' => self::joined(array_map(static fn (string $duty): string => self::duty($duty)->in($language), $its), $language)], $language);
            }
        }

        foreach ($terms->limits as $limit => $most) {
            $lines[] = (string) __('strategy_cso.terms.limits.'.$limit, ['most' => (string) $most], $language);
        }

        $lines[] = $terms->quiet === null ? (string) __('strategy_cso.terms.never_quiet', [], $language)
            : (string) __('strategy_cso.terms.quiet', $terms->quiet, $language);
        $lines[] = $terms->hears === [] ? (string) __('strategy_cso.terms.administrators_hear', [], $language)
            : (string) __('strategy_cso.terms.hears', ['people' => self::joined(User::query()->withTrashed()->whereKey($terms->hears)->orderBy('id')->pluck('name')->all(), $language)], $language);

        return $lines;
    }

    public static function duty(string $duty): Said
    {
        return Said::of('strategy_cso.duties.'.$duty.'.name');
    }

    /** What a piece of work is called. One that came later and has no name yet is called by its duty. */
    public static function part(string $part): Said
    {
        $key = 'strategy_cso.parts.'.str_replace('.', '_', preg_replace('/^strategy\./', '', $part) ?? $part);

        return trans()->has($key, 'en', false) ? Said::of($key) : self::duty(Duties::of($part));
    }

    /** @param  list<string>  $names */
    private static function joined(array $names, string $language): string
    {
        return implode($language === 'ar' ? '، ' : ', ', $names);
    }
}
