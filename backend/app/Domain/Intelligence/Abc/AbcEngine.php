<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Ranked cumulative contribution: which few entities account for most of a figure.
 *
 * One idea, applied strictly: **the engine never invents a total.** It asks {@see QueryEngine}
 * for the same question ungrouped and refuses to classify anything the engine was unwilling to
 * total. That is not deference for its own sake — every honesty rule this platform has about
 * adding figures up lives in that total. Quantities in units that do not convert come back
 * unavailable there, and so do amounts with no exchange rate on the day and stock Odoo never
 * valued. A ranking that summed the rows itself would quietly produce 800 of nothing from 500
 * kilograms and 300 bottles, and the Pareto curve drawn over it would look exactly as convincing
 * as a right one.
 *
 * §32's *"do not force an invalid classification when the chosen metric cannot support
 * cumulative contribution"* is answered before any of that, by {@see Aggregation}: a share of a
 * total is only meaningful where the parts add to the whole. Revenue and quantity do. A distinct
 * count does not — one customer buying two products is one customer, so the per-product counts
 * sum past the real total and every share would be understated by an amount nobody can see. A
 * margin percentage does not either; percentages have no parts.
 */
final class AbcEngine
{
    public function __construct(private readonly QueryEngine $engine) {}

    /**
     * @param  AnalyticsQuery  $query  One metric, one dimension, no time grain.
     * @return array{ranking: AbcRanking, result: QueryResult}
     *
     * @throws InvalidAnalyticsQuery
     */
    public function run(AnalyticsQuery $query, MetricContext $context, AbcThresholds $thresholds): array
    {
        $definition = $this->eligibleMetric($query);

        // Over every group, never a page: a class is a share of the whole filtered set, and the
        // first page of a catalogue is class A by construction whatever the data says. The page
        // is taken at the end, after the classification, which is the same order
        // `ComparisonEngine` takes it in and for the same reason.
        $result = $this->engine->run($query->overWholeSet(), $context);

        $total = $result->totals[$definition->id] ?? Metric::unavailable('data_not_available');

        if (! $total->isAvailable()) {
            return [
                'ranking' => AbcRanking::unclassifiable(
                    $thresholds,
                    "'{$definition->label}' cannot be added up over this set, so there is no total for a share to be a share of. "
                        .($total->detail ?? 'The figure reports itself unavailable at the level of the whole set.'),
                    "تعذّر جمع '{$definition->labelAr}' على هذه المجموعة، فلا يوجد إجمالي تكون الحصة حصةً منه.",
                    count($result->rows),
                ),
                'result' => $result,
            ];
        }

        return [
            'ranking' => $this->classify($result, $definition, $total, $thresholds, $query, $context),
            'result' => $result,
        ];
    }

    /**
     * The one metric this ranking is of, having refused the ones a share cannot be taken of.
     *
     * @throws InvalidAnalyticsQuery
     */
    private function eligibleMetric(AnalyticsQuery $query): MetricDefinition
    {
        if ($query->grain !== null) {
            throw new InvalidAnalyticsQuery('grain', 'An ABC classification ranks entities against each other over one period. Cutting it by time instead asks which months account for most of the year, which is a different question and is answered by the ordinary query.');
        }

        if ($query->dimensions === []) {
            throw new InvalidAnalyticsQuery('dimension', 'An ABC classification needs something to classify. Name the entity to rank — products, customers, suppliers, brands or categories.');
        }

        if (count($query->metrics) !== 1) {
            throw new InvalidAnalyticsQuery('metric', 'An ABC classification ranks one figure. Two figures are two rankings, and an entity that is class A by revenue may be class C by gross profit — which is worth seeing side by side rather than averaged into one letter.');
        }

        // The columns the answer actually carries, not the figures computed to get there: a ratio
        // is recomputed from its components, so `computedMetrics()` reports three ids for one
        // requested ratio and a count taken off it refuses every ratio for being three figures —
        // which is true of the arithmetic and useless to the person who asked, since the reason a
        // ratio cannot be classified is that a percentage has no parts to apportion.
        $resolved = $query->resolvedMetrics();

        if (count($resolved) !== 1) {
            throw new InvalidAnalyticsQuery('tax', 'The tax breakdown shows a figure net, gross and as tax at once, which is three rankings of the same entities. Ask for one side of tax and classify that.');
        }

        $definition = MetricRegistry::get($resolved[0]);

        if (! in_array($definition->aggregation, [Aggregation::ADDITIVE, Aggregation::SEMI_ADDITIVE], true)) {
            throw new InvalidAnalyticsQuery('metric', $this->whyNot($definition));
        }

        return $definition;
    }

