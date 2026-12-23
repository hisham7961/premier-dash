<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFormLayout;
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

    /** Whether a file in an authority's own layout was held against the schema the authority published for it. */
    public const HELD = 'held';

    public const NO_SCHEMA = 'none';

    public const SCHEMA_NOT_USABLE = 'unusable';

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

    /** What is said of the schema beside a file in an authority's own layout. @return array{en: string, ar: string} */
    public static function describeSchema(string $state): array
    {
        return match ($state) {
            self::HELD => ['en' => 'Held against the schema on record for this layout.', 'ar' => 'قورن بالمخطط المسجَّل لهذا التنسيق.'],
            self::NO_SCHEMA => ['en' => 'No schema is on record for this layout, so the file was held against none.', 'ar' => 'لا يوجد مخطط مسجَّل لهذا التنسيق، فلم يُقارن الملف بأي مخطط.'],
            default => ['en' => 'The schema on record for this layout could not be read, so the file was held against none.', 'ar' => 'تعذّرت قراءة المخطط المسجَّل لهذا التنسيق، فلم يُقارن الملف بأي مخطط.'],
        };
    }

    /**
     * What the form says about a file in an authority's own layout and, for an XML file, where it departs
     * from the authority's schema. Departing nowhere is not being valid: only the authority can say that.
     *
     * @return array{outcome: string, validator: string, validator_version: string, findings: list<array{rule: string, message: string, message_ar: string}>, schema?: string}
     */
    public static function ofLayout(FilingContent $content, string $bytes, LegalFormLayout $layout): array
    {
        $fields = self::ofFields($content);
        [$state, $found] = LayoutLibrary::held($layout, $bytes);

        return [
            ...$fields,
            'outcome' => $found === [] ? $fields['outcome'] : self::INVALID,
            'findings' => [...$fields['findings'], ...$found],
            // There is a schema for nothing else.
            ...($layout->kind === LegalFormLayout::XML ? ['schema' => $state] : []),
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
