<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCheck;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Reconciliation\FinancialMeasure;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §30 lists twenty-four conditions to monitor and §31 lists eight financial figures to
 * reconcile. This asserts that each one has code behind it.
 *
 * The specification states both lists in prose, which is exactly the shape of requirement that gets
 * two-thirds implemented and reported as done. So the lists are restated here, word for word from
 * the specification, and compared against the registries. A condition dropped during a refactor
 * fails a test instead of disappearing from a report.
 *
 * It also enforces the contract each check has to keep — a key, a dataset, a remediation in both
 * languages — because a finding that reaches a screen without its remediation is a finding nobody
 * can act on, and §30 requires one for every finding.
 */
final class DataQualityCoverageTest extends TestCase
{
    /**
     * §30, verbatim: *"Monitor: synchronization completeness; missing models; missing required
     * fields; missing optional fields; missing historical periods; missing currency rates; invalid
     * currency mappings; missing product costs; unresolved customer relationships; unresolved
     * company relationships; unresolved document relationships; duplicate source identities;
     * unexpected local records; incomplete invoice lines; incomplete order lines; unavailable tax
     * data; invalid unit conversions; missing warehouse mappings; stale records; unsupported
     * subscription data; skipped synchronization records; mapper failures; source schema changes;
     * Odoo reconciliation discrepancies."*
     *
     * @var list<string>
     */
    private const CONDITIONS = [
        'synchronization completeness',
        'missing models',
        'missing required fields',
        'missing optional fields',
        'missing historical periods',
        'missing currency rates',
        'invalid currency mappings',
        'missing product costs',
        'unresolved customer relationships',
        'unresolved company relationships',
        'unresolved document relationships',
        'duplicate source identities',
        'unexpected local records',
        'incomplete invoice lines',
        'incomplete order lines',
        'unavailable tax data',
        'invalid unit conversions',
        'missing warehouse mappings',
        'stale records',
        'unsupported subscription data',
        'skipped synchronization records',
        'mapper failures',
        'source schema changes',
        'Odoo reconciliation discrepancies',
    ];

    /**
     * §31, verbatim, the financial half: *"sales totals; invoiced revenue; payments; receivables;
     * payables; taxes; inventory quantities; inventory value where supported."*
     *
     * @var list<string>
     */
    private const MEASURES = [
        'sales_total',
        'invoiced_revenue',
        'payments',
        'receivables',
        'payables',
        'taxes',
        'inventory_quantity',
        'inventory_value',
    ];

    #[Test]
    public function every_condition_the_specification_names_has_a_check(): void
    {
        $registered = QualityRegistry::conditions();

        foreach (self::CONDITIONS as $condition) {
            self::assertContains(
                $condition,
                $registered,
                "V3 §30 names '{$condition}' and no check is registered for it",
            );
        }

        self::assertSame(
            self::CONDITIONS,
            $registered,
            'the registry should list §30\'s conditions in §30\'s own order, so the two can be read side by side',
        );
    }

    #[Test]
    public function no_check_is_registered_that_the_specification_does_not_name(): void
    {
        foreach (QualityRegistry::conditions() as $condition) {
            self::assertContains(
                $condition,
                self::CONDITIONS,
                "'{$condition}' is registered and V3 §30 does not name it; either the spec moved or the key is misspelt",
            );
        }
    }

    #[Test]
    public function every_check_keeps_the_contract_a_finding_needs(): void
    {
        $keys = [];

        foreach (QualityRegistry::checks() as $check) {
            $class = $check::class;

            self::assertInstanceOf(QualityCheck::class, $check);
            self::assertNotSame('', $check->key(), "{$class} reports no key");
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $check->key(),
                "{$class} should report a lower_snake_case key, which is what an API consumer filters on");
            self::assertNotSame('', $check->dataset(), "{$class} names no affected dataset, which §30 requires");

            $keys[] = $check->key();
        }

