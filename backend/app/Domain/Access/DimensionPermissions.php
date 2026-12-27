<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;

/**
 * Which groupings a reader has to hold a permission to cut the numbers by.
 *
 * The BI engine modelled authorisation as a property of a METRIC. `AnalyticsQuery::fromArray`
 * checked `$definition->permission` for every metric asked for and for every component a ratio
 * is recomputed from, and then validated the dimensions against the registry, the mirror's
 * coverage and the metric's supported groupings — and against nothing else, because a
 * `DimensionDefinition` carried no permission to check.
 *
 * A figure and a grouping are not the same kind of thing, but a grouping can disclose more than
 * the figure does. `{"metrics":["revenue"],"dimensions":["customer"]}` returns the ranked
 * customer book — names, keys and spend — to a reader who holds `sales.view` and not
 * `sales.view_customers`, while `GET /api/v1/customers` answers that same reader 403 and
 * `SalesMetrics::breakdown()` returns an empty list for exactly this dimension. Three sibling
 * surfaces relied on the permission; the one door every client asks through did not.
 *
 * A filter is the same disclosure arrived at by halving. `filters: {"customer": [900]}` with no
 * customer grouping at all answers "is this the customer who bought that", and repeating it
 * reconstructs the book without ever naming the dimension in `dimensions`. So both are checked.
 *
 * **Every dimension in the registry is listed here, including the open ones.** `null` means
 * "deliberately open", and it is a classification somebody made rather than an absence.
 * `DimensionPermissionTest` asserts the two lists match, so a dimension added to the registry
 * tomorrow fails that test until somebody decides which it is — a grouping cannot be born
 * ungated by nobody having thought about it, which is how this one came to be ungated.
 *
 * A gated dimension is refused wherever a reader ASKS for it. `WITHHELD_FROM_REPORTS`, below
 * the table, is the separate and much shorter answer to what becomes of a report that DECLARES
 * one: normally the report is not offered, and for `counterparty` the column is withheld with
 * a reason and the report runs. That list holds one dimension, by the owner's decision, and
 * its reasoning is written beside it.
 */
final class DimensionPermissions
{
    /**
     * Dimension id → the permission needed to group or filter by it, or null for open.
     *
     * @var array<string, string|null>
     */
    private const MAP = [
        // Scope labels. These name rows the company filter has already narrowed, so they can
        // disclose nothing the reader was not already answered for.
        'company' => null,
        'connection' => null,

        // The catalogue. `products.view` opens the product screens, but a product name on a
        // breakdown of a figure the reader may already read discloses nothing further: the
        // figure is the gate, and every sibling surface treats the catalogue as open.
        'product' => null,
        'brand' => null,
        'category' => null,
        'product_type' => null,

        /*
         * The customer book — §27's "view customers", and the whole of this file's reason.
         *
         * The permission's own catalogue entry reads "Customer names, ranking and purchase
         * history", which is precisely what a revenue-by-customer ranking is.
         */
        'customer' => Permissions::SALES_VIEW_CUSTOMERS,

        /*
         * People, not counterparties. A salesperson's own name on a figure the reader may read
         * is internal attribution, and the sales screens treat it as part of `sales.view`:
         * `sales_team` and `salesperson` are offered on the ordinary sales breakdown with no
         * second grant. Left open deliberately rather than left unconsidered.
         */
        'salesperson' => null,
        'sales_team' => null,
        'sales_channel' => null,

        /*
         * Where the trade happened, and whether it was with a business. Derived from the partner
         * row, so it is a coarsening of the customer dimension and not a key to it: a country or a
         * city names no counterparty and cannot be narrowed to one without the customer dimension
         * or a customer filter, both of which are gated above.
         */
        'country' => null,
        'customer_state' => null,
        'city' => null,
        'customer_kind' => null,
        'supplier_country' => null,

        // Money and accounting vocabulary. Every one of these is a code or a label on a figure
        // whose own permission has already been checked.
        'currency' => null,
        'expense_category' => null,
        'revenue_category' => null,
        'payment_journal' => null,
        'account' => null,
        'fiscal_position' => null,
        'payment_status' => null,
        'document_type' => null,

        // Document states.
        'invoice_status' => null,
        'delivery_status' => null,
        'order_status' => null,
        'transfer_status' => null,

        // Subscriptions. The module is behind `sales.view_subscriptions` at the route, and the
        // metrics carry their own permissions.
        'subscription_plan' => null,
        'billing_cycle' => null,
        'subscription_state' => null,

        // Stock.
        'warehouse' => null,
        'stock_location' => null,
        'expiry_window' => null,

        // Tax vocabulary.
        'tax' => null,
        'tax_group' => null,
        'tax_category' => null,
        'tax_classification' => null,
        'tax_direction' => null,

        /*
         * `counterparty` is the nearest neighbour of `customer`, and the owner closed it.
         *
         * **This was `null` — "deliberately open" — until 2026-12-19, when the owner took the
         * decision recorded as D4 in the pre-V4 review.** What the file said in its place:
         * that `counterparty` exists on the tax sources alone, where the partner column holds
         * a customer on an invoice and a supplier on a bill; that the figures it cuts are tax
         * figures, behind `finance.view_tax`; and that closing it "would remove a column the
         * tax reports are documented to carry", so it was flagged in the remediation report
         * rather than closed. The consequence, stated there too, is that a holder of
         * `finance.view_tax` without `sales.view_customers` could learn customer and supplier
         * names from tax lines — the same disclosure `customer` is gated for, reached by a
         * narrower door.
         *
         * The owner's answer is this permission, and the documented column is kept by the
         * mechanism this platform already has for something a reader may not see rather than
         * by leaving the gate open: it is WITHHELD, with a reason, and the report still runs.
         * See `WITHHELD_FROM_REPORTS` below and `ReportDefinition::withheldDimensionsFor()`.
         * A reader holding both permissions sees exactly what they saw before.
         */
        'counterparty' => Permissions::SALES_VIEW_CUSTOMERS,

        // No permission in the catalogue names supplier identity; `purchases.view` opens the
        // purchasing figures and the supplier name travels with them, as it does on every
        // purchasing screen.
        'supplier' => null,

        // What connected sources call their own things. The figure they divide stands behind the part of the center it is of,
        // and none of them names a customer: who ordered is divided by `customer` alone.
        'business' => null,
        'source' => null,
        'store_channel' => null,
        'listing' => null,
        'store_category' => null,
        'payment_method' => null,
        'payment_failure' => null,
        'told_payment' => null,
        'told_state' => null,
        'told_kind' => null,
        'campaign' => null,
        'ad_set' => null,
        'advertisement' => null,
        'creative' => null,
        // What an order says of the way it came: a site, an advertisement, a letter. Never who.
        'came_from' => null,
        'came_by' => null,
        'carrier' => null,
        'stock_place' => null,
        'service' => null,
        'project' => null,
        'cost_category' => null,
        'usage_measure' => null,
        'plan' => null,
        'article' => null,
        // A word an order carries, and whether a cost is on record: never whose order, and never what the cost is.
        'coupon' => null,
        'cost_known' => null,
    ];

