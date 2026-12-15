<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Redactor;

/**
 * "What should I know?" — answered by the same engine the Insights screen reads.
 *
 * The model does not decide what is notable. It asks this, gets a ranked list with the figures
 * and the method attached, and writes it as sentences. Two consequences worth stating:
 *
 * - **The screen and the assistant agree.** Asking the chat what is going on and opening the
 *   Insights page produce the same findings in the same order, because it is one engine.
 * - **The figures are already measured**, so they are known to the answer's own figure check.
 *   A number the model copies out of here verifies; a number it invents does not.
 *
 * What cannot be done through this tool is as important: it takes no company, no permission
 * claim and no threshold. The thresholds are the detectors' own, stated in each `method`, and
 * a model cannot lower one to find something to say.
 */
final class InsightTool implements AiTool
{
    public function __construct(private readonly InsightEngine $engine) {}

    public function key(): string
    {
        return 'business_insights';
    }

    public function purpose(): string
    {
        return 'What stands out about the business in a period: significant changes, anomalies, '
            .'concentration and data-freshness problems. Each item carries the figures it was computed '
            .'from and the method used. The application computes these; do not add findings of your own '
            .'and do not recompute the figures. Also reports what could not be checked and why — say so '
            .'rather than implying nothing was wrong.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'range' => [
                    'type' => 'string',
                    'description' => 'A named period such as last_30_days, this_month, previous_month, this_year.',
                ],
                'severity' => [
                    'type' => 'string',
                    'enum' => Insight::SEVERITIES,
                    'description' => 'Only items at this level. Omit for everything.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // The concentration detector names a customer, so this can carry an identity.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // The same permission the Insights screen needs. Each detector additionally carries its
        // own and the engine enforces those, so a reader who may see the dashboard but not
        // margins gets the other findings and `margin_compression` in `withheld` — but a reader
        // who may see no figures at all is not told this tool exists.
        return Permissions::DASHBOARD_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $preset = Argument::text($arguments, 'range') ?? 'last_30_days';

        if (! in_array($preset, DateRange::presets(), true)) {
            throw ToolRefused::badArguments('Unknown period: '.$preset.'.');
        }

        // Read and checked here rather than compared raw inside the loop below. A level the
        // platform does not define matches no finding, so filtering on it silently empties the
        // list — and an empty list is not read as "that was not a level"; it is read as "there
        // is nothing urgent", which is a claim about the business drawn from a typo. Refused
        // by name, like the period above, so the model can ask again for one that exists.
        $severity = Argument::text($arguments, 'severity');

        if ($severity !== null && ! in_array($severity, Insight::SEVERITIES, true)) {
            // Quoted back short and through the redactor, as `query_metrics` quotes a period it
            // does not know: a refusal travels to a model and then into a log, so what the model
            // wrote is echoed only far enough for it to recognise its own mistake.
            throw ToolRefused::badArguments(
                'Unknown severity: '.Redactor::string(mb_substr($severity, 0, 40))
                .'. Use one of: '.implode(', ', Insight::SEVERITIES).'.',
            );
        }

        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            DateRange::preset($preset),
            $context->currency,
            false,
        );

        $found = $this->engine->detect($metricContext, $context->user);

        $items = [];
        $entities = [];
        $sources = [];

        foreach ($found['insights'] as $insight) {
            if ($severity !== null && $insight->severity !== $severity) {
                continue;
            }

            $items[] = [
                'kind' => $insight->kind,
                'severity' => $insight->severity,
                'direction' => $insight->direction,
                'finding' => $context->isArabic() ? $insight->title['ar'] : $insight->title['en'],
                'detail' => $context->isArabic() ? $insight->body['ar'] : $insight->body['en'],
                'figures' => $insight->figures,
                'method' => $insight->method === null
                    ? null
                    : ($context->isArabic() ? $insight->method['ar'] : $insight->method['en']),
            ];

            // A named customer is an identity: declared here so the minimiser tokenises it by
            // id rather than leaving the name in the sentence.
            if (isset($insight->figures['customer'], $insight->figures['customer_id'])) {
                $entities[] = [
                    'kind' => 'customer',
                    'id' => $insight->figures['customer_id'],
                    'name' => (string) $insight->figures['customer'],
                ];
                $sources[] = [
                    'kind' => 'customer',
                    'id' => $insight->figures['customer_id'],
                    'label' => (string) $insight->figures['customer'],
                ];
            }
        }

        $couldNotCheck = [];

        foreach ($found['unavailable'] as $key => $why) {
            /** @var Unavailable $why */
            $couldNotCheck[] = [
                'check' => $key,
                'why' => $context->isArabic() ? $why->said['ar'] : $why->said['en'],
            ];
        }

        return new ToolResult(
            data: [
                'period' => $preset,
                'currency' => $metricContext->reportingCurrency,
                'findings' => $items,
                'could_not_check' => $couldNotCheck,
                'not_permitted_for_this_reader' => $found['withheld'],
                'checks_run' => count($found['ran']),
            ],
            classification: $entities === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $entities,
            sources: $sources,
            note: $couldNotCheck === [] ? null : [
                'en' => 'Some checks could not run for this period.',
                'ar' => 'تعذّر إجراء بعض الفحوص لهذه الفترة.',
            ],
            direction: $couldNotCheck === []
                ? null
                : 'Say which, rather than implying everything was checked.',
        );
    }
}
