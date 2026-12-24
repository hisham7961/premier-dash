<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Reports\ComplianceReports;
use App\Domain\Legal\Modules\Reports\ReportColumn;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Http\Support\NamedEntities;
use App\Models\ComplianceReportDefinition;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Providers\Legal\ComplianceReportFiles;
use App\Providers\Legal\EvidencePackages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A compliance report on the screen, under a name, and as a file.
 *
 * All three ask {@see ComplianceReports} the same question with the same columns, so the file is
 * what the reader was looking at. It leaves through the one export path, with its row, its token
 * and its audit entry.
 *
 * An address that names an entity answers about that one. Several are asked about at an address of
 * their own, by naming each in `entities`, which costs the permission to read figures combined.
 */
class ComplianceReportController extends Controller
{
    use AnswersForCompliance;

    private const PER_PAGE = 50;

    public function __construct(
        private readonly ComplianceReports $reports,
        private readonly ComplianceReportFiles $files,
        private readonly LegalEntityContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /** The questions that can be asked, and the reports somebody saved. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $reader = $this->reader($request);
        $mayCombine = $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED);
        $lacks = EvidencePackages::whatIsMissing($reader);
        // An adviser is offered the reports that were given to them, and is not told what else can be asked.
        $given = $reader->isFromOutside() ? app(AdviserAssignments::class)->registers($reader) : null;
        $isGiven = static fn (string $dataset): bool => $given === null || in_array(AdviserAssignments::REPORT.$dataset, $given, true);

        return response()->json([
            'data' => [
                'reports' => array_map(
                    static fn (array $report): array => [...$report, 'statuses' => self::choices($report['statuses'])],
                    array_values(array_filter($this->reports->describe(), static fn (array $report): bool => $isGiven((string) $report['key']))),
                ),
                'saved' => ComplianceReportDefinition::query()->where('legal_entity_id', $entity->id)
                    ->with('creator:id,name')->orderBy('name')->get()
                    // Its name was typed for the people here, and may be that of the other entity.
                    ->reject(static fn (ComplianceReportDefinition $saved): bool => ! $isGiven((string) $saved->dataset) || ($reader->isFromOutside() && isset($saved->filters['entities'])))
                    ->map(fn (ComplianceReportDefinition $saved): array => $this->saved($saved, $mayCombine))->values()->all(),
            ],
            'meta' => [
                'formats' => ReportWriter::browser() === null ? ['csv', 'xlsx'] : ['csv', 'xlsx', 'pdf'],
                'documents' => self::choices(ComplianceReports::documentLabels()),
                // For whoever may read several together.
                'entities' => $mayCombine ? $this->reports->others($entity) : [],
                // It holds what every register rests on, and no engagement opens it.
                'may_package' => $lacks === null && ! $reader->isFromOutside(),
                'package_needs' => MissingPermission::field($lacks, $reader),
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, string $dataset): JsonResponse
    {
        return $this->answer($request, [$entity], $dataset);
    }

    /** The same report about every entity named in `entities`, each line saying whose it is. */
    public function across(Request $request, string $dataset): JsonResponse
    {
        return $this->answer($request, $this->named($request), $dataset);
    }

    /** @param  list<LegalEntity>  $entities  None where one that was named is not found. */
    private function answer(Request $request, array $entities, string $dataset): JsonResponse
    {
        abort_unless(ComplianceReports::exists($dataset), 404);
        $data = $request->validate([
            ...self::question(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);
        $reader = $this->reader($request);

        if (($problems = [...self::notFound($entities), ...ComplianceReports::problemsWith($dataset, $data)]) !== []) {
            return $this->refused($problems);
        }

        $columns = $this->reports->chosen($dataset, $data['columns'] ?? [], $reader, $entities);
        $answer = $this->reports->rows($entities, $dataset, $data, $reader);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['per_page'] ?? self::PER_PAGE);

        return response()->json([
            'data' => [
                'dataset' => $dataset,
                'columns' => array_map(static fn (ReportColumn $column): array => $column->toArray(), $columns),
                'rows' => array_map(static fn (object $row): array => array_map(
                    static fn (ReportColumn $column): mixed => $column->cell($row), $columns,
                ), array_slice($answer['rows'], ($page - 1) * $size, $size)),
            ],
            'meta' => [
                ...ComplianceReportFiles::about($entities),
                'total' => count($answer['rows']),
                'page' => $page,
                'per_page' => $size,
                'pages' => max(1, (int) ceil(count($answer['rows']) / $size)),
                // Lines of a module this reader may not open: how many, and nothing about them.
                'withheld' => $answer['withheld'],
                // Lines a period cannot place, because nobody recorded the day it goes by.
                'undated' => $answer['undated'],
            ],
        ]);
    }

    /** Keep a report under a name. A name already used is that report, asked differently from now on. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'dataset' => ['required', 'string', Rule::in(array_column($this->reports->describe(), 'key'))],
            ...self::question(),
        ]);

        // Kept under this entity's name, and about the others too where they were named.
        $entities = $request->has('entities') ? $this->named($request) : [$entity];

        $columns = array_map(
            static fn (ReportColumn $column): string => $column->key,
            $this->reports->chosen($data['dataset'], $data['columns'] ?? [], $this->reader($request)),
        );

        $problems = [
            ...self::notFound($entities),
            ...($columns === [] ? ['required:columns'] : []),
            ...ComplianceReports::problemsWith($data['dataset'], $data),
        ];

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $saved = ComplianceReportDefinition::query()->updateOrCreate(
            ['legal_entity_id' => $entity->id, 'name' => trim($data['name'])],
            [
                'dataset' => $data['dataset'],
                'columns' => $columns,
                'filters' => [...self::narrowed($data), ...(count($entities) > 1 ? ['entities' => ComplianceReportFiles::ids($entities)] : [])],
                'created_by' => $this->reader($request)->id,
            ],
        );

        $this->audit->log('legal.compliance_report.saved', $saved, [], ['legal_entity_id' => (int) $entity->id, 'dataset' => $data['dataset']], $this->reader($request));

        return response()->json(['data' => $this->saved($saved->load('creator:id,name'), true)], 201);
    }

    public function destroy(Request $request, LegalEntity $entity, ComplianceReportDefinition $report): JsonResponse
    {
        $this->sameEntity($entity, $report);
        $this->audit->log('legal.compliance_report.removed', $report, [], ['legal_entity_id' => (int) $entity->id], $this->reader($request));
        $report->delete();

        return response()->json(['data' => ['id' => (int) $report->id, 'removed' => true]]);
    }

    /** The report as a file: the columns on the screen, every row of it. */
    public function export(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->write($request, [$entity]);
    }

    public function exportAcross(Request $request): JsonResponse
    {
        return $this->write($request, $this->named($request));
    }

    /** Everything the registers of one entity rest on, as one package, for whoever may see all of it. */
    public function package(Request $request, LegalEntity $entity, EvidencePackages $packages): JsonResponse
    {
        $reader = $this->reader($request);

        if (($lacks = EvidencePackages::whatIsMissing($reader)) !== null) {
            throw MissingPermission::of($lacks, $reader, 'legal.evidence_package_not_permitted');
        }

        return self::exported($packages->takesLong($entity)
            ? $packages->later($entity, $reader, app()->getLocale())
            : $packages->make($entity, $reader, app()->getLocale()));
    }

    /**
     * @param  list<LegalEntity>  $entities  None where one that was named is not found.
     * @return JsonResponse A refusal, the file that was written, or the row it will be written into.
     */
    private function write(Request $request, array $entities): JsonResponse
    {
        $data = $request->validate([
            'dataset' => ['required', 'string', Rule::in(array_column($this->reports->describe(), 'key'))],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'pdf'])],
            ...self::question(),
        ]);

