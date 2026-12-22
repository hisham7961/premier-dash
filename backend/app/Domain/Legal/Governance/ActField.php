<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Legal\FactField;
use App\Domain\Legal\Profile\Statement;
use App\Models\LegalEntity;

/**
 * What each particular of a decision holds.
 *
 * Most of a decision is words. Some of it is read back as something else: how much a signatory may
 * commit alone, who stood at a meeting and for how much, what a name was and is to be. Those are
 * typed here, so that a limit written as "fifty thousand" is refused on the form and not found out
 * on the day a payment is compared with it.
 */
final class ActField
{
    public const LONG_TEXT = 'long_text';

    /** Short lines in order: an agenda, the conditions of a sale. */
    public const LINES = 'lines';

    /** Names, each with the capacity somebody acted in. */
    public const PEOPLE = 'people';

    /** Who stood at a meeting: a holding by its row, or a name where they hold nothing. */
    public const ATTENDANCE = 'attendance';

    /** The entity's own documents, by id. */
    public const DOCUMENTS = 'documents';

    /** What a decision does to the company's own particulars: a field, what it says and what it is to say. */
    public const CHANGES = 'changes';

    /** A saved comparison of countries, by id. */
    public const STUDY = 'study';

    /** The company's particulars a registered amendment changes here by itself. */
    public const AMENDABLE = ['name', 'name_ar', 'entity_form', 'registered_address'];

    /** What an expansion decision may lead to. One of these, and one record of it. */
    public const VEHICLES = ['planned_entity', 'establishment', 'registration'];

    public const STRUCTURES = ['share_purchase', 'asset_purchase', 'merger_by_absorption'];

    private const LONGEST = 20000;

    private const LONGEST_LINE = 500;

    private const MOST_ROWS = 200;

    private const TYPES = [
        'limit_amount' => FactField::AMOUNT,
        'limit_currency' => FactField::CURRENCY,
        'capital' => FactField::AMOUNT,
        'previous_amount' => FactField::AMOUNT,
        'new_amount' => FactField::AMOUNT,
        'price_per_share' => FactField::AMOUNT,
        'consideration' => FactField::AMOUNT,
        'consideration_amount' => FactField::AMOUNT,
        'consideration_currency' => FactField::CURRENCY,
        'consideration_on' => FactField::DATE,
        'total_amount' => FactField::AMOUNT,
        'currency' => FactField::CURRENCY,
        'shares_issued' => FactField::WHOLE,
        'shares_transferred' => FactField::WHOLE,
        'record_date' => FactField::DATE,
        'payment_date' => FactField::DATE,
        'as_at' => FactField::DATE,
        'notice_on' => FactField::DATE,
        'agenda' => self::LINES,
        'conditions' => self::LINES,
        'attendance' => self::ATTENDANCE,
        'parties' => self::PEOPLE,
        'signed_by' => self::PEOPLE,
        'document_ids' => self::DOCUMENTS,
        'changes' => self::CHANGES,
        'study_id' => self::STUDY,
        'target_jurisdiction' => FactField::JURISDICTION,
        'signatory' => FactField::TEXT,
        'delegate' => FactField::TEXT,
        'delegator' => FactField::TEXT,
        'role' => FactField::TEXT,
        'specimen_reference' => FactField::TEXT,
        'new_name' => FactField::TEXT,
        'new_name_ar' => FactField::TEXT,
        'previous_name' => FactField::TEXT,
        'previous_name_ar' => FactField::TEXT,
    ];

    private const CHOICES = [
        GovernanceActKind::LIFECYCLE_TRANSITION.'.from_status' => LegalEntity::STATUSES,
        GovernanceActKind::LIFECYCLE_TRANSITION.'.to_status' => LegalEntity::STATUSES,
        GovernanceActKind::CAPITAL_CHANGE.'.direction' => ['increase', 'reduction', 'new_class'],
        GovernanceActKind::SIGNATORY_AUTHORITY.'.signs' => ['alone', 'jointly'],
        GovernanceActKind::EXPANSION_DECISION.'.vehicle' => self::VEHICLES,
        GovernanceActKind::REORGANISATION.'.structure' => self::STRUCTURES,
    ];

    /** An amount means nothing without its currency, and a currency nothing without its amount. */
    private const TOGETHER = [
        ['limit_amount', 'limit_currency'],
        ['consideration_amount', 'consideration_currency'],
    ];

