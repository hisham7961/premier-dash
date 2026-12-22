<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Support\Figures;
use App\Models\ExpansionFact;

/**
 * What a researched answer holds under, in the words a reader is given.
 *
 * A formation cost in a free zone is not a cheaper answer than one on the mainland. It is the answer
 * to another question, and only its conditions say so.
 */
final class Conditions
{
    /** @var array<string, array{0: string, 1: string}> */
    public const ZONES = [
        'mainland' => ['On the mainland', 'في البرّ الرئيسي'],
        'free_zone' => ['In a free zone', 'في منطقة حرة'],
    ];

    private const LABELS = [
        'zone' => ['Where', 'أين'],
        'entity_form' => ['Kind of company', 'نوع الشركة'],
        'activities' => ['Looked up for', 'بُحث لأجل'],
        'turnover_threshold' => ['Turnover it starts at', 'يبدأ عند إيراد'],
        'headcount_threshold' => ['Employees it starts at', 'يبدأ عند عدد موظفين'],
    ];

    /** Shown on their own, each with the market that calls for it. */
    private const ELSEWHERE = ['requirements'];

    /** @return list<array{key: string, label: string, label_ar: string, says: string, says_ar: string}> */
    public static function inWords(?ExpansionFact $fact): array
    {
        $said = [];

        foreach (array_diff_key($fact?->conditions() ?? [], array_flip(self::ELSEWHERE)) as $key => $value) {
            [$says, $saysAr] = self::value((string) $key, $value, $fact?->currency);

            if ($says === '') {
                continue;
            }

            [$label, $labelAr] = self::LABELS[$key] ?? [ucfirst(self::spaced((string) $key)), self::spaced((string) $key)];
            $said[] = ['key' => (string) $key, 'label' => $label, 'label_ar' => $labelAr, 'says' => $says, 'says_ar' => $saysAr];
        }

        return $said;
    }

    /** @return array{0: string, 1: string} */
    private static function value(string $key, mixed $value, ?string $currency): array
    {
        if ($key === 'zone' && is_string($value) && isset(self::ZONES[$value])) {
            return self::ZONES[$value];
        }

        if ($key === 'turnover_threshold') {
            return array_fill(0, 2, (string) Figures::money((string) $value, $currency));
        }

        $names = array_map(
            static fn (mixed $one): string => is_scalar($one) ? self::spaced((string) $one) : '',
            is_array($value) ? array_values($value) : [$value],
        );
        $names = array_values(array_filter($names, static fn (string $one): bool => $one !== ''));

        return [implode(', ', $names), implode('، ', $names)];
    }

    private static function spaced(string $code): string
    {
        return trim(str_replace('_', ' ', $code));
    }
}
