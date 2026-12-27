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
 * reconcile. This asserts that each one has code behind it, and that anything monitored beyond
 * §30's twenty-four was added deliberately rather than drifted in.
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
     * The conditions no test seeds a tripping fixture for, as measured when this guard was
     * written. Every name here is a predicate nobody has ever watched fire.
     *
     * Eleven of twenty-four. Shrinking this list is the work; the list itself only makes sure
     * nobody can believe it is already done.
     *
     * @var list<string>
     */
    private const UNEXERCISED = [
        'InvalidCurrencyMappings',
        'MissingModels',
        'MissingOptionalFields',
        'MissingRequiredFields',
        'OdooReconciliationDiscrepancies',
        'UnresolvedCustomerRelationships',
    ];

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
     * Conditions the owner asked for after V3, in the order they were asked for.
     *
     * §30's list is fixed: its wording is the specification's and a change to it is a change to the
     * specification. This one is not, and keeping the two apart is what lets the test above compare
     * §30 to the registry word for word while still letting the registry grow.
     *
     *  - *accounting lines mirrored as invoice lines* — the owner reported a production invoice
     *    showing six lines where two were sold, and asked for "reusable integrity checks" covering
     *    "misclassification" and "quantity multiplication" in the Data Quality Center rather than
     *    in a monitor of its own. One check answers both: the misclassification is the cause and the
     *    multiplied quantity is its only visible effect.
     *  - *down payments counted as units sold* — the same investigation's second finding. A deposit
     *    is an ordinary `display_type = 'product'` line at quantity 1, so the check above cannot
     *    see it: the row is a line of the document and belongs in its revenue. Only
     *    `is_downpayment` tells it from a carton, and a row mirrored before that field was asked
     *    for carries no answer at all, which is an unknown rather than a clean bill.
     *  - *down payments on orders counted as units* — the same question about orders. Odoo keeps a down
     *    payment on the order as a line of its own, and it was counted there after the invoices had been
     *    put right.
     *  - *legal duties without evidence*, *places without approved legal rules* and *legal records not
     *    ready* came with the Legal and Compliance Center: how much of the evidence, the rules and
     *    the records is there belongs on the one page that says how good the data is.
     *  - *sources without a company* and the seven after it came with the connectivity center: what a
     *    connected source tells is asked the same questions on the same page.
     *  - *tax figures that do not agree* belongs there for the same reason: tax is kept in three places,
     *    in the books, by the approved rules and on the register of returns, assessments and entries.
     *  - *expenses of a kind not known* came with the owner's decision that such an expense stays unknown
     *    until two people have said what it is, and is warned of here until then.
     *
     * @var list<string>
     */
    private const ADDED_AFTER_V3 = [
        'accounting lines mirrored as invoice lines',
        'down payments counted as units sold',
        'down payments on orders counted as units',
        'legal duties without evidence',
        'places without approved legal rules',
        'legal records not ready',
        'own books not known to be complete',
        'tax figures that do not agree',
        'expenses of a kind not known',
        'sources without a company',
        'sources that are no longer read',
        'days missing between readings',
        'rows that could not be used',
        'contradictory records',
        'facts without an approved source',
        'sources that changed their data',
        'matching cases without evidence',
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
            [...self::CONDITIONS, ...self::ADDED_AFTER_V3],
            $registered,
            'the registry should list §30\'s conditions first and in §30\'s own order, so the two can '
            .'be read side by side, and anything added since after them',
        );
    }

    #[Test]
    public function no_check_is_registered_that_is_neither_named_nor_declared(): void
    {
        $allowed = [...self::CONDITIONS, ...self::ADDED_AFTER_V3];

        foreach (QualityRegistry::conditions() as $condition) {
            self::assertContains(
                $condition,
                $allowed,
                "'{$condition}' is registered and neither V3 §30 nor ADDED_AFTER_V3 names it; either "
                .'the spec moved, the key is misspelt, or a condition was added without saying who '
                .'asked for it',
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
        self::assertCount(count(self::CONDITIONS) + count(self::ADDED_AFTER_V3), $keys);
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

    /**
     * Which conditions are exercised against a seeded mirror, and which are only inspected.
     *
     * This file is the Data Quality Center's only exhaustive test, and by construction it never
     * calls `run()`: it holds each check's shape, its place in §30's list and its finding contract.
     * That is worth having and it is also what made the gap invisible. An inverted predicate in a
     * check nothing runs would pass every test in the repository.
     *
     * The tests in `tests/Feature/Quality/` do run them, and `DataQualityCenterTest` said of itself
     * "Each check is exercised against a mirror seeded to trip exactly that condition and nothing
     * else" — of twenty-four conditions, thirteen. So the sentence a reader trusted to mean the
     * conditions were behaviourally covered was true of about half of them.
     *
     * This asserts the split rather than hiding it. `UNEXERCISED` is the honest list, and the
     * assertion fails in both directions:
     *
     *  - a check that gains behavioural coverage must be removed from the list, so the list cannot
     *    quietly grow stale and keep excusing work that has been done;
     *  - a check that is added, or loses its coverage, must be added to the list deliberately —
     *    which is the moment somebody decides whether to write the test instead.
     *
     * Coverage is read as "some test under `tests/` constructs the class and calls it", which is
     * crude. It cannot tell a seeded condition from a fabricated finding, so a name off this list
     * is a claim that somebody looked, not a proof. The list is the floor, not the ceiling.
     */
    #[Test]
    public function every_condition_is_either_exercised_or_listed_as_unexercised(): void
    {
        $exercised = [];
        $unexercised = [];

        foreach (array_keys(QualityRegistry::all()) as $key) {
            $class = (new \ReflectionClass(QualityRegistry::all()[$key]))->getShortName();

            if ($this->isConstructedByATest($class)) {
                $exercised[] = $class;
            } else {
                $unexercised[] = $class;
            }
        }

        sort($exercised);
        sort($unexercised);

        self::assertNotEmpty($exercised, 'no condition is exercised at all — this guard is vacuous');

        self::assertSame(
            self::UNEXERCISED,
            $unexercised,
            "The set of Data Quality conditions with no behavioural test has moved.\n"
            .'Exercised ('.count($exercised).' of '.count($exercised) + count($unexercised).'): '
            .implode(', ', $exercised)."\n"
            .'Not exercised: '.implode(', ', $unexercised)."\n\n"
            ."If a condition gained a test, take it off UNEXERCISED. If one lost its test or a new\n"
            ."condition was added, write the test — or add it to UNEXERCISED deliberately, which is\n"
            .'a decision rather than an oversight.',
        );
    }

    /**
     * Whether any test under `tests/` constructs this check.
     *
     * `new <Check>` rather than the class name alone: `MissingRequiredFields` and
     * `MissingOptionalFields` both appear in `tests/Feature/Odoo/Odoo19SyncCompatibilityTest.php`,
     * one as a sync error code string and one as a test method name, and neither is this check.
     * `SyncCompleteness` appears as `VerifySyncCompleteness::class`, which is a job. Matching the
     * constructor is what tells a condition that is run from a word that looks like one.
     */
    private function isConstructedByATest(string $class): bool
    {
        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            if (preg_match('/\bnew\s+'.$class.'\b/', (string) file_get_contents($file->getPathname())) === 1) {
                return true;
            }
        }

        return false;
    }
}
