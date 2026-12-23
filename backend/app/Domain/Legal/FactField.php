<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Legal\Rules\EntityAttribute;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * What each field of a fact holds: a date, a country, an exact amount, one of a short list.
 *
 * {@see LegalFactKey} says which fields a kind of fact has. This says what may be written in each,
 * so that the server refuses a wrong value by the name of its field and a form can draw the right
 * control for it from the same answer.
 *
 * Decimals are read as text and compared exactly. A share of a company is never a float.
 */
final class FactField
{
    public const TEXT = 'text';

    public const PERCENTAGE = 'percentage';

    public const AMOUNT = 'amount';

    public const WHOLE = 'whole';

    public const YES_NO = 'yes_no';

    public const COUNTRY = 'country';

    public const CURRENCY = 'currency';

    public const DATE = 'date';

    public const MONTH = 'month';

    public const DAY = 'day';

    public const EMAIL = 'email';

    public const CHOICE = 'choice';

    public const LAST_FOUR = 'last_four';

    /** A legal entity on this platform, by id. Whether the writer may name it is asked elsewhere. */
    public const ENTITY = 'entity';

    /** A person who can sign in here, by id. */
    public const USER = 'user';

    /** A place in the registry of jurisdictions, by its code. */
    public const JURISDICTION = 'jurisdiction';

    /** An approved version of a rule, by id. */
    public const RULE_VERSION = 'rule_version';

    /** The longest a written field may be. The facts are searched and printed, not filed. */
    private const LONGEST = 500;

    /** Ownership is recorded to a ten-thousandth of a hundredth, which is finer than any register. */
    private const PERCENT_SCALE = 6;

    private const AMOUNT_SCALE = 6;

    private const TYPES = [
        'percentage' => self::PERCENTAGE,
        'amount' => self::AMOUNT,
        'authorised_amount' => self::AMOUNT,
        'paid_up_amount' => self::AMOUNT,
        'nominal_value' => self::AMOUNT,
        'count' => self::WHOLE,
        'shares' => self::WHOLE,
        'is_entity' => self::YES_NO,
        'country' => self::COUNTRY,
        'nationality' => self::COUNTRY,
        'currency' => self::CURRENCY,
        'appointed_on' => self::DATE,
        'engaged_on' => self::DATE,
        'since' => self::DATE,
        'issued_on' => self::DATE,
        'expires_on' => self::DATE,
        'first_from' => self::DATE,
        'first_to' => self::DATE,
        'start_month' => self::MONTH,
        'start_day' => self::DAY,
        'email' => self::EMAIL,
        'iban_last4' => self::LAST_FOUR,
        'holder_entity_id' => self::ENTITY,
        'user_id' => self::USER,
        'jurisdiction_code' => self::JURISDICTION,
        'threshold_rule_version_id' => self::RULE_VERSION,
    ];

    /** The fields that take one of a short list, which is this platform's own and not a country's. */
    private const CHOICES = [
        LegalFactKey::BANK_ACCOUNT.'.status' => ['active', 'dormant', 'frozen', 'closed'],
        LegalFactKey::ACCOUNTING_SOURCE.'.kind' => ['erp', 'manual', 'import', 'accountant'],
        LegalFactKey::ASSIGNED_ADVISOR.'.role' => [
            'accountant', 'auditor', 'tax_adviser', 'lawyer', 'company_secretary', 'compliance_officer', 'responsible_officer',
        ],
        LegalFactKey::ULTIMATE_BENEFICIAL_OWNER.'.control' => ['ownership', 'voting_rights', 'other_control', 'senior_manager'],
        LegalFactKey::FISCAL_PERIOD.'.grain' => ['month', 'quarter', 'year'],
        LegalFactKey::LICENCE.'.renewal_state' => ['not_started', 'in_progress', 'renewed', 'not_renewing'],
        LegalFactKey::CERTIFICATE.'.renewal_state' => ['not_started', 'in_progress', 'renewed', 'not_renewing'],
        LegalFactKey::HAS_NONE.'.what' => [...LegalRegistrationKind::KNOWN, EntityAttribute::A_BRANCH, EntityAttribute::A_WAREHOUSE, EntityAttribute::A_PLACE],
        LegalFactKey::HAS_NONE.'.where' => [LegalFactKey::IN_ONE_COUNTRY, EntityAttribute::ABROAD, EntityAttribute::ANYWHERE],
    ];

    /** The pairs of dates that run one way. */
    private const IN_ORDER = [['issued_on', 'expires_on'], ['first_from', 'first_to']];

    public static function typeOf(string $key, string $field): string
    {
        return isset(self::CHOICES[$key.'.'.$field]) ? self::CHOICE : (self::TYPES[$field] ?? self::TEXT);
    }

    /** @return list<string> */
    public static function choicesFor(string $key, string $field): array
    {
        return self::CHOICES[$key.'.'.$field] ?? [];
    }

