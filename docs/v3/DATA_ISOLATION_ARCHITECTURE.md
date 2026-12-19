# Data isolation architecture

What keeps one Odoo account's records, and one company's figures, out of everywhere they do
not belong. V3 §4–§8.

This document says what is *enforced*, where, and by which test. Where a guarantee is
narrower than it sounds, it says so: a paragraph claiming more than the code does is worse
than no paragraph.

---

## 1. The scope hierarchy

V3 §4 asks for an explicit hierarchy. This is the one the code implements, with the column or
class that carries each level:

| # | Level | Carried by | Enforced where |
|---|---|---|---|
| 1 | Premier installation | the database itself | one deployment, one database |
| 2 | Odoo connection | `odoo_connections.id`; `odoo_connection_id` on every mirrored table | `CompanyScope`, mapper upsert keys, `CurrencyConverter`, `RateCalendar` |
| 3 | Odoo database identity | `odoo_connections.base_url` + `database` (optional, and empty for the owner's JSON-2 connection) | the connection row; one connection is one database |
| 4 | Authorised company | `companies.id`, `company_id` on every company-scoped table | `CompanyScope`, `CompanyContext` |
| 5 | Business entity and record | `(odoo_connection_id, odoo_id)` | 27 composite unique indexes |
| 6 | User permissions | `permissions`, `role_permissions`, `user_permission_overrides` | `EnsurePermission`, per-metric gates |
| 7 | Selected analytical context | `CompanyContext` + `ScopeSelection` | resolved once per request, before route model binding |

Level 3 deserves a note. Premier treats *the connection* as the namespace, not the database
name Odoo reports. The owner's working connection has an empty database name — Odoo Online
resolves it from the hostname — so a scheme keyed on the reported name would have nothing to
key on. Two connections pointed at the same Odoo database would therefore mirror it twice
rather than share one mirror. That is the safe direction to be wrong in, and it is what
`docs/v3/MULTI_ODOO_ARCHITECTURE.md` records as a deliberate limitation.

## 2. Record identity

Every mirrored table is keyed `(odoo_connection_id, odoo_id)` — 27 composite unique indexes,
which were in place before V3 began. Nothing is keyed on `odoo_id` alone.

No join is made on `odoo_id` alone either, and until M4 that sentence was not true: four link
walks on the detail pages resolved a document by its Odoo id and nothing else. Item 5 below.

Identity that is **not** treated as unique, by design, because none of it is unique across
Odoo databases: account codes, product SKUs, barcodes, customer names, invoice numbers, order
numbers, payment references. `ConnectionIsolationTest::the_same_sku_in_two_accounts_stays_two_products`
pins the SKU case.

There is **no** automatic cross-connection deduplication of customers or products, and no
code path that creates one. V3 §5 allows an explicit reviewed mapping with an undo; none is
implemented, so none can be relied on.

### What V3 found still keyed too loosely

Five places, each found by a test with two connections whose ids deliberately collide, each
now fixed:

1. **Shared rows carried no connection predicate.** Odoo leaves `company_id` unset on rows it
   shares between the companies of one database — contacts, products, locations, lots,
   balances. `CompanyScope` matched those on `company_id IS NULL` alone, which is true of
   every shared row in every account the installation has ever connected to. The resolved
   scope now carries the connections its companies belong to, and a shared row is matched on
   those.
2. **`currency_rates_unique` had no connection column.** Two accounts publishing USD against
   KWD for the same day collided: the second sync either restated the first account's history
   or failed on the key. Migration `2026_12_16_230000`.
3. **`CurrencyConverter` read every account's shared rate series** and took whichever sorted
   first. It now resolves the account from the company, so almost every existing call site
   became correct without changing.
4. **The rate calendar's zero key meant "whichever account was rebuilt last".** The calendar
   is the transcript of the converter's policy that the SQL fold joins, so a stale key there
   makes the database and PHP disagree about which rate governs a day — silently, both
   returning a figure. Migration `2026_12_16_234500`; the table is derived and is rebuilt by
   `premier:rate-calendar`.

5. **Four link walks resolved a document by Odoo id alone**, all of them on detail pages, all
   found while building §20's drilldown registry. A transfer resolved its sales or purchase order
   with `where('odoo_id', ...)` and no connection predicate, so it named whichever account's order
   carried that number and offered a link to it. Worse, `PaymentAllocations` — the walk behind "what
   this payment settled" — took three hops by Odoo id: the payment's own journal items by
   `move_odoo_id`, the reconciliations touching those item ids, and the item on the other side of
   each. Every hop could cross into another connected account.

   The company scope does not catch any of it, and that is the part worth remembering: it narrows to
   the companies the caller may see, and a caller holding `reports.view_combined` may legitimately
   see companies from several accounts. That reader — the one V3 §9 exists to serve — is the only one
   for whom these were reachable, and the one with the most to lose. The leak is not always a row: in
   the payment case the invoice reported could be the caller's own, with another account's
   reconciliation and another account's amount behind the claim that it had been paid. A false
   settlement is as damaging as a wrong number.

   `CrossConnectionLinkTest` pins all four, each by reverting to its own failure: five tests whose
   fixtures are the collision itself — the same Odoo id held by both accounts with different
   documents behind it.

## 3. The security boundary

`CompanyScope` is a global Eloquent scope on every company-scoped model. It is the boundary;
frontend filtering is a convenience.

```
empty scope            → WHERE 1 = 0          (fails closed: no rows, never all rows)
transactional row      → WHERE company_id IN (:selected)
row Odoo shares        → WHERE company_id IN (:selected)
                            OR (company_id IS NULL AND odoo_connection_id IN (:connections))
```

The connection set is **derived** from the authorised companies rather than granted
separately, so there is one grant to audit and no way for the two to disagree.
`CompanyContext::connectionIds()`.

`withoutCompanyScope()` is the only way out, and `tests/Architecture/LayeringTest.php` asserts
nothing in the HTTP layer calls it. The sync engine does, legitimately: it writes across all
companies of the connection it is syncing.

### Row-level security

V3 §6 asks that PostgreSQL RLS be *considered* where it adds demonstrable protection.
It is **not** implemented. The application connects as one role and would have to `SET LOCAL`
a scope per request for RLS to discriminate, which puts the decision back in the same
application code that already makes it — so RLS would restate the boundary rather than add
one, while adding a second place for it to be wrong. What it would genuinely catch is a query
written outside Eloquent that forgets the scope; that is caught instead by
`LayeringTest`, by `FactSource` applying the scope explicitly to its joined aliases, and by
the isolation suite. Recorded here as a considered decision rather than an omission.

## 4. Selection, and why combining is a feature

`CompanyContext` answers *which of these may this user see*. It is an intersection and nothing
more. What it deliberately does not answer is what should happen when the request named no
company — and until V3, the answer was "every company you may see, added into one figure".

That is the defect the owner reported: two businesses' sales in one number with nothing on the
screen saying so.

`ScopeSelection` now decides it:

| Request | Resolves to | Needs |
|---|---|---|
| names one company | that company, if granted | — |
| names several | those companies, intersected with the grant | `reports.view_combined` |
| `companies=all` | every granted company | `reports.view_combined` |
| names none | the company last chosen, else the first granted | — |
| names none, no grants | nothing; `CompanyScope` fails closed | — |

A request that asks to combine without the permission is **refused** (403,
`combined_scope_forbidden`) rather than quietly narrowed: a caller that asked about two
companies and silently got one would publish a figure labelled with both.

A remembered selection is re-validated on every use. A company that has since been withdrawn,
or a combination whose permission has since been revoked, falls back to a single company
rather than to the part that is still allowed.

A selection is stored only by `PUT /api/v1/companies/selection`, which is the act of choosing.
A read that names companies is answered for exactly those companies and changes nothing the
reader will meet on their next request, so a second tab, a deep link or a background poll
cannot relocate their other surfaces. The owner took that decision on 2026-12-19; before it, the
middleware treated the presence of the parameter as a choice and both clients attach it to every
scoped read.

### Configuration is not viewing

An administrative screen whose subject *is* a company — a tax registration, a target, a stock
threshold — asks `CompanyContext::isGranted()`, not `allows()`. Being on company A's dashboard
is not a reason to be unable to record company B's VAT number. Both derive from the same
grant; they differ only in whether the current selection narrows them.

## 5. Cache keys

Two key builders carry the scope, and it is worth being exact about which does what.

`Kpi\MetricContext::fingerprint()` is what actually addresses a cached dashboard figure.
`KpiService::cacheKey()` composes it with a KPI cache version, the metric registry version,
the view name, and a hash of the reader's own permission set. The company ids inside it are
Premier's primary keys, not Odoo ids, so they are already unique across connections: company 4
in one account and company 4 in another are different rows with different ids and therefore
different keys. `Tests\Feature\Analytics\KpiCacheKeyTest` moves each component in turn and
requires the key to move with it.

`CompanyContext::cacheFingerprint()` hashes the selected companies, **the connections they
belong to**, and the user. It is the fingerprint for scope-addressed caching, and V3 §49.9 is
asserted against it directly — `IsolationGateTest` pins both directions: two accounts whose
company *numbers* match get different keys, and one reader looking at two companies gets three
different keys for A, B and A+B. It is not presently the key of any production cache; the
connection dimension was added to it so that a cache keyed on an account rather than on a
company list has a correct key to use. A later milestone that caches per connection must use
it rather than inventing a second one.

Report and export caches additionally key on filters, reporting currency, tax presentation,
source revision and rate revision — V2.1 §13, already in place before V3.

## 6. What is guaranteed, and what is not

**Guaranteed, with a test named for each in `ISOLATION_TEST_MATRIX.md`:** one account's import
cannot overwrite another's rows or move its checkpoints; a failure in one account is not
counted against another; a company's transactions never reach an account not granted it;
a record outside the scope answers 404 rather than 403; search, exports, notifications, AI
tools and AI history all resolve against the same server-side scope; combining companies needs
a permission.

**Not guaranteed:**

- **Two connections pointed at one Odoo database** mirror it twice. Premier does not detect
  that they are the same database (see §1 above).
- **Statutory consolidation.** Combined figures are management aggregation. No intercompany
  elimination is implemented, and nothing in the product calls a combined figure a
  consolidated financial statement. V3 §8.
- **Stale responses after a company switch** are a client-side property. The server cannot
  prevent a browser from rendering a reply to a request it issued under the previous scope;
  what it guarantees is that the reply was computed for the scope that request named. The
  client half is M8 work and is not claimed here.
- **Row-level security**, as §3 records.
