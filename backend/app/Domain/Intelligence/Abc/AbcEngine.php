<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\FactSource;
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
        return $this->ranked($this->engine->run($query->overWholeSet(), $context), $definition, $context, $thresholds);
    }

    /** @return array{ranking: AbcRanking, result: QueryResult} */
    private function ranked(QueryResult $result, MetricDefinition $definition, MetricContext $context, AbcThresholds $thresholds): array
    {
        $total = $result->totals[$definition->id] ?? Metric::unavailable('data_not_available');

        if (! $total->isAvailable()) {
            // The figure's own sentence: books nobody has read yet are not books that cannot be added.
            $why = $total->explained();

            return [
                'ranking' => AbcRanking::unclassifiable(
                    $thresholds,
                    "'{$definition->label}' cannot be added up over this set, so there is no total for a share to be a share of. "
                        .($why['en'] ?? 'The figure reports itself unavailable at the level of the whole set.'),
                    "تعذّر جمع '{$definition->labelAr}' على هذه المجموعة، فلا يوجد إجمالي تكون الحصة حصةً منه. "
                        .($why['ar'] ?? 'والرقم نفسه غير متاح على مستوى المجموعة كلها.'),
                    count($result->rows),
                ),
                'result' => $result,
            ];
        }

        return [
            'ranking' => $this->classify($result, $definition, $total, $thresholds, $context),
            'result' => $result,
        ];
    }

    /**
     * The same classification over two periods, paired entity by entity.
     *
     * §32 asks for comparison between periods, and the reason it is the most useful thing on this
     * screen is one row: a product that was class A and is now class C. The contribution figures
     * beside it may both look unremarkable — a fall from 30% of the catalogue to 3% of a smaller
     * catalogue can be two ordinary-looking numbers — and the letters are what make it obvious.
     *
     * Each period is classified against **its own** positive total, not against a shared one. A
     * class is a statement about an entity's place among its contemporaries, so a catalogue that
     * halved has the same class A as one that doubled; measuring this period's entities against
     * last period's total would report every one of them as having declined in a bad quarter and
     * as having improved in a good one, which is a statement about the quarter and not about them.
     *
     * @param  string  $mode  A {@see ComparisonMode}.
     * @return array{current: AbcRanking, comparison: AbcRanking, movements: list<array<string, mixed>>, paired: int, meta: array<string, mixed>}
     *
     * @throws InvalidAnalyticsQuery
     */
    public function compare(
        AnalyticsQuery $query,
        MetricContext $context,
        AbcThresholds $thresholds,
        string $mode,
        ?string $start = null,
        ?string $end = null,
    ): array {
        $definition = $this->eligibleMetric($query);
        $this->refuseSnapshot($definition);

        $range = ComparisonMode::resolve($mode, $context->range, $start, $end);

        if ($range === null) {
            throw new InvalidAnalyticsQuery('compare', 'No comparison was asked for.', arabic: 'لم تُختر فترة للمقارنة.');
        }

        // Asked together, so that what an entity contributed is in one unit in both periods.
        [$current, $earlier] = $this->engine->runBeside($query->overWholeSet(), $context, $context->withRange($range));
        $now = $this->ranked($current, $definition, $context, $thresholds)['ranking'];
        $before = $this->ranked($earlier, $definition, $context->withRange($range), $thresholds)['ranking'];

        $movements = $this->pair($now, $before);

        return [
            'current' => $now->paged($query->offset, $query->limit),
            'comparison' => $before->paged($query->offset, $query->limit),
            'movements' => array_slice($movements, $query->offset, $query->limit),
            'paired' => count($movements),
            'meta' => [
                'mode' => $mode,
                'mode_label' => ComparisonMode::labels()[$mode] ?? null,
                'current_range' => $context->range,
                'comparison_range' => $range,
                'comparable_length' => $context->range->days() === $range->days(),
                'movement_catalogue' => AbcMovement::catalogue(),
                'classed_separately' => 'Each period is classified against its own contribution. A class says where an entity stood among its contemporaries, so a catalogue that halved has the same class A as one that doubled, and a movement here is a change of standing rather than of size.',
                'classed_separately_ar' => 'تُصنَّف كل فترة على أساس مساهمتها هي. فالفئة تقول أين وقف الكيان بين أقرانه في فترته، فالقائمة التي انكمشت إلى النصف لها الفئة أ نفسها التي للقائمة التي تضاعفت، والحركة هنا تغيُّر موقع لا تغيُّر حجم.',
            ],
        ];
    }

    /**
     * A balance has no second period to be set beside.
     *
     * The same refusal `ComparisonEngine` makes, for the same reason and in the same voice: a
     * snapshot source takes no date filter at all, so running the question over a shifted range
     * reads today's rows a second time. The answer would not be "the standing has not changed",
     * it would be today's standing printed twice and reported as a movement of nothing — and in a
     * ranking that is worse than in a figure, because every entity would read `unchanged`, which
     * is exactly what a reader checking for movement is looking to be told.
     *
     * @throws InvalidAnalyticsQuery
     */
    private function refuseSnapshot(MetricDefinition $definition): void
    {
        if (FactSource::isSnapshot($definition->source)) {
            throw new InvalidAnalyticsQuery(
                'compare',
                "'{$definition->label}' is stock as it stands now, not a flow. Two periods of it are the same balance read twice, so every entity would report the same class in both and nothing in the answer would say why.",
                arabic: "«{$definition->labelAr}» رصيد قائم الآن وليس حركة على مدى فترة، فلا يُعرف كم كان في فترة سابقة حتى يُقارن به.",
            );
        }
    }

    /**
     * Line the two periods' entities up, keeping those that appear in only one of them.
     *
     * An entity missing from one side is kept rather than dropped, which is the whole value of
     * pairing: a product that sold last quarter and not this one is the row worth reading, and it
     * is exactly the row a join of the two pages would lose. Ordered by this period's rank, with
     * what has left the ranking after it — a reader scans from the top either way.
     *
     * @return list<array<string, mixed>>
     */
    private function pair(AbcRanking $now, AbcRanking $before): array
    {
        $earlier = [];

        foreach ($before->entries as $entry) {
            $earlier[$entry->fingerprint()] = $entry;
        }

        $rows = [];

        foreach ($now->entries as $entry) {
            $was = $earlier[$entry->fingerprint()] ?? null;
            unset($earlier[$entry->fingerprint()]);
            $rows[] = $this->movementRow($entry->keys, $entry->labels, $entry, $was);
        }

        foreach ($earlier as $entry) {
            $rows[] = $this->movementRow($entry->keys, $entry->labels, null, $entry);
        }

        usort($rows, static fn (array $left, array $right): int => ($left['rank'] ?? PHP_INT_MAX) <=> ($right['rank'] ?? PHP_INT_MAX));

        return $rows;
    }

    /**
     * @param  array<string, scalar|null>  $keys
     * @param  array<string, string|null>  $labels
     * @return array<string, mixed>
     */
    private function movementRow(array $keys, array $labels, ?AbcEntry $now, ?AbcEntry $before): array
    {
        $movement = AbcMovement::between($before?->class, $now?->class);

        return [
            'keys' => $keys,
            'labels' => $labels,
            'rank' => $now?->rank,
            'class' => $now?->class,
            'class_before' => $before?->class,
            'movement' => $movement,
            'movement_label' => $movement === null ? null : AbcMovement::label($movement)['en'],
            'movement_label_ar' => $movement === null ? null : AbcMovement::label($movement)['ar'],
            'contribution' => $now?->metric,
            'contribution_before' => $before?->metric,
            'share' => $now?->share?->toScale(4, RoundingMode::HalfUp)->__toString(),
            'share_before' => $before?->share?->toScale(4, RoundingMode::HalfUp)->__toString(),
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
            throw new InvalidAnalyticsQuery('grain', 'An ABC classification ranks entities against each other over one period. Cutting it by time instead asks which months account for most of the year, which is a different question and is answered by the ordinary query.', arabic: 'يرتّب هذا التصنيف العناصر خلال فترة واحدة، فلا يُقسَّم على الأشهر أو الأيام.');
        }

        if ($query->dimensions === []) {
            throw new InvalidAnalyticsQuery('dimension', 'An ABC classification needs something to classify. Name the entity to rank — products, customers, suppliers, brands or categories.', arabic: 'اختر ما تريد تصنيفه: المنتجات أو العملاء أو المورّدين أو العلامات التجارية أو الفئات.');
        }

        if (count($query->metrics) !== 1) {
            throw new InvalidAnalyticsQuery('metric', 'An ABC classification ranks one figure. Two figures are two rankings, and an entity that is class A by revenue may be class C by gross profit — which is worth seeing side by side rather than averaged into one letter.', arabic: 'يُبنى التصنيف على مؤشر واحد. اختر مؤشراً واحداً، ثم أعد التصنيف بغيره إن أردت المقارنة.');
        }

        // The columns the answer actually carries, not the figures computed to get there: a ratio
        // is recomputed from its components, so `computedMetrics()` reports three ids for one
        // requested ratio and a count taken off it refuses every ratio for being three figures —
        // which is true of the arithmetic and useless to the person who asked, since the reason a
        // ratio cannot be classified is that a percentage has no parts to apportion.
        $resolved = $query->resolvedMetrics();

        if (count($resolved) !== 1) {
            throw new InvalidAnalyticsQuery('tax', 'The tax breakdown shows a figure net, gross and as tax at once, which is three rankings of the same entities. Ask for one side of tax and classify that.', arabic: 'اختر المبالغ مع الضريبة أو من دونها، لأن التصنيف يُبنى على رقم واحد.');
        }

        $definition = MetricRegistry::get($resolved[0]);

        if (! in_array($definition->aggregation, [Aggregation::ADDITIVE, Aggregation::SEMI_ADDITIVE], true)) {
            throw new InvalidAnalyticsQuery('metric', $this->whyNot($definition), arabic: $this->whyNotInArabic($definition));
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

    private function whyNotInArabic(MetricDefinition $definition): string
    {
        return match ($definition->aggregation) {
            Aggregation::NON_ADDITIVE => "«{$definition->labelAr}» عدد لأشياء قد يتكرر الواحد منها في أكثر من مجموعة، فلا يصح توزيعه حصصاً بينها.",
            Aggregation::RATIO => "«{$definition->labelAr}» نسبة، والنسب لا تُجمع ولا تُوزَّع حصصاً. صنّف بالرقم الذي تُحسب منه، واقرأ النسبة إلى جانبه.",
            default => "لا يمكن توزيع «{$definition->labelAr}» حصصاً بين العناصر.",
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
            entries: [...$ranked, ...$outside],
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
        $rowsOf = [];

        foreach ($entries as $entry) {
            $summary[$entry->class]['count']++;
            $rowsOf[$entry->class][] = $entry;

            $value = $entry->metric->isAvailable() ? $this->decimalOf($entry->metric) : null;

            if ($value !== null) {
                $sums[$entry->class] = ($sums[$entry->class] ?? BigDecimal::zero())->plus($value);
            }
        }

        foreach ($sums as $class => $sum) {
            // Both the shape and the state of a class subtotal are read off that class's OWN rows.
            // One sample drawn over the whole list would stamp the first row's caveat on every
            // class — badging a class that holds no estimated row with a basis sentence describing
            // a row that is not in it — and would publish a class that does hold one as clean
            // whenever some earlier class happened to be measured. Both directions are wrong, and
            // the second launders the caveat out of the line most likely to be read.
            $summary[$class]['contribution'] = $this->like(
                $this->sampleMetric($rowsOf[$class], $definition, $context),
                $sum,
                $context,
            );

            if (AbcClass::isRanked($class)) {
                $summary[$class]['share'] = $sum
                    ->multipliedBy(100)
                    ->dividedBy($positiveSum, AbcThresholds::SCALE, RoundingMode::HalfUp);
            }
        }

        return $summary;
    }

    /**
     * A measured metric off the set, used to learn what kind of value these figures are — and,
     * where one of them is an estimate, which estimate the subtotal has to carry.
     *
     * The strictest measured state present wins, so a set holding one estimated row returns that
     * row rather than the first measured one: {@see self::like()} takes both the shape and the
     * state from what comes back, and a subtotal is only as clean as the strictest row in it.
     *
     * @param  list<AbcEntry>  $entries
     */
    private function sampleMetric(array $entries, MetricDefinition $definition, MetricContext $context): Metric
    {
        $measured = null;

        foreach ($entries as $entry) {
            if (! $entry->metric->isAvailable()) {
                continue;
            }

            if ($entry->metric->isEstimated()) {
                return $entry->metric;
            }

            $measured ??= $entry->metric;
        }

        if ($measured !== null) {
            return $measured;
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
