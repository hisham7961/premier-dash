<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Navigation\DrilldownRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §20's second half: a figure that cannot be opened must say how it was derived.
 *
 * The first half — every figure that offers a drilldown names a target that exists, whose route
 * exists, whose permission is the one the route enforces — is `DrilldownRegistryTest`'s. This is the
 * other side of it. A figure with no drilldown was honest and silent: a reader clicking a ratio got
 * nothing, and nothing told them why nothing. §20 asks for the explanation in that case, and the
 * registry had none to give.
 *
 * The sentence is built from the components rather than written beside them, which is what makes it
 * worth testing as a rule rather than as a list. Every derived figure here is derived the same two
 * ways — a ratio of two metrics or the difference of two — so a hand-written derivation would be a
 * second statement of the same arithmetic, and the two would part company the first time a
 * numerator was renamed.
 */
final class DerivationCoverageTest extends TestCase
{
    #[Test]
    public function every_figure_either_opens_into_records_or_says_how_it_was_derived(): void
    {
        $silent = [];

        foreach (MetricRegistry::all() as $id => $metric) {
            if ($metric->drilldown === null && $metric->derivation()['en'] === null) {
                $silent[] = $id;
            }
        }

        self::assertSame(
            [],
            $silent,
            'These figures can neither be opened nor explained, which §20 asks them not to be: '
                .implode(', ', $silent),
        );
    }

    #[Test]
    public function every_derivation_names_its_components_rather_than_their_ids(): void
    {
        /*
         * The failure this guards is quiet. `labelsOf()` falls back to the component's id when the
         * registry does not hold it, deliberately — a catalogue should not 500 because a ratio
         * names a metric that was renamed — so a broken reference shows up as a sentence reading
         * "gross_profit divided by revenue_with_cost" on the owner's screen. Visible, but only to
         * whoever is looking at that screen in that language. Here instead.
         */
        foreach (MetricRegistry::all() as $id => $metric) {
            $components = match (true) {
                $metric->ratio !== null => [$metric->ratio['numerator'], $metric->ratio['denominator']],
                $metric->difference !== null => [$metric->difference['minuend'], $metric->difference['subtrahend']],
                default => [],
            };

            foreach ($components as $component) {
                self::assertArrayHasKey(
                    $component,
                    MetricRegistry::all(),
                    "`{$id}` is derived from `{$component}`, which the registry does not hold.",
                );

                self::assertStringNotContainsString(
                    $component,
                    (string) $metric->derivation()['en'],
                    "`{$id}`'s derivation names `{$component}` by its id, so the component was renamed out from under it.",
                );
            }
        }
    }

