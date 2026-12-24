<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Facts;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Support\Reading\AmountsInText;

/**
 * What may stand in each section of a profile and under which key, so that a fact reads the same whoever
 * said it. Brands, offers, addresses and names are registers of their own and are not said here.
 */
final class FactShape
{
    public const MODELS = ['sells_goods', 'services', 'subscriptions', 'licences', 'projects', 'commission', 'advertising', 'rent'];

    public const SEGMENTS = ['consumer', 'business', 'public_body', 'other'];

    public const CHANNELS = ['own_site', 'shop', 'marketplace', 'app', 'social', 'wholesale', 'distributor', 'direct', 'other'];

    public const POSITIONS = ['statement', 'value_proposition', 'differentiator', 'price_level', 'peers', 'reach'];

    public const PRICE_LEVELS = ['low', 'middle', 'high', 'premium'];

    public const LIMITS = ['budget', 'working_capital', 'capacity', 'risk'];

    public const EXCLUSIONS = ['market', 'party', 'domain', 'activity'];

    public const OPERATIONS = ['best_sellers', 'price_band', 'suppliers', 'stock', 'lead_time', 'capacity', 'logistics', 'manufacturing', 'marketing', 'costs', 'places'];

    /** The sections somebody writes in here. */
    public const SECTIONS = [
        Section::IDENTITY, Section::ACTIVITIES, Section::MARKETS, Section::SEGMENTS, Section::CHANNELS, Section::POSITIONING,
        Section::GOALS, Section::LIMITS, Section::EXCLUSIONS, Section::OPERATIONS,
    ];

    /** What is asked under `identity`, one thing each. */
    public const IDENTITY = ['legal_name', 'name', 'country', 'form', 'currency', 'model'];

    /** What no search may ever name, whoever says so. */
    private const NEVER_OUTSIDE = [Section::GOALS, Section::LIMITS, Section::EXCLUSIONS, Section::OPERATIONS];

    private const PREFIX = [
        Section::ACTIVITIES => 'activity', Section::MARKETS => 'market', Section::SEGMENTS => 'segment', Section::CHANNELS => 'channel',
        Section::POSITIONING => 'position', Section::GOALS => 'goal', Section::LIMITS => 'limit', Section::EXCLUSIONS => 'exclusion',
        Section::OPERATIONS => 'operation',
    ];

    public static function mayBePublic(string $section): bool
    {
        return ! in_array($section, self::NEVER_OUTSIDE, true);
    }

    /**
     * What a fact of a section takes of its reader after a person confirmed it. A name that was found in the
     * books is then a statement of the company; an amount stays an amount.
     *
     * @param  list<string>  $needs  what it took to find it
     * @return list<string>
     */
    public static function needsOnceConfirmed(string $section, array $needs): array
    {
        return match ($section) {
            Section::OPERATIONS => $needs,
            Section::LIMITS => array_values(array_unique([Permissions::STRATEGY_VIEW_FINANCE, ...$needs])),
            default => [],
        };
    }

    /**
     * The value as it is kept and the key it stands under, or what is wrong with it.
     *
     * @param  mixed  $value  as it was sent
     * @param  string|null  $key  of the fact it takes the place of, or the name of what is said under `identity`
     * @return array{0: string|null, 1: string|array<string, mixed>|null, 2: list<string>}
     */
    public static function read(string $section, mixed $value, ?string $key = null): array
    {
        if (! in_array($section, self::SECTIONS, true)) {
            return [null, null, ['no_such_section']];
        }

        if ($section === Section::IDENTITY) {
            [$kept, $problems] = self::identity((string) $key, $value);

            return [$key, $kept, $problems];
        }

        if (! is_array($value) || array_is_list($value)) {
            return [null, null, ['not_understood']];
        }

        [$kept, $problems, $name] = match ($section) {
            Section::ACTIVITIES => self::activity($value),
            Section::MARKETS => self::market($value),
            Section::SEGMENTS => self::named($value, self::SEGMENTS),
            Section::CHANNELS => self::named($value, self::CHANNELS),
            Section::POSITIONING => self::position($value),
            Section::GOALS => self::goal($value),
            Section::LIMITS => self::limit($value),
            Section::EXCLUSIONS => self::named($value, self::EXCLUSIONS),
            Section::OPERATIONS => self::operation($value),
        };

        if ($problems !== []) {
            return [null, null, $problems];
        }

        // Two things in one place replace each other, so what can be there once has the name of what it is.
        $own = self::PREFIX[$section].':'.$name;

        // What is said in the place of "nobody knows" is one of several that may follow, and has a place of its own.
        return [$key !== null && $key !== self::notKnown($section) && ! in_array($section, [Section::MARKETS, Section::LIMITS, Section::OPERATIONS], true) && str_starts_with($key, self::PREFIX[$section].':') ? $key : $own, $kept, []];
    }

