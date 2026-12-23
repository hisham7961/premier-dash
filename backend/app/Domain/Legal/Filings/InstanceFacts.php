<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFiling;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyMapping;

/**
 * A filing's lines as facts of one version of a taxonomy, exactly as its mapping says.
 *
 * Nothing is supplied that the mapping does not state, and an amount without a name stops the
 * document. A line with nothing in it is reported as nothing: it is left out, and named with why.
 *
 * @phpstan-type LeftOut array{key: string, label: string, label_ar: string, why: string, why_ar: string}
 */
final class InstanceFacts
{
    /** Why a line that has something in it is not told to a program. */
    private const NO_CONCEPT = ['The taxonomy has no concept chosen for it.', 'لم يُحدَّد له مفهوم في التصنيف.'];

    /**
     * @return array{
     *     0: list<array{row: int, namespace: string, name: string, value: string, period_type: string, from: string, to: string, scheme: string, identifier: string, unit: string, currency: ?string, decimals: ?string, sign: int, members: list<array{axis_namespace: string, axis_name: string, member_namespace: string, member_name: string, container: string}>}>,
     *     1: list<array{code: string, message: string, message_ar: string}>,
     *     2: list<LeftOut>,
     * }
     */
    public static function of(LegalFiling $filing, FilingContent $content, LegalTaxonomy $taxonomy): array
    {
        $mappings = $taxonomy->mappings()->get()->groupBy('figure');
        $facts = [];
        $problems = [];
        $named = [];
        $leftOut = [];

        foreach ($content->lines as $row => $line) {
            $figure = self::nameOf($line);
            $called = $figure === null ? null : $mappings->get($figure);
            $named[$line->key] = ['en' => $line->label, 'ar' => $line->labelAr];

            if (! $line->isFilled()) {
                $leftOut[] = self::leftOut($line, (string) $line->why, (string) $line->whyAr);

                continue;
            }

            if ($called === null) {
                if ($line->type === FormField::MONEY) {
                    $problems[] = 'figure_not_mapped:'.$line->key;
                } else {
                    // Words with no concept stay in the readable document and are not told to a program.
                    $leftOut[] = self::leftOut($line, ...self::NO_CONCEPT);
                }

                continue;
            }

            foreach ($called as $mapping) {
                /** @var LegalTaxonomyMapping $mapping */
                // The same key can ask for an amount on one of the authority's forms and for words on another.
                if (($line->type === FormField::MONEY) !== ($mapping->unit === LegalTaxonomyMapping::CURRENCY)) {
                    $problems[] = 'field_of_another_kind:'.$line->key;

                    continue;
                }

                $identifier = FilingFacts::value(TaxonomyLibrary::factNamed((string) $mapping->entity_identifier), $filing);

                if ($identifier === null) {
                    $problems[] = 'identifier_not_on_record';

                    continue;
                }

                $facts[] = [
                    'row' => $row,
                    'namespace' => (string) $mapping->concept_namespace,
                    'name' => (string) $mapping->concept_name,
                    'value' => (string) $line->value,
                    'period_type' => (string) $mapping->period_type,
                    'from' => $line->firstDay ?? $filing->period_from->toDateString(),
                    'to' => $line->lastDay ?? $filing->period_to->toDateString(),
                    'scheme' => (string) $mapping->entity_scheme,
                    'identifier' => $identifier,
                    'unit' => (string) $mapping->unit,
                    'currency' => $mapping->unit === LegalTaxonomyMapping::CURRENCY ? $line->currency : null,
                    'decimals' => $mapping->decimals,
                    'sign' => (int) $mapping->sign,
                    'members' => $mapping->members,
                ];
            }
        }

        return [$facts, FilingWords::say($problems, $named), $leftOut];
    }

    /**
     * What the file says of the lines that are not in it, a sentence for each.
     *
     * @param  list<LeftOut>  $leftOut
     * @return list<string>
     */
    public static function said(array $leftOut, bool $arabic): array
    {
        return array_map(static fn (array $one): string => $arabic
            ? 'لا يبلّغ هذا الملف عن "'.$one['label_ar'].'". '.$one['why_ar']
            : 'This file does not report "'.$one['label'].'". '.$one['why'], $leftOut);
    }

    /** What the line is called in a mapping. */
    public static function nameOf(FilingLine $line): ?string
    {
        return $line->source === FormField::ANSWER ? TypedAnswers::nameOf($line->key) : $line->from;
    }

    /** @return LeftOut */
    private static function leftOut(FilingLine $line, string $why, string $whyAr): array
    {
        return ['key' => $line->key, 'label' => $line->label, 'label_ar' => $line->labelAr, 'why' => $why, 'why_ar' => $whyAr];
    }
}
