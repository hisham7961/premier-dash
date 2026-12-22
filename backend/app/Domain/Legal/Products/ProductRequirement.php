<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/**
 * What an approved rule may say about a product in a market, declared once and closed.
 *
 * The rule states a requirement; what is held against it is read from the product's own file. The
 * two are kept apart so that "this market requires a safety assessment" always has a rule version
 * behind it, and "none is held" always has a record, or the absence of one, behind it.
 *
 * A subject carries only the requirements that mean something for it. A claim is judged, an
 * ingredient is limited, a document is held: letting each say any of the others' words is how a rule
 * comes to require a prohibited phrase.
 */
final class ProductRequirement
{
    public const REGISTRATION = 'registration';

    public const LICENCE = 'licence';

    public const CONFORMITY_CERTIFICATE = 'conformity_certificate';

    public const SITE_CERTIFICATE = 'site_certificate';

    public const PARTY = 'party';

    public const LABEL_ELEMENT = 'label_element';

    public const LABEL_LANGUAGE = 'label_language';

    public const LABEL_PHRASE = 'label_phrase';

    public const INGREDIENT = 'ingredient';

    public const CLAIM = 'claim';

    public const SAFETY_DOCUMENT = 'safety_document';

    public const IMPORT = 'import';

    public const REQUIRED = 'required';

    public const PROHIBITED = 'prohibited';

    /** Allowed up to a stated limit, or under a stated condition. */
    public const RESTRICTED = 'restricted';

    public const REQUIRES_SUBSTANTIATION = 'requires_substantiation';

    public const PERMITTED = 'permitted';

    public const QUOTA = 'quota';

    public const PRE_IMPORT_APPROVAL = 'pre_import_approval';

    /**
     * Which requirements each subject may carry.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED = [
        self::REGISTRATION => [self::REQUIRED],
        self::LICENCE => [self::REQUIRED],
        self::CONFORMITY_CERTIFICATE => [self::REQUIRED],
        self::SITE_CERTIFICATE => [self::REQUIRED],
        self::PARTY => [self::REQUIRED],
        self::LABEL_ELEMENT => [self::REQUIRED, self::PROHIBITED],
        self::LABEL_LANGUAGE => [self::REQUIRED],
        self::LABEL_PHRASE => [self::PROHIBITED],
        self::INGREDIENT => [self::PROHIBITED, self::RESTRICTED],
        self::CLAIM => [self::PERMITTED, self::PROHIBITED, self::REQUIRES_SUBSTANTIATION],
        self::SAFETY_DOCUMENT => [self::REQUIRED],
        self::IMPORT => [self::PROHIBITED, self::RESTRICTED, self::QUOTA, self::PRE_IMPORT_APPROVAL],
    ];

    /** @var list<string> */
    public const SUBJECTS = [
        self::REGISTRATION, self::LICENCE, self::CONFORMITY_CERTIFICATE, self::SITE_CERTIFICATE,
        self::PARTY, self::LABEL_ELEMENT, self::LABEL_LANGUAGE, self::LABEL_PHRASE, self::INGREDIENT,
        self::CLAIM, self::SAFETY_DOCUMENT, self::IMPORT,
    ];

    /** @var list<string> */
    public const REQUIREMENTS = [
        self::REQUIRED, self::PROHIBITED, self::RESTRICTED, self::REQUIRES_SUBSTANTIATION,
        self::PERMITTED, self::QUOTA, self::PRE_IMPORT_APPROVAL,
    ];

    /** Subjects that mean nothing until the rule says which one. */
    private const NEEDS_A_NAME = [
        self::SITE_CERTIFICATE, self::PARTY, self::LABEL_ELEMENT, self::LABEL_LANGUAGE,
        self::LABEL_PHRASE, self::INGREDIENT, self::CLAIM, self::SAFETY_DOCUMENT,
    ];

    /**
     * What is wrong with a requirement's combination of fields, or an empty list.
     *
     * Asked by the rule outcome after it has checked each field's own shape.
     *
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    public static function problemsWith(array $outcome): array
    {
        $subject = $outcome['subject'] ?? null;
        $requirement = $outcome['requirement'] ?? null;
        $names = $outcome['names'] ?? null;
        $problems = [];

        if (! is_string($subject) || ! isset(self::ALLOWED[$subject])) {
            return [];
        }

        if (is_string($requirement) && ! in_array($requirement, self::ALLOWED[$subject], true)) {
            $problems[] = 'a_requirement_this_subject_cannot_carry:'.$subject;
        }

        if (in_array($subject, self::NEEDS_A_NAME, true) && $names === null) {
            $problems[] = 'needs_a_name:'.$subject;
        }

        if (is_string($names)) {
            $known = match ($subject) {
                self::PARTY => ProductComplianceVocabulary::ROLES,
                self::LABEL_ELEMENT => ProductComplianceVocabulary::LABEL_ELEMENTS,
                self::SAFETY_DOCUMENT => ProductSafetyVocabulary::SAFETY_DOCUMENTS,
                default => null,
            };

            // Held against the words the file is kept in. A rule naming a word no record can hold
            // would report every product as missing it.
            if ($known !== null && ! in_array($names, $known, true)) {
                $problems[] = 'a_name_no_record_can_hold:'.$subject;
            }

            if ($subject === self::LABEL_LANGUAGE && preg_match('/^[a-z]{2}$/', $names) !== 1) {
                $problems[] = 'not_a_language_code:'.$subject;
            }
        }

        $hasLimit = ($outcome['limit'] ?? null) !== null;

        if ($hasLimit && $subject !== self::INGREDIENT) {
            $problems[] = 'a_limit_on_a_subject_that_has_none:'.$subject;
        }

        if ($subject === self::INGREDIENT && $requirement === self::RESTRICTED && ! $hasLimit) {
            // "Restricted" with no limit tells a formulator nothing they can act on.
            $problems[] = 'needs_a_limit:'.$subject;
        }

        return $problems;
    }
}
