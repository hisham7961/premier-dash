<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductMarketParty;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSiteCertificate;
use Carbon\CarbonImmutable;

/**
 * What runs out in one product's file, and when, soonest first.
 *
 * Dates somebody recorded and nothing else. A paper with no expiry is not on the list, and that is
 * not a promise that it never lapses: it is that nobody wrote a date down.
 */
final class ProductExpiry
{
    /**
     * @return list<array{what: string, id: int, on: string, days: int, kind: string}>
     */
    public static function of(ProductComplianceProfile $file, CarbonImmutable $asOf): array
    {
        $rows = [];

        $add = static function (string $what, int $id, string $kind, mixed $on) use (&$rows, $asOf): void {
            if ($on === null) {
                return;
            }

            $date = CarbonImmutable::parse((string) $on)->startOfDay();

            $rows[] = [
                'what' => $what,
                'id' => $id,
                'kind' => $kind,
                'on' => $date->toDateString(),
                'days' => (int) $asOf->startOfDay()->diffInDays($date, absolute: false),
            ];
        };

        $file->records
            ->filter(fn (ProductComplianceRecord $record): bool => ProductComplianceVocabulary::isDecidedInFavour((string) $record->status))
            ->each(fn (ProductComplianceRecord $record) => $add('document', (int) $record->id, (string) $record->kind, $record->expires_on));

        $file->parties
            ->each(fn (ProductMarketParty $party) => $add('party', (int) $party->id, (string) $party->role, $party->effective_to));

        $file->safetyDocuments
            ->filter(fn (ProductSafetyDocument $document): bool => $document->superseded_by_id === null)
            ->each(fn (ProductSafetyDocument $document) => $add('safety_document', (int) $document->id, (string) $document->kind, $document->review_due_on));

        ProductSiteCertificate::query()
            ->whereIn('id', $file->siteCertificateCoverages->pluck('product_site_certificate_id')->all())
            ->whereNull('withdrawn_on')
            ->get()
            ->each(fn (ProductSiteCertificate $certificate) => $add('site_certificate', (int) $certificate->id, (string) $certificate->kind, $certificate->expires_on));

        usort($rows, static fn (array $a, array $b): int => [$a['on'], $a['what'], $a['id']] <=> [$b['on'], $b['what'], $b['id']]);

        return $rows;
    }
}
