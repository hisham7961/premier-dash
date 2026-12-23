<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\FigureStates;
use App\Domain\Reporting\ReportExecutor;
use App\Domain\Support\Redactor;
use Throwable;

/**
 * Run one of the Reports Centre's own reports, and offer the reader what to do with it.
 *
 * §18 is explicit that a request for a report must produce a report: *"Do not return only a text
 * explanation when the user requests an actual report. Do not let the language model
 * independently fabricate report data or files."* Both halves of that are structural here.
 *
 * **The report is the Reports Centre's.** The model names one of the catalogue's declared
 * reports and the period; everything else — which metrics, which columns, which permissions,
 * what the methodology note says — comes from `ReportDefinition`, and the rows come from
 * `ReportExecutor`, the same class the `/reports/{id}` endpoint calls. A report the assistant
 * produced and the same report opened on the screen are the same execution, not two
 * implementations that agree for now. There is no path here for the model to define a report of
 * its own, and none for it to write a file.
 *
 * **The file is the reader's.** This tool never produces one. It returns what the report
 * measured and an offer: which export formats this reader may ask for, where the report opens in
 * the Reports Centre, and whether they may save the parameters as a reusable view. Pressing any
 * of those is the reader's own request through the existing export endpoints, which hold the
 * `reports.export` gate, the throttle and the audit row. An assistant that could write files
 * would be a second, ungated export path.
 *
 * ## Two kinds of report, treated differently on purpose
 *
 * An **analysis** report is grouped — by customer, product, brand, month. Its rows carry the
 * grouping's own identifiers, so the names in them can be tokenised by identity before anything
 * leaves and restored afterwards, exactly as `query_metrics` does.
 *
 * A **records** report is a register: one row per order, invoice or payment, with the customer's
 * name as free text and no identifier beside it. Nothing can tokenise a name it cannot tie to a
 * record, so those rows are **not sent to the model at all**. What comes back is the register's
 * shape — its columns, how many rows there were, its totals — and the link that opens it. §21
 * asks whether protecting tool output protects the whole request; for a register the honest
 * answer is that it cannot, so the register stays in the application.
 */
final class ReportTool implements AiTool, OpensMore
{
    /** Rows handed to the model from one analysis report. Enough to read, not a dump. */
    public const MAX_ROWS = 50;

    /**
     * The executor is resolved when the tool runs, not when it is registered.
     *
     * Constructing it reaches `KpiService`, which reaches the Odoo connection, and the tool
     * registry is built for every conversation — including on an installation that has not
     * configured Odoo yet, where the dashboard still has to work. A tool that cannot be
     * registered is a tool that takes the whole assistant down with it.
     */
    private function executor(): ReportExecutor
    {
        return app(ReportExecutor::class);
    }

    public function key(): string
    {
        return 'run_report';
    }

