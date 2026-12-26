<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Bank;

use Brick\Math\BigDecimal;

/**
 * The few things a statement of a bank says, in the same words whichever format it came in.
 *
 * - `account`: `number` as the bank writes it, `is_card`, `currency`, `statement` (its number), `from`, `to`, `made_at`, `is_whole` (false where it says that more follows), `is_notice` (true where it lists only what it is about)
 * - `balance`: `when` opening · closing · interim, `kind` booked · available, `amount` (signed), `currency`, `on`, `at`, `goes_on` (true where another sheet of the same statement follows)
 * - `entry`: `state` pending · booked, `booked_on`, `value_on`, `amount` (signed), `currency`, `kind`, `number` (the bank's own, null where it gives none), `reference`, `about`,
 *   `other_side`, `fee`, `original_amount`, `original_currency`, `rate`, `is_reversal`, `instead_of` (the number of the one it replaces), `takes_back` (it only says that one never was), `parts`, `parts_fit`
 * - `left`: something that is no movement, and `why`
 * - `refused`: an entry that cannot be read, `why` and `field`
 */
final class Said
{
    public const ACCOUNT = 'account';

    public const BALANCE = 'balance';

    public const ENTRY = 'entry';

    public const LEFT = 'left';

    public const REFUSED = 'refused';

    /** How much is kept of what a bank writes about a movement. */
    private const LONGEST_ABOUT = 1000;

    /** @return array<string, mixed> */
    public static function refused(string $field, string $why): array
    {
        return ['what' => self::REFUSED, 'field' => $field, 'why' => $why];
    }

    /** An amount of these formats: digits with at most one mark before the decimals, and never one between thousands. */
    public static function amount(string $said, string $marks = '.'): ?string
    {
        $said = trim($said);

        return preg_match('/^[+-]?(?=[.,]?\d)\d{0,18}(?:['.preg_quote($marks, '/').']\d{0,6})?$/D', $said) === 1
            ? (string) BigDecimal::of(rtrim(str_replace(',', '.', ltrim($said, '+')), '.'))
            : null;
    }

    public static function minus(string $amount): string
    {
        return (string) BigDecimal::of($amount)->negated();
    }

    /** A day of eight digits, or null where the calendar has none such. */
    public static function day(string $digits): ?string
    {
        return preg_match('/^(\d{4})(\d{2})(\d{2})/', $digits, $day) === 1 && (int) $day[1] >= 1970 && checkdate((int) $day[2], (int) $day[3], (int) $day[1])
            ? "{$day[1]}-{$day[2]}-{$day[3]}"
            : null;
    }

    /** @param  list<?string>  $parts */
    public static function about(array $parts): ?string
    {
        $said = trim((string) preg_replace('/\s+/u', ' ', implode(' ', array_unique(array_filter($parts, static fn (?string $part): bool => $part !== null && trim($part) !== '')))));

        return $said === '' ? null : mb_substr($said, 0, self::LONGEST_ABOUT);
    }

    /** What a bank writes where the payer gave no reference. */
    public static function reference(?string $said): ?string
    {
        $said = trim((string) $said);

        return $said === '' || preg_match('/^(?:NOT ?PROVIDED|NONREF|NOREF|N\/?A|NULL|0+)$/i', $said) === 1 ? null : mb_substr($said, 0, 140);
    }
}
