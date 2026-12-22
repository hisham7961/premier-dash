<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFiling;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyMapping;

/**
 * A filing's lines as facts of one version of a taxonomy, exactly as its mapping says.
 *
 * Nothing is supplied that the mapping does not state, and a figure without one stops the document.
 */
final class InstanceFacts
{
    /**
     * @return array{
     *     0: list<array{row: int, namespace: string, name: string, value: string, period_type: string, from: string, to: string, scheme: string, identifier: string, unit: string, currency: ?string, decimals: ?string, sign: int}>,
     *     1: list<array{code: string, message: string, message_ar: string}>,
     * }
     */
    public static function of(LegalFiling $filing, FilingContent $content, LegalTaxonomy $taxonomy): array
    {
        $mappings = $taxonomy->mappings()->get()->keyBy('figure');
        $facts = [];
        $problems = [];
        $names = [];

        foreach ($content->lines as $row => $line) {
            $figure = self::nameOf($line);
            /** @var ?LegalTaxonomyMapping $mapping */
            $mapping = $figure === null ? null : $mappings->get($figure);

            if (! $line->isFilled()) {
                continue;
            }

            if ($mapping === null) {
                if ($line->type === FormField::MONEY) {
                    $problems[] = 'figure_not_mapped:'.$line->key;
                    $names[$line->key] = ['en' => $line->label, 'ar' => $line->labelAr];
                }

                // Words with no concept stay in the readable document and are not told to a program.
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
                'from' => $filing->period_from->toDateString(),
                'to' => $filing->period_to->toDateString(),
                'scheme' => (string) $mapping->entity_scheme,
                'identifier' => $identifier,
                'unit' => (string) $mapping->unit,
                'currency' => $mapping->unit === LegalTaxonomyMapping::CURRENCY ? $line->currency : null,
                'decimals' => $mapping->decimals,
                'sign' => (int) $mapping->sign,
            ];
        }

        return [$facts, FilingWords::say($problems, $names)];
    }

    /** What the line is called in a mapping. */
    public static function nameOf(FilingLine $line): ?string
    {
        return $line->source === FormField::ANSWER ? 'answer.'.$line->key : $line->from;
    }
}
