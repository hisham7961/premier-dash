<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Section 8 and section 59: "never introduce duplicate financial calculation engines".
 *
 * The compliance matrix claimed this was verified by "`tests/Architecture/` fails if a
 * controller computes money". That test did not exist. This is it, and it is deliberately
 * narrow about what it promises, because a rule that overstates its reach is worse than no
 * rule: it stops anyone looking.
 *
 * What it does NOT claim. It cannot tell whether two engines compute the same business
 * quantity by different arithmetic — that is a question about meaning, and `docs/v2/PROFIT.md`
 * answers it in prose with `ProfitBasisTest` behind it. What this file enforces is the
 * structural half: money is only ever added up inside the declared engine, and a money value
 * never passes through a float on the way out.
 */
final class FinancialEngineTest extends TestCase
{
    private const ROOT = __DIR__.'/../../app';

    /**
     * The directories allowed to compute money.
     *
     * Each is one of the services section 8 names. `Money` holds the decimal type itself;
     * `Analytics` is the dashboard KPI layer; `Intelligence` is the V2 query engine and its
     * registries; `Reporting` is the report execution engine; `Tax` is the tax presentation
     * engine. A sixth would need an argument, which is the point of the list.
     */
    private const ENGINE = [
        'Domain/Money',
        'Domain/Analytics',
        'Domain/Intelligence',
        'Domain/Reporting',
        'Domain/Tax',
        // V3 §37's budgets. Variance, remaining, consumption and the year-end run rate are all
        // money arithmetic, so the rule follows the work into the room it moved to — which is the
        // reason `Domain/Intelligence` is on this list at all.
        'Domain/Budgeting',
        // V3 §30 and §31. A reconciliation subtracts one money figure from another and compares
        // the result against a tolerance, which is the single most float-tempting shape of money
        // arithmetic in the codebase: the difference is usually small, so a float would look
        // right in every test and be wrong in the one case that matters.
        'Domain/Quality',
        // V4 §10's tax position. Recorded tax summed across an entity's companies, and an
        // estimate derived from an approved rule's rate — money arithmetic in both halves, so
        // the rule follows the work into the room it moved to, as it did for budgets and for
        // reconciliation above. The narrower path and not `Domain/Legal`: the rest of that
        // module holds dates, rules and obligations, and should stay outside this exemption.
        'Domain/Legal/Tax',
        // V4 §10's derived figures: the turnover and purchase sums a registration-threshold
        // rule is tested against. The same money arithmetic as the tax position above and
        // the same narrow path, for the same reason — a statutory threshold compared against
        // a figure a float rounded is the one case where being nearly right is being wrong.
        'Domain/Legal/Derived',
        // Loan interest, shared costs and tax withheld on a payment to a related party, and the
        // two ledgers of a pair compared currency by currency. Interest is the case a float gets
        // wrong by a coin a month and nobody notices until two entities disagree.
        'Domain/Legal/CrossBorder',
        'Domain/Reconciliation',
        // The books of a group translated, added together and set against each other, to the last place.
        'Domain/Consolidation',
    ];

    /**
     * The layers that present money, which Rule 2 covers as well.
     *
     * Rule 2's promise — "a money value never passes through a float on the way out" — is about
     * the way OUT, and the way out is `app/Http`: the presenters that turn a mirrored row into
     * the JSON an owner's screen reads. It was scanning `ENGINE` only, so a `(float)` cast on a
     * money column in a controller was unguarded in the one layer where a wrong value reaches
     * the owner with nothing between. `InvoiceController::present()` held one.
     *
     * A separate list rather than more entries in `ENGINE`, because `ENGINE` also drives Rule
     * 1's complement: adding `Http` there would declare the HTTP layer allowed to aggregate
     * money, which is the opposite of what Rule 1 says.
     */
    private const PRESENTERS = [
        'Http',
    ];

    /**
     * Columns that hold money, as the migrations spell them.
     *
     * Quantities and counts are deliberately absent: summing `product_uom_qty` outside the
     * engine is untidy but it is not a financial calculation, and a rule that fires on it
     * would be argued with until it was deleted.
     */
    private const MONEY_COLUMNS = [
        'amount_total', 'amount_untaxed', 'amount_tax', 'amount_residual',
        'amount_total_signed', 'amount_untaxed_signed', 'amount_residual_signed',
        'price_subtotal', 'price_unit', 'price_total', 'purchase_price',
        'debit', 'credit', 'balance',
        'tax_amount', 'tax_amount_company',
        'standard_price', 'list_price', 'inventory_value',
    ];