    #[Test]
    public function every_derivation_is_written_in_both_languages(): void
    {
        foreach (MetricRegistry::all() as $id => $metric) {
            $derivation = $metric->derivation();

            if ($derivation['en'] === null) {
                self::assertNull($derivation['ar'], "`{$id}` has an Arabic derivation and no English one.");

                continue;
            }

            self::assertNotNull($derivation['ar'], "`{$id}` has an English derivation and no Arabic one.");
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $derivation['ar'], "`{$id}`'s Arabic derivation is not Arabic.");
            self::assertStringEndsWith('.', $derivation['en'], "`{$id}`'s derivation is not a sentence.");
        }
    }

    #[Test]
    public function a_percentage_says_it_is_one_and_a_plain_ratio_does_not(): void
    {
        // The scale is the part a reader cannot infer from the component names. A margin and an
        // average order value are both one money figure over another, and only one of them is a
        // percentage; a sentence that left the ×100 out would describe both identically.
        $margin = MetricRegistry::all()['margin_percent']->derivation();
        $average = MetricRegistry::all()['average_order_value']->derivation();

        self::assertStringContainsString('as a percentage', (string) $margin['en']);
        self::assertStringNotContainsString('as a percentage', (string) $average['en']);

        // And the one scale that is not a constant: the reporting period's own length.
        $cover = MetricRegistry::all()['stock_cover_days']->derivation();

        self::assertStringContainsString('days in the period', (string) $cover['en']);
        self::assertSame(MetricDefinition::SCALE_DAYS, MetricRegistry::all()['stock_cover_days']->ratio['scale']);
    }

    #[Test]
    public function the_derivation_travels_in_the_catalogue_payload(): void
    {
        // Served, not merely computable. A sentence the API does not publish explains nothing to
        // anyone.
        $payload = MetricRegistry::all()['margin_percent']->jsonSerialize();

        self::assertArrayHasKey('derivation', $payload);
        self::assertArrayHasKey('derivation_ar', $payload);
        self::assertStringContainsString('divided by', (string) $payload['derivation']);

        $traceable = MetricRegistry::all()['revenue']->jsonSerialize();

        self::assertNull($traceable['derivation']);
        self::assertNotNull($traceable['drilldown']);
    }

    #[Test]
    public function a_figure_that_can_be_opened_may_also_explain_itself(): void
    {
        /*
         * Stated as a test because the opposite rule is the tempting one, and it is wrong.
         *
         * A derived figure over a single source traces to that source's records perfectly well:
         * `delivery_on_time_rate` is two counts of transfers over one another, and the transfers
         * list is exactly what a reader clicking it wants. Offering the sentence as well is not a
         * contradiction — the link says which records, the sentence says what was done to them.
         *
         * Writing this file first assumed a figure should offer one or the other, which would have
         * stripped the link off thirteen shipped ratios to satisfy a rule nobody asked for.
         */
        $both = [];

        foreach (MetricRegistry::all() as $id => $metric) {
            if ($metric->drilldown !== null && $metric->derivation()['en'] !== null) {
                $both[] = $id;
            }
        }

        self::assertNotEmpty($both, 'No figure offers both a record list and a derivation, which is a regression.');
        self::assertContains('delivery_on_time_rate', $both);
    }

    #[Test]
    public function the_one_figure_with_no_record_list_is_the_one_whose_sides_have_no_shared_source(): void
    {
        /*
         * `expense_to_revenue` is the only figure in the registry that cannot be opened, and the
         * reason is specific rather than an oversight: its numerator is journal lines on expense
         * accounts and its denominator is customer invoice lines. There is no single list whose
         * rows are the figure — the ledger list is half of it and the invoice list the other half
         * — so it declares neither and explains itself instead, which is precisely the case §20
         * added the explanation for.
         *
         * Asserted as "the one", so a second silent figure arriving is a failing test rather than a
         * figure nobody can follow.
         */
        $unopenable = array_keys(array_filter(
            MetricRegistry::all(),
            static fn (MetricDefinition $m): bool => $m->drilldown === null,
        ));

        self::assertSame(['expense_to_revenue'], $unopenable);
        self::assertNotNull(MetricRegistry::all()['expense_to_revenue']->derivation()['en']);
    }

    #[Test]
    public function every_drilldown_a_figure_declares_is_still_a_registered_target(): void
    {
        // Six figures were given a target in the same commit as the derivations, because they trace
        // to records perfectly well and simply had none declared — four to `orders` and two to
        // `invoices`. Asserted here as well as in `DrilldownRegistryTest` because that test
        // iterates the registry and this one would catch a target removed from under them.
        foreach (['line_count', 'gross_sales', 'cost_of_sales', 'revenue_with_cost'] as $id) {
            self::assertSame('orders', MetricRegistry::all()[$id]->drilldown);
        }

        foreach (['invoiced_revenue_gross_of_returns', 'settled_amount'] as $id) {
            self::assertSame('invoices', MetricRegistry::all()[$id]->drilldown);
        }

        self::assertArrayHasKey('orders', DrilldownRegistry::all());
        self::assertArrayHasKey('invoices', DrilldownRegistry::all());
    }
}