    public static function typeOf(string $kind, string $field): string
    {
        return isset(self::CHOICES[$kind.'.'.$field]) ? FactField::CHOICE : (self::TYPES[$field] ?? self::LONG_TEXT);
    }

    /** @return list<string> */
    public static function choicesFor(string $kind, string $field): array
    {
        return self::CHOICES[$kind.'.'.$field] ?? [];
    }

    /**
     * What is wrong with the values, by field.
     *
     * Asked after the shape, so a particular the kind does not have is already reported there.
     *
     * @param  array<string, mixed>  $particulars
     * @return list<string>
     */
    public static function problemsWith(string $kind, array $particulars): array
    {
        $problems = [];

        foreach ($particulars as $field => $given) {
            if ($given === null || $given === '' || $given === []) {
                continue;
            }

            $problem = self::problem($kind, (string) $field, $given);

            if ($problem !== null) {
                $problems[] = $problem.':'.$field;
            }
        }

        foreach (self::TOGETHER as [$amount, $currency]) {
            $has = static fn (string $field): bool => ($particulars[$field] ?? null) !== null && $particulars[$field] !== '';

            if ($has($amount) !== $has($currency)) {
                $problems[] = 'missing:'.($has($amount) ? $currency : $amount);
            }
        }

        return $problems;
    }

    private static function problem(string $kind, string $field, mixed $given): ?string
    {
        $type = self::typeOf($kind, $field);

        return match ($type) {
            self::LONG_TEXT => self::wordsProblem($given, self::LONGEST),
            self::LINES => self::each($given, static fn (mixed $line): bool => self::isLine($line)),
            self::PEOPLE => self::each($given, static fn (mixed $person): bool => is_array($person)
                && self::isLine($person['name'] ?? null)
                && self::isLineOrNothing($person['capacity'] ?? null)
                && array_diff(array_keys($person), ['name', 'capacity']) === []),
            self::ATTENDANCE => self::each($given, static fn (mixed $row): bool => is_array($row)
                // One or the other. A holder's name is on the register, and a second copy of it
                // here would be a second place to keep it from somebody.
                && (is_int($row['holding_id'] ?? null) xor self::isLine($row['name'] ?? null))
                && self::isLineOrNothing($row['represented_by'] ?? null)
                && array_diff(array_keys($row), ['holding_id', 'name', 'represented_by']) === []),
            self::DOCUMENTS => self::each($given, static fn (mixed $id): bool => is_int($id) && $id > 0),
            self::CHANGES => self::each($given, static fn (mixed $change): bool => is_array($change)
                && in_array($change['field'] ?? null, self::AMENDABLE, true)
                && self::isLine($change['to'] ?? null)
                && self::isLineOrNothing($change['from'] ?? null)
                && array_diff(array_keys($change), ['field', 'from', 'to']) === []),
            self::STUDY => is_int($given) && $given > 0 ? null : 'not_a_reference',
            default => FactField::problemOfType($type, $given, self::choicesFor($kind, $field)),
        };
    }

    private static function each(mixed $given, \Closure $isRight): ?string
    {
        if (! is_array($given) || ! array_is_list($given)) {
            return 'not_a_list';
        }

        return match (true) {
            count($given) > self::MOST_ROWS => 'too_many',
            array_filter($given, static fn (mixed $row): bool => ! $isRight($row)) !== [] => 'a_row_is_not_whole',
            default => null,
        };
    }

    private static function wordsProblem(mixed $given, int $longest): ?string
    {
        if (! is_scalar($given)) {
            return 'not_text';
        }

        return mb_strlen((string) $given) > $longest ? 'too_long' : null;
    }

    private static function isLine(mixed $given): bool
    {
        return is_string($given) && trim($given) !== '' && mb_strlen($given) <= self::LONGEST_LINE;
    }

    private static function isLineOrNothing(mixed $given): bool
    {
        return $given === null || $given === '' || self::isLine($given);
    }

    /** Whether a day named in a particular is one, for a reader that compares it with another. */
    public static function dateIn(array $particulars, string $field): ?string
    {
        $given = $particulars[$field] ?? null;

        return is_string($given) && Statement::isDate($given) ? $given : null;
    }
}
