<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Models\ConsolidationGroup;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * One search box over every record the reader is allowed to open.
 *
 * Two decisions shape everything here.
 *
 * **A group the reader may not open is not searched at all.** Not searched and hidden —
 * not searched. A result list that leaks the existence of a customer to someone without
 * `sales.view_customers` would route around the permission the customer screen enforces, and
 * "no results" is the only honest answer to a question the reader may not ask. The response
 * says which groups were skipped and why, so the UI can explain rather than imply.
 *
 * **A result carries no money.** A number, a name, a date, a status — enough to recognise the
 * record and go to it, and nothing more. Amounts are withheld per field by each detail screen
 * (`finance.view_receivables`, `products.view_cost`, `purchases.view_supplier_pricing`), and a
 * search result that printed a total would be a second, unguarded path to the same figure.
 * A search box is a way to find a record, not a way to read one.
 *
 * Company scoping is not written here at all. Every model searched carries `CompanyScoped`,
 * whose global scope fails closed, and it is the thing that knows a product shared across
 * companies has `company_id NULL` and still belongs to the reader's companies. A second
 * `whereIn` on top of it looks like defence in depth and is really a way to return nothing for
 * every shared row.
 */
final class GlobalSearch
{
    public const MAX_PER_GROUP = 20;

    public const DEFAULT_PER_GROUP = 5;

    /** Which hit comes first, worked out by the database and never part of an answer. */
    private const RANK = 'search_rank';

    /**
     * Records other modules let this box find, a family at a time. Each family says what it holds in
     * the shape `definitions()` uses, and is told who is asking, because what may be searched can
     * depend on more than one permission.
     *
     * A page is found by its name before any record. The clients know their own pages, so a family
     * hands in only those that it alone has a name for.
     *
     * @param  array<string, callable(User): array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}>>  $families
     * @param  array<string, callable(User, string): list<array{to: string, title: string, within: string}>>  $pages
     */
    public function __construct(private readonly array $families = [], private readonly array $pages = []) {}

    /**
     * @return array{pages: list<array{to: string, title: string, within: string}>, groups: list<array<string, mixed>>, searched: list<string>, skipped: list<array{type: string, reason: string}>}
     */
    public function run(User $user, string $term, int $perGroup = self::DEFAULT_PER_GROUP): array
    {
        return ['pages' => $this->pagesCalled($this->pages, $user, $term), ...$this->answer($this->askedOf($user), $term, $perGroup)];
    }

    /**
     * The same search over the records of one other module, for the box that stands inside it. There
     * each kind its reader may not search is named by itself.
     *
     * @return array{pages: list<array{to: string, title: string, within: string}>, groups: list<array<string, mixed>>, searched: list<string>, skipped: list<array{type: string, reason: string}>}
     */
    public function within(string $family, User $user, string $term, int $perGroup = self::DEFAULT_PER_GROUP): array
    {
        return [
            'pages' => $this->pagesCalled(array_intersect_key($this->pages, [$family => null]), $user, $term),
            ...$this->answer(self::permitted($user, $this->families[$family]($user)), $term, $perGroup),
        ];
    }

    /**
     * @param  array<string, callable(User, string): list<array{to: string, title: string, within: string}>>  $named
     * @return list<array{to: string, title: string, within: string}>
     */
    private function pagesCalled(array $named, User $user, string $term): array
    {
        return array_merge(...array_values(array_map(static fn (callable $its): array => $its($user, $term), $named)));
    }

    /**
     * @param  array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}|null>  $asked
     * @return array{groups: list<array<string, mixed>>, searched: list<string>, skipped: list<array{type: string, reason: string}>}
     */
    private function answer(array $asked, string $term, int $perGroup): array
    {
        $perGroup = min(max($perGroup, 1), self::MAX_PER_GROUP);
        $words = $this->escapeLike($term);

        $groups = [];
        $searched = [];
        $skipped = [];

        foreach ($asked as $type => $definition) {
            if ($definition === null) {
                $skipped[] = ['type' => $type, 'reason' => 'not_permitted'];

                continue;
            }

            $searched[] = $type;
            $query = ($definition['query'])('%'.$words.'%');

            // The words cannot be about this kind, and it said so without being asked further.
            if ($query === null) {
                continue;
            }

            // One more than is shown: most kinds answer with a few or none, and then nothing is counted.
            $found = self::ranked(clone $query, $definition['named'] ?? [], $words)
                ->orderByRaw($definition['recency'].' '.$definition['order'].' nulls last')
                // Names tie; dates tie more. Without a unique tiebreaker the same
                // five rows are not the same five rows twice running.
                ->orderBy('id')
                ->limit($perGroup + 1)
                ->get();

            // A group with nothing in it is dropped, so the UI shows the groups that answered
            // rather than a column of empty headings.
            if ($found->isEmpty()) {
                continue;
            }

            $groups[] = [
                'type' => $type,
                'route' => $definition['route'],
                'total' => $found->count() > $perGroup ? $query->count() : $found->count(),
                'results' => ($definition['present'])($found->take($perGroup)),
                self::RANK => (int) $found->first()->getAttribute(self::RANK),
            ];
        }

        // The kind with the best answer first. Kinds that answer equally well keep their order.
        usort($groups, static fn (array $one, array $other): int => $one[self::RANK] <=> $other[self::RANK]);

        return [
            'groups' => array_map(static fn (array $group): array => array_diff_key($group, [self::RANK => null]), $groups),
            'searched' => $searched,
            'skipped' => $skipped,
        ];
    }

