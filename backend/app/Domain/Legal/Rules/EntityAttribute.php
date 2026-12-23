<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Derived\StateInTheBooks;
use App\Domain\Legal\LegalRegistrationKind;

/**
 * What a rule may ask of the company itself, declared once and closed.
 *
 * Its form, the day it was formed, what it is registered for and the places it keeps are rows and
 * columns of their own and no dated facts, so they are a source of their own beside
 * {@see RuleInputs::FROM_FACT}. A registration and a place are asked about somewhere: a return of one
 * country is no duty of a company that is registered in another.
 */
final class EntityAttribute
{
    /** By the code the rules on forms of company give it, and never by the words on record. */
    public const LEGAL_FORM = 'legal_form';

    public const FORMATION_DATE = 'formation_date';

    /** How long it has existed, for what holds in a company's first year or from its third. */
    public const MONTHS_SINCE_FORMATION = 'months_since_formation';

    public const COUNTRY_OF_FORMATION = 'country_of_formation';

    public const IS_REGISTERED = 'is_registered';

    public const BRANCHES = 'branches';

    public const WAREHOUSES = 'warehouses';

    /** Every place it works from, of whatever kind. */
    public const PLACES = 'places_of_business';

    /** Inside the place whose law is asking. */
    public const HERE = 'here';

    public const IN_A_COUNTRY = 'country';

    public const IN_A_STATE = 'state';

    /** Outside the country it was formed in. */
    public const ABROAD = 'abroad';

    public const ANYWHERE = 'anywhere';

    /** @var list<string> */
    public const WHERES = [self::HERE, self::IN_A_COUNTRY, self::IN_A_STATE, self::ABROAD, self::ANYWHERE];

    /** What a company can be said not to have, beside a registration of any kind. */
    public const A_BRANCH = 'branch';

    public const A_WAREHOUSE = 'warehouse';

    public const A_PLACE = 'place_of_business';

    /** Which rows of the register of places each count is of, or null for all of them. */
    private const KINDS_OF_PLACE = [
        self::BRANCHES => [self::A_BRANCH],
        self::WAREHOUSES => [self::A_WAREHOUSE],
        self::PLACES => null,
    ];

    /**
     * Every attribute: the type it answers, whether it has to say where, whether it has to say which
     * registration, and whether its number is only how many are on record.
     *
     * @return array<string, array{type: string, somewhere: bool, registration: bool, counts: bool}>
     */
    public static function catalogue(): array
    {
        $of = static fn (string $type, bool $somewhere = false, bool $registration = false, bool $counts = false): array => [
            'type' => $type, 'somewhere' => $somewhere, 'registration' => $registration, 'counts' => $counts,
        ];

        return [
            self::LEGAL_FORM => $of(RuleInputs::STRING),
            self::FORMATION_DATE => $of(RuleInputs::DATE),
            self::MONTHS_SINCE_FORMATION => $of(RuleInputs::INTEGER),
            self::COUNTRY_OF_FORMATION => $of(RuleInputs::COUNTRY_CODE),
            self::IS_REGISTERED => $of(RuleInputs::BOOLEAN, somewhere: true, registration: true),
            self::BRANCHES => $of(RuleInputs::INTEGER, somewhere: true, counts: true),
            self::WAREHOUSES => $of(RuleInputs::INTEGER, somewhere: true, counts: true),
            self::PLACES => $of(RuleInputs::INTEGER, somewhere: true, counts: true),
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::catalogue());
    }

    /** Whether the number on record may be less than there are. */
    public static function counts(string $key): bool
    {
        return self::catalogue()[$key]['counts'] ?? false;
    }

    /** @return list<string>|null the kinds of place counted, or null for every kind */
    public static function kindsOfPlace(string $key): ?array
    {
        return self::KINDS_OF_PLACE[$key] ?? null;
    }

    /**
     * Whether the answer belongs to what only some readers may see.
     *
     * Which tax a company is registered for is told to whoever may see its tax registrations, and a
     * trace is served to everybody who may open the duty.
     *
     * @param  array<string, mixed>  $spec
     */
    public static function isProtected(array $spec): bool
    {
        return ($spec['entity_key'] ?? null) === self::IS_REGISTERED
            && LegalRegistrationKind::isTax((string) ($spec['registration'] ?? ''));
    }

    /**
     * What is wrong with an input that asks this of the company.
     *
     * Whether a state is on the register of places, and whether a form is one that a rule describes,
     * is asked where a rule is written, which can look it up.
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public static function problemsWith(string $name, array $spec): array
    {
        $attribute = is_string($spec['entity_key'] ?? null) ? (self::catalogue()[$spec['entity_key']] ?? null) : null;

        if ($attribute === null) {
            return ['unknown_entity_key:'.$name];
        }

        $problems = $attribute['type'] === ($spec['type'] ?? null) ? [] : ['entity_key_does_not_answer_this_type:'.$name];

        // Left out and never supposed: "registered" with no word for what is no question.
        if ($attribute['registration'] && ! LegalRegistrationKind::isKnown((string) ($spec['registration'] ?? ''))) {
            $problems[] = 'it_does_not_say_which_registration:'.$name;
        }

        if ($attribute['somewhere'] && ! in_array($spec['where'] ?? null, self::WHERES, true)) {
            $problems[] = 'it_does_not_say_where:'.$name;
        }

        if ((! $attribute['registration'] && array_key_exists('registration', $spec)) || (! $attribute['somewhere'] && array_key_exists('where', $spec))) {
            $problems[] = 'unknown_keys:'.$name;
        }

        return $problems;
    }

    /**
     * What a rule calls it, with the registration and the place it asks about.
     *
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}|null null for an input that asks nothing of the company
     */
    public static function called(array $spec): ?array
    {
        $key = $spec['entity_key'] ?? null;

        if (! is_string($key) || ! self::exists($key)) {
            return null;
        }

        return RuleWords::saying('entity.'.$key, array_filter([
            'registration' => is_string($spec['registration'] ?? null) ? self::registration($spec['registration']) : null,
            'where' => self::catalogue()[$key]['somewhere'] ? self::where($spec) : null,
        ]));
    }

    /** @return array{en: string, ar: string} */
    public static function registration(string $kind): array
    {
        return RuleWords::say('registered_for.'.$kind);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}
     */
    private static function where(array $spec): array
    {
        $where = (string) ($spec['where'] ?? '');

        return RuleWords::saying('entity_where.'.$where, array_filter([
            'place' => match ($where) {
                self::IN_A_COUNTRY => RuleWords::country((string) ($spec['country'] ?? '')),
                self::IN_A_STATE => StateInTheBooks::called((string) ($spec['state'] ?? '')),
                default => null,
            },
        ]));
    }
}
