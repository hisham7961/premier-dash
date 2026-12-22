<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductComplianceProfile;
use App\Models\ProductSafetyDocument;
use Carbon\CarbonImmutable;

/**
 * Which safety documents a product has in a market: held, past its review, or absent.
 *
 * Three states and no fourth. Whether a missing one is needed is a different question, and only an
 * approved rule answers it: `required_by` is null until one does.
 */
final class SafetyFile
{
    /**
     * @param  list<array<string, mixed>>  $requirements  what {@see ProductRequirements::of()} answered
     * @return list<array{kind: string, state: string, document_id: int|null, reviewed_on: string|null, review_due_on: string|null, required_by: int|null}>
     */
    public static function of(ProductComplianceProfile $file, CarbonImmutable $asOf, array $requirements): array
    {
        $required = [];

        foreach ($requirements as $row) {
            if ($row['subject'] === ProductRequirement::SAFETY_DOCUMENT
                && ! in_array($row['state'], [ProductRequirements::DOES_NOT_APPLY, ProductRequirements::UNKNOWN], true)) {
                $required[(string) $row['names']] = (int) $row['rule_version_id'];
            }
        }

        return array_map(static function (string $kind) use ($file, $asOf, $required): array {
            $held = self::newest($file, $kind);

            return [
                'kind' => $kind,
                'state' => $held === null ? ProductSafetyVocabulary::ABSENT : self::stateOf($held, $asOf),
                'document_id' => $held === null ? null : (int) $held->id,
                'reviewed_on' => $held?->reviewed_on?->toDateString(),
                'review_due_on' => $held?->review_due_on?->toDateString(),
                'required_by' => $required[$kind] ?? null,
            ];
        }, ProductSafetyVocabulary::SAFETY_DOCUMENTS);
    }

    /** The one that counts: not replaced, and the latest review where two were kept. */
    public static function newest(ProductComplianceProfile $file, string $kind): ?ProductSafetyDocument
    {
        return $file->safetyDocuments
            ->filter(fn (ProductSafetyDocument $row): bool => $row->kind === $kind && $row->superseded_by_id === null)
            ->sortByDesc(fn (ProductSafetyDocument $row): string => (string) $row->reviewed_on?->toDateString())
            ->first();
    }

    public static function stateOf(ProductSafetyDocument $document, CarbonImmutable $asOf): string
    {
        return $document->review_due_on !== null
            && $asOf->gt(CarbonImmutable::parse((string) $document->review_due_on))
                ? ProductSafetyVocabulary::STALE
                : ProductSafetyVocabulary::HELD;
    }
}