    /**
     * The hits by their names first: called exactly this, beginning with it, holding it, and last
     * what was found by a number or by something else on the record.
     *
     * @param  list<string>  $named  what the record is called by, as SQL over its own row. Empty where it is found by its name alone.
     */
    private static function ranked(Builder $query, array $named, string $words): Builder
    {
        $query->select($query->qualifyColumn('*'));

        if ($named === []) {
            return $query->selectRaw('2 as '.self::RANK)->orderBy(self::RANK);
        }

        $any = '('.implode(' or ', array_map(static fn (string $name): string => $name.' ilike ?', $named)).')';
        $like = static fn (string $pattern): array => array_fill(0, count($named), $pattern);

        return $query
            ->selectRaw(
                "case when {$any} then 0 when {$any} then 1 when {$any} then 2 else 3 end as ".self::RANK,
                [...$like($words), ...$like($words.'%'), ...$like('%'.$words.'%')],
            )
            ->orderBy(self::RANK);
    }

    /**
     * Every group by its type, with null where this reader may not search it.
     *
     * A family of which nothing may be searched is one line and not one for each of its kinds: a
     * storekeeper told they may not search seven sorts of legal record has been told nothing twice.
     *
     * @return array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}|null>
     */
    private function askedOf(User $user): array
    {
        $asked = self::permitted($user, $this->definitions());

        foreach ($this->families as $name => $family) {
            $its = self::permitted($user, $family($user));
            $asked += array_filter($its) === [] ? [$name => null] : $its;
        }

        return $asked;
    }

    /**
     * A kind whose words are kept from the reader is named as one that was not searched: its page is
     * in their menu. One whose page they may not open either is not spoken of.
     *
     * @param  array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}>  $definitions
     * @return array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}|null>
     */
    private static function permitted(User $user, array $definitions): array
    {
        return array_map(
            static fn (array $definition): ?array => $user->hasPermission($definition['permission']) ? $definition : null,
            array_filter($definitions, static fn (array $definition): bool => ! isset($definition['opens']) || $user->hasPermission($definition['opens'])),
        );
    }

