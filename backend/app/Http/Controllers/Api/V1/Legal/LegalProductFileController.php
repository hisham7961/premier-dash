<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Products\ProductClaims;
use App\Domain\Legal\Products\ProductClasses;
use App\Domain\Legal\Products\ProductComposition;
use App\Domain\Legal\Products\ProductFiles;
use App\Domain\Legal\Products\ProductFileView;
use App\Domain\Legal\Products\ProductSafety;
use App\Domain\Legal\Products\ProductSupplyChain;
use App\Domain\Legal\Products\SoldAgainstFiles;
use App\Domain\Legal\Work\TaskTrail;
use App\Http\Controllers\Api\V1\Legal\Concerns\GivesWork;
use App\Http\Controllers\Controller;
use App\Http\Support\ProductCaseView;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductClaim;
use App\Models\ProductClaimVerdict;
use App\Models\ProductClassification;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductMarketParty;
use App\Models\ProductSiteCertificate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One product's file in one market: what is held, what is missing and what each answer rests on.
 *
 * Every write answers with the whole file as it now stands, because one paper can change the
 * status, a requirement and what runs out next, and a client that patched its own copy would show
 * a status nobody computed.
 */
final class LegalProductFileController extends Controller
{
    use GivesWork;

    private const CATALOGUE = 'legal_products';

    public function __construct(private readonly ProductFileView $view, private readonly SoldAgainstFiles $trade, private readonly EntityClock $clock) {}