        self::assertSame(array_unique($keys), $keys, 'two checks report the same key');
        self::assertCount(count(self::CONDITIONS), $keys);
    }

    #[Test]
    public function every_check_offers_a_remediation_in_both_languages(): void
    {
        foreach (QualityRegistry::checks() as $check) {
            $remediation = (fn (): array => $this->remediation())->call($check);

            self::assertArrayHasKey('en', $remediation, $check::class.' has no English remediation');
            self::assertArrayHasKey('ar', $remediation, $check::class.' has no Arabic remediation');
            self::assertNotSame('', trim($remediation['en']), $check::class.'\'s English remediation is empty');
            self::assertNotSame('', trim($remediation['ar']), $check::class.'\'s Arabic remediation is empty');

            // A remediation an owner can act on says what to do, not that something is wrong.
            self::assertGreaterThan(40, mb_strlen($remediation['en']),
                $check::class.'\'s remediation is too short to tell anybody what to do');
            self::assertGreaterThan(40, mb_strlen($remediation['ar']),
                $check::class.'\'s Arabic remediation is too short to tell anybody what to do');
        }
    }

    #[Test]
    public function a_retry_action_names_a_route_that_exists(): void
    {
        $names = collect(app('router')->getRoutes()->getRoutesByName())->keys()->all();

        foreach (QualityRegistry::checks() as $check) {
            $action = (fn (): ?string => $this->retryAction())->call($check);

            if ($action === null) {
                continue;
            }

            self::assertContains($action, $names,
                $check::class.' offers a retry at '.$action.', which is not a registered route');
        }
    }

    #[Test]
    public function every_financial_measure_the_specification_names_is_declared(): void
    {
        self::assertSame(self::MEASURES, FinancialMeasure::keys(),
            'the reconciliation should declare §31\'s financial measures in §31\'s own order');

        foreach (FinancialMeasure::all() as $key => $measure) {
            self::assertSame($key, $measure['key']);
            self::assertNotSame('', $measure['label'], "{$key} has no English label");
            self::assertNotSame('', $measure['label_ar'], "{$key} has no Arabic label");
            self::assertContains($measure['kind'], ['flow', 'balance'], "{$key} is neither a flow nor a balance");
            self::assertContains($measure['unit'], ['money', 'quantity'], "{$key} is measured in neither money nor a quantity");
            self::assertNotSame([], $measure['metrics'], "{$key} names no metric it affects");
        }
    }

    /**
     * A finding names the metrics it affects, and a name the reader cannot look up is not a name.
     *
     * §30 asks a finding to say which figures it puts in doubt, and §29 asks every figure to be
     * explainable from one dictionary. Those two meet on the screen: each affected metric is
     * drawn as a chip carrying its plain-language label. A check that names an id the registry
     * does not hold leaves the reader a raw token — `gross_margin` where the metric is called
     * `gross_profit` — which reads as a system leaking its own internals, and gives no way to
     * reach the figure being warned about.
     *
     * Ten of the twenty-six checks did exactly that, which is why this test exists rather than a
     * convention. The same applies to §31's measures, which name the metrics a disagreement
     * would move.
     */
    #[Test]
    public function every_metric_a_finding_or_a_measure_names_is_one_the_dictionary_holds(): void
    {
        $known = array_keys(MetricRegistry::all());
        self::assertNotSame([], $known, 'the metric registry should not be empty');

        foreach (QualityRegistry::checks() as $check) {
            foreach ($check->affectedMetrics() as $metric) {
                self::assertContains($metric, $known,
                    $check::class.' says it affects "'.$metric.'", which is not a metric. A reader '
                    .'is shown this as a chip and cannot look it up.');
            }
        }

        foreach (FinancialMeasure::all() as $key => $measure) {
            foreach ($measure['metrics'] as $metric) {
                self::assertContains($metric, $known,
                    'the '.$key.' measure says it affects "'.$metric.'", which is not a metric.');
            }
        }
    }

    /**
     * §30: *"If providing a quality score, publish its weighted methodology, denominator, unknown
     * coverage, and limitations."* This platform publishes no score, and this is the test that
     * keeps it that way: adding one without the four things beside it fails here.
     */
    #[Test]
    public function the_four_states_stay_four_and_none_of_them_is_a_score(): void
    {
        self::assertSame(
            ['confirmed', 'warning', 'unknown', 'healthy'],
            Finding::STATES,
            '§30 asks for confirmed discrepancies, warnings, unknowns and healthy checks kept apart',
        );

        self::assertSame(
            ['critical', 'high', 'medium', 'low', 'none'],
            Finding::SEVERITIES,
        );
    }
}
