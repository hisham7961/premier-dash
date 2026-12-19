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
         * Where the trade happened. Derived from the partner row, so it is a coarsening of the
         * customer dimension and not a key to it: a country or a city names no counterparty and
         * cannot be narrowed to one without the customer dimension or a customer filter, both
         * of which are gated above.
         */
        'country' => null,
        'city' => null,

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
         * `counterparty` is the nearest neighbour of `customer` and is NOT gated here, which is
         * a decision rather than an oversight and is worth stating.
         *
         * It exists on the tax sources alone, where the partner column holds a customer on an
         * invoice and a supplier on a bill — the registry's own comment explains why it is one
         * dimension under one honest label rather than two. The figures it cuts are tax
         * figures, behind `finance.view_tax`, and the tax reports publish the same column. A
         * reader holding `finance.view_tax` and not `sales.view_customers` can therefore learn
         * customer names from tax lines, which is a real and narrower question than the one
         * `customer` answers and is outside what the board adjudicated. It is flagged in the
         * remediation report rather than quietly closed here, because closing it would remove a
         * column the tax reports are documented to carry.
         */
        'counterparty' => null,

        // No permission in the catalogue names supplier identity; `purchases.view` opens the
        // purchasing figures and the supplier name travels with them, as it does on every
        // purchasing screen.
        'supplier' => null,
    ];

    /** @return array<string, string|null> */
    public static function map(): array
    {
        return self::MAP;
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

    /** The dimensions that need a permission. @return list<string> */
    public static function gated(): array
    {
        return array_keys(array_filter(self::MAP, static fn (?string $p): bool => $p !== null));
    }

    /** Whether this reader may group or filter by this dimension. */
    public static function permitted(string $dimension, User $user): bool
    {
        $permission = self::for($dimension);

        return $permission === null || $user->hasPermission($permission);
    }
}
