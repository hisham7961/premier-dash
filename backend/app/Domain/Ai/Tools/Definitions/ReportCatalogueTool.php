<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;

/**
 * Which reports exist, for this reader.
 *
 * The same relationship to `run_report` that `list_metrics` has to `query_metrics`: a model that
 * cannot see the catalogue guesses at report ids, and a guessed id is a refusal at best. Two
 * tools rather than one because a list and an execution are different questions with different
 * costs — listing is free and names nothing, running reads the warehouse.
 *
 * Only this reader's own permitted reports are listed. Which reports exist is itself
 * information: the HTTP endpoint answers 404 rather than 403 for the same reason, and a
 * catalogue that named a report the reader may not run would undo that.
 *
 * It returns definitions, never figures.
 */
final class ReportCatalogueTool implements AiTool
{
    public function key(): string
    {
        return 'list_reports';
    }

    public function purpose(): string
    {
        return 'List the reports this user may run, with what each one measures, how it is grouped, '
            .'which filters it accepts and which export formats it offers. Call this before run_report. '
            .'Returns definitions only, never figures.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'category' => [
                    'type' => 'string',
                    'description' => 'Optional. Narrow to one category, e.g. sales, finance, tax, inventory.',
                ],
                'search' => [
                    'type' => 'string',
                    'description' => 'Optional. Narrow to reports whose name or description contains this text.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Definitions only: which reports exist and what they measure. No figures, no names.
        return Classification::PUBLIC;
    }

    public function permission(): ?string
    {
        return Permissions::REPORTS_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $category = mb_strtolower(Argument::text($arguments, 'category') ?? '');
        $search = mb_strtolower(Argument::text($arguments, 'search') ?? '');

        $reports = [];

        foreach (ReportCatalogue::permitted($context->user) as $report) {
            if ($category !== '' && mb_strtolower($report->category) !== $category) {
                continue;
            }

            if ($search !== '' && ! $this->matches($report, $search)) {
                continue;
            }

            $reports[] = [
                'id' => $report->id,
                'category' => $report->category,
                'label' => $report->label,
                'label_ar' => $report->labelAr,
                'description' => $report->description,
                // Which of the two kinds it is, because they answer differently: a grouped
                // report hands back its rows and a register does not.
                'kind' => $report->kind,
                'metrics' => array_values($report->metricsFor($context->user)),
                'grouped_by' => array_values($report->dimensions),
                'optional_groupings' => array_values($report->optionalDimensions),
                'filters' => array_values($report->filters),
                'default_sort' => $report->sort,
                'formats' => array_values($report->formats),
                'responds_to_tax' => $report->respondsToTaxSwitch,
            ];
        }

        return new ToolResult(
            data: [
                'reports' => $reports,
                'categories' => array_values(array_unique(array_column($reports, 'category'))),
                'count' => count($reports),
            ],
            classification: Classification::PUBLIC,
        );
    }

    private function matches(ReportDefinition $report, string $search): bool
    {
        foreach ([$report->id, $report->label, $report->labelAr, $report->description, $report->descriptionAr] as $field) {
            if (mb_strpos(mb_strtolower($field), $search) !== false) {
                return true;
            }
        }

        return false;
    }
}
