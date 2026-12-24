<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\EntityClock;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\Product;
use App\Models\ProductComplianceProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whose missing registration or licence comes first.
 *
 * What is missing is read from the files and from the approved rules. Which product it matters most for
 * is the business's own figures, asked of {@see ProductsInDemand}, and nothing here works one out again:
 * what has to be ordered now comes first, then what sells most.
 *
 * A product that sells and that nobody has opened a file for is in a list of its own. What a market asks
 * of it is not known, so it is neither missing something nor in order. One that is on file and goes to
 * customers in a country where it is not is missing that file, and {@see SoldAgainstFiles} says so.
 *
 * For a reader who may not see those figures the order is by what is missing and by name, and the second
 * list is not given: its products are there because they sell, so their names alone would tell it.
 */
final readonly class ProductsToSeeTo
{
    /** Rows of one list at most. The outlook of both lists is asked for at once. */
    public const MOST = ProductsInDemand::AT_ONCE / 2;

    /** A licence is on file and none is in force, where no rule on record asks for one. */
    private const NOT_IN_FORCE = 'not_in_force';

    /** A registration that leaves nothing to do. */
    private const SETTLED = [
        ProductComplianceVocabulary::STATUS_REGISTERED,
        ProductComplianceVocabulary::STATUS_NO_REGISTRATION_REQUIRED,
    ];

    /** The furthest from being in order first. */
    private const WORST_FIRST = [
        ProductComplianceVocabulary::STATUS_WITHDRAWN,
        ProductComplianceVocabulary::STATUS_SUSPENDED,
        ProductRequirements::LAPSED,
        ProductComplianceVocabulary::STATUS_INCOMPLETE,
        ProductRequirements::NOT_MET,
        self::NOT_IN_FORCE,
        ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
        ProductRequirements::NOT_RECORDED,
        ProductComplianceVocabulary::STATUS_IN_PROGRESS,
        ProductRequirements::UNKNOWN,
        ProductComplianceVocabulary::STATUS_NOT_RESEARCHED,
    ];

    public function __construct(
        private ProductsInDemand $demand,
        private MarketStatusResolver $resolver,
        private ProductRequirements $requirements,
        private SoldAgainstFiles $trade,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * One answer for each Odoo account. A product in two of them is two products, and its place among the
     * sales of both would be a figure of neither.
     *
     * @param  Collection<int, Company>  $companies  those being looked at
     * @param  list<int>|null  $places  null for every market
     * @param  CarbonImmutable|null  $asked  null for the day it is where each entity is
     * @return list<array<string, mixed>>
     */
    public function of(Collection $companies, ?LegalEntity $entity, ?array $places, ?CarbonImmutable $asked, int $limit): array
    {
        return $companies->groupBy('odoo_connection_id')
            ->map(fn (Collection $ofOne): array => $this->inOneAccount($ofOne, $entity, $places, $asked, $limit))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Company>  $companies
     * @param  list<int>|null  $places
     * @return array{companies: Collection<int, Company>, sales: ProductSales, purchases_withheld: array{en: string, ar: string}|null, on_file: array{total: int, rows: list<array<string, mixed>>}, without_a_file: array{total: int, rows: list<array<string, mixed>>}|null}
     */
    private function inOneAccount(Collection $companies, ?LegalEntity $entity, ?array $places, ?CarbonImmutable $asked, int $limit): array
    {
        $ids = $companies->pluck('id')->map(intval(...))->values()->all();
        $account = (int) $companies->first()->odoo_connection_id;
        $sales = $this->demand->sold($ids);
        $stock = $this->demand->runningLow($ids);
        $mayBeSaid = $sales->withheld === null || $stock['withheld'] === null;

        $files = ProductComplianceProfile::query()->whereIn('company_id', $ids)
            ->when($entity !== null, static fn (Builder $those): Builder => $those->where('legal_entity_id', $entity->id))
            ->when($places !== null, static fn (Builder $those): Builder => $those->whereIn('jurisdiction_id', $places));

        $onFile = $files->clone()->distinct()->pluck('product_id')->map(intval(...))->all();
        $lacks = $this->lacks($files, $asked, $this->soldWithoutAFile(self::stillDealtIn($account, $onFile, goodsOnly: true), $ids, $places, $asked));
        $low = array_flip($stock['products']);

        $inOrder = static fn (Collection $products, array $outlook): Collection => $products->sortBy(static fn (Product $product): array => [
            isset($low[$product->id]) || self::hasToBeOrdered($outlook[$product->id] ?? []) ? 0 : 1,
            $sales->places[$product->id]['rank'] ?? PHP_INT_MAX,
            min(array_map(self::weight(...), $lacks[$product->id] ?? []) ?: [0]),
            (string) $product->name,
            (int) $product->id,
        ])->values();

        $missing = self::stillDealtIn($account, array_keys($lacks));
        $unopened = self::stillDealtIn($account, $mayBeSaid
            ? array_values(array_diff(array_unique([...$stock['products'], ...array_keys($sales->places)]), $onFile))
            : [], goodsOnly: true);

        // What has to be ordered is known only of the products somebody asked about, so they are put in
        // order once to choose whom to ask about and once more with the answer.
        $first = $inOrder($missing, [])->take(self::MOST);
        $then = $inOrder($unopened, [])->take(self::MOST);
        $outlook = $stock['withheld'] === null
            ? $this->demand->outlook($ids, $first->concat($then)->pluck('id')->map(intval(...))->all())
            : [];

        $rows = static fn (Collection $products): array => $inOrder($products, $outlook)->take($limit)->map(static fn (Product $product): array => [
            'product' => $product,
            'sales' => $sales->places[$product->id] ?? null,
            'running_low' => $stock['withheld'] === null ? isset($low[$product->id]) : null,
            'outlook' => $outlook[$product->id] ?? [],
            'lacks' => array_values($lacks[$product->id] ?? []),
        ])->all();

        return [
            'companies' => $companies,
            'sales' => $sales,
            'purchases_withheld' => $stock['withheld'],
            'on_file' => ['total' => $missing->count(), 'rows' => $rows($first)],
            'without_a_file' => $mayBeSaid ? ['total' => $unopened->count(), 'rows' => $rows($then)] : null,
        ];
    }

    /**
     * Those of these products the books still offer. A service has no registration to look into, so it is
     * left out of what nobody has opened a file for.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Product>
     */
    private static function stillDealtIn(int $account, array $ids, bool $goodsOnly = false): Collection
    {
        return collect(array_chunk($ids, 1000))->flatMap(static fn (array $some): Collection => Product::query()
            ->where('odoo_connection_id', $account)
            ->where('active', true)
            ->when($goodsOnly, static fn (Builder $all): Builder => $all->where(static fn (Builder $kind): Builder => $kind
                ->whereNull('product_type')->orWhere('product_type', '<>', 'service')))
            ->whereIn('id', $some)
            ->get(['id', 'odoo_connection_id', 'company_id', 'name', 'default_code', 'barcode', 'product_type']));
    }

    /** @param  list<ProductOutlook>  $outlook */
    private static function hasToBeOrdered(array $outlook): bool
    {
        return array_any($outlook, static fn (ProductOutlook $one): bool => $one->order !== null);
    }

    /**
     * What each product lacks, one line for a market and a paper: the furthest from being in order of the
     * files kept there, as in the table of markets.
     *
     * @param  Builder<ProductComplianceProfile>  $files
     * @param  array<int, array<string, array<string, mixed>>>  $lacks  those that no file can show
     * @return array<int, array<string, array<string, mixed>>> by product id
     */
    private function lacks(Builder $files, ?CarbonImmutable $asked, array $lacks): array
    {
        $days = [];
        $rules = [];

        $files->with(['records', 'classifications', 'legalEntity', 'jurisdiction:id,name,name_ar'])->orderBy('id')
            ->chunk(200, function (Collection $some) use ($asked, &$lacks, &$days, &$rules): void {
                foreach ($some as $file) {
                    $day = $asked ?? ($days[(int) $file->legal_entity_id] ??= $this->clock->date($file->legalEntity));
                    $governing = $rules[$file->jurisdiction_id.' '.$day->toDateString()]
                        ??= $this->requirements->governing((int) $file->jurisdiction_id, $day)[0];

                    foreach ($this->lacking($file, $governing, $day) as $lack) {
                        $line = $file->jurisdiction_id.' '.$lack['what'];
                        $held = $lacks[(int) $file->product_id][$line] ?? null;

                        if ($held === null || self::weight($lack) < self::weight($held)) {
                            $lacks[(int) $file->product_id][$line] = $lack;
                        }
                    }
                }
            });

        return array_map(static function (array $ofOne): array {
            uasort($ofOne, static fn (array $a, array $b): int => [self::weight($a), $a['market']['name']] <=> [self::weight($b), $b['market']['name']]);

            return $ofOne;
        }, $lacks);
    }

    /**
     * The countries each of these products goes to and has no file in.
     *
     * @param  Collection<int, Product>  $products
     * @param  list<int>  $companies
     * @param  list<int>|null  $places
     * @return array<int, array<string, array<string, mixed>>> by product id
     */
    private function soldWithoutAFile(Collection $products, array $companies, ?array $places, ?CarbonImmutable $asked): array
    {
        $lacks = [];

        foreach ($products->isEmpty() ? [] : $this->trade->of($products, $asked)['lines'] as $product => $lines) {
            foreach ($lines as $line) {
                if ($line['flag'] === SoldAgainstFiles::NO_FILE && in_array($line['company_id'], $companies, true)
                    && ($places === null || in_array($line['country']['id'], $places, true))) {
                    $lacks[$product][$line['country']['code'].' '.ProductRequirement::REGISTRATION] = [
                        'file_id' => null,
                        'market' => $line['country'],
                        'what' => ProductRequirement::REGISTRATION,
                        'status' => ProductComplianceVocabulary::NOT_RECORDED,
                        'state' => null,
                        'expires_on' => null,
                        'rule' => null,
                    ];
                }
            }
        }

        return $lacks;
    }

    /**
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return list<array<string, mixed>>
     */
    private function lacking(ProductComplianceProfile $file, array $governing, CarbonImmutable $day): array
    {
        $standing = $this->resolver->resolve($file, $day, $file->records);
        $asked = collect($this->requirements->onPapers($file, $governing, $day))
            ->whereIn('state', ProductRequirements::OUTSTANDING)
            ->keyBy('subject');

        $registration = $asked->get(ProductRequirement::REGISTRATION);
        $licence = $asked->get(ProductRequirement::LICENCE);
        $settled = in_array($standing->status, self::SETTLED, true);
        $lacks = [];

        // A rule may ask for the registration somebody recorded as not needed. Then it is the rule's own
        // answer that stands here.
        if (! $settled || $registration !== null) {
            $lacks[] = self::lack($file, ProductRequirement::REGISTRATION, $settled ? null : $standing->status, $standing->expiresOn, $registration);
        }

        if ($licence !== null || in_array('a_recorded_health_licence_is_not_in_force', $standing->caveats, true)) {
            $lacks[] = self::lack($file, ProductRequirement::LICENCE, null, null, $licence);
        }

        return $lacks;
    }

    /**
     * @param  array<string, mixed>|null  $rule  what an approved rule found, where one asks for it
     * @return array{file_id: int|null, market: array{id: int|null, name: string|null, name_ar: string|null}, what: string, status: string|null, state: string|null, expires_on: string|null, rule: array{title: string, title_ar: string|null, version_id: int}|null}
     */
    private static function lack(ProductComplianceProfile $file, string $what, ?string $status, ?string $expires, ?array $rule): array
    {
        return [
            'file_id' => (int) $file->id,
            'market' => [
                'id' => (int) $file->jurisdiction_id,
                'name' => $file->jurisdiction?->name,
                'name_ar' => $file->jurisdiction?->name_ar,
            ],
            'what' => $what,
            'status' => $status,
            // Where there is neither, the paper is on file, is not in force, and no rule asks for it.
            'state' => $status === null ? ($rule['state'] ?? null) : null,
            'expires_on' => $expires,
            'rule' => $rule === null ? null : [
                'title' => $rule['title'],
                'title_ar' => $rule['title_ar'],
                'version_id' => $rule['rule_version_id'],
            ],
        ];
    }

    /** @param  array<string, mixed>  $lack */
    private static function weight(array $lack): int
    {
        return (int) array_search($lack['status'] ?? $lack['state'] ?? self::NOT_IN_FORCE, self::WORST_FIRST, true);
    }
}
