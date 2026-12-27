<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Intelligence\Agreements\Step;
use App\Domain\Intelligence\Agreements\Tariff;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Support\Reading\AmountsInText;
use App\Models\EnterpriseTerm;
use Brick\Math\BigDecimal;

/**
 * What a term of each kind says, field by field: what may stand in it, what has to before it can count, and what an engine
 * is given of it. The forms of web and phone are drawn from the same list. What the words of a contract leave open is not
 * in the body, and is named as missing or as open, never filled in here.
 */
final class Body
{
    public const string NUMBER = 'number';

    public const string DAYS = 'days';

    public const string FLAG = 'flag';

    public const string CURRENCY = 'currency';

    public const string STEPS = 'steps';

    public const string COUNTRIES = 'countries';

    public const string ARTICLES = 'articles';

    public const string WINDOWS = 'windows';

    public const string LEVELS = 'levels';

    private const array SCOPE = ['countries' => self::COUNTRIES, 'articles' => self::ARTICLES, 'not_articles' => self::ARTICLES];

    private const array COUNTED = [
        'measure!' => ['amount', 'pieces'], 'by!' => Bargain::BY, 'year_of_agreement' => self::FLAG, 'counts!' => ['ordered', 'received', 'invoiced'], 'currency' => self::CURRENCY, 'tax' => ['net', 'gross'], 'less_returns' => self::FLAG,
    ];

    private const array TARIFF = ['percent' => self::NUMBER, 'fixed' => self::NUMBER, 'least_each' => self::NUMBER, 'most_each' => self::NUMBER, 'currency!' => self::CURRENCY, 'tax' => ['net', 'gross']];

    /** By kind: each field with its type, a list of words where it is one of them. `!` is that it has to be there. */
    public const array FIELDS = [
        EnterpriseTerm::REBATE => ['steps!' => self::STEPS, 'on!' => ['whole', 'above'], ...self::COUNTED, ...self::SCOPE],
        EnterpriseTerm::BONUS => ['steps!' => self::STEPS, 'on!' => ['whole', 'above'], ...self::COUNTED, ...self::SCOPE],
        EnterpriseTerm::LEAST => ['least!' => self::NUMBER, ...self::COUNTED, ...self::SCOPE],
        EnterpriseTerm::COMMISSION => self::TARIFF,
        EnterpriseTerm::FEE => ['per!' => ['payment', 'order', 'parcel', 'month'], ...self::TARIFF],
        EnterpriseTerm::PAYMENT => ['days!' => self::DAYS, 'from!' => ['invoice', 'delivery', 'month_end'], 'early_percent' => self::NUMBER, 'early_days' => self::DAYS],
        EnterpriseTerm::DELIVERY => ['days!' => self::DAYS, 'of_work' => self::FLAG],
        EnterpriseTerm::SERVICE => ['percent!' => self::NUMBER, 'windows' => self::WINDOWS, 'levels' => self::LEVELS],
        EnterpriseTerm::CREDIT => ['for!' => ['late_delivery', 'service_below', 'short_delivery'], 'percent!' => self::NUMBER, 'per!' => ['day', 'week', 'once'], 'is_begun' => self::FLAG, 'most_percent' => self::NUMBER],
        EnterpriseTerm::EXCLUSIVE => ['countries!' => self::COUNTRIES, 'articles' => self::ARTICLES],
        EnterpriseTerm::PRICE_LIST => ['currency!' => self::CURRENCY, 'tax!' => ['net', 'gross']],
    ];

    /** Shares of a hundred. */
    private const array SHARES = ['percent', 'early_percent', 'most_percent'];

    private const int MOST_STEPS = 12;

    /** @return array<string, array{type: string|list<string>, is_needed: bool}> */
    public static function fields(string $kind): array
    {
        $fields = [];

        foreach (self::FIELDS[$kind] as $key => $type) {
            $fields[rtrim($key, '!')] = ['type' => $type, 'is_needed' => str_ends_with($key, '!')];
        }

        return $fields;
    }

