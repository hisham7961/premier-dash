<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A money figure has to say what it was measured from.
 *
 * Two engines compute money in this product and they answer different questions. The ledger
 * engine reads posted journal entries; the BI engine reads confirmed sales order lines, at the
 * quantity **ordered**. For a business that confirms orders in one month and ships them in the
 * next, the two differ by roughly a month's trading — permanently, with neither wrong.
 *
 * Until 2026-12-15 both published `Gross profit`, byte for byte, and the order-line figure was
 * labelled `Revenue` while the invoiced figure beside it was labelled `Invoiced total`. A column
 * header in an exported spreadsheet carries no surrounding context, and neither does a push
 * notification: the label is the only thing that travels with the number. So the label has to
 * carry the basis.
 *
 * This file measures that as a property rather than as a list, so a metric added next year is
 * held to it too. `docs/v2/PROFIT.md` is the reasoning; this is the enforcement.
 */
final class MetricBasisLabelTest extends TestCase
{
    /**
     * Words that promise an accounting figure. A label containing one of these, on a metric read
     * from order lines, is a claim the data does not support unless it also names its basis.
     *
     * `cost` is here because `cost_of_sales` exists on both engines.
     */
    private const ACCOUNTING_WORDS = ['revenue', 'sales', 'profit', 'margin', 'cost'];

    /** English and Arabic, because a reader of one has no access to the other. */
    private const BASIS_EN = '(orders)';

    private const BASIS_AR = 'حسب أوامر البيع';

    #[Test]
    public function every_money_figure_read_from_order_lines_names_its_basis(): void
    {
        $checked = [];

        foreach (MetricRegistry::all() as $metric) {
            if ($metric->source !== FactSource::SALES_LINES) {
                continue;
            }

            if ($metric->valueType !== ValueType::MONEY && $metric->valueType !== ValueType::PERCENT) {
                continue;
            }

            $label = mb_strtolower($metric->label);

            $promises = array_filter(
                self::ACCOUNTING_WORDS,
                static fn (string $word): bool => str_contains($label, $word),
            );

            if ($promises === []) {
                continue;
            }

            // A metric whose label already says "order" has named its basis in plain words —
            // `average_order_value` needs no parenthesis to be honest about what it averaged.
            if (str_contains($label, 'order')) {
                $checked[] = $metric->id;

                continue;
            }

            self::fail(sprintf(
                'Metric `%s` is labelled "%s" and read from confirmed order lines. A reader of an '
                .'export column or a push notification sees that label alone. Name the basis — '
                .'"%s" in English and "%s" in Arabic — or rename it so it does not promise an '
                .'accounting figure. See docs/v2/PROFIT.md.',
                $metric->id,
                $metric->label,
                self::BASIS_EN,
                self::BASIS_AR,
            ));
        }

        // The rule has to actually be reaching metrics. An empty pass would be a green light with
        // nothing behind it, which is the failure mode this whole audit pass exists to prevent.
        self::assertGreaterThanOrEqual(
            8,
            count($checked),
            'The basis rule matched almost nothing, so it is not being enforced. Check the filter.',
        );
    }

    #[Test]
    public function the_arabic_label_names_the_basis_whenever_the_english_one_does(): void
    {
        $pairs = 0;

        foreach (MetricRegistry::all() as $metric) {
            if (! str_contains($metric->label, self::BASIS_EN)) {
                continue;
            }

            $pairs++;

            self::assertStringContainsString(
                self::BASIS_AR,
                $metric->labelAr,
                sprintf(
                    'Metric `%s` names its basis in English ("%s") and not in Arabic ("%s"). '
                    .'Arabic is this product\'s default locale, and a reader of it has no English '
                    .'label to fall back on.',
                    $metric->id,
                    $metric->label,
                    $metric->labelAr,
                ),
            );
        }

        self::assertGreaterThanOrEqual(6, $pairs, 'No label carries the basis. Check the marker.');
    }

