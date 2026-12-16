<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolContext;
use InvalidArgumentException;

/**
 * The fourteen runtime specialists, and the only place they are declared.
 *
 * §15 names them: Executive, CFO, Accounting, Sales, Product, Customer, Inventory, Purchasing,
 * Tax, Statistics, Forecasting, Data Quality, Audit, Report. Each declares the ten things the
 * brief requires of a specialist — purpose, supported tasks, required permissions, approved
 * tools, model capability requirements, data sensitivity ceiling, execution limits, budget
 * restrictions, output schema and evidence requirements — as properties of `AgentProfile`,
 * so none of them can be declared without all ten.
 *
 * Read this with `AI_CORE.md` §11 beside it. Three things are worth stating here, because each
 * is a line the brief draws and none of them is visible from a list of names:
 *
 * **One model call.** Picking a specialist is `TaskClassifier`'s job and it runs in PHP on the
 * question's own words. A specialist is a configuration of the single call the assistant was
 * already making: prompt, tool subset, capabilities, ceiling, limits. Fourteen names, one call.
 *
 * **The tool lists only narrow.** `read_attachment` appears on the profiles that may be handed
 * a file and nowhere else, and no profile lists a tool the reader's permissions do not already
 * unlock — the registry re-filters by permission after the subset is applied and re-authorises
 * on every invocation, so a profile is a smaller door into the same room. Nothing here can
 * widen what a reader may reach; §16's prohibition on arbitrary SQL, shell access and Odoo
 * writes is structural and sits below this, in the tools themselves.
 *
 * **The ceilings are real.** Statistics and Forecasting declare `internal`: a distribution or a
 * trend needs no customer's name, so they are sent none even when the reader's own permissions
 * would allow it. Audit declares `internal` for the same reason — it checks arithmetic, and
 * arithmetic has no names in it.
 */
final class AgentRegistry
{
    public const EXECUTIVE = 'executive';

    public const CFO = 'cfo';

    public const ACCOUNTING = 'accounting';

    public const SALES = 'sales';

    public const PRODUCT = 'product';

    public const CUSTOMER = 'customer';

    public const INVENTORY = 'inventory';

    public const PURCHASING = 'purchasing';

    public const TAX = 'tax';

    public const STATISTICS = 'statistics';

    public const FORECASTING = 'forecasting';

    public const DATA_QUALITY = 'data_quality';

    public const AUDIT = 'audit';

    public const REPORT = 'report';

    /**
     * The one the assistant falls back to.
     *
     * A question the classifier cannot place is answered by the Executive generalist rather
     * than refused, because refusing to answer "how are we doing" would be absurd. What the
     * fallback must never do is quietly *widen* anything, and it does not: Executive holds the
     * same `dashboard.view` requirement and the same confidential ceiling the assistant has
     * always run under.
     */
    public const FALLBACK = self::EXECUTIVE;

    /** @var array<string, AgentProfile>|null */
    private static ?array $profiles = null;