    /**
     * What is wrong with the values a fact carries, by field.
     *
     * Asked after the shape: a field the kind does not have is already reported there.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    public static function problemsWith(string $key, array $value): array
    {
        $problems = [];

        foreach ($value as $field => $given) {
            if ($given === null || $given === '') {
                continue;
            }

            $problem = self::problem($key, (string) $field, $given);

            if ($problem !== null) {
                $problems[] = $problem.':'.$field;
            }
        }

        foreach (self::IN_ORDER as [$first, $last]) {
            if (self::isDate($value[$first] ?? null) && self::isDate($value[$last] ?? null) && $value[$last] < $value[$first]) {
                $problems[] = 'out_of_order:'.$last;
            }
        }

        $month = self::whole($value['start_month'] ?? null);
        $day = self::whole($value['start_day'] ?? null);

        // In a leap year, so that a year opening on 29 February can be written down.
        if ($month !== null && $day !== null && $month >= 1 && $month <= 12 && $day >= 1 && $day <= 31 && ! checkdate($month, $day, 2000)) {
            $problems[] = 'no_such_day_in_that_month:start_day';
        }

        return $problems;
    }

    /**
     * The value as it is stored: the same one, with a decimal that arrived as a number kept as text.
     *
     * JSON has no exact decimals. A figure typed as 33.3333 arrives as a float whose shortest
     * spelling is what was typed, and that spelling is what is kept.
     *
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    public static function written(string $key, array $value): array
    {
        foreach ($value as $field => $given) {
            if (is_float($given) && in_array(self::typeOf($key, (string) $field), [self::PERCENTAGE, self::AMOUNT], true)) {
                $value[$field] = (string) $given;
            }
        }

        return $value;
    }

    /** A plain decimal, exactly, or null. `1e3`, ` 5` and `५` are not decimals here. */
    public static function decimal(mixed $given): ?BigDecimal
    {
        if (is_int($given) || is_float($given)) {
            $given = (string) $given;
        }

        if (! is_string($given) || preg_match('/^-?\d{1,18}(\.\d{1,12})?$/D', $given) !== 1) {
            return null;
        }

        try {
            return BigDecimal::of($given);
        } catch (MathException) {
            return null;
        }
    }

    /**
     * What is wrong with one value of a type, or null.
     *
     * Asked by every register that holds typed fields, so an amount is one thing on a shareholding
     * and on the mandate that lets somebody sign for it.
     *
     * @param  list<string>  $choices
     */
    public static function problemOfType(string $type, mixed $given, array $choices = []): ?string
    {
        return match ($type) {
            self::PERCENTAGE => self::percentageProblem($given),
            self::AMOUNT => self::amountProblem($given),
            // Named as they were before the fields had types, so that a client that knows them
            // keeps the sentence it already shows.
            self::WHOLE => self::whole($given) === null ? 'not_a_whole_number' : null,
            self::MONTH, self::DAY => self::inRange($type, self::whole($given)) ? null : 'out_of_range',
            self::ENTITY, self::USER, self::RULE_VERSION => (self::whole($given) ?? 0) > 0 ? null : 'not_a_reference',
            self::COUNTRY => is_string($given) && preg_match('/^[A-Z]{2}$/D', $given) === 1 ? null : 'not_a_country_code',
            self::CURRENCY => is_string($given) && preg_match('/^[A-Z]{3}$/D', $given) === 1 ? null : 'not_a_currency_code',
            self::DATE => self::isDate($given) ? null : 'not_a_date',
            self::YES_NO => is_bool($given) ? null : 'not_yes_or_no',
            self::EMAIL => is_string($given) && filter_var($given, FILTER_VALIDATE_EMAIL) !== false ? null : 'not_an_address',
            self::LAST_FOUR => is_string($given) && preg_match('/^[0-9A-Z]{4}$/D', $given) === 1 ? null : 'not_four_characters',
            self::CHOICE => in_array($given, $choices, true) ? null : 'not_on_the_list',
            default => self::textProblem($given),
        };
    }

    private static function problem(string $key, string $field, mixed $given): ?string
    {
        return self::problemOfType(self::typeOf($key, $field), $given, self::choicesFor($key, $field));
    }

    private static function percentageProblem(mixed $given): ?string
    {
        $percentage = self::decimal($given);

        return match (true) {
            $percentage === null => 'not_a_number',
            $percentage->isNegative(), $percentage->isGreaterThan(100) => 'out_of_range',
            $percentage->getScale() > self::PERCENT_SCALE => 'too_precise',
            default => null,
        };
    }

    private static function amountProblem(mixed $given): ?string
    {
        $amount = self::decimal($given);

        return match (true) {
            $amount === null => 'not_an_amount',
            $amount->isNegative() => 'out_of_range',
            $amount->getScale() > self::AMOUNT_SCALE => 'too_precise',
            default => null,
        };
    }

    private static function textProblem(mixed $given): ?string
    {
        if (! is_scalar($given)) {
            return 'not_text';
        }

        return mb_strlen((string) $given) > self::LONGEST ? 'too_long' : null;
    }

    private static function inRange(string $type, ?int $given): bool
    {
        return $given !== null && $given >= 1 && $given <= ($type === self::MONTH ? 12 : 31);
    }

    private static function whole(mixed $given): ?int
    {
        return match (true) {
            is_int($given) => $given,
            is_string($given) && preg_match('/^\d{1,15}$/D', trim($given)) === 1 => (int) trim($given),
            default => null,
        };
    }

    private static function isDate(mixed $given): bool
    {
        return is_string($given)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $given, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