        if ($data['format'] === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $reader = $this->reader($request);
        $columns = $this->reports->chosen($data['dataset'], $data['columns'] ?? [], $reader, $entities);

        $problems = [
            ...self::notFound($entities),
            ...($columns === [] ? ['required:columns'] : []),
            ...ComplianceReports::problemsWith($data['dataset'], $data),
        ];

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $asked = [$entities, $data['dataset'], $data['format'], array_map(static fn (ReportColumn $column): string => $column->key, $columns), self::narrowed($data), $reader, app()->getLocale()];

        if ($this->files->takesLong($entities, $data['dataset'], $data)) {
            return self::exported($this->files->later(...$asked));
        }

        $made = $this->files->make(...$asked);

        return self::exported($made['export'], ['rows' => $made['rows'], 'withheld' => $made['withheld']]);
    }

    /** @return list<LegalEntity> */
    private function named(Request $request): array
    {
        $ids = NamedEntities::ids($request);

        if (count($ids) > 1 && ! $this->reader($request)->hasPermission(Permissions::REPORTS_VIEW_COMBINED)) {
            throw CombinedScopeNotPermitted::forLegalEntities();
        }

        return NamedEntities::find($ids);
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @return list<string>
     */
    private static function notFound(array $entities): array
    {
        return $entities === [] ? ['unknown:entities'] : [];
    }

    /** @return array<string, list<mixed>> */
    private static function question(): array
    {
        return [
            'columns' => ['sometimes', 'array', 'max:30'],
            'columns.*' => ['string', 'max:40'],
            'module' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(ComplianceModuleRegistry::every()))],
            'status' => ['sometimes', 'nullable', 'string', 'max:24'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'documents' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(ComplianceReports::documentLabels()))],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function narrowed(array $data): array
    {
        return array_filter(array_intersect_key($data, array_flip(ComplianceReportFiles::NARROWED_BY)), static fn ($value): bool => filled($value));
    }

