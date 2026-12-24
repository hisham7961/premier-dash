<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\Product;
use App\Models\ProductComplianceProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Products down the side, markets across the top, and what is known in each square.
 *
 * A square with no file reads `not_recorded`. It is never blank, because a blank square in a table
 * of green ones reads as nothing to worry about.
 */
final readonly class ProductMarketMatrix
{
    /** More columns than this and nobody can read the table. The rest are counted and can be asked for. */
    public const MARKETS_SHOWN = 8;

    public function __construct(
        private MarketStatusResolver $resolver,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * The products still sold: all of them, or those whose name or code holds a word, or those with a
     * file open in one of the places asked about.
     *
     * @param  list<int>|null  $places  null for a file open anywhere
     * @return Builder<Product>
     */
    public function products(string $word = '', bool $onFile = false, ?array $places = null): Builder
    {
        return Product::query()
            ->where('active', true)
            ->when($word !== '', static function (Builder $query) use ($word): void {
                $term = '%'.addcslashes($word, '%_\\').'%';
                $query->where(static fn (Builder $inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('default_code', 'ilike', $term)
                    ->orWhere('barcode', 'ilike', $term));
            })
            ->when($onFile, static fn (Builder $query) => $query->whereIn('id', ProductComplianceProfile::query()
                ->when($places !== null, static fn (Builder $files) => $files->whereIn('jurisdiction_id', $places))
                ->select('product_id')));
    }

    /**
     * The markets worth a column: where a file is open, where an entity says it sells, and where
     * the entity itself is.
     *
     * @return Collection<int, Jurisdiction>
     */
    public function markets(CarbonImmutable $asOf): Collection
    {
        $ids = ProductComplianceProfile::query()->distinct()->pluck('jurisdiction_id');
        $home = LegalEntity::query()->whereNotNull('jurisdiction_id')->distinct()->pluck('jurisdiction_id');

        $countries = LegalEntityFact::query()
            ->ofKind(LegalFactKey::MARKET)
            ->authoritative()
            ->standingOn($asOf)
            ->get(['id', 'value'])
            ->map(static fn (LegalEntityFact $fact): string => strtoupper((string) ($fact->value['country'] ?? '')))
            ->filter()
            ->unique();

        return Jurisdiction::query()
            ->where(fn ($query) => $query
                ->whereIn('id', $ids->merge($home)->unique()->all())
                ->orWhereIn('code', $countries->all()))
            // Where files are open first: those are the columns somebody is working on.
            ->orderByRaw(sprintf('(id in (%s)) desc', $ids->isEmpty() ? '0' : implode(',', array_map(intval(...), $ids->all()))))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'name_ar', 'country_code', 'coverage_status']);
    }

    /**
     * The squares for one page of products.
     *
     * One query for the files and one for their papers, whatever the size of the page. Where no day
     * was asked about, each file is read on the day it is for the entity that opened it.
     *
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, Jurisdiction>  $markets
     * @return array<int, list<array{jurisdiction_id: int, state: string, files: list<array<string, mixed>>}>> by product id
     */
    public function squares(Collection $products, Collection $markets, ?CarbonImmutable $asked): array
    {
        $files = ProductComplianceProfile::query()
            ->whereIn('product_id', $products->pluck('id')->all())
            ->whereIn('jurisdiction_id', $markets->pluck('id')->all())
            ->with(['records', 'classifications', 'legalEntity:id,name,jurisdiction_id'])
            ->orderBy('role')
            ->get()
            ->groupBy(static fn (ProductComplianceProfile $file): string => $file->product_id.':'.$file->jurisdiction_id);

        $squares = [];

        foreach ($products as $product) {
            foreach ($markets as $market) {
                /** @var Collection<int, ProductComplianceProfile> $here */
                $here = $files->get($product->id.':'.$market->id) ?? collect();

                $answers = $here->map(function (ProductComplianceProfile $file) use ($asked): array {
                    $status = $this->resolver->resolve($file, $asked ?? $this->clock->date($file->legalEntity), $file->records);

                    return [
                        'id' => (int) $file->id,
                        'role' => $file->role,
                        'legal_entity_id' => (int) $file->legal_entity_id,
                        'legal_entity' => $file->legalEntity?->name,
                        'status' => $status->status,
                        'permits_marketing' => $status->permitsMarketing(),
                        'expires_on' => $status->expiresOn,
                    ];
                })->values()->all();

                $squares[(int) $product->id][] = [
                    'jurisdiction_id' => (int) $market->id,
                    'state' => self::summary(array_column($answers, 'status')),
                    'files' => $answers,
                ];
            }
        }

        return $squares;
    }

    /** One file's status on a day, from what the caller already loaded. */
    public function statusOf(ProductComplianceProfile $file, CarbonImmutable $asOf): string
    {
        return $this->resolver->resolve($file, $asOf, $file->records)->status;
    }

    /**
     * One word for a square that holds several files.
     *
     * The least settled of them. An importer registered beside a distributor nobody has looked at
     * is not a market where everything is in order, and showing the better word would say it is.
     *
     * @param  list<string>  $statuses
     */
    public static function summary(array $statuses): string
    {
        if ($statuses === []) {
            return ProductComplianceVocabulary::NOT_RECORDED;
        }

        $worstFirst = [
            ProductComplianceVocabulary::STATUS_WITHDRAWN,
            ProductComplianceVocabulary::STATUS_SUSPENDED,
            ProductComplianceVocabulary::STATUS_INCOMPLETE,
            ProductComplianceVocabulary::STATUS_NOT_RESEARCHED,
            ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
            ProductComplianceVocabulary::STATUS_IN_PROGRESS,
            ProductComplianceVocabulary::STATUS_NO_REGISTRATION_REQUIRED,
            ProductComplianceVocabulary::STATUS_REGISTERED,
        ];

        foreach ($worstFirst as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        // A status this list does not know is not a reassurance.
        return ProductComplianceVocabulary::STATUS_NOT_RESEARCHED;
    }
}