    /** The place where it stands that nobody knows anything of a whole part. */
    public static function notKnown(string $section): string
    {
        return ($section === Section::IDENTITY ? 'identity' : self::PREFIX[$section]).':not-known';
    }

    /** Whether somebody may say of this place that nobody knows. */
    public static function mayBeUnknown(string $section, string $key): bool
    {
        return in_array($section, self::SECTIONS, true) && ($section === Section::IDENTITY
            ? in_array($key, self::IDENTITY, true)
            : preg_match('/^'.self::PREFIX[$section].':[a-z0-9_-]{1,64}$/D', $key) === 1);
    }

    /** What two sayings of one thing have in common, whatever figures stand beside it, on which page it was read and in which order it was written. */
    public static function fingerprint(string|int|array|null $value): string
    {
        if (is_array($value)) {
            unset($value['figures'], $value['as_of'], $value['address']);

            if (isset($value['items']) && is_array($value['items'])) {
                $value['items'] = array_map(static fn (mixed $one): mixed => is_array($one) ? ($one['id'] ?? $one['name'] ?? null) : $one, $value['items']);
            }
        }

        return hash('sha256', self::written($value));
    }

    /**
     * Whether two sayings of one place can both be right. A price that is said without its measure says
     * nothing against one that names it.
     */
    public static function agree(string|int|array|null $one, string|int|array|null $other): bool
    {
        if (is_array($one) && is_array($other) && isset($one['price'], $other['price']) && isset($one['per']) !== isset($other['per'])) {
            unset($one['per'], $other['per']);
        }

        return self::fingerprint($one) === self::fingerprint($other);
    }

    /** The value and its figures, whichever day they were read on. */
    public static function undated(string|int|array|null $value): string
    {
        return self::written(is_array($value) ? array_diff_key($value, ['as_of' => null]) : $value);
    }