    public function purpose(): string
    {
        return 'Run one of the declared reports from the Reports Centre and return what it measured, '
            .'together with the export formats and links the reader may use. Call list_reports first to '
            .'see which reports exist. Grouped (analysis) reports return their rows; registers of '
            .'individual documents return their shape and totals only, and the reader opens them in the '
            .'Reports Centre. You cannot define a report of your own and you cannot produce a file.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'report' => [
                    'type' => 'string',
                    'description' => 'A report id from list_reports, e.g. "sales_by_customer".',
                ],
                'range' => [
                    'type' => 'string',
                    'description' => 'A named period such as last_30_days, this_month, previous_month, this_year. Use "custom" with start and end for anything else.',
                ],
                'start' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Required when range is custom.'],
                'end' => ['type' => 'string', 'description' => 'YYYY-MM-DD. Required when range is custom.'],
                'dimensions' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Replace the grouping with one the report declares as optional. Omit to use its own.',
                    'maxItems' => 3,
                ],
                'grain' => ['type' => 'string', 'enum' => Grain::all(), 'description' => 'Time bucket, for a report that breaks down over time.'],
                'tax' => ['type' => 'string', 'enum' => TaxPresentation::all()],
                'sort' => ['type' => 'string', 'description' => 'Column or metric id to order by. The report sorts across the whole filtered set, not the page.'],
                'direction' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'How many rows to read. Defaults to 25 and is capped at '.self::MAX_ROWS.'.',
                    'minimum' => 1,
                    'maximum' => self::MAX_ROWS,
                ],
            ],
            'required' => ['report'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Grouped by customer or supplier, an analysis report returns names. Declared for every
        // call, because the model names the report after the model has already been chosen.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::REPORTS_VIEW;
    }

    public function opens(array $arguments): array
    {
        $id = $arguments['report'] ?? null;

        return is_string($id) && ReportCatalogue::has($id)
            ? [...ReportCatalogue::get($id)->opensWith(), ...DimensionPermissions::behind((array) ($arguments['dimensions'] ?? []))]
            : [];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $id = Argument::text($arguments, 'report') ?? '';
        $definition = $this->definition($id, $context);

        $range = EngineReading::range($arguments, 'this_month');
        $tax = Argument::text($arguments, 'tax') ?? TaxPresentation::EXCLUDING;

        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            $range,
            $context->currency,
            $tax === TaxPresentation::INCLUDING,
        );

        $options = array_filter([
            'per_page' => Argument::whole($arguments, 'limit', 25, 1, self::MAX_ROWS),
            'sort' => Argument::text($arguments, 'sort'),
            'direction' => Argument::text($arguments, 'direction'),
            'grain' => Argument::text($arguments, 'grain'),
            'tax' => $tax,
            'dimensions' => array_values(array_filter(
                (array) ($arguments['dimensions'] ?? []),
                static fn (mixed $value): bool => is_string($value) && $value !== '',
            )),
        ], static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        try {
            $answer = $this->executor()->run($definition, $context->user, $metricContext, $options);
        } catch (ToolRefused $e) {
            throw $e;
        } catch (Throwable $e) {
            // The same reasoning as `query_metrics`: an exception thrown here would leave the
            // turn as a 422 with the budget hold neither released nor settled. A refusal the
            // model can read is the only outcome that lets it ask for something that works.
            throw ToolRefused::badArguments(
                'That report could not be run with those options: '.Redactor::string($e->getMessage()),
            );
        }

        return $definition->isAnalysis()
            ? $this->analysis($definition, $answer, $context)
            : $this->register($definition, $answer, $context);
    }

    /**
     * The report the model named, or a refusal that does not confirm what exists.
     *
     * A report the reader may not run is refused in the same words as one that does not exist,
     * for the reason the HTTP endpoint answers 404 rather than 403: *"which reports exist is
     * itself information."* The suggestion lists only this reader's own permitted reports, so
     * the refusal is useful to the model without widening what it can learn.
     */
    private function definition(string $id, ToolContext $context): ReportDefinition
    {
        $permitted = array_map(
            static fn (ReportDefinition $report): string => $report->id,
            ReportCatalogue::permitted($context->user),
        );

        if ($id === '' || ! ReportCatalogue::has($id) || ! in_array($id, $permitted, true)) {
            throw ToolRefused::badArguments(
                "'".Redactor::string(mb_substr($id, 0, 60))."' is not a report this reader can run. "
                .($permitted === []
                    ? 'This reader has no reports available.'
                    : 'Available: '.implode(', ', array_slice($permitted, 0, 40)).'.'),
            );
        }

        return ReportCatalogue::get($id);
    }

    /**
     * A grouped report: its rows, its totals, and the identities behind its labels.
     *
     * @param  array{data: array<string, mixed>, meta: array<string, mixed>}  $answer
     */
    private function analysis(ReportDefinition $definition, array $answer, ToolContext $context): ToolResult
    {
        $data = $answer['data'];
        $meta = $answer['meta'];

        $dimensions = array_values(array_filter(
            (array) ($meta['dimensions'] ?? $definition->dimensions),
            static fn (mixed $value): bool => is_string($value),
        ));
        $metrics = array_values(array_filter(
            (array) ($data['metrics'] ?? $definition->metricsFor($context->user)),
            static fn (mixed $value): bool => is_string($value),
        ));

        // Every identifying dimension the report grouped by. `tax_by_customer` and
        // `tax_by_supplier` both declare `counterparty`, which needs no model co-operation at
        // all to reach this line.
        $identifying = EngineReading::identifying($dimensions);
        $read = EngineReading::walk($data['rows'] ?? [], $identifying);
        $measured = new QueryResult((array) ($data['rows'] ?? []), (array) ($data['totals'] ?? []), $metrics, 0);
        $missing = $this->unavailable($meta);
        $remark = EngineReading::remark(
            static fn (bool $arabic): FigureStates => FigureStates::of($measured, false, $arabic),
            // A report that says itself what it is waiting for needs no second sentence about it.
            $missing === null ? $metrics : [],
            $missing,
        );

        return new ToolResult(
            data: [
                'report' => $this->offer($definition, $meta, $context),
                'columns' => EngineReading::columns($dimensions, $metrics, isset($read['rows'][0]['period'])),
                'rows' => $read['rows'],
                // Cast before flattening: the executor wraps totals in an object so an empty
                // set serialises as `{}` rather than `[]` for the HTTP clients, and an object
                // reaches the answer as something it cannot read — the period total would
                // silently never be drawn.
                'totals' => EngineReading::plain((array) ($data['totals'] ?? [])),
                'total_groups' => is_int($data['total_groups'] ?? null) ? $data['total_groups'] : null,
                'period' => EngineReading::plain($meta['range'] ?? null),
                'currency' => $meta['currency'] ?? null,
            ],
            classification: $identifying === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $read['entities'],
            sources: $read['sources'],
            note: $remark['note'],
            direction: $remark['direction'],
            doubted: $remark['doubted'],
        );
    }

    /**
     * A register of individual documents: its shape, without its rows.
     *
     * @param  array{data: array<string, mixed>, meta: array<string, mixed>}  $answer
     */
    private function register(ReportDefinition $definition, array $answer, ToolContext $context): ToolResult
    {
        $data = $answer['data'];
        $meta = $answer['meta'];

        $columns = [];

        foreach ((array) ($data['columns'] ?? []) as $column) {
            if (! is_array($column) || ! isset($column['id'])) {
                continue;
            }

            $columns[] = [
                'key' => (string) $column['id'],
                'kind' => 'record',
                'label' => (string) ($column['label'] ?? $column['id']),
                'label_ar' => (string) ($column['label_ar'] ?? $column['id']),
                'value_type' => (string) ($column['type'] ?? 'text'),
            ];
        }

        $rows = is_int($meta['total'] ?? null) ? $meta['total'] : null;

        return new ToolResult(
            data: [
                'report' => $this->offer($definition, $meta, $context),
                // Named as a shape rather than as `columns`+`rows`, so nothing downstream reads
                // this as a table it can draw: there are no rows to draw.
                'register' => [
                    'columns' => $columns,
                    'row_count' => $rows,
                    'rows_withheld' => true,
                ],
                'totals' => EngineReading::plain((array) ($data['totals'] ?? [])),
                'period' => EngineReading::plain($meta['range'] ?? null),
                'currency' => $meta['currency'] ?? null,
            ],
            classification: Classification::INTERNAL,
            note: $this->unavailable($meta) ?? [
                'en' => 'This report is a register of individual documents. Its rows stay in the application: '
                    .'open or export it from the Reports Centre to read them.',
                'ar' => 'هذا التقرير سجل لمستندات مفردة. تبقى صفوفه داخل التطبيق: '
                    .'افتحه أو صدّره من مركز التقارير لقراءتها.',
            ],
            direction: 'Say how many rows there are and what the report covers. Do not describe individual '
                .'rows: you have not been given any. Offer the reader the link and the export formats.',
        );
    }

    /**
     * What the reader may do with the report that was just run.
     *
     * Formats are intersected with what this reader may actually ask for: a reader who may not have
     * this report as a file is offered none and told what it takes, because offering a button that
     * answers 403 is worse than not offering it. Saving the parameters as a reusable view sits under `reports.view`
     * itself — a saved report stores a question and never an answer, so it carries no grant —
     * and this tool cannot be reached without that permission, which is why `can_save` is true
     * whenever the report ran.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function offer(ReportDefinition $definition, array $meta, ToolContext $context): array
    {
        $lacks = $definition->whatAFileLacks($context->user);

        return [
            'key' => $definition->id,
            'label' => $definition->label,
            'label_ar' => $definition->labelAr,
            'category' => $definition->category,
            'kind' => $definition->kind,
            // Through the executor's meta rather than the raw property: a tax report's caveat
            // is attached by `methodologyFor()`, and a reader who sees the figures must see it.
            'methodology' => (string) ($meta['methodology'] ?? $definition->methodologyFor('en')),
            'methodology_ar' => (string) ($meta['methodology_ar'] ?? $definition->methodologyFor('ar')),
            // The application's own route, not a link the model composed. The Reports Centre
            // is one page that opens a report from `?report=`; there is no `/reports/{id}`
            // route in either client, and a link to one would open nothing.
            'href' => '/reports?report='.$definition->id,
            'formats' => $lacks === null ? array_values($definition->formats) : [],
            'can_export' => $lacks === null,
            'file_needs' => MissingPermission::field($lacks, $context->user),
            'can_save' => true,
            'parameters' => [
                'range' => is_array($meta['range'] ?? null) ? $meta['range'] : null,
                'tax' => $meta['tax'] ?? null,
                'sort' => $meta['sort'] ?? null,
                'direction' => $meta['direction'] ?? null,
                'dimensions' => $meta['dimensions'] ?? null,
                'grain' => $meta['grain'] ?? null,
            ],
        ];
    }

    /**
     * The report's own reason for having no rows, if it has one.
     *
     * `ReportExecutor` answers an unimportable source with columns, no rows and a reason rather
     * than an error. That reason is a fact about the answer and belongs to the reader, so it
     * rides as a note — otherwise an empty report reads as a real zero, which §29 forbids.
     *
     * @param  array<string, mixed>  $meta
     * @return array{en: string, ar: string}|null
     */
    private function unavailable(array $meta): ?array
    {
        if (($meta['available'] ?? true) !== false) {
            return null;
        }

        return [
            'en' => (string) ($meta['unavailable_reason'] ?? 'The data this report needs has not been imported.'),
            'ar' => (string) ($meta['unavailable_reason_ar'] ?? 'لم تُستورد البيانات التي يحتاجها هذا التقرير.'),
        ];
    }
}