    /**
     * Rule 1: money is added up inside the engine, and nowhere else.
     *
     * A controller that writes its own `sum(amount_total)` has made a second definition of
     * revenue — one with no metric id, no tax basis, no currency conversion and no
     * permission check, which will disagree with the first one on the day a credit note is
     * posted. The whole of section 8 is an argument against that single line.
     *
     * The scan is for an aggregate over a money column in raw SQL, which is how such a thing
     * is actually written here. It does not catch money arithmetic done in PHP; rule 2 and
     * the `Money` type between them make that hard to do by accident.
     */
    #[Test]
    public function money_is_only_aggregated_inside_the_engine(): void
    {
        $columns = implode('|', self::MONEY_COLUMNS);
        $aggregate = '/\b(?:sum|avg|min|max)\s*\(\s*[^()]{0,80}?\b(?:'.$columns.')\b/i';

        $offenders = [];

        foreach (self::sourcesOutsideTheEngine() as $path => $source) {
            if (preg_match($aggregate, self::withoutComments($source), $match) === 1) {
                $offenders[self::relative($path)] = trim($match[0]);
            }
        }

        self::assertSame(
            [],
            $offenders,
            'a financial total belongs to a declared metric, not to the screen that wanted it',
        );
    }

    /**
     * Rule 2: no money value passes through a float, in any layer that computes money.
     *
     * `LayeringTest` has enforced this over `Domain/Money` and `Domain/Analytics` since the
     * first cycle. It never covered `Domain/Intelligence`, which is where V2 moved the
     * arithmetic — so the rule was guarding the room the work had left. This covers all five,
     * and the two older directories stay absolute: they have no allowance below.
     *
     * It covers `app/Http` too — see {@see self::PRESENTERS}. The class docblock above promises
     * that money "never passes through a float on the way out", and the way out was the one
     * place the scan did not look.
     *
     * The allowance exists because three quantities in these layers genuinely are not money,
     * and writing them in decimal would be a cost with no reader. Each entry says which, and
     * the test fails if an entry stops being true, so the list cannot rot into a blanket
     * permission.
     */
    #[Test]
    public function money_never_passes_through_a_float(): void
    {
        $float = '/\(float\)|\bfloatval\s*\(|(?<![\w$])float\s+\$|:\s*\??float\b/';

        $unexplained = [];
        $stale = [];

        foreach ([...self::ENGINE, ...self::PRESENTERS] as $directory) {
            foreach (self::sourcesIn($directory) as $path => $source) {
                $relative = self::relative($path);
                $hasFloat = preg_match($float, self::withoutComments($source)) === 1;
                $allowed = array_key_exists($relative, self::FLOAT_IS_NOT_MONEY);

                if ($hasFloat && ! $allowed) {
                    $unexplained[] = $relative;
                }

                if ($allowed && ! $hasFloat) {
                    $stale[] = $relative;
                }
            }
        }

        self::assertSame([], $unexplained, 'these layers compute money, and a float cannot hold it');

        // The other direction, which is what stops the list becoming a habit: an entry whose
        // float has since gone is an exception nobody needs, and it goes.
        self::assertSame([], $stale, 'these entries no longer have a float in them — delete them');
    }

