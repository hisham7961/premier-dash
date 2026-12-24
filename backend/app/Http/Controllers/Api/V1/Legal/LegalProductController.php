<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Products\BatchView;
use App\Domain\Legal\Products\ProductClaims;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Domain\Legal\Products\ProductComposition;
use App\Domain\Legal\Products\ProductExpiry;
use App\Domain\Legal\Products\ProductFiles;
use App\Domain\Legal\Products\ProductFileView;
use App\Domain\Legal\Products\ProductMarketMatrix;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Legal\Products\SoldAgainstFiles;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductClaim;
use App\Models\ProductClaimVerdict;
use App\Models\ProductComplianceProfile;
use App\Models\ProductFormulation;
use App\Models\ProductRecall;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Products as the markets see them.
 *
 * The product comes from the mirror and is read, never written. What a market makes of it is worked
 * out on every request from the files kept here, and a market nobody has opened a file for reads
 * `not_recorded`, never blank and never allowed.
 */
final class LegalProductController extends Controller
{
    private const CATALOGUE = 'legal_products';

    private const SORTABLE = ['name' => 'name', 'reference' => 'default_code'];

    /** How far ahead the summary looks for something running out. */
    private const HORIZON_DAYS = 90;

    /** The closed lists a form offers. Labels belong to the client, which has them in both languages. */
    public function vocabulary(): JsonResponse
    {
        return response()->json(['data' => [
            'statuses' => ProductComplianceVocabulary::STATUSES,
            'not_recorded' => ProductComplianceVocabulary::NOT_RECORDED,
            'roles' => ProductComplianceVocabulary::ROLES,
            'research_states' => ProductComplianceVocabulary::RESEARCH_STATES,
            'record_kinds' => ProductComplianceVocabulary::RECORD_KINDS,
            'record_statuses' => ProductComplianceVocabulary::RECORD_STATUSES,
            'site_certificate_kinds' => ProductComplianceVocabulary::SITE_CERTIFICATE_KINDS,
            'label_elements' => ProductComplianceVocabulary::LABEL_ELEMENTS,
            'claim_verdicts' => ProductComplianceVocabulary::CLAIM_VERDICTS,
            'import_restriction_kinds' => ProductComplianceVocabulary::IMPORT_RESTRICTION_KINDS,
            'safety_documents' => ProductSafetyVocabulary::SAFETY_DOCUMENTS,
            'severities' => ProductSafetyVocabulary::SEVERITIES,
            'event_sources' => ProductSafetyVocabulary::EVENT_SOURCES,
            'event_transitions' => ProductSafetyVocabulary::EVENT_TRANSITIONS,
            'recall_kinds' => ProductSafetyVocabulary::RECALL_KINDS,
            'recall_transitions' => ProductSafetyVocabulary::RECALL_TRANSITIONS,
            'text_audiences' => ProductSafetyVocabulary::TEXT_AUDIENCES,
        ]]);
    }

