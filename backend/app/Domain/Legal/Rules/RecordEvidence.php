<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * One recorded row, in the shape a rule may read.
 *
 * The `record` half of {@see RuleInputs}, beside `FactEvidence` for an entity and `SaleEvidence` for
 * a line. An attribute nobody recorded is left out with a named reason, never filled: a destination
 * nobody wrote down is not the seller's own country, and answering as though it were would decide a
 * place of supply from a blank.
 */
final class RecordEvidence
{
    /**
     * Evidence for a rule's `record` inputs. Inputs of every other source are left alone.
     *
     * @param  array<string, mixed>  $declared  the rule version's `inputs`, as stored
     * @param  array<string, mixed>  $values  what the record holds, keyed by {@see RecordAttribute}
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function gather(array $declared, array $values): array
    {
        $evidence = [];
        $gaps = [];

        foreach ($declared as $name => $input) {
            if (! is_string($name) || ! is_array($input) || ($input['source'] ?? null) !== RuleInputs::FROM_RECORD) {
                continue;
            }

            [$value, $gap] = self::answer($input, $values);

            if ($gap !== null) {
                $gaps[$name] = $gap;

                continue;
            }

            $evidence[$name] = $value;
        }

        return [$evidence, $gaps];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $values
     * @return array{0: mixed, 1: string|null}
     */
    private static function answer(array $input, array $values): array
    {
        $key = (string) ($input['record_key'] ?? '');
        $type = (string) ($input['type'] ?? '');

        if (! RecordAttribute::exists($key) || ! RecordAttribute::answersType($key, $type)) {
            // The registry refuses both, so this row was changed outside it. A gap rather than an
            // exception: one corrupted input makes one answer unknown, not a whole screen fail.
            return [null, 'the_rule_asks_for_a_field_this_record_does_not_have'];
        }

        if (! array_key_exists($key, $values)) {
            return [null, 'this_record_is_not_the_kind_the_rule_asks_about'];
        }

        $raw = $values[$key];

        if ($raw === null || $raw === '') {
            return [null, 'nobody_recorded_it'];
        }

        return match ($type) {
            RuleInputs::BOOLEAN => is_bool($raw) ? [$raw, null] : [null, 'the_recorded_value_is_not_readable'],
            RuleInputs::INTEGER => is_int($raw) ? [$raw, null] : [null, 'the_recorded_value_is_not_readable'],
            RuleInputs::COUNTRY_CODE => is_string($raw) && preg_match('/^[A-Za-z]{2}$/', $raw) === 1
                ? [strtoupper($raw), null]
                : [null, 'the_recorded_value_is_not_readable'],
            RuleInputs::DECIMAL => self::decimal($raw, RecordAttribute::unitOf($key), (string) ($input['unit'] ?? '')),
            RuleInputs::STRING => is_string($raw) ? [$raw, null] : [null, 'the_recorded_value_is_not_readable'],
            default => [null, 'the_recorded_value_is_not_readable'],
        };
    }

    /** @return array{0: mixed, 1: string|null} */
    private static function decimal(mixed $raw, ?string $unit, string $declaredUnit): array
    {
        if ($unit === null || $unit !== $declaredUnit || is_float($raw)) {
            return [null, 'the_recorded_figure_is_in_another_unit'];
        }

        try {
            return [['value' => (string) BigDecimal::of((string) $raw), 'unit' => $unit], null];
        } catch (MathException) {
            return [null, 'the_recorded_value_is_not_readable'];
        }
    }
}