    /** Open a file, or answer with the one already open for this product, market and role. */
    public function store(Request $request, Product $product, ProductFiles $files): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer'],
            'company_id' => ['required', 'integer'],
            'jurisdiction_id' => ['required', 'integer'],
            'role' => ['required', 'string', 'max:32'],
        ]);

        $entity = LegalEntity::query()->find((int) $data['legal_entity_id']);

        if ($entity === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$profile, $problems] = $files->open($entity, [...$data, 'product_id' => (int) $product->id], $request->user());

        if ($profile === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json([
            'data' => $this->whole($profile, $request->user()),
            'meta' => ['already_open' => ! $profile->wasRecentlyCreated],
        ], 201);
    }

    public function show(Request $request, ProductComplianceProfile $profile): JsonResponse
    {
        $data = $request->validate(['as_of' => ['sometimes', 'date_format:Y-m-d']]);
        $asOf = LegalProductController::asOf($data, $profile->loadMissing('legalEntity')->legalEntity);

        return response()->json([
            'data' => $this->whole($profile, $request->user(), isset($data['as_of']) ? $asOf : null),
            'meta' => ['as_of' => $asOf->toDateString()],
        ]);
    }

    /** What was found out about the market, and how its regulator classifies the product. */
    public function update(Request $request, ProductComplianceProfile $profile, ProductFiles $files): JsonResponse
    {
        $data = $request->validate([
            'research_state' => ['sometimes', 'string', 'max:32'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'notes_ar' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'classification_scheme' => ['sometimes', 'nullable', 'string', 'max:96'],
            'classification_code' => ['sometimes', 'nullable', 'string', 'max:96'],
            'classification_source_version_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        [$row, $problems] = $files->research($profile, $data, $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->file($profile, $request);
    }

    /** How the market classes the product under one scheme, and since when. A wrong one is replaced and stays. */
    public function storeClass(Request $request, ProductComplianceProfile $profile, ProductClasses $classes): JsonResponse
    {
        [$class, $problems] = $classes->record($profile, $request->validate([
            'scheme' => ['required', 'string', 'max:96'],
            'code' => ['required', 'string', 'max:96'],
            'source_version_id' => ['sometimes', 'nullable', 'integer'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'replaces' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        return $class === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    /** Say when a product stopped being classed that way, or take back a class that never was one. */
    public function endClass(Request $request, ProductComplianceProfile $profile, ProductClassification $class, ProductClasses $classes): JsonResponse
    {
        abort_unless((int) $class->product_compliance_profile_id === (int) $profile->id, 404);

        $data = $request->validate([
            'effective_to' => ['required_without:taken_back_because', 'date_format:Y-m-d'],
            'taken_back_because' => ['prohibits:effective_to', 'string', 'max:2000'],
        ]);

        [$row, $problems] = isset($data['effective_to'])
            ? $classes->end($class, (string) $data['effective_to'], $request->user())
            : $classes->takeBack($class, (string) $data['taken_back_because'], $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->file($profile, $request);
    }

    /** Give somebody something the file asks for. It appears on the same task board as everything else. */
    public function storeTask(Request $request, ProductComplianceProfile $profile, ProductFiles $files, TaskTrail $trail): JsonResponse
    {
        [$data, $to] = self::workFrom($request);
        [$task, $problems] = $files->assign($profile, $data, $to, $request->user());

        if ($task === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        $trail->opened($task, $request->user(), ['product_compliance_profile_id' => (int) $profile->id]);

        return response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    public function storeDocument(Request $request, ProductComplianceProfile $profile, ProductFiles $files): JsonResponse
    {
        [$record, $problems] = $files->record($profile, $request->validate([
            ...self::documentRules(),
            'kind' => ['required', 'string', 'max:32'],
            'status' => ['required', 'string', 'max:32'],
        ]), $request->user());

        return $record === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    public function updateDocument(Request $request, ProductComplianceProfile $profile, ProductComplianceRecord $record, ProductFiles $files): JsonResponse
    {
        abort_unless((int) $record->product_compliance_profile_id === (int) $profile->id, 404);

        [$row, $problems] = $files->revise($profile, $record, $request->validate(self::documentRules()), $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->file($profile, $request);
    }

    public function storeParty(Request $request, ProductComplianceProfile $profile, ProductSupplyChain $chain): JsonResponse
    {
        [$held, $problems] = $chain->assign($profile, $request->validate([
            'product_party_id' => ['required', 'integer'],
            'role' => ['required', 'string', 'max:32'],
            'product_site_id' => ['sometimes', 'nullable', 'integer'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        return $held === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    /** Say when a party stopped holding a role here. The row stays, with its dates. */
    public function endParty(Request $request, ProductComplianceProfile $profile, ProductMarketParty $held, ProductSupplyChain $chain): JsonResponse
    {
        abort_unless((int) $held->product_compliance_profile_id === (int) $profile->id, 404);

        $data = $request->validate(['effective_to' => ['required', 'date_format:Y-m-d']]);

        [$row, $problems] = $chain->end($held, CarbonImmutable::parse((string) $data['effective_to']), $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->file($profile, $request);
    }

    /** Record that a site certificate's scope reaches this product in this market. */
    public function coverWithCertificate(Request $request, ProductComplianceProfile $profile, ProductSupplyChain $chain): JsonResponse
    {
        $data = $request->validate([
            'product_site_certificate_id' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $certificate = ProductSiteCertificate::query()->find((int) $data['product_site_certificate_id']);

        if ($certificate === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$coverage, $problems] = $chain->cover($profile, $certificate, $data['note'] ?? null, $request->user());

        return $coverage === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    public function storeLabel(Request $request, ProductComplianceProfile $profile, ProductComposition $composition): JsonResponse
    {
        [$label, $problems] = $composition->label($profile, $request->validate([
            'version' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'language' => ['required', 'string', 'size:2'],
            'elements' => ['sometimes', 'array', 'max:40'],
            'elements.*' => ['string', 'max:64'],
            'text' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'product_formulation_id' => ['sometimes', 'nullable', 'integer'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        return $label === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    public function storeSafetyDocument(Request $request, ProductComplianceProfile $profile, ProductSafety $safety): JsonResponse
    {
        [$document, $problems] = $safety->recordDocument($profile, $request->validate([
            'kind' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'reviewed_by' => ['required', 'string', 'max:160'],
            'reviewed_on' => ['required', 'date_format:Y-m-d'],
            'review_due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        return $document === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    public function storeRestriction(Request $request, ProductComplianceProfile $profile, ProductSafety $safety): JsonResponse
    {
        [$restriction, $problems] = $safety->restrictImport($profile, $request->validate([
            'kind' => ['required', 'string', 'max:32'],
            'legal_rule_version_id' => ['required', 'integer'],
            'summary' => ['required_without:summary_ar', 'nullable', 'string', 'max:500'],
            'summary_ar' => ['sometimes', 'nullable', 'string', 'max:500'],
            'quota_quantity' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,6})?$/'],
            'quota_unit' => ['sometimes', 'nullable', 'string', 'max:48'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]), $request->user());

        return $restriction === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    /** Put forward what this market makes of a claim. It decides nothing until it is approved. */
    public function storeVerdict(Request $request, ProductComplianceProfile $profile, ProductClaim $claim, ProductClaims $claims): JsonResponse
    {
        [$verdict, $problems] = $claims->propose($profile, $claim, $request->validate([
            'verdict' => ['required', 'string', 'max:32'],
            'legal_rule_version_id' => ['required', 'integer'],
            'reasoning' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
        ]), $request->user());

        return $verdict === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->fresh($profile, $request)], 201);
    }

    public function requestVerdictDecision(Request $request, ProductComplianceProfile $profile, ProductClaimVerdict $verdict, ProductClaims $claims): JsonResponse
    {
        abort_unless((int) $verdict->product_compliance_profile_id === (int) $profile->id, 404);

        [$approval, $problems] = $claims->requestDecision($verdict, $request->user());

        return $approval === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => ['approval_id' => (int) $approval->id]], 202);
    }

    public function approveVerdict(Request $request, ProductComplianceProfile $profile, ProductClaimVerdict $verdict, ProductClaims $claims): JsonResponse
    {
        abort_unless((int) $verdict->product_compliance_profile_id === (int) $profile->id, 404);

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$row, $problems] = $claims->approve($verdict, $request->user(), (int) $data['approval_id']);

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->file($profile, $request);
    }

    public function rejectVerdict(Request $request, ProductComplianceProfile $profile, ProductClaimVerdict $verdict, ProductClaims $claims): JsonResponse
    {
        abort_unless((int) $verdict->product_compliance_profile_id === (int) $profile->id, 404);

        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);

        [$row, $problems] = $claims->reject($verdict, $request->user(), (string) $data['note']);

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->file($profile, $request);
    }

    private function file(ProductComplianceProfile $profile, Request $request): JsonResponse
    {
        return response()->json(['data' => $this->fresh($profile, $request)]);
    }

    /** @return array<string, mixed> */
    private function fresh(ProductComplianceProfile $profile, Request $request): array
    {
        return $this->whole($profile->fresh() ?? $profile, $request->user());
    }

    /**
     * Everything on file, what is sold and in stock where the file holds, and who has what to do about it.
     * A country that has no file is said on the product's own page.
     *
     * @param  ?CarbonImmutable  $on  the day somebody asked about. Without one it is today where the entity is.
     * @return array<string, mixed>
     */
    private function whole(ProductComplianceProfile $file, User $reader, ?CarbonImmutable $on = null): array
    {
        $file->loadMissing(['product', 'legalEntity']);
        $product = $file->product;
        $traded = $product === null ? null : $this->trade->beside($product, $file->newCollection([$file]), $on);

        return [
            ...$this->view->full($file, $on ?? $this->clock->date($file->legalEntity), $reader),
            'product' => $product === null ? null : LegalProductController::product($product),
            'trade' => $traded === null ? null : [...$traded['files'][(int) $file->id], 'sales' => $traded['sales'], 'stock_withheld' => $traded['stock']['withheld']],
            'tasks' => ProductCaseView::work($file, $reader),
        ];
    }

    /** @return array<string, list<string>> */
    private static function documentRules(): array
    {
        return [
            'kind' => ['sometimes', 'string', 'max:32'],
            'status' => ['sometimes', 'string', 'max:32'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'number' => ['sometimes', 'nullable', 'string', 'max:96'],
            'holder_name' => ['sometimes', 'nullable', 'string', 'max:200', 'not_in:'.DocumentDisclosure::MASK],
            'standard_reference' => ['sometimes', 'nullable', 'string', 'max:96'],
            'submitted_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'decided_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'granted_for_formulation_id' => ['sometimes', 'nullable', 'integer'],
            'granted_for_label_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'document_reference' => ['sometimes', 'nullable', 'string', 'max:200'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }
}