    /**
     * The floats in the engine that are not money, and what each one is instead.
     *
     * @var array<string, string>
     */
    private const FLOAT_IS_NOT_MONEY = [
        // An insight's rank among other insights. It orders a list for a reader; it is never
        // shown, exported or added to anything. The figures the insight reports are decimal
        // strings alongside it.
        'Domain/Intelligence/Insights/Insight.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/AnomalousPeriod.php' => 'a ranking weight',
        // The weight is how far past its plan a budget is, in percentage points. The budget, the
        // actual, the variance and the remainder beside it are all `Money` and never touch a float.
        'Domain/Intelligence/Insights/Detectors/BudgetVariance.php' => 'a ranking weight',
        // The weight is a count of the buckets the balance falls below nothing in. Every balance
        // in the statement it reads is a `Metric` carrying `Money`.
        'Domain/Intelligence/Insights/Detectors/CashShortage.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/UnusualExpense.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/SupplierPriceIncrease.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/InventoryShortage.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/ExcessInventory.php' => 'a ranking weight',
        // The weight is the number of subscriptions billing in the window, or one renewal's share
        // of it in percent. Every amount on the card is a decimal string out of `RenewalSchedule`,
        // which converts through `Money` and never leaves it.
        'Domain/Intelligence/Insights/Detectors/UpcomingRenewals.php' => 'a ranking weight',
        // The weight is the fall in percent. The opening and closing books, and all four
        // components between them, are decimal strings out of `SubscriptionMovement`.
        'Domain/Intelligence/Insights/Detectors/RecurringRevenueShift.php' => 'a ranking weight',
        // The weight is the rise in percentage points. Both churn rates and the amount behind them
        // are decimal strings from the same bridge.
        'Domain/Intelligence/Insights/Detectors/ChurnRising.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/Concentration.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/MarginCompression.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/Receivables.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/RevenueShift.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Detectors/StaleData.php' => 'a ranking weight, and hours',

        // A customer's average gap between orders, in days, and how many of those gaps have
        // passed since the last one. Both are durations and a ratio of durations; every money
        // figure this class returns goes through `MoneyAggregator` and stays a decimal string.
        'Domain/Analytics/Kpi/CustomerDirectory.php' => 'a gap in days, and a count of gaps',

        // Days between invoice and payment, sorted on and printed to one decimal. A day is
        // not divisible into fils and nobody reconciles against it.
        'Domain/Intelligence/Receivables/PaymentBehaviour.php' => 'days to pay',

        // How many millimetres wide the page of a printed report is. What is measured is the
        // length of what is written in a cell, and never the figure in it.
        'Domain/Reporting/Files/PageWidth.php' => 'the width of a page',

        // A tax *rate* as Odoo serves it — `account.tax.amount`, four decimals, arriving as a
        // JSON number. It is already a float when it reaches this method, and the question
        // asked of it is whether the rate recorded was zero. Rewriting the comparison in
        // decimal would move the conversion, not remove it.
        'Domain/Tax/TaxClassification.php' => 'a tax rate off the wire',

        // ── app/Http, which Rule 2 covers through PRESENTERS ──────────────────────────────
        //
        // The length of a recording in seconds, as the browser measured it and sent it, checked
        // against a maximum before the file is accepted. A duration, and not one anybody
        // reconciles: the bound it is tested against is itself a plain integer of seconds.
        'Http/Controllers/Api/V1/AiChatController.php' => 'a recording length in seconds',

        // An estimate of what a benchmark run would cost to ask, derived from a model's
        // published per-million-token price and an assumed 1,000-in / 300-out question. It is
        // labelled an assumption in the same payload, is rounded to whole micros before it
        // leaves, and no ledger figure and no owner's money passes through it — it prices a
        // question nobody has asked yet. Not the ledger's money; an estimate of a vendor's.
        'Http/Controllers/Api/V1/AiBenchmarkController.php' => 'a token-price estimate in micros',
    ];

    /**
     * Every PHP source under `app/` that is not part of the engine.
     *
     * @return iterable<string, string>
     */
    private static function sourcesOutsideTheEngine(): iterable
    {
        $engine = array_map(
            static fn (string $directory): string => realpath(self::ROOT.'/'.$directory) ?: '',
            self::ENGINE,
        );

        foreach (self::sourcesIn('') as $path => $source) {
            $real = realpath($path) ?: $path;

            foreach ($engine as $inside) {
                if ($inside !== '' && str_starts_with($real, $inside.DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }

            yield $path => $source;
        }
    }

    /**
     * @return iterable<string, string>
     */
    private static function sourcesIn(string $directory): iterable
    {
        $base = rtrim(self::ROOT.'/'.$directory, '/');

        if (! is_dir($base)) {
            return;
        }

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file->getPathname() => (string) file_get_contents($file->getPathname());
            }
        }
    }

    private static function withoutComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    private static function relative(string $path): string
    {
        return ltrim(str_replace(realpath(self::ROOT) ?: self::ROOT, '', realpath($path) ?: $path), '/');
    }
}
