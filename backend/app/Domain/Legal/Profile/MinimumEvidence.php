<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\LegalFactKey;

/**
 * What an entity's record has to hold, and what has to stand behind each part of it.
 *
 * This is the working standard of the register and not the law of any country. Which papers a
 * registrar or a tax authority would accept is for somebody qualified there to say, and a rule that
 * asks for one asks for it by itself.
 *
 * Every kind of fact is here, either asked for or named as not asked for and why. A company may have
 * no certificates, and a register cannot tell that from one nobody typed in.
 */
final class MinimumEvidence
{
    /** A paper on file. */
    public const PAPER = 'paper';

    /** Where it was read, in words or as a paper. */
    public const SOURCE = 'source';

    /** The word of the person who recorded it. */
    public const WORD = 'word';

    public const IDENTITY = 'identity';

    public const OWNERSHIP = 'ownership';

    public const PEOPLE = 'people';

    public const PRESENCE = 'presence';

    public const REGISTRATIONS = 'registrations';

    public const ACTIVITIES = 'activities';

    public const LICENCES = 'licences';

    public const TAX = 'tax';

    public const MONEY = 'money';

    /** In the order a person fills them in. */
    public const SECTIONS = [
        self::IDENTITY, self::OWNERSHIP, self::PEOPLE, self::PRESENCE, self::ACTIVITIES,
        self::REGISTRATIONS, self::LICENCES, self::TAX, self::MONEY,
    ];

    /** The columns that say who the entity is, and whether a planned company is asked for them. */
    public const IDENTITY_FIELDS = [
        'country_code' => true,
        'jurisdiction_id' => true,
        'entity_form' => true,
        'functional_currency' => true,
        'registration_number' => false,
        'formation_date' => false,
    ];

    /** Records that are rows of their own. */
    public const PLACES = 'establishment';

    public const TAX_REGISTRATIONS = 'tax_registration';

    /** The books behind the figures: a connected company, or what somebody said they are. */
    public const BOOKS = LegalFactKey::ACCOUNTING_SOURCE;

    /**
     * Kinds of fact that are asked for: key => [section, what stands behind it, asked of a planned company].
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function facts(): array
    {
        return [
            LegalFactKey::SHAREHOLDER => [self::OWNERSHIP, self::PAPER, true],
            LegalFactKey::SHARE_CAPITAL => [self::OWNERSHIP, self::PAPER, false],
            LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => [self::OWNERSHIP, self::PAPER, false],
            LegalFactKey::REGISTERED_ADDRESS => [self::IDENTITY, self::PAPER, false],
            LegalFactKey::DIRECTOR => [self::PEOPLE, self::PAPER, false],
            LegalFactKey::ASSIGNED_ADVISOR => [self::PEOPLE, self::WORD, false],
            LegalFactKey::EMPLOYEE_COUNT => [self::PRESENCE, self::SOURCE, false],
            LegalFactKey::LICENSED_ACTIVITY => [self::ACTIVITIES, self::PAPER, false],
            LegalFactKey::ACTUAL_ACTIVITY => [self::ACTIVITIES, self::SOURCE, false],
            LegalFactKey::MARKET => [self::ACTIVITIES, self::SOURCE, true],
            LegalFactKey::CUSTOMER_COUNTRY => [self::ACTIVITIES, self::SOURCE, false],
            LegalFactKey::SUPPLIER_COUNTRY => [self::ACTIVITIES, self::SOURCE, false],
            LegalFactKey::LICENCE => [self::LICENCES, self::PAPER, false],
            LegalFactKey::TAX_CLASSIFICATION => [self::TAX, self::PAPER, false],
            LegalFactKey::TAX_RESIDENCY => [self::TAX, self::PAPER, false],
            LegalFactKey::FISCAL_PERIOD => [self::TAX, self::SOURCE, false],
            LegalFactKey::BANK_ACCOUNT => [self::MONEY, self::PAPER, false],
            LegalFactKey::ACCOUNTING_SOURCE => [self::MONEY, self::WORD, false],
        ];
    }

    /**
     * Kinds nobody is asked for, and why. Where one is recorded it is still held to its evidence.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> key => [section, why, what stands behind it]
     */
    public static function notAsked(): array
    {
        return [
            LegalFactKey::CERTIFICATE => [self::LICENCES, 'a company may hold none', self::PAPER],
            LegalFactKey::RELATED_PARTY => [self::OWNERSHIP, 'a company may have none', self::PAPER],
            // No authority writes a paper about a registration that does not exist.
            LegalFactKey::HAS_NONE => [self::REGISTRATIONS, 'a company may have all of them', self::WORD],
        ];
    }

    /** What has to stand behind a fact of this kind. A paper, where nobody has said. */
    public static function behind(string $key): string
    {
        return self::facts()[$key][1] ?? self::notAsked()[$key][2] ?? self::PAPER;
    }

    public static function sectionOf(string $key): string
    {
        return self::facts()[$key][0] ?? self::notAsked()[$key][0] ?? self::IDENTITY;
    }

    /** Whether a part of the record names people or accounts, so that a note about it may name them too. */
    public static function namesParties(string $section): bool
    {
        return array_filter(self::factsIn($section), LegalFactKey::isSensitive(...)) !== [];
    }

    /** @return list<string> every kind of fact in a section, asked for or not */
    public static function factsIn(string $section): array
    {
        return array_values(array_filter(
            LegalFactKey::all(),
            static fn (string $key): bool => self::sectionOf($key) === $section,
        ));
    }
}