    /**
     * `_` and `%` are wildcards in LIKE. A customer reference of "PO_2026" would otherwise
     * match "PO12026", and a search for "%" would match every row in the mirror.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($term));
    }

    /**
     * `recency` is what a reader most likely wants first: the newest document, or the
     * alphabetically first name — which is why `order` is part of the definition rather than
     * assumed. Sorting people and products newest-first sorts them by when Odoo last touched
     * them, which is meaningless to the reader.
     *
     * `named` is what a record is called by. A hit by its name comes before one by a number, a
     * telephone or the other side of the paper.
     *
     * @return array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}>
     */
    private function definitions(): array
    {
        return [
            'order' => [
                'permission' => Permissions::SALES_VIEW,
                'route' => '/orders',
                'named' => ['name'],
                'recency' => 'date_order',
                'order' => 'desc',
                'query' => fn (string $like): Builder => SalesOrder::query()
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('partner_name', 'ilike', $like)
                        ->orWhere('client_order_ref', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (SalesOrder $o): array => [
                    'id' => $o->id,
                    'title' => $o->name,
                    'subtitle' => $o->partner_name,
                    'date' => $o->date_order?->toDateString(),
                    'status' => $o->state,
                    'company_id' => $o->company_id,
                ])->all(),
            ],
            'invoice' => [
                'permission' => Permissions::FINANCE_VIEW,
                'route' => '/invoices',
                'named' => ['name'],
                'recency' => 'invoice_date',
                'order' => 'desc',
                'query' => fn (string $like): Builder => Invoice::query()
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('partner_name', 'ilike', $like)
                        ->orWhere('ref', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (Invoice $i): array => [
                    'id' => $i->id,
                    'title' => $i->name,
                    'subtitle' => $i->partner_name,
                    'date' => $i->invoice_date?->toDateString(),
                    'status' => $i->payment_state ?? $i->state,
                    'company_id' => $i->company_id,
                ])->all(),
            ],
            'customer' => [
                'permission' => Permissions::SALES_VIEW_CUSTOMERS,
                'route' => '/customers',
                'named' => ['display_name'],
                'recency' => 'display_name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => Partner::query()
                    ->where('is_customer', true)
                    ->where('active', true)
                    ->where(fn (Builder $q) => $q
                        ->where('display_name', 'ilike', $like)
                        ->orWhere('email', 'ilike', $like)
                        ->orWhere('phone', 'ilike', $like)
                        ->orWhere('mobile', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (Partner $p): array => [
                    // The customer surface is keyed on the commercial entity, not the contact
                    // row, so a branch found by this search opens its parent's profile — the
                    // same folding CustomerDirectory does.
                    //
                    // And on the pair, not the bare Odoo id: two Odoo accounts both number their
                    // partners from 1, so the id alone does not say which business this is. The
                    // customer and supplier routes take the token `CounterpartyKey` renders, and
                    // a hit carrying a bare number could not be opened at all — the route refuses
                    // it rather than guessing an account.
                    'id' => (string) CounterpartyKey::of((int) $p->odoo_connection_id, (int) ($p->commercial_partner_odoo_id ?? $p->odoo_id)),
                    'title' => $p->display_name,
                    'subtitle' => $p->city ?? $p->country_name,
                    'date' => null,
                    'status' => $p->is_company ? 'company' : 'contact',
                    'company_id' => $p->company_id,
                ])->all(),
            ],
            'supplier' => [
                'permission' => Permissions::PURCHASES_VIEW,
                'route' => '/suppliers',
                'named' => ['display_name'],
                'recency' => 'display_name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => Partner::query()
                    ->where('is_supplier', true)
                    ->where('active', true)
                    ->where(fn (Builder $q) => $q
                        ->where('display_name', 'ilike', $like)
                        ->orWhere('email', 'ilike', $like)
                        ->orWhere('vat', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (Partner $p): array => [
                    // The pair, for the reason given on the customer arm above.
                    'id' => (string) CounterpartyKey::of((int) $p->odoo_connection_id, (int) ($p->commercial_partner_odoo_id ?? $p->odoo_id)),
                    'title' => $p->display_name,
                    'subtitle' => $p->city ?? $p->country_name,
                    'date' => null,
                    'status' => $p->is_company ? 'company' : 'contact',
                    'company_id' => $p->company_id,
                ])->all(),
            ],
            'purchase_order' => [
                'permission' => Permissions::PURCHASES_VIEW,
                'route' => '/purchase-orders',
                'named' => ['name'],
                'recency' => 'date_order',
                'order' => 'desc',
                'query' => fn (string $like): Builder => PurchaseOrder::query()
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('partner_name', 'ilike', $like)
                        ->orWhere('partner_ref', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (PurchaseOrder $o): array => [
                    'id' => $o->id,
                    'title' => $o->name,
                    'subtitle' => $o->partner_name,
                    'date' => $o->date_order?->toDateString(),
                    'status' => $o->state,
                    'company_id' => $o->company_id,
                ])->all(),
            ],
            'product' => [
                'permission' => Permissions::PRODUCTS_VIEW,
                'route' => '/products',
                'named' => ['name'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => Product::query()
                    ->where('active', true)
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('default_code', 'ilike', $like)
                        ->orWhere('barcode', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (Product $p): array => [
                    'id' => $p->id,
                    'title' => $p->name,
                    'subtitle' => $p->default_code,
                    'date' => null,
                    'status' => $p->is_storable ? 'storable' : 'service',
                    'company_id' => $p->company_id,
                ])->all(),
            ],
            // That a group exists is told to whoever may read one, and its model says who holds it.
            'consolidation_group' => [
                'permission' => Permissions::FINANCE_VIEW_CONSOLIDATION,
                'opens' => Permissions::FINANCE_VIEW_CONSOLIDATION,
                'route' => '/finance/consolidation',
                'named' => ['name', 'name_ar'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => ConsolidationGroup::query()
                    ->whereNull('archived_at')
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('name_ar', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (ConsolidationGroup $g): array => [
                    'id' => $g->id,
                    'title' => $g->name(app()->getLocale()),
                    'subtitle' => null,
                    'date' => null,
                    'status' => null,
                    // Which company heads it is for whoever holds that company.
                    'company_id' => null,
                ])->all(),
            ],
        ];
    }
}
