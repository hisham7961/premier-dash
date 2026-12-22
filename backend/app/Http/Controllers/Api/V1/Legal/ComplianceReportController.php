<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Reports\ComplianceReports;
use App\Domain\Legal\Modules\Reports\ReportColumn;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\ComplianceReportDefinition;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A compliance report on the screen, under a name, and as a file.
 *
 * All three ask {@see ComplianceReports} the same question with the same columns, so the file is
 * what the reader was looking at. It leaves through the one export path, with its row, its token
 * and its audit entry.
 */
class ComplianceReportController extends Controller
{
    use AnswersForCompliance;

    private const PER_PAGE = 50;

    /** What a question can be narrowed by, on the screen, under a name and in a file alike. */
    private const NARROWED_BY = ['module', 'status', 'jurisdiction_id', 'documents', 'from', 'to'];

    public function __construct(private readonly ComplianceReports $reports, private readonly AuditLogger $audit) {}

    /** The questions that can be asked, and the reports somebody saved. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json([
            'data' => [
                'reports' => array_map(
                    static fn (array $report): array => [...$report, 'statuses' => self::choices($report['statuses'])],
                    $this->reports->describe(),
                ),
                'saved' => ComplianceReportDefinition::query()->where('legal_entity_id', $entity->id)
                    ->with('creator:id,name')->orderBy('name')->get()
                    ->map(static fn (ComplianceReportDefinition $saved): array => self::saved($saved))->all(),
            ],
            'meta' => [
                'formats' => ReportWriter::browser() === null ? ['csv', 'xlsx'] : ['csv', 'xlsx', 'pdf'],
                'documents' => self::choices(ComplianceReports::documentLabels()),
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, string $dataset): JsonResponse
    {
        abort_unless(ComplianceReports::exists($dataset), 404);
        $data = $request->validate([
            ...self::question(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);
        $reader = $this->reader($request);

        if (($problems = ComplianceReports::problemsWith($dataset, $data)) !== []) {
            return $this->refused($problems);
        }

        $columns = $this->reports->chosen($dataset, $data['columns'] ?? [], $reader);
        $answer = $this->reports->rows($entity, $dataset, $data, $reader);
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
                'legal_entity_id' => (int) $entity->id,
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

        $columns = array_map(
            static fn (ReportColumn $column): string => $column->key,
            $this->reports->chosen($data['dataset'], $data['columns'] ?? [], $this->reader($request)),
        );

        $problems = [...($columns === [] ? ['required:columns'] : []), ...ComplianceReports::problemsWith($data['dataset'], $data)];

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $saved = ComplianceReportDefinition::query()->updateOrCreate(
            ['legal_entity_id' => $entity->id, 'name' => trim($data['name'])],
            [
                'dataset' => $data['dataset'],
                'columns' => $columns,
                'filters' => self::narrowed($data),
                'created_by' => $this->reader($request)->id,
            ],
        );

        $this->audit->log('legal.compliance_report.saved', $saved, [], ['legal_entity_id' => (int) $entity->id, 'dataset' => $data['dataset']], $this->reader($request));

        return response()->json(['data' => self::saved($saved->load('creator:id,name'))], 201);
    }

    public function destroy(Request $request, LegalEntity $entity, ComplianceReportDefinition $report): JsonResponse
    {
        $this->sameEntity($entity, $report);
        $this->audit->log('legal.compliance_report.removed', $report, [], ['legal_entity_id' => (int) $entity->id], $this->reader($request));
        $report->delete();

        return response()->json(['data' => ['id' => (int) $report->id, 'removed' => true]]);
    }

    /** The report as a file: the columns on the screen, every row of it. */
    public function export(Request $request, LegalEntity $entity, ReportRunner $runner): JsonResponse
    {
        $data = $request->validate([
            'dataset' => ['required', 'string', Rule::in(array_column($this->reports->describe(), 'key'))],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'pdf'])],
            ...self::question(),
        ]);

        if ($data['format'] === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([
                'error' => 'pdf_unavailable',
                // @redaction-exempt: a fixed sentence about this server, carrying no outside input.
                'message' => (new MissingPdfBrowser)->getMessage(),
                'formats' => ['csv', 'xlsx'],
            ], 503);
        }

        $reader = $this->reader($request);
        $columns = $this->reports->chosen($data['dataset'], $data['columns'] ?? [], $reader);

        $problems = [...($columns === [] ? ['required:columns'] : []), ...ComplianceReports::problemsWith($data['dataset'], $data)];

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $answer = $this->reports->rows($entity, $data['dataset'], $data, $reader);
        $asked = self::narrowed($data);

        $export = $runner->runView(
            $reader,
            $data['format'],
            [
                'view' => 'compliance_report',
                'dataset' => $data['dataset'],
                'legal_entity_id' => (int) $entity->id,
                'columns' => array_map(static fn (ReportColumn $column): string => $column->key, $columns),
                'relies_on' => $answer['relies_on'],
                ...$asked,
            ],
            [
                'locale' => app()->getLocale(),
                'period' => self::period($asked, app()->getLocale() === 'ar'),
                'companies' => $entity->displayName(app()->getLocale()),
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
            ],
            static fn (string $locale): array => self::file($entity, $data['dataset'], $columns, $answer, $asked, $locale),
        );

        return response()->json(['data' => self::exported($export), 'meta' => [
            'rows' => count($answer['rows']),
            'withheld' => $answer['withheld'],
            'retention_hours' => (int) config('premier.exports.retention_hours', 48),
        ]], 201);
    }

    /**
     * @param  list<ReportColumn>  $columns
     * @param  array{rows: list<object>, withheld: int, undated: int}  $answer
     * @param  array<string, mixed>  $asked
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    private static function file(LegalEntity $entity, string $dataset, array $columns, array $answer, array $asked, string $locale): array
    {
        $arabic = $locale === 'ar';
        $notes = [$arabic
            ? 'ما لم يُقيَّم ليس مستوفى، وما لم يُسجَّل ليس دليلاً على أنه غير موجود.'
            : 'Not assessed is not the same as met, and nothing recorded is not proof that nothing exists.'];

        // Whoever opens the file did not see the choices it was made with.
        $to = array_column(ComplianceReports::narrowedTo($dataset, $asked, isset($asked['jurisdiction_id']) ? Jurisdiction::query()->find($asked['jurisdiction_id']) : null), $arabic ? 'ar' : 'en');

        if ($to !== []) {
            $notes[] = ($arabic ? 'هذه ليست القائمة كاملة. ' : 'This is not the whole list. ').implode(' ', $to);
        }

        if ($answer['undated'] > 0) {
            $notes[] = $arabic
                ? 'سطور لا تحمل تاريخاً يضعها في الفترة ولم تُدرج، وعددها '.$answer['undated'].'.'
                : 'Lines left out because they carry no day that would place them in the period: '.$answer['undated'].'.';
        }

        if ($answer['withheld'] > 0) {
            $notes[] = $arabic
                ? 'سطور من مجالات لا تملك صلاحية فتحها ولم تُدرج، وعددها '.$answer['withheld'].'.'
                : 'Lines left out because they are from areas you may not open: '.$answer['withheld'].'.';
        }

        return [
            'title' => ComplianceReports::nameOf($dataset)[$arabic ? 1 : 0].' - '.$entity->displayName($locale),
            'columns' => array_map(static fn (ReportColumn $column): string => $column->key, $columns),
            'types' => array_map(static fn (ReportColumn $column): string => $column->type, $columns),
            'headers' => array_map(static fn (ReportColumn $column): string => $arabic ? $column->labelAr : $column->label, $columns),
            'rows' => (static function () use ($columns, $answer, $locale): Generator {
                foreach ($answer['rows'] as $row) {
                    yield array_map(static fn (ReportColumn $column): string|int|null => $column->printed($row, $locale), $columns);
                }
            })(),
            'notes' => $notes,
        ];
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
        return array_filter(array_intersect_key($data, array_flip(self::NARROWED_BY)), static fn ($value): bool => filled($value));
    }

    /**
     * The days a file answers for: the period asked about, or the day it was made.
     *
     * @param  array<string, mixed>  $asked
     */
    private static function period(array $asked, bool $arabic): string
    {
        $from = $asked['from'] ?? null;
        $to = $asked['to'] ?? null;

        return match (true) {
            $from !== null && $to !== null => $arabic ? "من {$from} إلى {$to}" : "{$from} to {$to}",
            $from !== null => $arabic ? "منذ {$from}" : "since {$from}",
            $to !== null => $arabic ? "حتى {$to}" : "until {$to}",
            default => BusinessTime::today()->toDateString(),
        };
    }

    /** @return array<string, mixed> */
    private static function saved(ComplianceReportDefinition $saved): array
    {
        return [
            'id' => (int) $saved->id,
            'name' => $saved->name,
            'dataset' => $saved->dataset,
            'columns' => $saved->columns,
            'filters' => (object) $saved->filters,
            'saved_by' => $saved->creator?->name,
            'saved_at' => $saved->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private static function exported(ReportExport $export): array
    {
        return [
            'id' => (int) $export->id,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === ReportExport::COMPLETED ? url('/api/v1/exports/download/'.$export->download_token) : null,
        ];
    }
}
