<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductMarketParty;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSiteCertificate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What runs out in one product's file, and when, soonest first.
 *
 * Dates somebody recorded and nothing else. A paper with no expiry is not on the list, and that is
 * not a promise that it never lapses: it is that nobody wrote a date down. One that was renewed is not
 * on it either, once nothing is left uncovered.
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

        self::notRenewed($file->records->filter(fn (ProductComplianceRecord $record): bool => ProductComplianceVocabulary::isDecidedInFavour((string) $record->status)), $asOf)
            ->each(fn (ProductComplianceRecord $record) => $add('document', (int) $record->id, (string) $record->kind, $record->expires_on));

        self::notRenewed($file->parties, $asOf)
            ->each(fn (ProductMarketParty $party) => $add('party', (int) $party->id, (string) $party->role, $party->effective_to));

        $file->safetyDocuments
            ->filter(fn (ProductSafetyDocument $document): bool => $document->superseded_by_id === null)
            ->each(fn (ProductSafetyDocument $document) => $add('safety_document', (int) $document->id, (string) $document->kind, $document->review_due_on));

        // Only what somebody read against this market covers it here.
        $named = $file->siteCertificateCoverages->pluck('product_site_certificate_id')->all();

        ProductSiteCertificate::query()
            ->whereIn('id', $named)
            ->whereNull('withdrawn_on')
            ->notRenewed($asOf, by: $named)
            ->get()
            ->each(fn (ProductSiteCertificate $certificate) => $add('site_certificate', (int) $certificate->id, (string) $certificate->kind, $certificate->expires_on));

        usort($rows, static fn (array $a, array $b): int => [$a['on'], $a['what'], $a['id']] <=> [$b['on'], $b['what'], $b['id']]);

        return $rows;
    }

    /**
     * @template TPaper of ProductComplianceRecord|ProductMarketParty
     *
     * @param  Collection<int, TPaper>  $papers
     * @return Collection<int, TPaper>
     */
    private static function notRenewed(Collection $papers, CarbonImmutable $asOf): Collection
    {
        // A file with one paper is the usual one, and nothing on it can have renewed that.
        return $papers->count() < 2 ? $papers
            : $papers->only($papers->first()->newQuery()->whereKey($papers->modelKeys())->notRenewed($asOf)->pluck('id')->all());
    }
}
