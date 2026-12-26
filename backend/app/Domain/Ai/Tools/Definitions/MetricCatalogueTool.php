<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;

/**
 * What this reader may ask for, and how each figure may be cut.
 *
 * The model's map of the business. Without it a model guesses at metric names, and a guessed
 * name is a refused query at best and a plausible wrong metric at worst. With it, the names it
 * uses are the names that exist — and only the ones this particular reader is permitted to
 * see, so a model cannot discover from the catalogue that a figure it may not read exists.
 *
 * It returns definitions, never figures, so nothing here is sensitive to any company.
 */
final class MetricCatalogueTool implements AiTool
{
    public function key(): string
    {
        return 'list_metrics';
    }

    public function purpose(): string
    {
        return 'List the business metrics this user may ask for and the dimensions each can be broken down by. '
            .'Call this before query_metrics if you are unsure a metric or dimension name exists. '
            .'Returns names and definitions only, never figures.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => [
                    'type' => 'string',
                    'description' => 'Optional. Narrow the list to metrics whose name or description contains this text.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Definitions only: which metrics exist and what they mean. No figures, no names.
        return Classification::PUBLIC;
    }

    public function permission(): ?string
    {
        return Permissions::DASHBOARD_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $search = mb_strtolower(trim(Argument::text($arguments, 'search') ?? ''));
        $metrics = [];

        foreach (MetricRegistry::permitted($context->user) as $metric) {
            $row = [
                'id' => $metric->id,
                'name' => $context->isArabic() ? $metric->labelAr : $metric->label,
                'description' => $metric->description,
                'unit' => $metric->unit,
                // Whether a figure can be added across groups at all is part of its definition,
                // and getting it wrong is how a model sums a margin.
                'aggregation' => $metric->aggregation,
                'dimensions' => $metric->dimensions,
            ];

            if ($search !== '' && ! str_contains(mb_strtolower($row['name'].' '.$row['id'].' '.$row['description']), $search)) {
                continue;
            }

            $metrics[] = $row;
        }

        $dimensions = [];

        foreach (DimensionRegistry::offered() as $dimension) {
            $dimensions[] = [
                'id' => $dimension->id,
                'name' => $context->isArabic() ? $dimension->labelAr : $dimension->label,
                // A dimension the imported data cannot support is reported as unavailable with
                // its reason, not quietly offered. A model that breaks a figure down by a
                // dimension nothing populates produces one row called "unknown" and presents
                // it as an answer.
                'available' => $dimension->unavailable === null,
                'unavailable_because' => $dimension->unavailable[$context->isArabic() ? 'ar' : 'en'] ?? null,
            ];
        }

        return new ToolResult(
            data: ['metrics' => $metrics, 'dimensions' => $dimensions],
            // Definitions, not figures. Nothing here belongs to a company.
            classification: Classification::PUBLIC,
        );
    }
}
