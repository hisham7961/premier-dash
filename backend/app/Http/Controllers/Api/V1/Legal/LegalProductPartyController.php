<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Products\ProductFileView;
use App\Domain\Legal\Products\ProductSupplyChain;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\ProductParty;
use App\Models\ProductSite;
use App\Models\ProductSiteCertificate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Who makes, imports and represents products, where they make them, and what those places hold.
 *
 * One row per party, however many roles it has across products and markets. A reader without the
 * permission over party names gets the row, its country and its certificates, with the name
 * withheld, and cannot search by the name either.
 */
final class LegalProductPartyController extends Controller
{
    private const CATALOGUE = 'legal_products';

    private const SORTABLE = ['recorded' => 'id', 'country' => 'country_code'];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'legal_entity_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'string', 'max:120'],
        ]);

        $shown = ProductFileView::showsParties($request->user());
        $searching = $request->filled('search');

        $query = ProductParty::query()
            ->with(['sites.certificates.document.'.LegalDocument::FILED_UNDER, 'legalEntity'])
            ->when($request->filled('legal_entity_id'), fn ($query) => $query->where('legal_entity_id', $request->integer('legal_entity_id')))
            // A search that matched a withheld name would hand the name over one letter at a time.
            ->when($searching && $shown, fn ($query) => $query->where(
                'name', 'ilike', '%'.addcslashes($request->string('search')->trim()->value(), '%_\\').'%',
            ));

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'recorded', 'desc');

        return response()->json([
            'data' => collect($page->items())->map(fn (ProductParty $party): array => self::present($party, $request->user()))->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'recorded', 'desc'),
                'names_withheld' => ! $shown,
                'search_ignored' => $searching && ! $shown,
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity, ProductSupplyChain $chain): JsonResponse
    {
        [$party, $problems] = $chain->recordParty($entity, $request->validate([
            'company_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:200', 'not_in:'.DocumentDisclosure::MASK],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'registration_number' => ['sometimes', 'nullable', 'string', 'max:96'],
            'partner_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        if ($party === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json([
            'data' => self::present($party->load('sites.certificates.document.'.LegalDocument::FILED_UNDER), $request->user()),
            'meta' => ['already_recorded' => ! $party->wasRecentlyCreated],
        ], 201);
    }

    public function storeSite(Request $request, ProductParty $party, ProductSupplyChain $chain): JsonResponse
    {
        $entity = LegalEntity::query()->findOrFail($party->legal_entity_id);

        [$site, $problems] = $chain->recordSite($entity, $party, $request->validate([
            'name' => ['required', 'string', 'max:200', 'not_in:'.DocumentDisclosure::MASK],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'address' => ['sometimes', 'nullable', 'string', 'max:400'],
            'legal_entity_establishment_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        if ($site === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json(['data' => self::present($party->load('sites.certificates.document.'.LegalDocument::FILED_UNDER), $request->user())], 201);
    }

    public function storeCertificate(Request $request, ProductSite $site, ProductSupplyChain $chain): JsonResponse
    {
        [$certificate, $problems] = $chain->recordCertificate($site, $request->validate([
            'kind' => ['required', 'string', 'max:32'],
            'standard_reference' => ['required', 'string', 'max:96'],
            'number' => ['required', 'string', 'max:96'],
            'issued_by' => ['required', 'string', 'max:200'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'scope' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'issued_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        if ($certificate === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json(['data' => ProductFileView::certificate(
            $certificate->load('document'), self::today((int) $site->legal_entity_id), DocumentDisclosure::visibleTo($request->user()),
        )], 201);
    }

    /** Record that whoever issued a certificate has taken it back. */
    public function withdrawCertificate(Request $request, ProductSiteCertificate $certificate, ProductSupplyChain $chain): JsonResponse
    {
        $data = $request->validate(['withdrawn_on' => ['required', 'date_format:Y-m-d']]);

        [$row, $problems] = $chain->withdrawCertificate($certificate, CarbonImmutable::parse((string) $data['withdrawn_on']), $request->user());

        if ($row === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json(['data' => ProductFileView::certificate(
            $row->load('document'), self::today((int) $row->legal_entity_id), DocumentDisclosure::visibleTo($request->user()),
        )]);
    }

    /** The day it is for whoever keeps the certificate, which is the day it is in force on or not. */
    private static function today(int $entityId): CarbonImmutable
    {
        return (new EntityClock)->date(LegalEntity::query()->findOrFail($entityId));
    }

    /** @return array<string, mixed> */
    private static function present(ProductParty $party, User $reader): array
    {
        $shown = ProductFileView::showsParties($reader);
        $documents = DocumentDisclosure::visibleTo($reader);
        $today = (new EntityClock)->date($party->loadMissing('legalEntity')->legalEntity);

        return [
            ...ProductFileView::party($party, $shown),
            'legal_entity_id' => (int) $party->legal_entity_id,
            'company_id' => (int) $party->company_id,
            'sites' => $party->sites->map(static fn (ProductSite $site): array => [
                ...ProductFileView::site($site, $shown),
                'certificates' => $site->certificates
                    ->map(static fn (ProductSiteCertificate $row): array => ProductFileView::certificate($row, $today, $documents))
                    ->all(),
            ])->all(),
        ];
    }
}