    /**
     * Gated dimensions a DECLARED report is still worth running without.
     *
     * Two different questions, and the table above only answers the first.
     *
     * 1. May this reader group or filter by this dimension when they ASKED for it? That is
     *    `permitted()`, and the answer is the same everywhere: the Data Explorer, the
     *    Statistics Centre, the AI tools and the export door all refuse it with 403.
     * 2. What becomes of a report that DECLARES a grouping this reader may not see? A report
     *    is a declaration rather than a choice they made, so there is a second answer
     *    available: drop the grouping, say so, and answer the rest.
     *
     * `ReportDefinition::permits()` answers the second question with "the report is not
     * offered at all", and for `customer` that is right — `sales_by_customer` without the
     * customer column is one undifferentiated row under a promising name, and a download
     * button that 403s is worse than a report that is not there.
     *
     * `counterparty` is the exception the owner made, and the reason is written beside its
     * entry: the tax reports are documented to carry that column, and the figures either side
     * of it — the taxable base, the tax, the line count — are what a return is filed from and
     * are behind `finance.view_tax`, which this reader holds. So the column is withheld with a
     * stated reason and the report runs, which is what the platform does everywhere else for
     * something a reader may not see: a record report's sensitive columns
     * (`ReportColumn::visibleTo`), an analysis report's figures (`metricsFor`), a cash-flow
     * component (`CashFlowEngine::withheld`). Nothing is disclosed either way — the names are
     * gone from the question, not merely from the header.
     *
     * A dimension is listed here only on a decision somebody wrote down. The default for a new
     * gated dimension is absence from this list, which is refusal.
     *
     * @var list<string>
     */
    private const WITHHELD_FROM_REPORTS = ['counterparty'];

    /** @return array<string, string|null> */
    public static function map(): array
    {
        return self::MAP;
    }

    /**
     * Whether a report that declares this grouping is still worth running without it.
     *
     * True means the column is withheld with a reason and the report answers; false means the
     * report is not offered to a reader who may not see the grouping.
     */
    public static function withheldFromReports(string $dimension): bool
    {
        return in_array($dimension, self::WITHHELD_FROM_REPORTS, true);
    }

    /** The dimensions a declared report withholds rather than refusing over. @return list<string> */
    public static function withholdable(): array
    {
        return self::WITHHELD_FROM_REPORTS;
    }

    /** Whether this dimension has been classified at all. */
    public static function classified(string $dimension): bool
    {
        return array_key_exists($dimension, self::MAP);
    }

    /** The permission this dimension needs, or null when it is open. */
    public static function for(string $dimension): ?string
    {
        return self::MAP[$dimension] ?? null;
    }

    /**
     * What it takes to see figures cut by these. A name that is no grouping takes nothing: these may be a
     * model's own words.
     *
     * @param  array<mixed>  $dimensions
     * @return list<string>
     */
    public static function behind(array $dimensions): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $one): ?string => is_string($one) ? self::for($one) : null,
            $dimensions,
        ))));
    }

    /** The dimensions that need a permission. @return list<string> */
    public static function gated(): array
    {
        return array_keys(array_filter(self::MAP, static fn (?string $p): bool => $p !== null));
    }

    /** Whether this reader may group or filter by this dimension. */
    public static function permitted(string $dimension, User $user): bool
    {
        return self::isOpenTo($dimension, $user);
    }

    /** The same of a reader, or of work done for nobody, which only a ceiling keeps from one. */
    public static function isOpenTo(string $dimension, ?User $reader): bool
    {
        $permission = self::for($dimension);

        return $permission === null || app(AuthorityCeiling::class)->opens($reader, $permission);
    }
}