    #[Test]
    public function the_two_engines_never_label_a_shared_money_figure_the_same_way(): void
    {
        $books = KpiDefinitions::all();
        $shared = [];

        foreach (MetricRegistry::all() as $metric) {
            // The ledger engine keys gross margin as `gross_margin_percent`; the BI engine as
            // `margin_percent`. Same quantity, different id, so the id alone would miss it.
            $id = $metric->id === 'margin_percent' ? 'gross_margin_percent' : $metric->id;

            if (! isset($books[$id])) {
                continue;
            }

            // One money id is exempt, and the exemption is the interesting part. The two engines
            // compute `average_order_value` from the same confirmed orders on the same dates —
            // the ledger engine over order headers, the BI engine over their lines — so there is
            // no divergence of basis to name. It is the one place where the audit's charge of a
            // *duplicated* calculation is arguably right rather than a misreading, and the
            // answer to a duplicate is not a longer label: it is a test that the two agree.
            // `ProfitBasisTest::on_one_clean_trade_every_shared_id_gives_the_same_answer` is
            // that test. If this entry is ever removed, that one has to say why.
            if ($id === 'average_order_value') {
                $shared[] = $id;

                continue;
            }

            // Operating expenses is exempt for the same reason and on the same terms. The BI
            // engine's entry was added so the explorer could *group* a figure the dashboard had
            // published since V2 and could only ever show as one total; it reads the same posted
            // journal lines, on the same accounting date, with the same cost-of-revenue exclusion
            // taken from the same `AccountingEntryLine::COGS_TYPES`. There is no difference of
            // basis to name, so a second wording would invent one — a report headed "Expenses by
            // account" that did not add up to "Operating expenses" beside it is precisely the
            // confusion this test exists to prevent, and giving the two different names would
            // cause it rather than cure it.
            //
            // What makes the shared label safe is a test that the two agree on real lines:
            // `ExpenseBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines`.
            // If this entry is ever removed, that one has to say why.
            if ($id === 'operating_expenses') {
                $shared[] = $id;

                continue;
            }

            // Revenue in the ledger is exempt on exactly the same terms, and was added for the same
            // reason one milestone later: V3 §37 asks for budgets by revenue category, a budget
            // needs a measured actual, and the ledger engine could publish this total but never cut
            // it. The BI entry reads the same posted income lines, on the same accounting date, with
            // the same credits-less-debits arithmetic. There is no difference of basis to name, and
            // a report headed "Revenue by account" that did not add up to "Revenue in the ledger"
            // beside it is the confusion this test exists to prevent.
            //
            // What makes the shared label safe is the test that the two agree on real lines:
            // `LedgerRevenueBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines`.
            // If this entry is ever removed, that one has to say why.
            if ($id === 'ledger_revenue') {
                $shared[] = $id;

                continue;
            }

            // Operating profit and the expenses of a kind not known are read from the same posted lines on
            // the same date by both engines, and one figure has one name. That they agree, whatever kind
            // is approved: `ExpensesOfUnknownKindTest::the_dashboard_and_the_reports_say_the_same_operating_profit`.
            if (in_array($id, ['operating_profit', 'unclassified_expenses'], true)) {
                $shared[] = $id;

                continue;
            }

            // Counts are exempt, and that is a finding rather than a loophole. `order_count` is
            // declared by both engines: the ledger engine counts orders in state sale or done,
            // the BI engine counts distinct order ids on their lines. Those are the same orders,
            // so the same label over them is honest — an identical Arabic label for that id is
            // correct and this test used to fail on it. What cannot share a label is a figure in
            // money or per cent, because there a difference of basis is a difference of number.
            if ($metric->valueType !== ValueType::MONEY && $metric->valueType !== ValueType::PERCENT) {
                continue;
            }

            $shared[] = $id;

            self::assertNotSame(
                $books[$id]['name'],
                $metric->label,
                sprintf('`%s` is published by both engines under one English label.', $id),
            );

            self::assertNotSame(
                $books[$id]['name_ar'],
                $metric->labelAr,
                sprintf('`%s` is published by both engines under one Arabic label.', $id),
            );
        }

        // Four money or per-cent ids are declared by both engines today under two labels each:
        // cost of sales, gross profit, gross margin and collections. Five more are declared under
        // one label apiece and exempted above, each with a test that the two engines agree. If
        // this number falls, either an engine lost a metric or this test stopped finding them;
        // either way it should be looked at rather than passing quietly.
        self::assertGreaterThanOrEqual(9, count($shared), 'Shared ids: '.implode(', ', $shared));
    }
}
