<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\Rules\RuleWords;

/**
 * What a computed figure is called, whichever of the catalogues holds it.
 */
final class FigureName
{
    /** Where a figure means nothing until somebody says which country, or which state. */
    private const NOT_SAID_YET = ['en' => 'one country', 'ar' => 'دولة واحدة'];

    private const NO_STATE_SAID_YET = ['en' => 'one state', 'ar' => 'ولاية واحدة'];

    /** In place of a code: the place the rule belongs to. */
    private const THE_LAW_S_OWN = 'of the law';

    /**
     * @param  string|null  $state  by its code on the register of places
     * @return array{en: string, ar: string}|null null for a figure no catalogue holds
     */
    public static function of(string $key, ?string $country = null, ?string $state = null): ?array
    {
        $figure = DerivedFigure::catalogue()[$key] ?? OwnershipFigure::catalogue()[$key] ?? DealingFigure::catalogue()[$key] ?? null;

        if ($figure === null) {
            return null;
        }

        $there = match (true) {
            $country === self::THE_LAW_S_OWN => DealingFigure::namesAState($key)
                ? ['en' => 'the state whose law this is', 'ar' => 'الولاية صاحبة هذا القانون']
                : ['en' => 'the country whose law this is', 'ar' => 'الدولة صاحبة هذا القانون'],
            DealingFigure::namesAState($key) => $state === null || $state === '' ? self::NO_STATE_SAID_YET : StateInTheBooks::called($state),
            $country === null || $country === '' => self::NOT_SAID_YET,
            default => RuleWords::country($country),
        };
        $named = static fn (string $label, string $where): string => str_replace([':country', ':state'], $where, $label);

        return ['en' => $named($figure['label'], $there['en']), 'ar' => $named($figure['label_ar'], $there['ar'])];
    }

    /**
     * What a limit is measured on, where the country or the state is the one whose law the limit is.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function ofTheLaw(string $key): ?array
    {
        return self::of($key, self::THE_LAW_S_OWN, self::THE_LAW_S_OWN);
    }

    /**
     * The same for what a rule declares it reads, with the part of it the rule keeps to.
     *
     * @param  array<string, mixed>  $input
     * @return array{en: string, ar: string}|null
     */
    public static function read(array $input): ?array
    {
        $key = $input['derived_key'] ?? null;
        [$country, $state] = [$input['country'] ?? null, $input['state'] ?? null];
        $what = is_string($key) ? self::of($key, is_string($country) ? $country : null, is_string($state) ? $state : null) : null;
        $only = PartOfTrade::read($input);

        return $what === null || $only === null ? $what : RuleWords::saying('kept_to.named', ['what' => $what, 'only' => $only->called()]);
    }
}