    /** One writing for one value, in whichever order it was kept. */
    public static function written(string|int|array|null $value): string
    {
        return json_encode(self::inOrder($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** A lasting name out of what something is called. */
    public static function slug(string $name): string
    {
        return substr(hash('sha256', implode(' ', WhatIsOurs::folded([$name]))), 0, 12);
    }

    /** @return array{0: string|array<string, mixed>|null, 1: list<string>} */
    private static function identity(string $key, mixed $value): array
    {
        $code = is_string($value) ? strtoupper(trim($value)) : '';

        return match ($key) {
            'legal_name', 'name' => is_array($value) ? self::names($value) : [null, ['name_missing']],
            'country' => CountryCodes::known($code) ? [$code, []] : [null, ['country_unknown']],
            'currency' => in_array($code, AmountsInText::inUse(), true) ? [$code, []] : [null, ['currency_unknown']],
            'form' => is_string($value) && trim($value) !== '' ? [mb_substr(trim($value), 0, 120), []] : [null, ['not_understood']],
            'model' => self::model($value),
            default => [null, ['no_such_statement']],
        };
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>} */
    private static function model(mixed $value): array
    {
        $codes = is_array($value) ? array_values(array_intersect(self::MODELS, (array) ($value['codes'] ?? []))) : [];
        $text = is_array($value) ? self::text($value['text'] ?? null) : null;

        return $codes === [] && $text === null ? [null, ['not_understood']] : [self::said(['codes' => $codes, 'text' => $text]), []];
    }

    /** @return array{0: array<string, string>|null, 1: list<string>} */
    private static function names(array $value): array
    {
        $names = self::said(['name' => self::text($value['name'] ?? null, 255), 'name_ar' => self::text($value['name_ar'] ?? null, 255)]);

        return $names === [] ? [null, ['name_missing']] : [$names, []];
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>, 2: string} */
    private static function activity(array $value): array
    {
        $code = is_string($value['code'] ?? null) ? $value['code'] : null;
        $known = $code === null ? null : ActivityRegistry::get($code);

        if ($known !== null) {
            return [['code' => $code, 'name' => $known->label, 'name_ar' => $known->labelAr], [], (string) $code];
        }

        [$names, $problems] = self::names($value);

        return $names === null ? [null, $problems, ''] : [$names, [], self::slug((string) ($names['name'] ?? $names['name_ar']))];
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>, 2: string} */
    private static function market(array $value): array
    {
        $country = strtoupper((string) (is_string($value['country'] ?? null) ? $value['country'] : ''));
        $state = $value['state'] ?? null;

        return match (true) {
            ! CountryCodes::known($country) => [null, ['country_unknown'], ''],
            ! in_array($state, ['present', 'planned'], true) => [null, ['not_understood'], ''],
            default => [['country' => $country, 'state' => $state, ...CountryCodes::names($country)], [], $country],
        };
    }

    /**
     * @param  list<string>  $kinds
     * @return array{0: array<string, mixed>|null, 1: list<string>, 2: string}
     */
    private static function named(array $value, array $kinds): array
    {
        [$names, $problems] = self::names($value);

        return match (true) {
            $names === null => [null, $problems, ''],
            ! in_array($value['kind'] ?? null, $kinds, true) => [null, ['kind_unknown'], ''],
            default => [[...$names, 'kind' => $value['kind']], [], self::slug($value['kind'].' '.($names['name'] ?? $names['name_ar']))],
        };
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>, 2: string} */
    private static function position(array $value): array
    {
        $kind = $value['kind'] ?? null;
        $text = self::text($value['text'] ?? null);
        $level = $value['level'] ?? null;
        $brand = is_int($value['brand_id'] ?? null) ? $value['brand_id'] : null;

        return match (true) {
            ! in_array($kind, self::POSITIONS, true) => [null, ['kind_unknown'], ''],
            $kind === 'price_level' && ! in_array($level, self::PRICE_LEVELS, true) => [null, ['not_understood'], ''],
            $kind !== 'price_level' && $text === null => [null, ['text_missing'], ''],
            default => [
                self::said(['kind' => $kind, 'text' => $text, 'level' => $kind === 'price_level' ? $level : null, 'brand_id' => $brand]), [],
                $kind.($brand === null ? '' : '-'.$brand).($kind === 'differentiator' ? '-'.self::slug((string) $text) : ''),
            ],
        };
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>, 2: string} */
    private static function goal(array $value): array
    {
        $kept = self::said([
            'name' => self::text($value['name'] ?? null, 255), 'name_ar' => self::text($value['name_ar'] ?? null, 255), 'text' => self::text($value['text'] ?? null),
            'by' => self::day($value['by'] ?? null), 'measure' => self::text($value['measure'] ?? null, 255),
            'priority' => in_array($value['priority'] ?? null, [1, 2, 3], true) ? $value['priority'] : null,
        ]);
        $name = $kept['name'] ?? $kept['name_ar'] ?? $kept['text'] ?? null;

        return $name === null ? [null, ['name_missing'], ''] : [$kept, [], self::slug((string) $name)];
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>, 2: string} */
    private static function limit(array $value): array
    {
        $kind = $value['kind'] ?? null;
        $amount = is_string($value['amount'] ?? null) && preg_match('/^\d{1,15}(\.\d{1,3})?$/D', $value['amount']) === 1 ? $value['amount'] : null;
        $currency = in_array($value['currency'] ?? null, AmountsInText::inUse(), true) ? $value['currency'] : null;
        $kept = self::said([
            'kind' => $kind, 'amount' => $amount, 'currency' => $currency, 'text' => self::text($value['text'] ?? null),
            'level' => $kind === 'risk' && in_array($value['level'] ?? null, ['low', 'medium', 'high'], true) ? $value['level'] : null,
        ]);

        return match (true) {
            ! in_array($kind, self::LIMITS, true) => [null, ['kind_unknown'], ''],
            isset($value['amount']) && $amount === null => [null, ['amount_not_read'], ''],
            ($amount === null) !== ($currency === null) => [null, ['amount_needs_a_currency'], ''],
            count($kept) === 1 => [null, ['text_missing'], ''],
            default => [$kept, [], (string) $kind],
        };
    }

    /** @return array{0: array<string, mixed>|null, 1: list<string>, 2: string} */
    private static function operation(array $value): array
    {
        $kind = $value['kind'] ?? null;
        $text = self::text($value['text'] ?? null);

        return match (true) {
            ! in_array($kind, self::OPERATIONS, true) => [null, ['kind_unknown'], ''],
            $text === null => [null, ['text_missing'], ''],
            default => [['kind' => $kind, 'text' => $text], [], (string) $kind],
        };
    }

    private static function text(mixed $said, int $longest = 2000): ?string
    {
        $said = is_string($said) ? trim($said) : '';

        return $said === '' ? null : mb_substr($said, 0, $longest);
    }

    private static function day(mixed $said): ?string
    {
        return is_string($said) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $said, $in) === 1 && checkdate((int) $in[2], (int) $in[3], (int) $in[1]) ? $said : null;
    }

    /** @param  array<string, mixed>  $value */
    private static function said(array $value): array
    {
        return array_filter($value, static fn (mixed $one): bool => $one !== null && $one !== []);
    }

    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::inOrder(...), $value);
    }
}
