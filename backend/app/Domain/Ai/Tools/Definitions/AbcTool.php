<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\DimensionPermissions;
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
use App\Domain\Intelligence\Abc\AbcClass;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Support\Redactor;

/**
 * §32's concentration classification — *"which customers represent 80% of revenue?"*
 *
 * That sentence is §41's fifth example question and it is not an ordinary ranking. A ranking says
 * who is largest; this says **how much of the whole the largest ones are**, which is a different
 * figure and the one a concentration question is asking for. The engine ranks every entity in the
 * filtered set, accumulates each one's share of the positive total, and cuts the list where the
 * cumulative share crosses the thresholds — so "the top 80%" is a measured set of rows rather than
 * an eyeballed top ten.
 *
 * It is `AbcEngine`, the same class `/analytics/abc` calls, so the screen and the answer classify
 * identically. Two of its rules matter enough to be stated to the model:
 *
 * - **One figure, no time grain.** An entity that is class A by revenue may be class C by gross
 *   profit, which is worth seeing twice rather than averaged into one letter; and cutting the set
 *   by month asks which months account for the year, which is a different question the ordinary
 *   query already answers.
 * - **Classification is over the whole set, the page is taken afterwards.** The first page of a
 *   catalogue ordered by revenue is class A by construction, so a tool that classified a page would
 *   always report perfect concentration. The limit here only shortens what is sent.
 *
 * Negative contributors — a customer whose refunds exceed their orders over the window — are
 * reported separately and are not given a letter, because a share of a total cannot be negative and
 * calling such a row "class C" hides it among the merely small.
 */
final class AbcTool implements AiTool, OpensMore
{
    /** Rows sent back. Concentration is answered by the head of the list, not by all of it. */
    private const MAX_ROWS = 25;

    /** What is apportioned, and among whom, where nobody said. */
    private const METRIC = 'revenue';

    private const DIMENSION = 'customer';

    public function __construct(private readonly AbcEngine $abc) {}

    public function key(): string
    {
        return 'concentration_analysis';
    }

    public function purpose(): string
    {
        return 'Classify entities by how much of a figure they account for: the measured answer to '
            .'"which customers/products/suppliers make up 80% of revenue", "how concentrated is the '
            .'business" and "what share do the top few represent". Ranks every entity in scope over '
            .'one period, accumulates each one\'s share of the total, and cuts the list into classes '
            .'A, B and C at the share thresholds. Use this rather than a sorted query for any '
            .'question about share, concentration or the top N% — a sorted page cannot tell you what '
            .'share it covers. One figure at a time, no time grain.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'metric' => [
                    'type' => 'string',
                    'description' => 'The figure to apportion, e.g. revenue or gross_profit. It must '
                        .'be one that adds up; a percentage has no parts to apportion. Defaults to revenue.',
                ],
                'dimension' => [
                    'type' => 'string',
                    'description' => 'What to classify: customer, product, supplier, brand or '
                        .'category — one dimension id from list_metrics. Defaults to customer.',
                ],
                'range' => [
                    'type' => 'string',
                    'description' => 'The period, as a named period such as this_year. Defaults to last_90_days.',
                ],
                'threshold_a' => [
                    'type' => 'string',
                    'description' => 'Class A\'s cumulative share as a percentage, e.g. "80", which it is when left out.',
                ],
                'threshold_b' => [
                    'type' => 'string',
                    'description' => 'Class B\'s cumulative share as a percentage, e.g. "95", which it is when left out.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => self::MAX_ROWS,
                    'description' => 'How many ranked rows to return. The classification is always '
                        .'over the whole set; this only shortens the list. Defaults to 15.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Rows are named customers, suppliers or products, by id.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // The metric's and the dimension's own permissions are checked inside
        // `AnalyticsQuery::fromArray`, against this reader, as they are on every other path.
        return Permissions::DASHBOARD_VIEW;
    }