    /**
     * Why a figure cannot carry a cumulative contribution, in the terms of its own class.
     *
     * Semi-additive figures are accepted deliberately, and they are the reason this is not
     * simply {@see Aggregation::totalsBySum()}. Inventory value may not be added across dates —
     * yesterday's balance and today's are the same stock counted twice — but it adds perfectly
     * well across products, and §32 names inventory value as a classification metric in its own
     * right. The thing that would make it wrong is a time grain, which is refused separately and
     * for exactly this reason.
     */
    private function whyNot(MetricDefinition $definition): string
    {
        return match ($definition->aggregation) {
            Aggregation::NON_ADDITIVE => "'{$definition->label}' counts distinct things, so the parts do not add to the whole: an entity counted under two groups is one entity in the total and two in the rows. Ranking it by share would understate every share by the overlap, and nothing on the screen would show by how much.",
            Aggregation::RATIO => "'{$definition->label}' is a ratio. Ratios have no parts to apportion — two entities at 30% do not make 60% of anything — so there is no cumulative contribution to rank. Classify by the figure underneath it instead, and read the ratio beside the class.",
            default => "'{$definition->label}' cannot be apportioned across entities.",
        };
    }

    /**
     * @throws InvalidAnalyticsQuery
     */
    private function classify(
        QueryResult $result,
        MetricDefinition $definition,
        Metric $total,
        AbcThresholds $thresholds,
        AnalyticsQuery $query,
        MetricContext $context,
    ): AbcRanking {
        $positive = [];
        $outside = [];
        $positiveSum = BigDecimal::zero();
        $negativeSum = BigDecimal::zero();

        foreach ($result->rows as $row) {
            $metric = $row->metrics[$definition->id] ?? Metric::unavailable('data_not_available');

            if (! $metric->isAvailable()) {
                $outside[] = new AbcEntry($row->keys, $row->labels, $metric, AbcClass::UNMEASURED);

                continue;
            }

            $value = $this->decimalOf($metric);

            if ($value === null) {
                $outside[] = new AbcEntry($row->keys, $row->labels, $metric, AbcClass::UNMEASURED);

                continue;
            }

            if ($value->isPositive()) {
                $positive[] = ['row' => $row, 'metric' => $metric, 'value' => $value];
                $positiveSum = $positiveSum->plus($value);

                continue;
            }

            if ($value->isNegative()) {
                $negativeSum = $negativeSum->plus($value);
                $outside[] = new AbcEntry($row->keys, $row->labels, $metric, AbcClass::NEGATIVE);

                continue;
            }

            $outside[] = new AbcEntry($row->keys, $row->labels, $metric, AbcClass::ZERO);
        }

        $entities = count($result->rows);

        if ($positive === []) {
            return AbcRanking::unclassifiable(
                $thresholds,
                "Nothing contributed positively to '{$definition->label}' over this period, so there is no contribution to apportion. "
                    .'A cumulative share is a share of something, and a set whose every entity is dormant, negative or unmeasured has nothing for the classes to divide.',
                "لم يساهم أي كيان إيجاباً في '{$definition->labelAr}' خلال هذه الفترة، فلا توجد مساهمة تُقسَّم. "
                    .'فالحصة التراكمية حصةٌ من شيء، والمجموعة التي كل كياناتها خاملة أو سالبة أو غير مقاسة لا شيء فيها لتقسمه الفئات.',
                $entities,
            );
        }

        // Descending by contribution, and the label breaks a tie so the same data gives the same
        // order twice. The order inside a tie must not decide anything, and it does not: a run of
        // equal contributions takes one class for all of its members.
        usort($positive, static function (array $left, array $right): int {
            $byValue = $right['value']->compareTo($left['value']);

            return $byValue !== 0
                ? $byValue
                : strcmp(self::nameOf($left['row']), self::nameOf($right['row']));
        });

        $ranked = $this->walk($positive, $positiveSum, $thresholds);

        return AbcRanking::made(
            entries: array_slice([...$ranked, ...$outside], $query->offset, $query->limit),
            classes: $this->summarise([...$ranked, ...$outside], $definition, $positiveSum, $context),
            thresholds: $thresholds,
            positiveTotal: $this->like($total, $positiveSum, $context),
            negativeTotal: $this->like($total, $negativeSum, $context),
            netTotal: $total,
            totalEntities: $entities,
            rankedEntities: count($ranked),
        );
    }

    /**
     * Walk the ranked entities, accumulating, and never split a tie.
     *
     * A tie is the case §32 asks about that has no neutral answer. Five customers at exactly 20%
     * each, against a threshold of 80, land four in A and the fifth in B purely because the walk
     * reached it last — and which one that is comes down to the alphabet. Two identical customers
     * in different classes is indefensible to the person reading it and flips the day one of them
     * is renamed, so the rule here is that **a run of equal contributions is never split: every
     * member takes the class its first member reached.** The realised share of each class is
     * reported beside the configured threshold, so a class A that came to 100% because of a tie
     * says so rather than quietly disagreeing with the 80 the reader asked for.
     *
     * @param  list<array{row: ResultRow, metric: Metric, value: BigDecimal}>  $positive
     * @return list<AbcEntry>
     */
    private function walk(array $positive, BigDecimal $positiveSum, AbcThresholds $thresholds): array
    {
        $entries = [];
        $cumulative = BigDecimal::zero();
        $runClass = null;
        $runValue = null;

        foreach ($positive as $index => $entity) {
            $share = $entity['value']
                ->multipliedBy(100)
                ->dividedBy($positiveSum, AbcThresholds::SCALE, RoundingMode::HalfUp);

            $tied = $runValue !== null && $runValue->isEqualTo($entity['value']);

            if (! $tied) {
                $runClass = $thresholds->classOf($cumulative);
                $runValue = $entity['value'];
            }

            $cumulative = $cumulative->plus($share);

            $entries[] = new AbcEntry(
                keys: $entity['row']->keys,
                labels: $entity['row']->labels,
                metric: $entity['metric'],
                class: (string) $runClass,
                share: $share,
                cumulative: $cumulative,
                rank: $index + 1,
                tied: $tied,
            );
        }

        return $this->markTieHeads($entries);
    }

