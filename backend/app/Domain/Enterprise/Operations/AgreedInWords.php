<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Strategy\Said;

/** What was proposed, a line at a time in both languages, for whoever has to answer it. It reads what was asked and nothing else. */
final class AgreedInWords
{
    /**
     * @param  array<string, mixed>  $asked
     * @return array{en: string, ar: string}
     */
    public static function process(array $asked): array
    {
        return self::both(Processes::named((string) ($asked['process'] ?? ''), $asked['name'] ?? null));
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array<string, list<array{en: string, ar: string}>> by the name of the line
     */
    public static function definition(array $asked): array
    {
        $its = $asked['definition'] ?? [];
        $process = (string) ($asked['process'] ?? '');
        $step = static fn (string $one): Said => Processes::step($process, $one);
        $steps = static fn (array $some): array => array_map(static fn (string $one): array => self::both($step($one)), $some);
        $lines = [
            'steps' => $steps($its['steps'] ?? []), 'begins_with' => $steps($its['starts'] ?? []),
            'ends_with' => array_map(static fn (array $some): array => ['en' => implode(' + ', array_column($steps($some), 'en')), 'ar' => implode(' + ', array_column($steps($some), 'ar'))], $its['ends'] ?? []),
            'may_be_left_out' => $steps($its['optional'] ?? []),
            'agreed_times' => array_map(static fn (array $one): array => self::both(Said::of('enterprise_ops.agreed_line', ['between' => WhatStandsOut::between($process, $one['from'], $one['to']), 'agreed' => Said::of('enterprise_ops.agreed_in.'.$one['in'], ['hours' => WhatStandsOut::plain((string) $one['hours'])])])), $its['agreed'] ?? []),
            'waiting_or_work' => array_map(static fn (string $way, string $is): array => self::both(Said::of('enterprise_ops.agreed_line', ['between' => WhatStandsOut::between($process, ...explode('>', $way, 2)), 'agreed' => Said::of('enterprise_ops.is.'.$is)])), array_keys($its['is'] ?? []), $its['is'] ?? []),
            'teams' => array_map(static fn (string|int $team, int $people): array => self::both(Said::of('enterprise_ops.team_line', ['team' => str_replace('_', ' ', (string) $team), 'n' => $people])), array_keys($its['teams'] ?? []), $its['teams'] ?? []),
            'costs_a_month' => isset($its['fixed']) ? [['en' => $its['fixed']['amount'].' '.$its['fixed']['currency'], 'ar' => $its['fixed']['amount'].' '.$its['fixed']['currency']]] : [],
        ];

        return array_filter($lines);
    }

    /** @return array{en: string, ar: string}|null */
    public static function measure(array $asked): ?array
    {
        return ! isset($asked['measure']) ? null : self::both(Said::of('enterprise_ops.measures.'.$asked['measure']));
    }

    /** @return array{en: string, ar: string}|null */
    public static function target(array $asked): ?array
    {
        return ! isset($asked['measure'], $asked['value']) ? null : self::both(Said::of('enterprise_ops.targets.'.(in_array($asked['measure'], [Measures::IN_TIME, Measures::AS_MEANT], true) ? 'at_least' : 'at_most'), ['value' => self::value($asked['measure'], (string) $asked['value'], $asked['currency'] ?? null)]));
    }

    /** @return array{en: string, ar: string}|null */
    public static function was(array $asked): ?array
    {
        return ($asked['was'] ?? null) === null ? null : self::both(Said::of('enterprise_ops.as_told', ['what' => self::value($asked['measure'], (string) $asked['was'], $asked['currency'] ?? null)]));
    }

    public static function value(string $measure, string $value, ?string $currency): Said
    {
        $plain = WhatStandsOut::plain($value);

        return match ($measure) {
            Measures::HOURS => Said::of('enterprise_ops.in_hours', ['n' => $plain]),
            Measures::COST_EACH => Said::of('enterprise_ops.as_told', ['what' => $plain.' '.trim((string) $currency)]),
            default => Said::of('enterprise_ops.as_told', ['what' => $plain.'%']),
        };
    }

    /** @return array{en: string, ar: string} */
    private static function both(Said $one): array
    {
        return ['en' => $one->in('en'), 'ar' => $one->in('ar')];
    }
}