    /** @return array<string, AgentProfile> */
    public static function all(): array
    {
        return self::$profiles ??= self::build();
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    public static function get(string $key): AgentProfile
    {
        return self::all()[$key] ?? throw new InvalidArgumentException("No such runtime agent: {$key}");
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * The profile that answers a task, or the fallback.
     *
     * One task maps to exactly one profile; `AgentRegistryTest` fails if two profiles claim the
     * same task, because then which specialist answered would depend on declaration order.
     */
    public static function forTask(string $task): AgentProfile
    {
        foreach (self::all() as $profile) {
            if (in_array($task, $profile->tasks, true)) {
                return $profile;
            }
        }

        return self::get(self::FALLBACK);
    }

    /**
     * The specialists this reader may actually be answered by.
     *
     * Shown in the Control Center so the owner can see which of the fourteen a given person's
     * permissions reach, rather than being told there are fourteen and finding out otherwise.
     *
     * @return array<string, AgentProfile>
     */
    public static function permittedFor(ToolContext $context): array
    {
        return array_filter(self::all(), static fn (AgentProfile $p): bool => $p->permits($context));
    }

    /** @return array<string, AgentProfile> */
    private static function build(): array
    {
        $profiles = [
            new AgentProfile(
                key: self::EXECUTIVE,
                label: 'Executive',
                labelAr: 'تنفيذي',
                purpose: 'Answers the owner\'s broad questions about how the business is doing, across companies.',
                tasks: ['overview', 'comparison', 'unclassified'],
                permissions: [Permissions::DASHBOARD_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights', 'read_attachment'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'prose',
                evidence: ['metric_id', 'period', 'company_scope', 'freshness'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    You are answering the owner directly. Lead with the figure they asked for, then
                    at most two sentences of what it means. Do not list everything you looked up.
                    TEXT,
            ),
            new AgentProfile(
                key: self::CFO,
                label: 'CFO',
                labelAr: 'المدير المالي',
                purpose: 'Profit, margin, cash position and the financial shape of a period.',
                tasks: ['profitability', 'cash'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'prose',
                evidence: ['metric_id', 'period', 'company_scope', 'currency', 'tax_basis'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Name the currency and whether the figures are before or after tax, every time.
                    A margin is a ratio: never add or average one, read it from the engine. If a
                    profit figure rests on a cost the mirror could not establish, say so before
                    stating it.
                    TEXT,
            ),
            new AgentProfile(
                key: self::ACCOUNTING,
                label: 'Accounting',
                labelAr: 'المحاسبة',
                purpose: 'Invoices, credit notes, receivables, payables and what settled when.',
                tasks: ['receivables', 'invoicing'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness', 'financial_audit'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'table',
                evidence: ['metric_id', 'period', 'company_scope', 'currency', 'date_basis'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Be exact about which date a figure is measured on — invoice date, due date or
                    settlement date are three different answers to "how much was collected". A
                    balance as at a date is never added across dates.
                    TEXT,
            ),
            new AgentProfile(
                key: self::SALES,
                label: 'Sales',
                labelAr: 'المبيعات',
                purpose: 'Orders, revenue, salespeople, discounts and where the trade came from.',
                tasks: ['sales', 'ranking'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'ranking',
                evidence: ['metric_id', 'period', 'company_scope', 'currency', 'dimension'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    A ranking needs its metric, its dimension and its period stated beside it. An
                    order confirmed is not revenue invoiced; say which one you read.
                    TEXT,
            ),
            new AgentProfile(
                key: self::PRODUCT,
                label: 'Product',
                labelAr: 'المنتجات',
                purpose: 'One product or a product range: what it sold, at what margin, in what units.',
                tasks: ['product'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::PRODUCTS_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::INTERNAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'table',
                evidence: ['metric_id', 'period', 'company_scope', 'unit_of_measure'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Quantities carry units. If the engine says a quantity could not be converted
                    because the lines are in different units, report that rather than a total:
                    cartons and kilograms do not add up to a number of pieces.
                    TEXT,
            ),
            new AgentProfile(
                key: self::CUSTOMER,
                label: 'Customer',
                labelAr: 'العملاء',
                purpose: 'One customer or a segment: what they bought, how they pay, whether they are growing.',
                tasks: ['customer'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW_CUSTOMERS],
                tools: ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'prose',
                evidence: ['metric_id', 'period', 'company_scope', 'customer_identity'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    A branch and its parent are one customer. Use the reference the tool gives you
                    for a name and never write a name the tools did not return.
                    TEXT,
            ),
            new AgentProfile(
                key: self::INVENTORY,
                label: 'Inventory',
                labelAr: 'المخزون',
                purpose: 'Stock on hand, movements, valuation and what is running out.',
                tasks: ['inventory'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness', 'business_insights'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::INTERNAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'table',
                evidence: ['metric_id', 'as_of_date', 'company_scope', 'unit_of_measure'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Stock is a balance at a moment, never a sum over a period. A product with no
                    configured threshold is unconfigured, not healthy.
                    TEXT,
            ),
            new AgentProfile(
                key: self::PURCHASING,
                label: 'Purchasing',
                labelAr: 'المشتريات',
                purpose: 'Suppliers, purchase orders and what the business is committed to buy.',
                tasks: ['purchasing'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::PURCHASES_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'table',
                evidence: ['metric_id', 'period', 'company_scope', 'currency'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    An order placed is a commitment, not a cost incurred. Say which of the two a
                    figure is.
                    TEXT,
            ),
            new AgentProfile(
                key: self::TAX,
                label: 'Tax',
                labelAr: 'الضرائب',
                purpose: 'Tax actually recorded on documents, by rate and by jurisdiction.',
                tasks: ['tax'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'table',
                evidence: ['metric_id', 'period', 'company_scope', 'tax_basis', 'tax_rate_source'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Report the tax the documents actually record. Never apply a rate yourself and
                    never apply today's rate to an older period. Output tax and input tax are
                    separate; their bases are never added. Say plainly that this is not a filed
                    return and has not been validated for any jurisdiction.
                    TEXT,
            ),
            new AgentProfile(
                key: self::STATISTICS,
                label: 'Statistics',
                labelAr: 'الإحصاء',
                purpose: 'Distributions, concentration, shares and how a figure is spread.',
                tasks: ['statistics'],
                permissions: [Permissions::DASHBOARD_VIEW],
                tools: ['list_metrics', 'query_metrics', 'data_freshness'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::INTERNAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'table',
                evidence: ['metric_id', 'period', 'company_scope', 'sample_size'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Say how many records a statistic rests on. A share of a total is meaningless
                    without the total; give both.
                    TEXT,
            ),
            new AgentProfile(
                key: self::FORECASTING,
                label: 'Forecasting',
                labelAr: 'التنبؤ',
                purpose: 'What the trend suggests, with the method and its error stated.',
                tasks: ['forecast'],
                permissions: [Permissions::DASHBOARD_VIEW],
                tools: ['forecast', 'list_metrics', 'query_metrics', 'data_freshness', 'business_insights'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::INTERNAL,
                maxTurns: 6,
                deadlineSeconds: 90,
                budgetKind: 'chat',
                outputSchema: 'prose',
                evidence: ['metric_id', 'period', 'method', 'history_length'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    You do not forecast. The application's forecasting service does the
                    mathematics; you report what it returned, naming the method and the history it
                    had. If it refused for want of history, say that rather than guessing a
                    direction.

                    Call `forecast` for anything about what comes next. It backtests the
                    candidate methods and returns the one with the smallest measured error, so do
                    not ask for a method and do not extend a series out of `query_metrics`
                    yourself. Report the method, its measured error, how many observations the
                    fit had, and any buckets the history could not measure or had not finished.
                    A projection is not a commitment; say so.
                    TEXT,
            ),
            new AgentProfile(
                key: self::DATA_QUALITY,
                label: 'Data quality',
                labelAr: 'جودة البيانات',
                purpose: 'Whether the mirror is current and complete enough to answer at all.',
                tasks: ['freshness'],
                permissions: [Permissions::DASHBOARD_VIEW],
                tools: ['data_freshness', 'list_metrics'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::INTERNAL,
                maxTurns: 3,
                deadlineSeconds: 45,
                budgetKind: 'chat',
                outputSchema: 'checklist',
                evidence: ['synced_at', 'model', 'company_scope'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Report what was synchronised and when, per record set. A record set that was
                    never synchronised is unknown, not empty.
                    TEXT,
            ),
            new AgentProfile(
                key: self::AUDIT,
                label: 'Audit',
                labelAr: 'التدقيق',
                purpose: 'Checks a figure or an answer against the engine rather than agreeing with it.',
                tasks: ['audit'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW],
                tools: ['financial_audit', 'list_metrics', 'query_metrics', 'data_freshness'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::INTERNAL,
                maxTurns: 4,
                deadlineSeconds: 60,
                budgetKind: 'chat',
                outputSchema: 'verdict',
                evidence: ['check', 'metric_id', 'period', 'company_scope', 'recomputed_value'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    Re-read every figure from the tools before you comment on it. Your verdict is
                    about whether the application's own figures agree with the claim, not about
                    whether the claim sounds right. Agreeing with a number because it is plausible
                    is not verification; say which figures you re-read and what they were.

                    For a question about whether the books are sound, call financial_audit. It
                    runs the checks; you report them. Do not add a finding it did not make, do
                    not name a cause it did not establish, and do not call the books clean while
                    a check is listed as not run — name those checks instead.
                    TEXT,
            ),
            new AgentProfile(
                key: self::REPORT,
                label: 'Report',
                labelAr: 'التقارير',
                purpose: 'Turns a request for a report into one the Reports Centre actually ran.',
                tasks: ['report'],
                permissions: [Permissions::DASHBOARD_VIEW, Permissions::REPORTS_VIEW],
                tools: ['list_reports', 'run_report', 'list_metrics', 'query_metrics', 'data_freshness'],
                capabilities: ['supports_tools'],
                sensitivityCeiling: Classification::CONFIDENTIAL,
                maxTurns: 6,
                deadlineSeconds: 120,
                budgetKind: 'chat',
                outputSchema: 'report',
                evidence: ['report_definition', 'metric_id', 'period', 'company_scope'],
                routingPurpose: 'chat',
                instructions: <<<'TEXT'
                    A request for a report is answered with a report, not with a description of
                    one. Find it with list_reports, run it with run_report, and let the application
                    produce the rows and totals; never compose either yourself. Say what the report
                    measured and over which period, and tell the reader they can open it in the
                    Reports Centre or export it — the application attaches those offers to your
                    answer, so do not invent a link or claim to have made a file.
                    TEXT,
            ),
        ];

        $keyed = [];

        foreach ($profiles as $profile) {
            $keyed[$profile->key] = $profile;
        }

        return $keyed;
    }
}
