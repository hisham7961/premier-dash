<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use Illuminate\Support\Arr;

/**
 * Why there is no figure, or why a report is not complete: a code and what it names.
 *
 * Kept as a code because a report is read for years, in both languages, and the name of a company may
 * change in between. `company` and `other` are numbers of companies, and `companies` several of them with
 * commas between: they are turned into names when the sentence is written, for a reader who holds every
 * company of the report. `numbers` are those of several entries, with commas between. An `amount` is
 * written with its `currency`.
 */
final class Reason
{
    /**
     * @param  array<string, scalar|null>  $with
     * @return array{code: string, with: array<string, scalar|null>}
     */
    public static function of(string $code, array $with = []): array
    {
        return ['code' => $code, 'with' => $with];
    }

    /**
     * The same reason once, however many figures it stops.
     *
     * @param  list<array{code: string, with: array<string, scalar|null>}>  ...$lists
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    public static function together(array ...$lists): array
    {
        $once = [];

        foreach ($lists as $reasons) {
            foreach ($reasons as $reason) {
                $once[$reason['code'].json_encode($reason['with'])] ??= $reason;
            }
        }

        return array_values($once);
    }

    /**
     * @param  list<array{code: string, with: array<string, scalar|null>}>  $reasons
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function said(array $reasons): array
    {
        $companies = [];

        foreach ($reasons as $reason) {
            array_push($companies, ...array_values(array_intersect_key($reason['with'], ['company' => 1, 'other' => 1])), ...explode(',', (string) ($reason['with']['companies'] ?? '')));
        }

        $companies = array_unique(array_map(intval(...), array_filter($companies)));
        $names = $companies === [] ? [] : Company::query()->whereIn('id', $companies)->get()
            ->mapWithKeys(static fn (Company $company): array => [(int) $company->id => $company->displayName()])->all();

        return array_map(static fn (array $reason): array => [
            'code' => $reason['code'],
            'en' => self::sentence($reason, $names, 'en'),
            'ar' => self::sentence($reason, $names, 'ar'),
        ], $reasons);
    }

    /**
     * @param  array{code: string, with: array<string, scalar|null>}  $reason
     * @param  array<int, string>  $names
     */
    private static function sentence(array $reason, array $names, string $locale): string
    {
        $with = [];

        foreach ($reason['with'] as $what => $value) {
            $with[$what] = match (true) {
                in_array($what, ['company', 'other'], true) => $names[(int) $value] ?? (string) $value,
                $what === 'companies' => Arr::join(
                    array_map(static fn (string $one): string => $names[(int) $one] ?? $one, explode(',', (string) $value)), $locale === 'ar' ? ' و' : ', ', $locale === 'ar' ? ' و' : ' and ',
                ),
                $what === 'numbers' => str_replace(',', $locale === 'ar' ? '، ' : ', ', (string) $value),
                $what === 'amount' => Figures::inline(Figures::money((string) $value, (string) $reason['with']['currency'])),
                $what === 'section' => (string) __('consolidation.words.section.'.$value, [], $locale),
                is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 => PeriodName::day($value, $locale),
                default => (string) $value,
            };
        }

        return (string) __('consolidation.reasons.'.$reason['code'], $with, $locale);
    }
}
