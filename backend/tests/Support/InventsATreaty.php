<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalSourceVersion;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyVersion;

/**
 * A treaty between the two countries of {@see TradesAcrossBorders}, invented and in force.
 *
 * The database takes no version in force without the approval and the text behind it, so a rule is
 * approved first and its own approval and source stand in for the treaty's.
 */
trait InventsATreaty
{
    /**
     * @param  list<array<string, mixed>>  $rates  columns of `tax_treaty_rates`
     * @param  array<string, mixed>  $more  other columns of the version, said before it is in force
     */
    private function inventedTreaty(array $rates = [], string $from = '2020-01-01', string $label = '2020', array $more = []): TaxTreatyVersion
    {
        if (! LegalSourceVersion::query()->exists()) {
            $this->treatmentRule($this->here, CrossBorderVocabulary::CUSTOMS_AND_ORIGIN, 'no_formality');
        }

        $treaty = TaxTreaty::query()->firstOrCreate(
            ['code' => 'SYN-TREATY'], ['title' => 'Synthetic treaty', 'title_ar' => 'اتفاقية اصطناعية'],
        );
        $treaty->countries()->syncWithoutDetaching(array_map(static fn (Jurisdiction $one): int => (int) $one->id, [$this->here, $this->there]));

        /** @var TaxTreatyVersion $version */
        $version = $treaty->versions()->create([
            'version_label' => $label, 'effective_from' => $from, 'state' => CrossBorderVocabulary::TREATY_DRAFT,
            'legal_source_version_id' => LegalSourceVersion::query()->value('id'),
        ]);

        foreach ($rates as $rate) {
            $version->rates()->create(['article' => 'Article 0', ...$rate]);
        }

        $version->forceFill([
            ...$more, 'state' => CrossBorderVocabulary::TREATY_ACTIVE, 'approval_id' => Approval::query()->value('id'), 'activated_at' => now(),
        ])->save();

        return $version;
    }
}
