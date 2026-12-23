<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Intelligence\Audit\ProductOnFile;
use App\Domain\Intelligence\Audit\ProductPapers;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Products\FileReach;
use App\Domain\Legal\Products\MarketStatusResolver;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * The files a company keeps of its products, and the days on which each let the product be marketed.
 *
 * Here because it joins two modules that may not import each other. The answer for a day is the resolver's
 * own, the one the product's page shows, and it is asked once for each stretch of days in which it cannot
 * change: a registration begins and ends on a day, and all else in a file is read as it stands now.
 *
 * The company and its entity are named here, because a run over the books has no reader whose scope could
 * hold the query, and a reader who sees less of the centre must still be given the run's own answer.
 */
final readonly class ProductFilesOnRecord implements ProductPapers
{
    public function __construct(
        private LegalEntityContext $entities,
        private MarketStatusResolver $resolver,
        private CapabilityStates $parts,
    ) {}

    public function of(int $companyId): ?array
    {
        $linked = $this->entities->entityIdsForCompanies([$companyId]);
        $kept = $this->parts->readable(CapabilityRegister::PRODUCTS, $linked);

        if ($linked !== [] && $kept === []) {
            return null;
        }

        $products = [];

        foreach ($kept as $entityId) {
            $files = $this->entities->runOnly($entityId, static fn (): Collection => self::files($companyId));
            $reach = FileReach::countries($files->pluck('jurisdiction'));

            foreach ($files->groupBy('product_id') as $ofOne) {
                $products[] = new ProductOnFile((int) $ofOne->first()->product->odoo_id, $this->byCountry($ofOne, $reach));
            }
        }

        return $products;
    }

    /** @return Collection<int, ProductComplianceProfile> */
    private static function files(int $companyId): Collection
    {
        return ProductComplianceProfile::query()
            ->withoutCompanyScope()
            ->where('company_id', $companyId)
            ->with(['records', 'classifications', 'jurisdiction', 'product' => static fn (BelongsTo $product): BelongsTo => $product->withoutCompanyScope()->withRemoved()->select(['id', 'odoo_id'])])
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * @param  Collection<int, ProductComplianceProfile>  $files  of one product
     * @param  array<int, list<string|null>>  $reach
     * @return array<string, list<array{since: ?string, until: ?string, whole: bool}>>
     */
    private function byCountry(Collection $files, array $reach): array
    {
        $countries = [];

        foreach ($files as $file) {
            foreach (array_filter($reach[(int) $file->jurisdiction_id]) as $code) {
                $countries[strtoupper($code)][] = $file;
            }
        }

        return array_map($this->daysHeld(...), $countries);
    }

    /**
     * @param  list<ProductComplianceProfile>  $files  of one product, for one country
     * @return list<array{since: ?string, until: ?string, whole: bool}>
     */
    private function daysHeld(array $files): array
    {
        $turns = self::turns($files);
        $held = [];

        foreach ([null, ...$turns] as $place => $since) {
            $next = $turns[$place] ?? null;
            $day = CarbonImmutable::parse($since ?? $next ?? 'today');
            $day = $since === null && $next !== null ? $day->subDay() : $day;
            $inForce = array_filter($files, fn (ProductComplianceProfile $file): bool => $this->resolver->resolve($file, $day, $file->records)->permitsMarketing());

            if ($inForce !== []) {
                $held[] = [
                    'since' => $since,
                    'until' => $next === null ? null : CarbonImmutable::parse($next)->subDay()->toDateString(),
                    'whole' => array_filter($inForce, static fn (ProductComplianceProfile $file): bool => FileReach::isWhole($file->jurisdiction)) !== [],
                ];
            }
        }

        return $held;
    }

    /**
     * The days from which the answer of these files may be another one, in order.
     *
     * @param  list<ProductComplianceProfile>  $files
     * @return list<string>
     */
    private static function turns(array $files): array
    {
        return collect($files)
            ->flatMap(static fn (ProductComplianceProfile $file): Collection => $file->records->toBase())
            ->where('kind', ProductComplianceVocabulary::MARKET_REGISTRATION)
            ->flatMap(static fn (ProductComplianceRecord $record): array => [
                $record->effective_from?->toDateString(),
                $record->expires_on?->addDay()->toDateString(),
            ])
            ->filter()->unique()->sort()->values()->all();
    }
}
