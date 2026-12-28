<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Money\Money;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseTerm;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What the verified terms promise, told to an AI employee: the fields a second person verified, in numbers, days and words
 * of ours. The passage, its place and the title of the paper stay in the archive, and of a privileged contract nothing is
 * told at all, whoever asks.
 */
final class InNumbers
{
    private const array SHARES = ['percent', 'early_percent', 'most_percent'];

    /**
     * @param  list<string>|null  $kinds
     * @return list<EnterpriseTerm>
     */
    public static function speaking(int $company, User $reader, string $from, string $to, ?array $kinds = null): array
    {
        return array_values(array_filter(Terms::speaking([$company], $reader, $from, $to, $kinds), static fn (EnterpriseTerm $one): bool => Terms::isShown($one, $reader) && ! self::isPrivileged($one)));
    }

    public static function isPrivileged(EnterpriseTerm $one): bool
    {
        return $one->paper === null || in_array(Permissions::LEGAL_VIEW_PRIVILEGED, Papers::needs($one->paper), true);
    }

    /** @return list<array{key: string, title: Said, value: Metric|Said}> */
    public static function of(EnterpriseTerm $one): array
    {
        $told = [];
        $currency = $one->body['currency'] ?? null;

        foreach (Body::fields($one->kind) as $key => $field) {
            $value = $one->body[$key] ?? null;

            if ($value === null) {
                continue;
            }

            $title = Said::of('enterprise_terms.fields.'.$key);

            match (true) {
                $field['type'] === Body::STEPS => $told = [...$told, ...array_map(static fn (array $step): array => ['key' => $key.'_'.$step['from'], 'title' => Said::of('enterprise_tools.from_step', ['n' => $step['from']]), 'value' => self::step($step, $currency)], $value)],
                $field['type'] === Body::LEVELS => $told = [...$told, ...array_map(static fn (array $level): array => ['key' => $key.'_'.$level['below'], 'title' => Said::of('enterprise_tools.below_level', ['n' => $level['below']]), 'value' => self::percent($level['percent'])], $value)],
                default => $told[] = ['key' => $key, 'title' => $title, 'value' => match (true) {
                    is_array($field['type']) => Said::of("enterprise_terms.choices.{$key}.{$value}"),
                    $field['type'] === Body::FLAG => Said::of('enterprise_tools.'.($value ? 'yes' : 'no')),
                    $field['type'] === Body::DAYS => Metric::ok((int) $value, meta: ['unit' => 'days']),
                    $field['type'] === Body::COUNTRIES => Said::of('enterprise_tools.countries', ['names' => ['en' => self::countries($value, 'en', ', '), 'ar' => self::countries($value, 'ar', '، ')]]),
                    // Which articles stands on the page. How many there are is a number.
                    $field['type'] === Body::ARTICLES, $field['type'] === Body::WINDOWS => Metric::ok(count($value)),
                    $field['type'] === Body::CURRENCY => Said::of('enterprise_terms.as_told', ['words' => $value]),
                    in_array($key, self::SHARES, true) => self::percent((string) $value),
                    $currency !== null && ($one->body['measure'] ?? 'amount') === 'amount' => Metric::ok(Money::of((string) $value, $currency)),
                    default => Metric::ok(BigDecimal::of((string) $value)),
                }],
            };
        }

        return $told;
    }

    /** @param  array<string, mixed>  $step */
    private static function step(array $step, ?string $currency): Metric
    {
        return match (true) {
            isset($step['percent']) => self::percent($step['percent']),
            $currency !== null => Metric::ok(Money::of((string) ($step['sum'] ?? $step['each']), $currency)),
            default => Metric::ok(BigDecimal::of((string) ($step['sum'] ?? $step['each']))),
        };
    }

    private static function percent(string $value): Metric
    {
        return Metric::ok(BigDecimal::of($value), meta: ['unit' => 'percent']);
    }

    /** @param  list<string>  $codes */
    private static function countries(array $codes, string $in, string $between): string
    {
        return implode($between, array_map(static fn (string $one): string => array_combine(['en', 'ar'], array_values(CountryCodes::names($one)))[$in], $codes));
    }
}