    /**
     * What was given, in the shape it is kept in, with what is wrong in it by field. A field that is empty is not kept.
     *
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public static function clean(string $kind, array $given): array
    {
        [$body, $wrong] = [[], []];
        $fields = self::fields($kind);

        foreach ($given as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $kept = isset($fields[$key]) ? self::kept($fields[$key]['type'], $value) : null;

            if ($kept === null || (in_array($key, self::SHARES, true) && BigDecimal::of($kept)->isGreaterThan(100)) || ($key === 'days' && $kept > 3650)) {
                $wrong[] = 'wrong_'.(isset($fields[$key]) ? $key : 'field');

                continue;
            }

            $body[$key] = $kept;
        }

        // Kept in the order of the list, so that the same thing said twice is the same body.
        $body = array_replace(array_intersect_key(array_fill_keys(array_keys($fields), null), $body), $body);

        if ($wrong === [] && in_array($kind, EnterpriseTerm::COUNTED, true) && self::missing($kind, $body) === []) {
            $why = Bargain::cannotBeWorkedOut(self::steps($body), $body['measure'], $body['on'] ?? Bargain::WHOLE, $body['by'], $body['currency'] ?? null);
            $wrong = $why === null ? [] : [$why];
        }

        return [$body, array_values(array_unique($wrong))];
    }

    /** @return list<string> the fields without which it says nothing that could be worked out */
    public static function missing(string $kind, array $body): array
    {
        $needs = array_keys(array_filter(self::fields($kind), static fn (array $one): bool => $one['is_needed']));

        if (in_array($kind, EnterpriseTerm::COUNTED, true) && (($body['measure'] ?? null) === 'amount' || array_any($body['steps'] ?? [], static fn (array $one): bool => isset($one['percent'])))) {
            array_push($needs, 'currency', 'tax');
        }

        if (in_array($kind, [EnterpriseTerm::REBATE, EnterpriseTerm::BONUS], true)) {
            $needs[] = 'currency';
        }

        if (in_array($kind, [EnterpriseTerm::COMMISSION, EnterpriseTerm::FEE], true) && ! isset($body['percent']) && ! isset($body['fixed'])) {
            $needs[] = 'percent';
        }

        return array_values(array_unique(array_filter($needs, static fn (string $one): bool => ! isset($body[$one]))));
    }

    /** @return list<string> what the words may well leave open, and what then keeps a result from being sure */
    public static function open(string $kind, array $body): array
    {
        return array_values(array_filter(match (true) {
            in_array($kind, EnterpriseTerm::COUNTED, true) => ['less_returns'],
            $kind === EnterpriseTerm::COMMISSION, $kind === EnterpriseTerm::FEE => ['tax'],
            $kind === EnterpriseTerm::CREDIT && ($body['per'] ?? null) === 'week' => ['is_begun'],
            $kind === EnterpriseTerm::DELIVERY => ['of_work'],
            default => [],
        }, static fn (string $one): bool => ! isset($body[$one])));
    }

    /** @return list<string> every number it says, as each would have to stand in the passage it was read from */
    public static function numbers(array $body): array
    {
        $said = [];

        foreach (['steps', 'levels'] as $list) {
            foreach ($body[$list] ?? [] as $one) {
                array_push($said, ...array_values(array_filter(array_diff_key($one, ['is_over' => true]), is_string(...))));
            }
        }

        foreach (['least', 'percent', 'fixed', 'least_each', 'most_each', 'days', 'early_percent', 'early_days', 'most_percent'] as $key) {
            isset($body[$key]) && $said[] = (string) $body[$key];
        }

        return array_values(array_unique(array_map(static fn (string $one): string => AmountsInText::plain(BigDecimal::of($one)), $said)));
    }

    /**
     * What the reckoning is given, for the days this term speaks for.
     *
     * @param  array<int, int>  $joined  articles that were found to be another one since, by that other one
     */
    public static function bargain(EnterpriseTerm $term, ?string $lastDay, array $joined = []): Bargain
    {
        $body = $term->body;
        $article = static fn (int $thing): string => 'thing:'.($joined[$thing] ?? $thing);

        return new Bargain(
            self::steps($body), $body['measure'], $body['on'] ?? Bargain::WHOLE, $body['by'], $body['currency'] ?? null, $body['tax'] ?? Bargain::NET, $term->holds_from->toDateString(), $lastDay, $body['year_of_agreement'] ?? false, $body['less_returns'] ?? null,
            isset($body['articles']) ? array_map($article, $body['articles']) : null, array_map($article, $body['not_articles'] ?? []), $body['countries'] ?? null, least: $body['least'] ?? null,
        );
    }