    /** One page of products against the markets worth a column. */
    public function index(Request $request, ProductMarketMatrix $matrix, SoldAgainstFiles $trade): JsonResponse
    {
        $data = $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'on_file' => ['sometimes', 'boolean'],
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $asOf = self::asOf($data);
        $all = $matrix->markets($asOf);

        $within = isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null;
        $markets = ($within === null ? $all : $all->whereIn('id', $within)->values())->take(ProductMarketMatrix::MARKETS_SHOWN);

        $query = $matrix->products($request->string('search')->trim()->value(), $request->boolean('on_file'), $within);
        $page = ListQuery::apply($query, $request, self::SORTABLE, 'name', 'asc');
        $products = collect($page->items());
        $asked = isset($data['as_of']) ? $asOf : null;
        $squares = $matrix->squares($products, $markets, $asked);
        ['sales' => $sales, 'lines' => $sold] = $trade->of($products, $asked);

        return response()->json([
            'data' => $products->map(static fn (Product $product): array => [
                ...self::product($product),
                'markets' => $squares[(int) $product->id] ?? [],
                // Every country, whether or not it has a column. Null where it may not be said.
                'sold_without' => $sales['withheld'] !== null ? null
                    : array_values(array_filter($sold[(int) $product->id] ?? [], static fn (array $line): bool => $line['flag'] !== null)),
            ])->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'name', 'asc'),
                'as_of' => $asOf->toDateString(),
                'sales' => $sales,
                'markets' => $markets->map(static fn ($market): array => [
                    'id' => (int) $market->id,
                    'code' => $market->code,
                    'name' => $market->name,
                    'name_ar' => $market->name_ar,
                ])->values()->all(),
                // Said when columns were left out, so that a table of eight markets is not read as
                // all of them.
                'markets_total' => $within === null ? $all->count() : $all->whereIn('id', $within)->count(),
            ],
        ]);
    }

    /**
     * Where things stand across every file this reader can open, and what runs out soon.
     *
     * Counted from the files and not from the products: a product nobody has opened a file for is
     * counted once, as a product with no file, and adds nothing to any status.
     */
    public function summary(Request $request, ProductMarketMatrix $matrix): JsonResponse
    {
        $data = $request->validate(['as_of' => ['sometimes', 'date_format:Y-m-d'], 'jurisdiction_id' => ['sometimes', 'nullable', 'integer']]);
        $asOf = self::asOf($data);
        $within = isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null;
        $here = static fn ($query) => $query->when($within !== null, static fn ($q) => $q->whereIn('jurisdiction_id', $within));
        $statuses = array_fill_keys(ProductComplianceVocabulary::STATUSES, 0);
        $expiring = [];
        $until = $asOf->addDays(self::HORIZON_DAYS)->toDateString();

        $here(ProductComplianceProfile::query())
            ->with(['records', 'parties', 'safetyDocuments', 'siteCertificateCoverages', 'jurisdiction:id,name,name_ar', 'product:id,name,default_code', 'legalEntity'])
            ->orderBy('id')
            ->chunk(200, function ($files) use ($matrix, $data, $until, &$statuses, &$expiring): void {
                foreach ($files as $file) {
                    $day = self::asOf($data, $file->legalEntity);
                    $statuses[$matrix->statusOf($file, $day)]++;

                    foreach (ProductExpiry::of($file, $day) as $row) {
                        if ($row['on'] <= $until) {
                            $expiring[] = [
                                ...$row,
                                'file_id' => (int) $file->id,
                                'product_id' => (int) $file->product_id,
                                'product' => $file->product?->name,
                                'market' => $file->jurisdiction?->name,
                                'market_ar' => $file->jurisdiction?->name_ar,
                                'role' => $file->role,
                            ];
                        }
                    }
                }
            });

        usort($expiring, static fn (array $a, array $b): int => [$a['on'], $a['file_id']] <=> [$b['on'], $b['file_id']]);

        $products = $matrix->products()->count();
        $onFile = $here(ProductComplianceProfile::query())->distinct()->count('product_id');

        return response()->json(['data' => [
            'as_of' => $asOf->toDateString(),
            'products' => $products,
            'products_on_file' => $onFile,
            'files' => array_sum($statuses),
            'statuses' => $statuses,
            'expiring' => array_slice($expiring, 0, 20),
            'expiring_total' => count($expiring),
            'expiring_within_days' => self::HORIZON_DAYS,
            'open_recalls' => ProductRecall::query()->whereNull('settled_at')
                ->when($within !== null, static fn ($query) => $query->whereHas('markets', $here))->count(),
            'open_reports' => $here(ProductAdverseEvent::query())
                ->where('state', '<>', ProductSafetyVocabulary::EVENT_CLOSED)->count(),
        ]]);
    }

    /** One product: its files, what it is made of, what is claimed for it, and what went wrong. */
    public function show(Request $request, Product $product, ProductFileView $view, SoldAgainstFiles $trade): JsonResponse
    {
        $data = $request->validate(['as_of' => ['sometimes', 'date_format:Y-m-d']]);
        $reader = $request->user();
        $product->loadMissing(['brand:id,name']);

        // Asked of this row and not eager loaded: a category is found by its Odoo id within the
        // product's own account, and an eager load has no product to take the account from.
        $category = $product->category()->first();

        $files = ProductComplianceProfile::query()
            ->where('product_id', $product->id)
            ->with('legalEntity')
            ->orderBy('jurisdiction_id')
            ->orderBy('role')
            ->get();

        ['files' => $besideFiles] = $traded = $trade->beside($product, $files, isset($data['as_of']) ? self::asOf($data) : null);

        $formulations = ProductFormulation::query()
            ->where('product_id', $product->id)
            ->with(['ingredients', 'recorder:id,name', 'document:id'])
            ->orderByDesc('version')
            ->get();

        $verdicts = ProductClaimVerdict::query()
            ->whereIn('product_compliance_profile_id', $files->pluck('id')->all())
            ->where('state', 'approved')
            ->get()
            ->groupBy('product_claim_id');

        $claims = ProductClaim::query()->where('product_id', $product->id)->orderBy('id')->get();

        return response()->json([
            'data' => [
                ...self::product($product),
                'brand' => $product->brand?->name,
                // How the books group it. It says nothing about how a regulator classifies it, and
                // each file carries that beside its own source.
                'category' => $category?->complete_name ?? $category?->name,
                'files' => $files->map(fn (ProductComplianceProfile $file): array => [
                    ...$view->brief($file, self::asOf($data, $file->legalEntity), $reader),
                    'trade' => $besideFiles[(int) $file->id],
                ])->all(),
                'trade' => ['sales' => $traded['sales'], 'stock' => $traded['stock'], 'countries' => $traded['countries']],
                'formulations' => $formulations->map(static fn (ProductFormulation $row): array => [
                    ...ProductFileView::formulation($row),
                    'legal_entity_id' => (int) $row->legal_entity_id,
                    'recorded_by' => $row->recorder?->name,
                    // A formulation that was replaced stays readable, and says that it was.
                    'is_current' => $files->contains('product_formulation_id', $row->id)
                        || (int) $row->version === (int) $formulations->where('legal_entity_id', $row->legal_entity_id)->max('version'),
                ])->all(),
                'claims' => $claims->map(static fn (ProductClaim $claim): array => [
                    'id' => (int) $claim->id,
                    'legal_entity_id' => (int) $claim->legal_entity_id,
                    'text' => $claim->text,
                    'text_ar' => $claim->text_ar,
                    'retired_at' => $claim->retired_at?->toIso8601String(),
                    'markets' => $files->where('legal_entity_id', $claim->legal_entity_id)->values()->map(static fn ($file): array => [
                        'file_id' => (int) $file->id,
                        'jurisdiction_id' => (int) $file->jurisdiction_id,
                        'verdict' => ($verdicts->get($claim->id) ?? collect())
                            ->firstWhere('product_compliance_profile_id', $file->id)?->verdict
                                ?? ProductComplianceVocabulary::CLAIM_NOT_RESEARCHED,
                    ])->all(),
                ])->all(),
                'adverse_events' => ProductAdverseEvent::query()->where('product_id', $product->id)
                    ->orderByDesc('reported_on')->orderByDesc('id')->limit(20)->get()
                    ->map(LegalProductSafetyController::summary(...))->all(),
                'recalls' => ProductRecall::query()->where('product_id', $product->id)
                    ->with(['markets.jurisdiction:id,name,name_ar', 'batches'])
                    ->orderByDesc('id')->limit(20)->get()
                    ->map(LegalProductRecallController::summary(...))->all(),
            ],
            'meta' => ['as_of' => self::asOf($data)->toDateString()],
        ]);
    }

    public function batches(Product $product): JsonResponse
    {
        $view = BatchView::of($product);

        return response()->json(['data' => [
            ...$view,
            'state_text' => __(self::CATALOGUE.'.batches.'.$view['state'], [], 'en'),
            'state_text_ar' => __(self::CATALOGUE.'.batches.'.$view['state'], [], 'ar'),
            'history' => [
                ...$view['history'],
                'text' => __(self::CATALOGUE.'.batches.'.$view['history']['reason'], [], 'en'),
                'text_ar' => __(self::CATALOGUE.'.batches.'.$view['history']['reason'], [], 'ar'),
            ],
        ]]);
    }

    /** Record what a product is made of now. The version before it stays as it was. */
    public function storeFormulation(Request $request, Product $product, ProductFiles $files, ProductComposition $composition): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer'],
            'company_id' => ['required', 'integer'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'ingredients' => ['required', 'array', 'min:1', 'max:200'],
            'ingredients.*.name' => ['required', 'string', 'max:200'],
            'ingredients.*.identifier' => ['sometimes', 'nullable', 'string', 'max:64'],
            'ingredients.*.purpose' => ['sometimes', 'nullable', 'string', 'max:120'],
            // A string, because 0.1 as a number is already not a tenth.
            'ingredients.*.percentage' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,6})?$/'],
        ]);

        $entity = LegalEntity::query()->find((int) $data['legal_entity_id']);

        if ($entity === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$owned, $problems] = $files->productOf($entity, (int) $data['company_id'], (int) $product->id);

        if ($owned === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        [$formulation, $problems] = $composition->formulate($entity, (int) $data['company_id'], $owned, $data, $request->user());

        if ($formulation === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json(['data' => ProductFileView::formulation($formulation->load(['ingredients', 'document:id']))], 201);
    }

    public function storeClaim(Request $request, Product $product, ProductFiles $files, ProductClaims $claims): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer'],
            'company_id' => ['required', 'integer'],
            // A pack sold in one market often carries its claims in one language only.
            'text' => ['required_without:text_ar', 'nullable', 'string', 'max:2000'],
            'text_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $entity = LegalEntity::query()->find((int) $data['legal_entity_id']);

        if ($entity === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$owned, $problems] = $files->productOf($entity, (int) $data['company_id'], (int) $product->id);

        if ($owned === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        [$claim, $problems] = $claims->record($entity, (int) $data['company_id'], $owned, $data, $request->user());

        if ($claim === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json(['data' => [
            'id' => (int) $claim->id, 'text' => $claim->text, 'text_ar' => $claim->text_ar,
        ]], 201);
    }

    public function retireClaim(Request $request, ProductClaim $claim, ProductClaims $claims): JsonResponse
    {
        $claims->retire($claim, $request->user());

        return response()->json(['data' => [
            'id' => (int) $claim->id, 'retired_at' => $claim->retired_at?->toIso8601String(),
        ]]);
    }

    /**
     * A product as the mirror has it, and as little of it as a file needs to be recognised by.
     *
     * No price: what it sells for has its own screen and its own permission.
     *
     * @return array<string, mixed>
     */
    public static function product(Product $product): array
    {
        return [
            'id' => (int) $product->id,
            'name' => $product->name,
            'reference' => $product->default_code,
            'barcode' => $product->barcode,
            'company_id' => $product->company_id === null ? null : (int) $product->company_id,
            'odoo_connection_id' => (int) $product->odoo_connection_id,
        ];
    }

    /**
     * The day asked about, or today where the entity is. An answer about several of them keeps the
     * business's own.
     *
     * @param  array<string, mixed>  $data
     */
    public static function asOf(array $data, ?LegalEntity $entity = null): CarbonImmutable
    {
        return match (true) {
            isset($data['as_of']) => CarbonImmutable::parse((string) $data['as_of'])->startOfDay(),
            $entity !== null => (new EntityClock)->date($entity),
            default => CarbonImmutable::parse(BusinessTime::today()->toDateString()),
        };
    }
}
