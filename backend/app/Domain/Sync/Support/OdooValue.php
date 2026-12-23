<?php

declare(strict_types=1);

namespace App\Domain\Sync\Support;

use Carbon\CarbonImmutable;

/**
 * Reads values out of an Odoo record safely.
 *
 * Odoo's wire format has sharp edges that cause silent data corruption if handled naively:
 *   - an unset value of ANY type is the boolean `false`, not null
 *   - a many2one is `[id, "display name"]`, or `false`
 *   - datetimes are naive strings in UTC, with no timezone marker
 *   - numbers may arrive as int, float or numeric string depending on transport
 *
 * Every mapper goes through these helpers rather than touching the array directly.
 */
final class OdooValue
{
    /**
     * The id of a many2one, or null.
     */
    public static function id(mixed $value): ?int
    {
        if (is_array($value)) {
            return isset($value[0]) && is_numeric($value[0]) ? (int) $value[0] : null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }

    /**
     * The display label of a many2one, or null.
     */
    public static function label(mixed $value): ?string
    {
        if (is_array($value) && isset($value[1]) && is_string($value[1])) {
            return $value[1];
        }

        return null;
    }

    /**
     * A string, treating Odoo's `false` as "no value".
     */
    public static function string(mixed $value, ?string $default = null): ?string
    {
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        if (is_array($value)) {
            return self::label($value) ?? $default;
        }

        return (string) $value;
    }

    public static function bool(mixed $value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return $default;
        }

        if (is_numeric($value)) {
            return (int) $value !== 0;
        }

        return $default;
    }

    public static function int(mixed $value, ?int $default = null): ?int
    {
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        if (is_array($value)) {
            return self::id($value) ?? $default;
        }

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * A decimal as a STRING. Never a float: converting an Odoo monetary value through a
     * PHP float is how cents go missing.
     */
    public static function decimal(mixed $value, string $default = '0'): string
    {
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        if (is_float($value)) {
            // Transport gave us a float. Render it at full precision so we lose as little
            // as the wire format allows, then keep it as a string from here on.
            return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') ?: '0';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return $value;
        }

        return $default;
    }

    /**
     * A boolean, or `null` where the instance said nothing.
     *
     * The distinction {@see self::nullableDecimal()} exists for, applied to a flag: Odoo serves
     * `false` for a field it holds and nothing at all for a field it does not have, and a mirror
     * that stored `false` for silence would claim to know something nobody said. `is_downpayment`
     * is the first field to need it: Odoo's sales application declares it, on an invoice line only
     * from version 16, so an instance without either answers neither true nor false.
     *
     * `false` is deliberately read as `false` and not as null. Odoo's own `false` is a real answer
     * on an instance that holds the field; only a *missing key* is silence, and a caller signals
     * that by passing null through the `??` chain.
     */
    public static function nullableBool(mixed $value): ?bool
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value !== 0;
        }

        // Anything else is a shape this field should not arrive in; reported as unknown rather than
        // coerced, for the reason the whole class exists.
        return null;
    }

    public static function nullableDecimal(mixed $value): ?string
    {
        if ($value === false || $value === null || $value === '') {
            return null;
        }

        return self::decimal($value);
    }

    /**
     * Odoo datetimes are naive UTC strings. Parsed as UTC and stored as UTC; the business
     * timezone is applied only at presentation.
     */
    public static function dateTime(mixed $value): ?CarbonImmutable
    {
        $raw = self::string($value);

        if ($raw === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function date(mixed $value): ?string
    {
        $raw = self::string($value);

        if ($raw === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw, 'UTC')->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * A currency CODE from a currency many2one. Odoo's display name for res.currency is
     * the ISO code, which is what we store everywhere.
     */
    public static function currencyCode(mixed $value, ?string $default = null): ?string
    {
        $label = self::label($value);

        if ($label === null) {
            return $default;
        }

        // Labels can arrive decorated, e.g. "KWD (د.ك)". Take the leading ISO code.
        if (preg_match('/\b([A-Z]{3})\b/', $label, $m) === 1) {
            return $m[1];
        }

        return strtoupper(substr(trim($label), 0, 3)) ?: $default;
    }

    public static function countryCode(mixed $value): ?string
    {
        // res.country's display name is the country name, not its code. We map the handful
        // the business actually trades with and otherwise store null rather than a guess.
        $name = self::label($value);

        if ($name === null) {
            return null;
        }

        return CountryCodes::fromName($name);
    }
}
