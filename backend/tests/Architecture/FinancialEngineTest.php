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
        'Domain/Reconciliation',
        // The books of a group translated, added together and set against each other, to the last place.
        'Domain/Consolidation',
    ];

    /**
     * The one file of the legal officer that totals money columns, and why no metric does it.
     *
     * A company without Odoo has books of its own: entries somebody recorded in the centre, on no
     * mirrored table and under no metric. Everything else there asks the engines and works on what
     * they answer, in PHP. Its folders once stood in the list above, and any file in them could have
     * written a second definition of turnover without anybody hearing of it.
     */
    private const BOOKS_WITHOUT_AN_ENGINE = 'Domain/Legal/Derived/OwnBooks.php';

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
     * Rooms that work money out in PHP and are given no leave to total a column of it.
     *
     * The legal officer: a penalty between two figures, what opening in a place would cost, a
     * turnover set against the limit that calls for an audit. All of it is held in `Money` and in
     * decimals, and one file of it sums a money column, so it stands here: `ENGINE` is also the list
     * Rule 1 lets through.
     *
     * The whole domain and not a list of its folders. The ban once stopped at three of them, a
     * turnover was compared with a legal limit as a float in a fourth, and nothing said so.
     */
    private const WORKED_OUT_IN_PHP = [
        'Domain/Legal',
    ];

    /** The ways a float is written: a cast, a function, a conversion, a parameter and a result. */
    private const FLOAT = '/\(\s*(?:float|double)\s*\)|\b(?:floatval|doubleval)\s*\(|->toFloat\s*\('
        .'|(?<![\w$])float(?:\|\w+)*\s+\$|:\s*\??(?:\w+\|)*float\b/';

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

        // The leave is for a file that needs it, and goes when it no longer does.
        self::assertArrayHasKey(self::BOOKS_WITHOUT_AN_ENGINE, $offenders, 'this file adds up no money any more, so it needs no leave');
        unset($offenders[self::BOOKS_WITHOUT_AN_ENGINE]);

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
     * And it covers the whole of the legal officer, see {@see self::WORKED_OUT_IN_PHP}.
     *
     * The allowance exists because three quantities in these layers genuinely are not money,
     * and writing them in decimal would be a cost with no reader. Each entry says which, and
     * the test fails if an entry stops being true, so the list cannot rot into a blanket
     * permission.
     */
    #[Test]
    public function money_never_passes_through_a_float(): void
    {
        $withAFloat = [];

        foreach ([...self::ENGINE, ...self::PRESENTERS, ...self::WORKED_OUT_IN_PHP] as $directory) {
            foreach (self::sourcesIn($directory) as $path => $source) {
                if (self::holdsAFloat($source)) {
                    // By name, because a folder may stand in two of the lists.
                    $withAFloat[self::relative($path)] = true;
                }
            }
        }

        $unexplained = array_keys(array_diff_key($withAFloat, self::FLOAT_IS_NOT_MONEY));
        $stale = array_keys(array_diff_key(self::FLOAT_IS_NOT_MONEY, $withAFloat));

        self::assertSame([], $unexplained, 'these layers compute money, and a float cannot hold it');

        // The other direction, which is what stops the list becoming a habit: an entry whose
        // float has since gone is an exception nobody needs, and it goes.
        self::assertSame([], $stale, 'these entries no longer have a float in them — delete them');
    }

    /**
     * The ban is worth what it looks at and what it recognises, so both are asked of it here.
     *
     * A folder that was renamed would be scanned as an empty one and pass for ever, and the
     * examples are the comparison this rule once missed and the other ways of writing the same.
     */
    #[Test]
    public function the_ban_looks_at_rooms_that_exist_and_knows_a_float_however_it_is_written(): void
    {
        foreach ([...self::ENGINE, ...self::PRESENTERS, ...self::WORKED_OUT_IN_PHP] as $directory) {
            self::assertNotEmpty(iterator_to_array(self::sourcesIn($directory)), "{$directory} holds no source, so the ban looks at nothing there.");
        }

        foreach ([
            '$low = (float) $profile->turnoverBandLow;',
            '$low = ( double ) $profile->turnoverBandLow;',
            'return floatval($threshold) <= $low;',
            'return $limit->toFloat() <= $low;',
            'function over(float $limit) {}',
            'function over(float|int $limit) {}',
            'function limit(): ?float {}',
            'function limit(): int|float {}',
        ] as $written) {
            self::assertTrue(self::holdsAFloat('<?php '.$written), "The ban does not see this one: {$written}");
        }

        foreach ([
            '$low = BigDecimal::of($profile->turnoverBandLow);',
            '// A (float) in a comment is about a float and is not one.',
            'if (is_float($entry)) { return false; }',
        ] as $written) {
            self::assertFalse(self::holdsAFloat('<?php '.$written), "The ban takes this for a float: {$written}");
        }
    }

    private static function holdsAFloat(string $source): bool
    {
        return preg_match(self::FLOAT, self::withoutComments($source)) === 1;
    }

    /**
     * The floats in the engine that are not money, and what each one is instead.
     *
     * @var array<string, string>
     */
    private const FLOAT_IS_NOT_MONEY = [
        // The part of a research budget that is spent, for a bar. The amounts beside it are decimal strings.
        'Http/Support/ResearchSpendView.php' => 'a share of a limit',
        'Http/Support/WorkforceCostView.php' => 'a share of a limit',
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
        'Domain/Intelligence/Insights/Watch/MonthByMonth.php' => 'a ranking weight',
        'Domain/Intelligence/Insights/Watch/OwnBooksMonths.php' => 'a ranking weight',
        // How many of a customer's own gaps have to pass, which `CustomerDirectory` below takes as a ratio.
        'Domain/Intelligence/Insights/Detectors/CustomerInactivity.php' => 'a count of gaps',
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

        // How sure of itself a model says it is about a rule it proposes, asked only whether it lies
        // between nought and one. It is stored as it was written and no figure is made of it.
        'Domain/Legal/LegalRuleRegistry.php' => 'a confidence between nought and one',
        'Domain/Legal/Packs/Research/DraftWriter.php' => 'a confidence between nought and one',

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