    public function opens(array $arguments): array
    {
        return [
            ...MetricRegistry::permissionsBehind([($arguments['metric'] ?? '') ?: self::METRIC]),
            ...DimensionPermissions::behind([($arguments['dimension'] ?? '') ?: self::DIMENSION]),
        ];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        if ($context->companyIds() === []) {
            throw ToolRefused::noCompanies();
        }

        $metric = Argument::text($arguments, 'metric') ?? self::METRIC;
        $dimension = Argument::text($arguments, 'dimension') ?? self::DIMENSION;
        $range = EngineReading::range($arguments, 'last_90_days');
        $limit = Argument::whole($arguments, 'limit', 15, 1, self::MAX_ROWS);

        try {
            $query = AnalyticsQuery::fromArray([
                'metrics' => [$metric],
                'dimensions' => [$dimension],
                'sort' => $metric,
                'direction' => 'desc',
                'limit' => $limit,
                'totals' => true,
            ], $context->user, $range);

            $thresholds = AbcThresholds::of(
                Argument::text($arguments, 'threshold_a'),
                Argument::text($arguments, 'threshold_b'),
            );
        } catch (InvalidAnalyticsQuery $e) {
            throw ToolRefused::badArguments(Redactor::string($e->getMessage()));
        }

        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            $range,
            $context->currency,
            false,
        );

        try {
            $answer = $this->abc->run($query, $metricContext, $thresholds);
        } catch (InvalidAnalyticsQuery $e) {
            throw ToolRefused::badArguments(Redactor::string($e->getMessage()));
        }

        // Serialised first, because an entry is an object until it is: the identities are read
        // out of the plain form so a model and the minimiser see the same rows.
        $ranking = EngineReading::plain($answer['ranking']->paged(0, $limit));
        [$entities, $sources] = $this->identities($ranking['entries'] ?? [], $dimension);

        return new ToolResult(
            data: [
                'metric' => $metric,
                'dimension' => $dimension,
                'period' => EngineReading::plain($answer['result']->meta['range'] ?? null),
                'currency' => $answer['result']->meta['currency'] ?? null,
                'classes' => AbcClass::catalogue(),
                'thresholds' => EngineReading::plain($thresholds),
                'ranking' => $ranking,
                'rows_returned' => count($ranking['entries'] ?? []),
                'rows_capped_at' => self::MAX_ROWS,
            ],
            classification: $entities === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $entities,
            sources: $sources,
            note: ($ranking['available'] ?? false) === true ? null : [
                'en' => is_string($ranking['reason'] ?? null)
                    ? $ranking['reason']
                    : 'This figure cannot be apportioned over this set.',
                'ar' => is_string($ranking['reason_ar'] ?? null)
                    ? $ranking['reason_ar']
                    : 'تعذّر توزيع هذا الرقم على هذه المجموعة.',
            ],
            direction: 'The classification covers every entity in scope; the rows returned are the '
                .'head of that list. Answer a share question from `cumulative_share` and the class '
                .'counts, not by adding the rows you were sent — and say how many entities there '
                .'are in total. Any negative contributor is reported apart and has no class: a '
                .'share of a total cannot be negative, so do not describe one as class C. The '
                .'thresholds are a convention, not a law of the business: say which ones were used.',
        );
    }

    /**
     * The entities a ranking names, by id, so the minimiser tokenises them.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return array{0: list<array{kind: string, id: int|string, name: ?string}>, 1: list<array{kind: string, id: int|string, label: string}>}
     */
    private function identities(array $entries, string $dimension): array
    {
        $kind = EngineReading::kindOf($dimension);

        if ($kind === 'none') {
            return [[], []];
        }

        $entities = [];
        $sources = [];

        foreach ($entries as $entry) {
            // An entry is grouped by one or more dimensions and carries the id and the label of
            // each. The ranked dimension is the one asked for; a key the engine could not
            // resolve is left out rather than tokenised under a guess.
            $id = $entry['keys'][$dimension] ?? null;
            $label = $entry['labels'][$dimension] ?? null;

            if ($id === null || ! is_string($label) || $label === '') {
                continue;
            }

            $entities[] = ['kind' => $kind, 'id' => $id, 'name' => $label];
            $sources[] = ['kind' => $kind, 'id' => $id, 'label' => $label];
        }

        return [$entities, $sources];
    }
}
