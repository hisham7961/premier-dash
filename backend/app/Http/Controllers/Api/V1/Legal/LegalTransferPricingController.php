<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\OpenApprovals;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Workpapers;
use App\Domain\Legal\CrossBorder\WorkpaperView;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Reporting\TransferPricingView;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\TransferPricingWorkpaper;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The workpapers that say why a price between related parties is one a stranger would have paid.
 */
final class LegalTransferPricingController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    public function __construct(private readonly Workpapers $workpapers, private readonly WorkpaperView $view) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'party' => ['sometimes', 'nullable', 'integer'],
            'category' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::WORKPAPER_CATEGORIES)],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $rows = TransferPricingWorkpaper::query()->where('legal_entity_id', $entity->id)
            ->with(['party', 'arrangement'])
            ->when(($data['party'] ?? null) !== null, static fn ($q) => $q->where('related_party_id', (int) $data['party']))
            ->when(($data['category'] ?? null) !== null, static fn ($q) => $q->where('category', $data['category']))
            // A paper about any part of the period asked for.
            ->when(isset($data['from']), static fn ($q) => $q->whereDate('period_to', '>=', $data['from']))
            ->when(isset($data['to']), static fn ($q) => $q->whereDate('period_from', '<=', $data['to']))
            ->orderByDesc('period_to')->orderBy('category')->orderByDesc('version')->get();

        return response()->json([
            'data' => $this->view->many($rows, $request->user()),
            'meta' => [
                'categories' => CrossBorderVocabulary::WORKPAPER_CATEGORIES,
                'methods' => CrossBorderVocabulary::PRICING_METHODS,
                'names_withheld' => ! $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
                ...self::note(),
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, TransferPricingWorkpaper $workpaper): JsonResponse
    {
        return self::isOf($entity, $workpaper) ? $this->shown($request, $entity, $workpaper) : Refusal::notFound(self::CATALOGUE);
    }

    /** Draw one up for a period: on an agreement, or on what the two sides bought and sold. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'related_party_id' => ['required_without:intercompany_arrangement_id', 'nullable', 'integer'],
            'intercompany_arrangement_id' => ['sometimes', 'nullable', 'integer'],
            'category' => ['required_without:intercompany_arrangement_id', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::WORKPAPER_CATEGORIES)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            ...self::argument(),
        ]);

        [$row, $problems] = $this->workpapers->draft($entity, $data, $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->shown($request, $entity, $row, 201);
    }

    /** Change a draft. The books and the rules are read again each time it is saved. */
    public function update(Request $request, LegalEntity $entity, TransferPricingWorkpaper $workpaper): JsonResponse
    {
        $data = $request->validate(self::argument());

        if (! self::isOf($entity, $workpaper)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $this->workpapers->revise($entity, $workpaper, $data, $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->shown($request, $entity, $row);
    }

    public function requestApproval(Request $request, LegalEntity $entity, TransferPricingWorkpaper $workpaper): JsonResponse
    {
        if (! self::isOf($entity, $workpaper)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$approval, $problems] = $this->workpapers->requestApproval($entity, $workpaper, $request->user());

        return $approval === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => ['approval_id' => (int) $approval->id, 'payload_digest' => $approval->payload_digest]], 202);
    }

    public function approve(Request $request, LegalEntity $entity, TransferPricingWorkpaper $workpaper): JsonResponse
    {
        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        if (! self::isOf($entity, $workpaper)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $this->workpapers->approve($entity, $workpaper, (int) $data['approval_id'], $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->shown($request, $entity, $row);
    }

    /** The paper as a file, holding what this reader was shown and nothing more. */
    public function export(Request $request, LegalEntity $entity, TransferPricingWorkpaper $workpaper, TransferPricingView $view, ReportRunner $runner): JsonResponse
    {
        $data = $request->validate(['format' => ['required', 'string', 'in:csv,xlsx,pdf']]);

        if (! self::isOf($entity, $workpaper)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        if ($data['format'] === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([
                'error' => 'pdf_unavailable',
                // @redaction-exempt: a fixed sentence about what this server cannot do.
                'message' => (new MissingPdfBrowser)->getMessage(),
                'formats' => ['csv', 'xlsx'],
            ], 503);
        }

        $reader = $request->user();
        $restsOn = $this->view->restsOn($entity, $workpaper, $reader);

        // The download asks this of every file that covers several companies, so it is said before one is made.
        if (count($restsOn['companies']) > 1 && ! $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED)) {
            return Refusal::because(['a_file_of_several_companies_needs_combined_reporting'], self::CATALOGUE);
        }

        $paper = json_decode((string) json_encode($this->view->one($entity, $workpaper->load(['party', 'arrangement']), $reader)), true);
        $now = CarbonImmutable::now(BusinessTime::zone());

        $export = $runner->runView(
            $reader,
            $data['format'],
            [
                'view' => 'transfer_pricing_workpaper',
                'workpaper' => (int) $workpaper->id,
                'version' => (int) $workpaper->version,
                'legal_entity_id' => (int) $entity->id,
                ...$restsOn,
            ],
            ['locale' => app()->getLocale(), 'period' => ReportMeta::period($paper['period_from'], $paper['period_to'], app()->getLocale()), 'generated' => $now->format('Y-m-d H:i'), 'synced' => null],
            static fn (string $locale): array => $view->build($paper, $locale === 'ar' ? ($entity->name_ar ?? $entity->name) : $entity->name, $locale),
        );

        return response()->json(['data' => [
            'id' => $export->id,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            'file_size' => $export->file_size,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === 'completed' ? url('/api/v1/exports/download/'.$export->download_token) : null,
        ]], 201);
    }

    /** @return array<string, mixed> */
    private static function argument(): array
    {
        $decimal = ['sometimes', 'nullable', 'numeric', 'decimal:0,6', 'between:-999999999999999,999999999999999'];

        return [
            'method' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::PRICING_METHODS)],
            'method_reason' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'tested_party' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::EVIDENCE_SIDES)],
            'benchmark_source' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'benchmark_document_id' => ['sometimes', 'nullable', 'integer'],
            'range_unit' => ['sometimes', 'nullable', 'string', 'max:16'],
            'range_low' => $decimal,
            'range_high' => $decimal,
            'tested_result' => $decimal,
            'conclusion' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }

    private static function isOf(LegalEntity $entity, TransferPricingWorkpaper $row): bool
    {
        return (int) $row->legal_entity_id === (int) $entity->id;
    }

    /** @return array{note: string, note_ar: string} */
    private static function note(): array
    {
        return [
            'note' => (string) __(self::CATALOGUE.'.notes.a_paper_changes_no_figure', locale: 'en'),
            'note_ar' => (string) __(self::CATALOGUE.'.notes.a_paper_changes_no_figure', locale: 'ar'),
        ];
    }

    private function shown(Request $request, LegalEntity $entity, TransferPricingWorkpaper $row, int $status = 200): JsonResponse
    {
        $open = OpenApprovals::for(TransferPricingWorkpaper::class, (int) $row->id);

        return response()->json([
            'data' => [...$this->view->one($entity, $row->load(['party', 'arrangement']), $request->user()), 'approval_id' => $open['id'] ?? $row->approval_id, 'approval' => $open],
            'meta' => self::note(),
        ], $status);
    }
}