    /**
     * A saved question, as far as this reader can ask it.
     *
     * Somebody who may not read several entities together, or was never let into one of them, gets
     * the question about the rest, and how many it leaves out.
     *
     * @return array<string, mixed>
     */
    private function saved(ComplianceReportDefinition $saved, bool $mayCombine): array
    {
        $filters = $saved->filters;
        $about = array_map(intval(...), $filters['entities'] ?? []);
        $open = array_values(array_filter($about, fn (int $id): bool => $mayCombine && $this->context->isGranted($id)));
        unset($filters['entities']);

        return [
            'id' => (int) $saved->id,
            'name' => $saved->name,
            'dataset' => $saved->dataset,
            'columns' => $saved->columns,
            'filters' => (object) [...$filters, ...(count($open) > 1 ? ['entities' => $open] : [])],
            'entities_left_out' => $about === [] ? 0 : count($about) - max(1, count($open)),
            'saved_by' => $saved->creator?->name,
            'saved_at' => $saved->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */

    /**
     * A file that is there answers 201 and where to fetch it. One a worker has to write first answers 202 and
     * the row to ask after at `/exports/{export}`, which says when it is ready, or why it stopped.
     *
     * @param  array<string, int>  $meta  what is known of a file that is there
     */
    private static function exported(ReportExport $export, array $meta = []): JsonResponse
    {
        $waits = in_array($export->status, ReportExport::IN_FLIGHT, true);

        return response()->json([
            'data' => [
                'id' => (int) $export->id,
                'format' => $export->format,
                'status' => $export->status,
                'row_count' => $export->row_count,
                'expires_at' => $export->expires_at?->toIso8601String(),
                'download_url' => $export->status === ReportExport::COMPLETED ? url('/api/v1/exports/download/'.$export->download_token) : null,
            ],
            'meta' => [...$meta, 'retention_hours' => (int) config('premier.exports.retention_hours', 48)],
        ], $waits ? 202 : 201);
    }
}
