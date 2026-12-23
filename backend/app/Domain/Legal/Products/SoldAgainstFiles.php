<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\JurisdictionRegistry;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntityEstablishment;
use App\Models\Product;
use App\Models\ProductComplianceProfile;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Files;
use Illuminate\Support\Collection;

/**
 * Where a product is sold, held against the files kept of it.
 *
 * The quantities are the reports' own, asked of {@see ProductTrade}, and nothing here works one out. What
 * is added is what neither side can say alone: that a product goes to customers in a country where the
 * company that sells it keeps no file of it, or where no file shows a registration in force on the day.
 *
 * It says what is on file and nothing more. Whether a country asks for a registration is said by its
 * approved rules, and a sale is never called unlawful here.
 *
 * Only the seller's own files count. An approval names who holds it, so another company's file is neither
 * an answer nor mentioned.
 */
final readonly class SoldAgainstFiles
{
    /** The company that sells it there keeps no file of it there. */
    public const NO_FILE = 'no_file';

    /** It keeps one, and none shows that the product may be marketed there on the day. */
    public const NOT_IN_FORCE = 'not_in_force';

    /** What is in force is for a part of the country, and the books do not say that the customers are in it. */
    public const ONLY_IN_PART = 'only_in_part';

    /** Places whose papers hold for a customer anywhere in the country. */
    private const WHOLE = ['country', 'federal', JurisdictionRegistry::BLOC];

    private const NOTHING_SAID = ['flag' => null, 'file' => null];

    public function __construct(
        private ProductTrade $trade,
        private MarketStatusResolver $resolver,
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * Every country these products were sold to in the year before a day, and how each stands.
     *
     * @param  Collection<int, Product>  $products
     * @param  CarbonImmutable|null  $asked  null for today, which for a file is the day it is where its entity is
     * @return array{sales: array<string, mixed>, lines: array<int, list<array<string, mixed>>>} the lines by product id
     */
    public function of(Collection $products, ?CarbonImmutable $asked): array
    {
        $upTo = $asked ?? BusinessTime::today();
        $sales = ['from' => $upTo->subDays(ProductTrade::DAYS - 1)->toDateString(), 'to' => $upTo->toDateString(), 'read_from' => null, 'withheld' => null, 'unread' => []];
        $lines = [];

        foreach ($products->groupBy('odoo_connection_id') as $account => $ofOne) {
            $sellers = $this->companies->companies()->where('odoo_connection_id', $account)->keyBy('id');
            $sold = $this->trade->sold($sellers->keys()->map(intval(...))->all(), $ofOne->pluck('id')->map(intval(...))->all(), $upTo);

            $sales['withheld'] ??= $sold->withheld;
            $sales['read_from'] = max($sales['read_from'], $sold->readFrom);
            $sales['unread'] = [...$sales['unread'], ...$sellers->only($sold->unread)->map(static fn (Company $one): array => ['id' => (int) $one->id, 'name' => $one->name])->values()->all()];
            $lines += $this->lines($sold->rows, $ofOne->keyBy('id'), $sellers, $asked);
        }

        return ['sales' => $sales, 'lines' => $lines];
    }

    /**
     * What stands beside each of these files of one product: what was sold where it holds, and what its
     * company has of the product now. And beside them every country the product was sold to.
     *
     * @param  Files<int, ProductComplianceProfile>  $files
     * @return array{sales: array<string, mixed>, stock: array{withheld: array{en: string, ar: string}|null}, countries: list<array<string, mixed>>, files: array<int, array<string, mixed>>}
     */
    public function beside(Product $product, Files $files, ?CarbonImmutable $asked): array
    {
        $day = $asked ?? BusinessTime::today();
        ['sales' => $sales, 'lines' => $lines] = $this->of(collect([$product]), $asked);
        $lines = $lines[(int) $product->id] ?? [];

        $files->loadMissing('jurisdiction');
        $reach = self::reach($files->pluck('jurisdiction'));
        $countries = self::countries(array_merge(...array_values($reach)));
        $places = $this->placesWithStock($files, $day);
        $held = $this->trade->held(
            $files->pluck('company_id')->map(intval(...))->unique()->values()->all(),
            (int) $product->id,
            $places->pluck('warehouse_id')->map(intval(...))->unique()->values()->all(),
        );

        return [
            'sales' => $sales,
            'stock' => ['withheld' => $held['withheld']],
            'countries' => $lines,
            'files' => $files->mapWithKeys(fn (ProductComplianceProfile $file): array => [(int) $file->id => [
                ...$this->soldUnder($file, $reach[(int) $file->jurisdiction_id], $lines, $sales, $day),
                // The books know the country of a customer and not the part of it.
                'country' => self::isWhole($file) ? null : self::country($file->jurisdiction->country_code, $countries),
                'stock' => $held['companies'][(int) $file->company_id] ?? null,
                'warehouses' => self::within($file, $places, $reach[(int) $file->jurisdiction_id])
                    ->map(static fn (LegalEntityEstablishment $place): array => [
                        'id' => (int) $place->warehouse_id,
                        'name' => $place->warehouse->name,
                        'quantity' => $held['warehouses'][(int) $place->warehouse_id] ?? null,
                    ])->unique('id')->values()->all(),
            ]])->all(),
        ];
    }

    /**
     * @param  list<string>  $reach
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $sales
     * @return array{sold: Metric|null, flag: string|null}
     */
    private function soldUnder(ProductComplianceProfile $file, array $reach, array $lines, array $sales, CarbonImmutable $day): array
    {
        $here = array_values(array_filter($lines, static fn (array $line): bool => $line['company_id'] === (int) $file->company_id
            && in_array($line['country']['code'] ?? null, $reach, true)));

        return [
            'sold' => match (true) {
                $sales['withheld'] !== null => null,
                in_array((int) $file->company_id, array_column($sales['unread'], 'id'), true) => Metric::unavailable(Unavailable::NEVER_SYNCED),
                count($here) < 2 => $here[0]['quantity'] ?? Metric::ok(BigDecimal::zero()),
                default => $this->trade->soldAcross((int) $file->company_id, (int) $file->product_id, $reach, $day),
            },
            'flag' => array_values(array_filter(array_column($here, 'flag')))[0] ?? null,
        ];
    }

    /**
     * Whether every file this company could have is in view. Where one may be out of view, nobody can be
     * told that there is none, or that none is in force.
     */
    private function hidesNoFile(int $company): bool
    {
        return array_diff($this->entities->entityIdsForCompanies([$company]), $this->entities->ids()) === [];
    }

    /**
     * @param  list<array{product: int, company: int, country: string|null, name: string|null, quantity: Metric}>  $rows
     * @param  Collection<int, Product>  $products  by id
     * @param  Collection<int, Company>  $sellers
     * @return array<int, list<array<string, mixed>>>
     */
    private function lines(array $rows, Collection $products, Collection $sellers, ?CarbonImmutable $asked): array
    {
        $files = ProductComplianceProfile::query()
            ->whereIn('product_id', array_unique(array_column($rows, 'product')))
            ->whereIn('company_id', array_unique(array_column($rows, 'company')))
            ->with(['records', 'legalEntity', 'jurisdiction'])
            ->orderBy('id')
            ->get();

        $reach = self::reach($files->pluck('jurisdiction'));
        $files = $files->groupBy(static fn (ProductComplianceProfile $file): string => $file->product_id.' '.$file->company_id);
        $countries = self::countries(array_column($rows, 'country'));
        $inView = $sellers->keys()->mapWithKeys(fn (int $company): array => [$company => $this->hidesNoFile($company)]);
        $lines = [];

        foreach ($rows as $row) {
            $here = ($files->get($row['product'].' '.$row['company']) ?? collect())->filter(
                static fn (ProductComplianceProfile $file): bool => in_array($row['country'], $reach[(int) $file->jurisdiction_id], true),
            );

            $lines[$row['product']][] = [
                'country' => $row['country'] === null ? null : self::country($row['country'], $countries, $row['name']),
                'company_id' => $row['company'],
                'company' => $sellers[$row['company']]->name,
                'quantity' => $row['quantity'],
                ...($inView[$row['company']] ? $this->standing($row, $products[$row['product']], $here, $asked) : self::NOTHING_SAID),
            ];
        }

        return array_map(static function (array $ofOne): array {
            usort($ofOne, static fn (array $a, array $b): int => [$a['flag'] === null, $a['country'] === null, $a['country']['name'] ?? '', $a['company_id']]
                <=> [$b['flag'] === null, $b['country'] === null, $b['country']['name'] ?? '', $b['company_id']]);

            return $ofOne;
        }, $lines);
    }

    /**
     * @param  array{country: string|null, quantity: Metric}  $row
     * @param  Collection<int, ProductComplianceProfile>  $files  the seller's own, for this country
     * @return array{flag: string|null, file: array<string, mixed>|null}
     */
    private function standing(array $row, Product $product, Collection $files, ?CarbonImmutable $asked): array
    {
        // A service has no registration to look into, and a customer without a country was sold to
        // nowhere that can be named.
        if ($row['country'] === null || $product->product_type === 'service' || ! self::wasSold($row['quantity'])) {
            return self::NOTHING_SAID;
        }

        if ($files->isEmpty()) {
            return ['flag' => self::NO_FILE, 'file' => null];
        }

        $read = $files->map(fn (ProductComplianceProfile $file): array => [
            $file, $this->resolver->resolve($file, $asked ?? $this->clock->date($file->legalEntity), $file->records),
        ]);

        $inForce = $read->filter(static fn (array $one): bool => $one[1]->permitsMarketing());

        if ($inForce->contains(static fn (array $one): bool => self::isWhole($one[0]))) {
            return self::NOTHING_SAID;
        }

        // Of several, one with a paper that decided it says more than one nobody has looked into.
        [$file, $status] = $inForce->first() ?? $read->sortBy(static fn (array $one): bool => $one[1]->decidingRecordId === null)->first();

        return [
            'flag' => $inForce->isEmpty() ? self::NOT_IN_FORCE : self::ONLY_IN_PART,
            'file' => [
                'id' => (int) $file->id,
                'market' => ['id' => (int) $file->jurisdiction_id, 'name' => $file->jurisdiction->name, 'name_ar' => $file->jurisdiction->name_ar],
                ...array_intersect_key($status->toArray(), array_flip(['status', 'reason', 'reason_ar', 'expires_on'])),
            ],
        ];
    }

    /** More went out than came back. Where the quantity cannot be given, the invoices are there all the same. */
    private static function wasSold(Metric $quantity): bool
    {
        $most = $quantity->decimal() ?? $quantity->highDecimal();

        return $most === null || BigDecimal::of($most)->isPositive();
    }

    private static function isWhole(ProductComplianceProfile $file): bool
    {
        return in_array($file->jurisdiction->level, self::WHOLE, true);
    }

    /**
     * The countries each place is in or holds, by the place's id.
     *
     * @param  Collection<int, Jurisdiction>  $places
     * @return array<int, list<string>>
     */
    private static function reach(Collection $places): array
    {
        return $places->unique('id')->mapWithKeys(static fn (Jurisdiction $place): array => [
            (int) $place->id => $place->level === JurisdictionRegistry::BLOC
                ? Jurisdiction::query()->whereKey(Jurisdiction::idsWithin((int) $place->id))->where('level', 'country')->pluck('country_code')->all()
                : [$place->country_code],
        ])->all();
    }

    /**
     * @param  list<string|null>  $codes
     * @return Collection<string, Jurisdiction> by code
     */
    private static function countries(array $codes): Collection
    {
        return Jurisdiction::query()->where('level', 'country')->whereIn('country_code', array_filter(array_unique($codes)))
            ->get(['id', 'country_code', 'name', 'name_ar'])->keyBy('country_code');
    }

    /**
     * A country as the register of places has it, or as the books call it where it is not on it.
     *
     * @param  Collection<string, Jurisdiction>  $register
     * @return array{id: int|null, code: string, name: string, name_ar: string|null}
     */
    private static function country(string $code, Collection $register, ?string $called = null): array
    {
        $place = $register->get($code);

        return [
            'id' => $place === null ? null : (int) $place->id,
            'code' => $code,
            'name' => $place->name ?? $called ?? $code,
            'name_ar' => $place?->name_ar,
        ];
    }

    /**
     * Where the entities behind these files keep stock that the books count on its own.
     *
     * @param  Collection<int, ProductComplianceProfile>  $files
     * @return Collection<int, LegalEntityEstablishment>
     */
    private function placesWithStock(Collection $files, CarbonImmutable $day): Collection
    {
        $on = $day->toDateString();

        return LegalEntityEstablishment::query()
            ->whereIn('legal_entity_id', $files->pluck('legal_entity_id')->unique()->all())
            ->whereNotNull('warehouse_id')
            ->where(static fn (Builder $open): Builder => $open->whereNull('opened_on')->orWhere('opened_on', '<=', $on))
            ->where(static fn (Builder $open): Builder => $open->whereNull('closed_on')->orWhere('closed_on', '>', $on))
            ->with(['warehouse', 'jurisdiction'])
            ->orderBy('name')
            ->get()
            ->filter(static fn (LegalEntityEstablishment $place): bool => $place->warehouse !== null);
    }

    /**
     * Those of them where a file holds, of the company it is kept for.
     *
     * @param  Collection<int, LegalEntityEstablishment>  $places
     * @param  list<string>  $reach
     * @return Collection<int, LegalEntityEstablishment>
     */
    private static function within(ProductComplianceProfile $file, Collection $places, array $reach): Collection
    {
        $inside = self::isWhole($file) || $places->isEmpty() ? [] : Jurisdiction::idsWithin((int) $file->jurisdiction_id);

        return $places->filter(static fn (LegalEntityEstablishment $place): bool => (int) $place->warehouse->company_id === (int) $file->company_id
            && (int) $place->legal_entity_id === (int) $file->legal_entity_id
            && (self::isWhole($file)
                ? in_array($place->jurisdiction?->country_code ?? $place->country_code, $reach, true)
                : in_array((int) $place->jurisdiction_id, $inside, true)));
    }
}
