<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Facts;

use App\Domain\Money\Money;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;

/**
 * What somebody chose and typed in a form, as they would have said it: this is what stands behind the statement
 * from then on, and a reader finds each choice there by its name and never by its code.
 */
final class FactInWords
{
    /** Which field of a section holds a choice, and the list of names it is one of. */
    private const CHOICES = [
        Section::IDENTITY => ['codes' => 'models'],
        Section::MARKETS => ['state' => 'market_states'],
        Section::SEGMENTS => ['kind' => 'segments'],
        Section::CHANNELS => ['kind' => 'channels'],
        Section::POSITIONING => ['kind' => 'positions', 'level' => 'price_levels'],
        Section::LIMITS => ['kind' => 'limits', 'level' => 'risk_levels'],
        Section::EXCLUSIONS => ['kind' => 'exclusions'],
        Section::OPERATIONS => ['kind' => 'operations'],
    ];

    /** Codes and numbers of records whose names stand beside them, and what is said together with the amount. */
    private const SAID_ALREADY = ['country', 'code', 'brand_id', 'currency'];

    /** @param  string|array<string, mixed>|null  $value  as `FactShape` read it */
    public static function of(string $section, string $key, string|array|null $value, string $language): string
    {
        if (! is_array($value)) {
            return match (true) {
                $value === null => self::word('stated.not_known', $language),
                $section === Section::IDENTITY && $key === 'country' => CountryCodes::names($value)[$language === 'ar' ? 'name_ar' : 'name'],
                default => $value,
            };
        }

        $said = [];

        foreach (array_diff_key($value, array_flip(self::SAID_ALREADY)) as $field => $one) {
            $list = self::CHOICES[$section][$field] ?? null;

            array_push($said, ...match (true) {
                $list !== null => array_map(static fn (string $code): string => self::word($list.'.'.$code, $language), (array) $one),
                $field === 'amount' => [Money::of((string) $one, (string) $value['currency'])->toResponseString().' '.$value['currency']],
                $field === 'by' => [self::word('stated.by', $language, ['day' => Said::daysInWords((string) $one, $language)])],
                $field === 'priority' => [self::word('stated.priority', $language, ['n' => (string) $one])],
                default => [(string) $one],
            });
        }

        return implode($language === 'ar' ? '، ' : ', ', $said);
    }

    /** @param  array<string, string>  $with */
    private static function word(string $key, string $language, array $with = []): string
    {
        return (string) __('strategy_know.'.$key, $with, $language);
    }
}