    /**
     * A tie takes two entities, so the first of a run is tied as much as the rest of it.
     *
     * `walk` can only see a tie once it reaches the second member, by which time the first has
     * already been recorded. Without this, a run of three reports one untied entity and two tied
     * ones, and a reader checking why three identical products share a class finds the first of
     * them claiming it did not.
     *
     * @param  list<AbcEntry>  $entries
     * @return list<AbcEntry>
     */
    private function markTieHeads(array $entries): array
    {
        foreach ($entries as $index => $entry) {
            if (! $entry->tied || $index === 0) {
                continue;
            }

            $head = $entries[$index - 1];

            if ($head->tied) {
                continue;
            }

            $entries[$index - 1] = new AbcEntry(
                $head->keys,
                $head->labels,
                $head->metric,
                $head->class,
                $head->share,
                $head->cumulative,
                $head->rank,
                tied: true,
            );
        }

        return $entries;
    }

    /**
     * What each class came to, against what the thresholds asked for.
     *
     * @param  list<AbcEntry>  $entries
     * @return array<string, array{count: int, share: BigDecimal|null, contribution: Metric|null}>
     */
    private function summarise(array $entries, MetricDefinition $definition, BigDecimal $positiveSum, MetricContext $context): array
    {
        $summary = [];

        foreach (AbcClass::all() as $class) {
            $summary[$class] = ['count' => 0, 'share' => null, 'contribution' => null];
        }

        $sums = [];

        foreach ($entries as $entry) {
            $summary[$entry->class]['count']++;

            $value = $entry->metric->isAvailable() ? $this->decimalOf($entry->metric) : null;

            if ($value !== null) {
                $sums[$entry->class] = ($sums[$entry->class] ?? BigDecimal::zero())->plus($value);
            }
        }

        $sample = $this->sampleMetric($entries, $definition, $context);

        foreach ($sums as $class => $sum) {
            $summary[$class]['contribution'] = $this->like($sample, $sum, $context);

            if (AbcClass::isRanked($class)) {
                $summary[$class]['share'] = $sum
                    ->multipliedBy(100)
                    ->dividedBy($positiveSum, AbcThresholds::SCALE, RoundingMode::HalfUp);
            }
        }

        return $summary;
    }

    /**
     * A measured metric off the set, used only to learn what kind of value these figures are.
     *
     * @param  list<AbcEntry>  $entries
     */
    private function sampleMetric(array $entries, MetricDefinition $definition, MetricContext $context): Metric
    {
        foreach ($entries as $entry) {
            if ($entry->metric->isAvailable()) {
                return $entry->metric;
            }
        }

        return $definition->isMoney()
            ? Metric::ok(Money::zero($context->reportingCurrency))
            : Metric::ok(BigDecimal::zero());
    }

    /**
     * A subtotal shaped like the figures it was added from — money as money, a count as a count.
     *
     * The state is deliberately the strictest of the figures that make it up rather than always
     * `ok`: a positive subtotal built from rows the engine marked estimated is itself estimated,
     * and reporting it clean would launder the caveat out of the one line most likely to be read.
     */
    private function like(Metric $sample, BigDecimal $value, MetricContext $context): Metric
    {
        $shaped = match (true) {
            $sample->value instanceof Money => Money::of($value, $sample->value->currency),
            is_int($sample->value) => (int) $value->toScale(0, RoundingMode::HalfUp)->__toString(),
            default => $value,
        };

        return $sample->isEstimated()
            ? Metric::estimated($shaped, (string) $sample->basis, basisAr: $sample->basisAr)
            : Metric::ok($shaped);
    }

    private function decimalOf(Metric $metric): ?BigDecimal
    {
        $decimal = $metric->decimal();

        return $decimal === null ? null : BigDecimal::of($decimal);
    }

    /** The readable name of a group, used only to break a tie deterministically. */
    private static function nameOf(ResultRow $row): string
    {
        foreach ($row->labels as $label) {
            if ($label !== null && $label !== '') {
                return $label;
            }
        }

        return implode('|', array_map(static fn ($key): string => (string) $key, $row->keys));
    }
}
