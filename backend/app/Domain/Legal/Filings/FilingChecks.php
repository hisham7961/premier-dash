<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalTaxonomy;

/**
 * What a check of a document may say about it.
 *
 * Only a maintained validator says valid. What is checked here can find a document wrong, and where
 * it finds nothing the document has still not been validated.
 */
final class FilingChecks
{
    /** Every field of the form has a source and something in it. */
    public const COMPLETE = 'complete';

    public const INCOMPLETE = 'incomplete';

    public const INVALID = 'invalid';

    public const NOT_VALIDATED = 'not_validated';

    public const VALID = 'valid';

    public const OUTCOMES = [self::COMPLETE, self::INCOMPLETE, self::INVALID, self::NOT_VALIDATED, self::VALID];

    /** The ones a document may be handed on with. */
    public const PASSED = [self::COMPLETE, self::VALID];

    /** The name and version this platform signs its own checks with. */
    public const OWN = 'Premier';

    public const OWN_VERSION = '1';

    /** @return array{en: string, ar: string} */
    public static function describe(string $outcome): array
    {
        return match ($outcome) {
            self::COMPLETE => ['en' => 'Every field is filled', 'ar' => 'كل الخانات معبّأة'],
            self::INCOMPLETE => ['en' => 'Some fields are not filled', 'ar' => 'بعض الخانات غير معبّأة'],
            self::INVALID => ['en' => 'Invalid', 'ar' => 'غير صالح'],
            self::NOT_VALIDATED => ['en' => 'Not validated', 'ar' => 'لم يُتحقَّق منه'],
            self::VALID => ['en' => 'Valid', 'ar' => 'صالح'],
        };
    }

    /**
     * What the form itself says about a rendering of it.
     *
     * @return array{outcome: string, validator: string, validator_version: string, findings: list<array{rule: string, message: string, message_ar: string}>}
     */
    public static function ofFields(FilingContent $content): array
    {
        $findings = array_map(static fn (FilingLine $line): array => [
            'rule' => $line->state.':'.$line->key,
            'message' => $line->label.': '.($line->why ?? 'Not filled.'),
            'message_ar' => $line->labelAr.': '.($line->whyAr ?? 'غير معبّأة.'),
        ], $content->holding());

        return [
            'outcome' => $findings === [] ? self::COMPLETE : self::INCOMPLETE,
            'validator' => self::OWN,
            'validator_version' => self::OWN_VERSION,
            'findings' => $findings,
        ];
    }

    /**
     * What is known about a document written for a program to read.
     *
     * Anything found wrong here is enough to call it invalid. Finding nothing is not enough to call
     * it valid: only a maintained validator is asked that, and only of a taxonomy an authority
     * published. A document that keeps to an invented one has not been held against anything real.
     *
     * @return array{outcome: string, validator: string, validator_version: string, findings: list<array{rule: string, message: string, message_ar: string}>}
     */
    public static function ofInstance(string $bytes, string $format, LegalTaxonomy $taxonomy, TaxonomyValidator $validator): array
    {
        $found = InstanceCheck::of($bytes, $taxonomy);
        $said = $validator->check($bytes, $format, $taxonomy);

        return [
            'outcome' => match (true) {
                $found !== [], ($said['findings'] ?? []) !== [] => self::INVALID,
                $said === null || $taxonomy->isInvented() => self::NOT_VALIDATED,
                default => self::VALID,
            },
            'validator' => $said['validator'] ?? self::OWN,
            'validator_version' => $said['version'] ?? self::OWN_VERSION,
            'findings' => [...$found, ...($said['findings'] ?? [])],
        ];
    }
}