    public static function tariff(EnterpriseTerm $term): Tariff
    {
        $body = $term->body;

        return new Tariff($body['percent'] ?? null, $body['fixed'] ?? null, $body['currency'], $body['least_each'] ?? null, $body['most_each'] ?? null);
    }

    /** @return list<Step> */
    private static function steps(array $body): array
    {
        return array_map(static fn (array $one): Step => new Step($one['from'], $one['percent'] ?? null, $one['sum'] ?? null, $one['each'] ?? null, $one['is_over'] ?? false), $body['steps'] ?? []);
    }

    /** @param  string|list<string>  $type */
    private static function kept(string|array $type, mixed $value): mixed
    {
        return match (true) {
            is_array($type) => is_string($value) && in_array($value, $type, true) ? $value : null,
            $type === self::NUMBER => self::number($value),
            $type === self::DAYS => is_numeric($value) && preg_match('/^\d{1,4}$/', (string) $value) === 1 ? (int) $value : null,
            $type === self::FLAG => is_bool($value) ? $value : null,
            $type === self::CURRENCY => is_string($value) && in_array($value, AmountsInText::inUse(), true) ? $value : null,
            $type === self::COUNTRIES => self::all($value, static fn (mixed $one): ?string => is_string($one) && CountryCodes::known($one) ? $one : null),
            $type === self::ARTICLES => self::all($value, static fn (mixed $one): ?int => is_int($one) && $one > 0 ? $one : null),
            $type === self::STEPS => self::all($value, self::step(...), self::MOST_STEPS),
            $type === self::LEVELS => self::all($value, static function (mixed $one): ?array {
                [$below, $percent] = is_array($one) ? [self::number($one['below'] ?? null), self::number($one['percent'] ?? null)] : [null, null];

                return $below === null || $percent === null || BigDecimal::of($below)->isGreaterThan(100) || BigDecimal::of($percent)->isGreaterThan(100) ? null : ['below' => $below, 'percent' => $percent];
            }, self::MOST_STEPS),
            // Hours of each week an agreement leaves out: the day as a calendar counts it, Sunday nought.
            $type === self::WINDOWS => self::all($value, static fn (mixed $one): ?array => is_array($one) && in_array($one['day'] ?? null, range(0, 6), true) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($one['from'] ?? '')) === 1
                && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($one['to'] ?? '')) === 1 && $one['from'] < $one['to'] ? ['day' => $one['day'], 'from' => $one['from'], 'to' => $one['to']] : null, 14),
            default => null,
        };
    }

    private static function step(mixed $one): ?array
    {
        $from = is_array($one) ? self::number($one['from'] ?? null) : null;
        $follows = array_filter(['percent' => self::number($one['percent'] ?? null), 'sum' => self::number($one['sum'] ?? null), 'each' => self::number($one['each'] ?? null)], static fn (?string $its): bool => $its !== null);

        return $from === null || count($follows) !== 1 || (isset($follows['percent']) && BigDecimal::of($follows['percent'])->isGreaterThan(100)) ? null : ['from' => $from, ...$follows, ...(($one['is_over'] ?? false) === true ? ['is_over' => true] : [])];
    }

    /** @param  callable(mixed): mixed  $one  null is that one of them is wrong, and then all are */
    private static function all(mixed $value, callable $one, int $most = 200): ?array
    {
        $kept = is_array($value) && array_is_list($value) && count($value) <= $most ? array_map($one, $value) : [null];

        return in_array(null, $kept, true) ? null : array_values(array_unique($kept, SORT_REGULAR));
    }

    private static function number(mixed $value): ?string
    {
        return (is_string($value) || is_int($value)) && preg_match('/^\d{1,13}(\.\d{1,6})?$/', (string) $value) === 1 ? AmountsInText::plain(BigDecimal::of((string) $value)) : null;
    }
}
