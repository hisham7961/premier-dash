<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use Illuminate\Support\Collection;

/**
 * What a saved finding is about, said as a name rather than as the id it is filed under.
 *
 * A decision stores the identity of a finding and not its figures, which is the point of §39:
 * reopening it measures the period again rather than showing a stale copy. The identity is a
 * kind and a subject, and the subject is whatever that detector files its findings against —
 * a product id, a customer's commercial-partner id, an order id, a budget line, a spelled-out
 * bucket. Stored, all of those are opaque; "Excess stock / 56" on the screen names nothing a
 * reader recognises, and a reader who cannot recognise what they saved cannot act on it.
 *
 * So the ids that name a record are resolved to that record's name, in one query per kind of
 * record rather than one per row. Subjects that are already words are left alone, and an id
 * whose record has since been removed from the mirror keeps its id: inventing a name for a
 * record that is no longer there would be worse than showing the reader the raw identity.
 *
 * ## Scope
 *
 * Isolation is the models' own `CompanyScope`, which every query here passes through: the
 * lookup sees the companies resolved for this request and nothing else. That is deliberately
 * not the companies stored on the decision. §27 asks that a permission revoked after a report
 * was made also stops the report being read, and a name is a disclosure like any other — a
 * reader who kept a decision about a product in a company they have since lost sees the id and
 * not the product. Products and partners are shared master data and may carry no company at
 * all; the scope admits those rows for every reader, which is the same rule the product and
 * customer screens are built on, so naming one here discloses nothing those screens would not.
 */
final class SubjectNames
{
    /** Kinds whose subject is a product id. */
    private const PRODUCTS = ['excess_inventory', 'inventory_shortage'];

    /**
     * Kinds whose subject is a counterparty identity — `<connectionId>:<odooId>`, not an Odoo id.
     *
     * Read as a bare Odoo id, this named the wrong business. With partner 42 in both accounts
     * `whereIn('odoo_id', [42])` matched two rows and `pluck('display_name', 'odoo_id')` kept
     * whichever came last, so an insight about Alpha's customer was headed with Beta's name — the
     * same root cause as the grouping keys, in the place a reader reads the name.
     */
    private const PARTNERS = ['customer_inactivity', 'customer_concentration'];

    /** Kinds whose subject is a sales order id. */
    private const ORDERS = ['upcoming_renewals'];

    /**
     * Names for every subject that has one, keyed "kind:subject".
     *
     * @param  Collection<int, object>|iterable<object>  $decisions  rows carrying `kind` and `subject`
     * @param  list<int>  $companyIds  the reader's companies; empty means nothing is looked up
     * @return array<string, string>
     */
    public static function for(iterable $decisions, array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        /** @var array{products: list<int>, partners: array<string, CounterpartyKey>, orders: list<int>} $wanted */
        $wanted = ['products' => [], 'partners' => [], 'orders' => []];

        foreach ($decisions as $decision) {
            $subject = $decision->subject ?? null;

            if (! is_string($subject) || $subject === '') {
                continue;
            }

            if (in_array($decision->kind, self::PARTNERS, true)) {
                // A counterparty identity, or nothing. A subject that does not parse as a pair is
                // left unnamed rather than looked up as a bare id in whichever account answers.
                $key = CounterpartyKey::tryParse($subject);

                if ($key !== null) {
                    $wanted['partners'][(string) $key] = $key;
                }

                continue;
            }

            // Only a plain integer is a local id here. A composite subject such as a budget line's
            // "measure/scope/member" is a key, not a record, and asking the database for it
            // would be a query that can only ever return nothing.
            if (! ctype_digit($subject)) {
                continue;
            }

            $bucket = match (true) {
                in_array($decision->kind, self::PRODUCTS, true) => 'products',
                in_array($decision->kind, self::ORDERS, true) => 'orders',
                default => null,
            };

            if ($bucket !== null) {
                $wanted[$bucket][] = (int) $subject;
            }
        }

        $names = [];

        if ($wanted['products'] !== []) {
            $found = Product::query()
                ->whereIn('id', array_unique($wanted['products']))
                ->pluck('name', 'id');

            foreach (self::PRODUCTS as $kind) {
                foreach ($found as $id => $name) {
                    $names[$kind.':'.$id] = (string) $name;
                }
            }
        }

        if ($wanted['partners'] !== []) {
            /*
             * One predicate per identity, on BOTH halves of it. `whereIn('odoo_id', …)` matched
             * the same id in every connected account, and plucking by `odoo_id` then kept one
             * row per id whichever account it came from. The identity is how the customer
             * directory groups a company's branches into one customer, and which account it was
             * read from is half of what makes it that customer.
             */
            $found = Partner::query()
                ->where(static function ($outer) use ($wanted): void {
                    foreach ($wanted['partners'] as $key) {
                        $outer->orWhere(static fn ($q) => $q
                            ->where('odoo_connection_id', $key->connectionId)
                            ->whereRaw(PartnerIdentity::PARTNER_ODOO_ID.' = ?', [$key->odooId]));
                    }
                })
                ->get(['odoo_connection_id', 'odoo_id', 'commercial_partner_odoo_id', 'display_name', 'is_company', 'id'])
                // A branch and its commercial parent both answer the predicate. Order the same
                // way `PartnerIdentity::heads()` does, so the name is the parent's where there is
                // one rather than whichever address synced first.
                ->sortBy([['is_company', 'desc'], ['id', 'asc']]);

            $byIdentity = [];

            foreach ($found as $row) {
                $identity = (int) $row->odoo_connection_id.CounterpartyKey::SEPARATOR
                    .(int) ($row->commercial_partner_odoo_id ?? $row->odoo_id);

                $byIdentity[$identity] ??= (string) $row->display_name;
            }

            foreach (self::PARTNERS as $kind) {
                foreach ($byIdentity as $identity => $name) {
                    $names[$kind.':'.$identity] = $name;
                }
            }
        }

        if ($wanted['orders'] !== []) {
            $found = SalesOrder::query()
                ->whereIn('id', array_unique($wanted['orders']))
                ->pluck('name', 'id');

            foreach (self::ORDERS as $kind) {
                foreach ($found as $id => $name) {
                    $names[$kind.':'.$id] = (string) $name;
                }
            }
        }

        return $names;
    }
}
