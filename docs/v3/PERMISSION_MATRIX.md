# Permission matrix

*This is the map as V3 left it. V4 added the permissions of the legal centre and ten for tax, and
lets one be given for named companies. They stand in
[v4/ISOLATION_AND_PERMISSIONS.md](../v4/ISOLATION_AND_PERMISSIONS.md), and what each key that opened
tax before opens now stands in [UPGRADE.md](../UPGRADE.md), "Who may do what with tax".*

V3 §27 asks for granular permissions that **deny unless authorised**, and §28 for a screen on
which the owner can read what each one opens. This is the map: every permission the platform
has, what it reveals, which system role carries it, and where it is enforced. §27 gives thirty-one
examples of what an independent permission might be; §2 is the catalogue and §3 accounts for every
one of those examples that §2 does not name on its own, so nothing §27 asks for is left to be
inferred from a route comment.

**Rule: this file is generated from the code and checked against it.** The catalogue lives in
`app/Domain/Access/Permissions.php` and the roles in `app/Domain/Access/Roles.php`, not in the
database — `database/seeders/RolePermissionSeeder.php` mirrors both into `permissions` and
`permission_role`. `tests/Feature/Access/PermissionCatalogueTest.php` runs against migrations with
no seeder called, which is the state a deployment is in, and holds the migrated `permissions`
table to the catalogue in both directions: a key declared in code and absent from a migrated
database fails, and a row left behind by a key the code has stopped declaring fails too. The path
from a constant to a deployed table is the migration
`2026_12_18_040000_bring_the_permission_catalogue_into_a_deployed_database`.

---

## 1. What a permission is, and what it is not

A permission says **which figures a reader may see**. It says nothing about **whose figures**.

Those are two separate gates and both must open:

| Gate | Decided by | Enforced in |
|---|---|---|
| May this reader see this *kind* of figure? | the permission catalogue below | `EnsurePermission` middleware, plus `hasPermission()` checks inside controllers |
| May this reader see *this company's* figures? | `user_company_access` rows, and the account the company belongs to | `ResolveCompanyContext` middleware and the scoped query builders |

Holding `finance.view_profit` does not let a reader see profit for a company they have no
access to, and access to every company does not let a reader without `finance.view_profit` see
profit for any of them. `tests/Feature/Access/CompanyIsolationTest.php` and
`ConnectionIsolationTest.php` prove the second gate; the tests named in §5 below prove the first,
and §4 covers how a role grant and a per-person override resolve into the set the gate reads.

**A frontend filter is never the boundary.** V3 §58 states it — *"never rely on frontend filters
as a security boundary"* — and the architecture obeys it: the server omits a withheld figure from
the payload rather than sending it with a flag for the client to hide. A reader without
`finance.view_profit` receives a response in which profit is absent, not a response in which it is
present and greyed out.

---

## 2. The catalogue

44 permissions in 11 groups; 11 are marked **sensitive**, which is the flag the permission
centre tags a row with and can filter to. Sensitive means *the owner may not want every
viewer to see this*: unit cost, margin, profit, bank and cash balances, supplier pricing, and
the audit trail.

Six of the forty-four are **refinements** of a coarser key that already existed, written below as
`child` ↳ `parent`. They are the six §27 named that the catalogue had no key for, and holding one
means nothing without its parent — the rule is at the end of this section.

Four of the five system roles are the columns. **Owner** is not a column: an owner holds
everything by construction — `User::permissionKeys()` returns the whole table for an owner, and
the seeder writes no `permission_role` rows at all for a role whose grant list is `'*'`, so a
permission added next year cannot lock an owner out of their own business.

### Dashboard

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `dashboard.view` | View dashboard / عرض لوحة التحكم | no | yes | yes | yes | yes |
| `dashboard.view_forecasts` ↳ `dashboard.view` | View forecasts / عرض التوقعات | no | yes | yes | yes | yes |

### Sales

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `sales.view` | View sales / عرض المبيعات | no | yes | yes | yes | — |
| `sales.view_order_detail` | View order detail / عرض تفاصيل الطلب | no | yes | yes | yes | — |
| `sales.view_customers` | View customers / عرض العملاء | no | yes | yes | yes | — |
| `sales.view_subscriptions` ↳ `sales.view` | View subscriptions / عرض الاشتراكات | no | yes | yes | yes | — |

### Finance

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `finance.view` | View finance / عرض المالية | no | yes | yes | — | — |
| `finance.view_profit` | View profit and margin / عرض الأرباح والهوامش | **yes** | — | yes | — | — |
| `finance.view_expenses` | View expenses / عرض المصروفات | **yes** | — | yes | — | — |
| `finance.view_payroll_expenses` | View payroll expenses / عرض مصروفات الرواتب | **yes** | — | yes | — | — |
| `finance.view_receivables` | View receivables / عرض الذمم المدينة | no | yes | yes | — | — |
| `finance.view_payables` | View payables / عرض الذمم الدائنة | **yes** | — | yes | — | — |
| `finance.view_bank_balances` | View bank and cash balances / عرض أرصدة البنوك والنقد | **yes** | — | yes | — | — |
| `finance.plan_cash` | Plan cash flow assumptions / إدارة افتراضات التدفق النقدي | no | — | — | — | — |
| `finance.view_simulations` ↳ `finance.view` | View simulations / عرض المحاكاة | no | yes | yes | — | — |
| `finance.view_tax` ↳ `finance.view` | View tax / عرض الضريبة | no | yes | yes | — | — |

### Inventory

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `inventory.view` | View inventory / عرض المخزون | no | yes | yes | — | yes |
| `inventory.view_valuation` | View inventory valuation / عرض تقييم المخزون | **yes** | — | yes | — | — |
| `inventory.manage_thresholds` | Manage stock thresholds / إدارة حدود المخزون | no | yes | — | — | yes |
| `inventory.decide_reorder` | Decide on reorder recommendations / البتّ في توصيات إعادة الطلب | no | — | — | — | — |

### Products

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `products.view` | View products / عرض المنتجات | no | yes | yes | yes | yes |
| `products.view_cost` | View product cost / عرض تكلفة المنتج | **yes** | — | yes | — | — |
| `products.manage_brands` | Manage brands / إدارة العلامات التجارية | no | yes | — | — | — |

### Purchases

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `purchases.view` | View purchases / عرض المشتريات | no | yes | yes | — | — |
| `purchases.view_supplier_pricing` | View supplier pricing / عرض أسعار الموردين | **yes** | — | yes | — | — |

### Reports

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `reports.view` | View reports / عرض التقارير | no | yes | yes | yes | yes |
| `reports.export` | Export reports / تصدير التقارير | no | yes | yes | — | — |
| `reports.view_combined` | View combined reports / عرض التقارير المجمعة | no | yes | yes | — | — |

### Targets

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `targets.view` | View targets / عرض الأهداف | no | yes | — | yes | — |
| `targets.manage` | Manage targets / إدارة الأهداف | no | yes | — | — | — |

### Notifications

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `notifications.manage_rules` | Manage alert rules / إدارة قواعد التنبيهات | no | yes | — | — | — |

### Administration

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `admin.view` | Open admin panel / فتح لوحة الإدارة | no | — | — | — | — |
| `admin.manage_users` | Manage users / إدارة المستخدمين | no | — | — | — | — |
| `admin.manage_roles` | Manage roles / إدارة الأدوار | no | — | — | — | — |
| `admin.manage_companies` | Manage companies / إدارة الشركات | no | — | — | — | — |
| `admin.manage_odoo` | Manage Odoo connection / إدارة اتصال أودو | **yes** | — | — | — | — |
| `admin.run_sync` | Run synchronisation / تشغيل المزامنة | no | — | — | — | — |
| `admin.view_sync_health` | View sync health / عرض حالة المزامنة | no | yes | yes | — | — |
| `admin.view_audit_log` | View audit log / عرض سجل التدقيق | **yes** | — | — | — | — |
| `admin.manage_settings` | Manage settings / إدارة الإعدادات | no | — | — | — | — |

### AI

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `ai.use` | Ask the AI / سؤال الذكاء الاصطناعي | no | yes | yes | — | — |
| `ai.use_attachments` ↳ `ai.use` | Use AI attachments / استخدام مرفقات الذكاء الاصطناعي | no | yes | yes | — | — |
| `ai.use_voice` ↳ `ai.use` | Use AI voice / استخدام الصوت في الذكاء الاصطناعي | no | yes | yes | — | — |
| `ai.manage` | Configure the AI / ضبط الذكاء الاصطناعي | **yes** | — | — | — | — |

Role totals, counted off the grant lists in `Roles.php`: Manager 25, Accountant 28, Sales viewer
9, Inventory viewer 6, of the 44.

### A refinement without its parent

`Permissions::refinements()` is the table of the six and their parents, and
`Permissions::refines($key)` returns a key's parent or `null`. The rule those two exist for is
applied in exactly one place — `User::grantedPermissionKeys()`, which is `refines()`'s only caller
outside the tests, and which filters the stored grant down to the keys that open something:

```php
return array_values(array_filter($keys, static function (string $key) use ($keys): bool {
    $parent = Permissions::refines($key);

    return $parent === null || in_array($parent, $keys, true);
}));
```

So a reader who holds `sales.view_subscriptions` and not `sales.view` is refused the subscription
screens and the subscription AI tool. "May see the subscription book" has no meaning for a reader
who may not see sales at all.

**Every gate reads that filtered list, and the one that did not was the whole point of having it.**
`User::hasPermission()` is `in_array($key, $this->grantedPermissionKeys(), true)`, so
`EnsurePermission` inherits the rule and every route with it. `ToolRegistry` asks three times over
— in `definitions()`, which decides what the model is told exists, in `ceiling()`, which decides
how much of the business the request may carry, and in `invoke()`, which re-authorises the call —
so no AI tool escapes it, and `AgentProfile::permits()` asks too. `DashboardRenderer` and
`DashboardBuilderController` ask, so no panel escapes it.

`ReportDefinition::permits()` did **not**, until this cycle. It read
`in_array($this->permission, $user->permissionKeys(), true)` — the grant as stored — and it is the
gate on running, saving, scheduling, exporting and e-mailing a report. A reader holding
`finance.view_tax` without `finance.view` was therefore refused the tax screen and served
`tax_documents`, `tax_reconciliation`, `tax_settings_review` and `untaxed_sales`; the same reader
holding `sales.view_subscriptions` without `sales.view` was served `subscription_renewals`,
`subscription_movement` and `subscription_retention` — seven records-kind definitions in all. The
other eleven, the analysis-kind ones, were refused, but by `metricsFor()` finding no metric the
reader may read, which is luck rather than the gate. It now calls `hasPermission()`, its own
`is_owner` branch gone because `hasPermission()` short-circuits for an owner, and
`NarrowedGrantTest::a_refinement_without_its_parent_opens_no_report` builds that reader and walks
all eighteen definitions in the two families. The same pass moved `Escalation`, `ReadScope`,
`UserAdminController`'s grantable list, the token abilities issued at login,
`KpiDefinitionController`, `UserResource` and `ReportDefinition::columnsFor()` onto the filtered
list as well; the three cache keys that read the stored set still do, with a comment at each
saying why a cache key is not a gate.

Two details follow from where the rule sits:

- It is a rule about **asking**, not about **holding**. `permissionKeys()` resolves the role grant
  and the per-person overrides and returns them unfiltered, so a hand-built override set can
  contain a refinement without its parent — and the administration screens and the cache keys
  read that set, because "what is on this account" is exactly what they are about.
  `grantedPermissionKeys()` is where it stops being a grant and becomes an answer, and a gate that
  reads the stored set instead steps around the rule, which is what `permits()` did.
  `hasAnyPermission()` loops through `hasPermission()`, and `EnsurePermission` — including its
  `key_a|key_b` alternatives form — calls `hasPermission()` per key.
- It is why a single key on an in-process consumer is as strong as two stacked middlewares on a
  route. A route can declare `permission:finance.view` and `permission:finance.view_tax`
  together; an AI tool returns one key from `permission()` and a `ReportDefinition` carries one
  key in a property. `SubscriptionTool`, `ForecastTool` and `ScenarioTool` each declare the
  narrowed key alone, and the refinement rule is what makes that mean both.
- Where the two keys are **not** a parent and its refinement, the rule cannot help, and two
  definitions say so themselves. "Revenue outlook" needs `sales.view` for the revenue and
  `dashboard.view_forecasts` for the months that have not happened; "Scenario comparison" needs
  `finance.view` and `finance.view_simulations`. Neither pair is a refinement of the other — the
  forecast and simulation keys gate a *kind of statement*, not a subject — so
  `ReportDefinition::$alsoRequires` carries the second one and `permits()` asks for both.
  `cash_flow_forecast` deliberately has none: §35's statement walks today's balance through what
  is already owed rather than extrapolating, the engine withholds each component on its own key,
  and `/cash-flow` is on `finance.view` with that reasoning written beside the route.

`User::hasPermission()` short-circuits to `true` for an owner before the rule is reached, so an
owner is never caught by it. `tests/Feature/Access/NarrowedGrantTest.php` covers the other end of
the same problem — see §5.

---

## 3. What §27 names, and what the catalogue does with it

§27 lists thirty-one "example independent permissions". The catalogue does not answer them one key
each, and this section is the whole account of where it does not:

- **Twenty-three** name a key of their own in §2 — from "view sales" to "manage users" — and need
  no explanation beyond the table above.
- **Two pairs share a key between them**, which is four examples and two keys.
- **Four capabilities have no key at all**, and are covered by the key the figures behind them
  already sit behind.

Twenty-three plus four plus four is thirty-one. **Nothing in §27 is unaccounted for once this
section is read**, which is what makes the opening claim of this file true. The eleven keys that no
system role carries are below as well.

### The §27 examples with no key of their own

**Eight** of the thirty-one examples do not have a key to themselves — the two pairs, which is four
of them, and the four capabilities with no key at all — and they take **six** rows below, because a
pair shares one reading. Each reading is recorded, rather than left to be rediscovered from a route
comment:

| §27 example | What stands in for a key of its own |
|---|---|
| **manage dashboards** | `dashboard.view` opens §38's builder. A dashboard is a *layout* — widget kinds and registry identifiers — and `render` re-authorises every widget against whoever asked, which is what makes a shared dashboard shareable at all. So rearranging a screen cannot reach a figure the reader was not already allowed, and a separate permission would gate the arranging of a screen whose every figure is already gated. `NamedPermissionGateTest::arranging_a_dashboard_needs_no_key_beyond_the_module` pins the reasoning rather than only the absence. |
| **view gross profit** and **view net profit** | Both are `finance.view_profit`. The authority that separates them already exists and is not a second profit key: net profit is gross profit less operating expenses, and `FinanceMetrics::netProfit()` reaches `operatingExpenses()`, which guards on `finance.view_expenses`. A reader holding the profit grant and not the expense grant is therefore handed a gross profit and refused a net one *today* — withheld by name, with a null value rather than a nought. A second key would duplicate that guard rather than add one, and would let the two fall out of step with the expense grant the arithmetic depends on: a hand-built set holding a hypothetical `finance.view_net_profit` and not `finance.view_expenses` would be asking for a figure whose second term it may not read. `NamedPermissionGateTest::the_profit_grant_without_the_expense_grant_is_already_gross_only` and its paired non-vacuity case hold it. |
| **view customer financial balances** and **view receivables** | Both are `finance.view_receivables`, whose own description in `Permissions::catalogue()` is "Outstanding customer balances and ageing" — an outstanding customer balance *is* a receivable, read from the other end. It is the key on `GET /api/v1/customers/payment-behaviour` and on the `receivables_ageing` report definition, while a customer's name, ranking and purchase history stay on `sales.view_customers`. The pair is one authority described twice, not two. |
| **view payments** | `finance.view`, which is the key on `GET /api/v1/payments`, on `GET /api/v1/payments/{payment}`, on the `payments` report definition and on the invoices and ledger routes beside them. A payment is the settlement half of an invoice and is read by whoever reads the invoice; nothing on those routes discloses a figure the finance screen does not. This is the one row in this table that rests on a *judgement about the same figures* rather than on a structural argument, and it is the candidate to split first if an owner asks for a reader who may see what was invoiced and not what was collected. |
| **use financial AI tools** | There is no `ai.use_financial_tools`. Every tool declares the permission of the figures it reads, through `AiTool::permission()`: `CashFlowTool` returns `finance.view`, `ScenarioTool` returns `finance.view_simulations`, `ReportTool` returns `reports.view`. `ToolRegistry` filters the definitions the model is shown by that key and re-authorises every call in `invoke()`, so "the financial AI tools" is not one authority but the finance keys themselves, reached through a second door. A key of its own would be a switch that could contradict them. |
| **generate AI reports** | `reports.view` for the catalogue and the run, `reports.export` for the file, which are the same two keys the Reports Centre is behind — `ReportCatalogueTool` and `ReportTool` both declare `reports.view`. §27's own rule that hiding a menu is not authorisation has a converse the AI has to obey: authorising a page does not authorise a tool that reads it, and the way that is obeyed here is by the tool naming the page's key rather than by a key of its own. |

### Authorities nobody has by default

Eleven permissions sit on **no system role but the owner's**. Nine of them are administration and
AI configuration, where it is the obvious default; two are not, and are deliberate:

| Permission | Why it is granted one person at a time |
|---|---|
| `inventory.decide_reorder` | The authority to say *buy this*. Managing thresholds is the authority to say *warn me when*; deciding a recommendation is a purchasing judgement with the owner's money behind it. Granting it to Manager or Inventory viewer on the morning it shipped would have handed every existing holder of those roles a new authority over spending that nobody asked for. |
| `finance.plan_cash` | The authority to put a figure **into** the cash forecast. Reading a cash statement reports what the records say; adding a planning assumption adds money to the forecast on nobody's evidence but a person's word. The row keeps the name of whoever entered, approved, rejected or withdrew it. |

The other nine are `admin.view`, `admin.manage_users`, `admin.manage_roles`,
`admin.manage_companies`, `admin.manage_odoo`, `admin.run_sync`, `admin.view_audit_log`,
`admin.manage_settings` and `ai.manage`. `admin.view_sync_health` is the one administration key
that is not in that set, and it is on Manager and Accountant: knowing whether the data is current
is not an administrative power.

Nothing under any of them writes to Odoo. §58's "never automatically create purchase orders" and
"never write to Odoo" both hold: a decision is a local record of what a named person decided, a
simulation lives as long as the request that asked for it, and a tax setting changes how a figure
is grouped and never what it came to.

### Why the six refinements are on roles, and the two authorities are not

The six narrowed keys **narrow rather than widen**, and that is what decided where they went.
Each was carved out of a key that already opened the same feature: AI attachments and voice out of
`ai.use`, the subscription book out of `sales.view`, forecasts out of `dashboard.view`, the
simulator and the tax reports out of `finance.view`. A role that reached a feature through the
parent grant would have lost it on the day the key appeared — silently, because nothing fails when
a screen is simply refused. So `Roles.php` grants each refinement to the roles that already held
its parent, and the result is the rows in §2: Manager and Accountant hold all six, Sales viewer
holds the subscription book and forecasts, Inventory viewer holds forecasts.
`tests/Feature/Access/NarrowedGrantTest.php` holds exactly that rule and nothing wider.

`finance.plan_cash` and `inventory.decide_reorder` are the contrast, and the reason the rule is
not "every new key goes to everybody": each opens something that was not reachable before, so
there is no role whose features would shrink by leaving it out. They stay on the owner, granted
per person, which is §27's "deny unless authorized" read as written.

What an owner is weighing, then, is not whether to grant the six but whether to **withhold** one:
a per-person `granted = false` on `finance.view_tax` takes the tax screen, the fourteen tax
reports and the seven tax figures off a Manager who would otherwise have them, and leaves the rest
of finance where it was. That is the finer boundary the keys exist to draw, and withholding is the
simpler of the two directions: an override that revokes a key removes it from the stored set
outright, so every gate refuses it, filtered set or not. The opposite direction — a refinement
granted without its parent — is the one that needs the filter, and until this cycle it was also
the one the report gate read differently from everything else.

### What the narrowed keys reach, and what they do not

`finance.view_tax` gates the tax screen — `GET /api/v1/tax/settings` and
`GET /api/v1/tax/consistency`, each stacking `finance.view` beneath it — and all fourteen
`category: 'tax'` definitions in `app/Domain/Reporting/Definition/ReportCatalogue.php`.
`sales.view_subscriptions` gates the five `/api/v1/analytics/subscriptions/*` routes and all four
`category: 'subscriptions'` definitions. A report's permission is a property of its definition
rather than of a route, which is why `NarrowedGrantTest` asserts the two families directly — and
why all eighteen of them now pick the refinement rule up, which seven of them did not until
`permits()` began asking `hasPermission()`, as §2's closing subsection records.

The two projections in the `intelligence` report family keep the subject's key as their first gate
and take the narrowed one as a second: `demand_forecast` — labelled *Revenue outlook*, and whose
own rows carry a `measured or projected` column — is behind `sales.view` for the revenue and
`dashboard.view_forecasts` for the months that have not happened, while `scenario_comparison` is
behind `finance.view` and `finance.view_simulations`, each pair declared as the definition's
`permission` and its `alsoRequires`. `cash_flow_forecast` keeps `finance.view` alone, for the
reason §2 gives. The engine screens stack the same pairs as two middlewares — `/analytics/forecast`
for `dashboard.view_forecasts`, the nine `/analytics/what-if*` routes for
`finance.view_simulations` — so a reader refused one of those endpoints can no longer read the
identical projection out of the Reports Centre.
`NarrowedGrantTest::a_projection_report_needs_the_key_its_endpoint_needs` holds exactly that: each
of the two is refused on the subject's key alone and opens on both, and the cash-flow statement is
named there as the one that deliberately carries a single key rather than as an omission the test
tolerates.

Routes and report definitions are not all either key reaches. `MetricRegistry` gates the seven
`FactSource::TAX_LINES` figures — `tax_collected`, `tax_paid`, `tax_net`, `taxable_base`,
`taxable_base_collected`, `taxable_base_paid` and `tax_line_count` — on `finance.view_tax`, and
`recurring_revenue`, `annual_recurring_revenue` and `active_subscriptions` on
`sales.view_subscriptions`; `subscribed_customers` and `revenue_per_subscribed_customer` stay on
`sales.view_customers`, because the identity of a subscriber is a fact about a customer rather
than about the book. `SubscriptionTool` declares the narrowed key, so does `WidgetKind`'s
`subscription_metrics` panel, and so do the three subscription detectors —
`RecurringRevenueShift`, `ChurnRising` and `UpcomingRenewals`. Every one of those asks
`hasPermission()` rather than reading the stored grant: `MetricRegistry::readableBy()` per metric
and per component of a derived one, `InsightEngine` per detector, `ToolRegistry` three times over.
So withholding one of the six can take away a figure on the dashboard and a finding in the
insights feed as well as a screen, and none of those mechanisms needed a rule of its own to say so.

---

## 4. Per-person overrides

A role is a starting point, not a cage. `permission_user` carries a `granted` boolean per row:

- `granted = true` — this person holds the permission even though their role does not.
- `granted = false` — this person does **not** hold it even though their role does.

`User::permissionKeys()` resolves role grants first, then applies the overrides in order, so a
denial always wins over the role that would have granted it. An owner is resolved before either:
`is_owner` short-circuits to the whole catalogue.

`tests/Feature/Access/EffectivePermissionTest.php` covers the resolution, including the case that
matters most — a denial on a role that grants it — and `EscalationTest.php` covers the case where
a reader tries to grant themselves something.

A refinement is the one place where the set this returns and the answer a gate gives come apart,
by design: granting `finance.view_tax` to a reader who does not hold `finance.view` puts the key in
the stored set and opens nothing — not a route, not a tool, not a dashboard panel, and since this
cycle not a report definition either, because `ReportDefinition::permits()` asks `hasPermission()`
like everything else. `User::grantedPermissionKeys()` is the set that answers "may this reader",
`permissionKeys()` the set that answers "what is on this account", and the administration screens
and cache keys are the places that want the second. §2's closing subsection has the rule; the
permission centre still does not show it — see §5.

---

## 5. Where it is enforced

**On the route.** `EnsurePermission` is registered as `permission:<key>` and declared *before*
`group()` — on the route itself, or on the `prefix()` chain ahead of the closure. The distinction
is a test of its own: `Route::prefix(…)->group(…)->middleware('permission:…')` reads as though the
group is gated and is not — the group's closure runs when `group()` is called, so every route
inside is registered before the `middleware()` chained after it is evaluated, and the declaration
is silently discarded. `tests/Feature/Access/RouteGroupPermissionTest.php` does not inspect the
routes file; it signs in as a reader holding no permission at all and knocks on eleven doors.

`tests/Feature/Access/NamedPermissionGateTest.php` makes the sharper point about the six keys:
it knocks on each of thirteen doors twice with the same fixtures, and the two knocks are two test
methods over one data provider.

- `the_parent_permission_alone_is_refused` is the **assertion arm**: the reader holds every
  permission the route needed before the key existed and nothing else, and the response must be
  403. It also asserts that the fixture does not hold the key under test, because a refusal from a
  reader who holds it would prove nothing.
- `the_named_permission_opens_the_same_door` is the **control arm**: the same fixtures plus the one
  key, and the response must not be 403. It is what controls for the refusal in the first arm
  having any other cause — a broken fixture, a missing company, an unrelated gate — and it is the
  arm that fails if a key gates more than §27 asked for. It asserts `!== 403` rather than `200` on
  purpose: a POST with no body is a 422 and a download of attachment 1 is a 404, and both of those
  are the gate having opened.

Thirteen doors times two arms is twenty-six cases; five more stand alone, for thirty-one in all.
The five are the attachment revocation (§27's rule that a revoked permission closes a file
attached while it was held), the proof that `dashboard.view_forecasts` reaches no metric of its
own, the gross-only profit case and its paired non-vacuity case, and the dashboard-arranging case
from §3. `NarrowedGrantTest` adds thirteen more over the mechanisms a route test cannot see: six
cases that a role holding a parent also holds the refinement, four that the tax and subscription
report families each carry one permission and that the permission gates at least that family, one
that `WidgetKind`'s `subscription_metrics` and `forecast` panels carry the narrowed keys rather
than their parents, one that a refinement held without its parent opens none of the eighteen
definitions in those two families, and one that each of the two projection definitions carries the
second key its endpoint stacks.

**And in the document clients are written from.** `docs/openapi.json` reads the required
permissions off the router rather than from a hand-maintained list, so a route that gains a gate
gains it in the published contract too — all six narrowed keys appear in it. `php artisan
premier:openapi --check` is the CI gate and `tests/Feature/OpenApiDocumentTest.php` fails until
the document is regenerated with `php artisan premier:openapi`.

**Inside the payload.** Where one endpoint carries figures of several kinds — a dashboard, a
report, an AI answer — the permission is checked per figure as the payload is assembled.
`AuthorizationTest.php` and the AI isolation suite cover those. `Attachments::forQuestion()` is
the same idea one layer in: `POST /ai/conversations/ask` is behind `ai.use` and takes
`attachment_ids`, so the attachment grant is checked where the files are resolved rather than on
that route, which closes the gap between a revoked grant and a file read back through a question.

**Before a sensitive action.** `EnsureRecentAuthentication` — the `reauth` alias — requires a
fresh confirmation for the administrative *acts* on the user, role, company and Odoo connection
screens, and not for the lists beside them: reading who has access costs nothing, changing it
costs a password and a second factor. `ReauthenticationTest.php` covers it, including
`reading_the_user_list_still_costs_nothing` for the free half and
`installing_an_odoo_key_is_behind_the_window_and_testing_the_connection_is_not` for the line
between the two.

**At the client.** The web and the handset both hide what the reader cannot open — the Flutter
shell gates each destination on a permission, and the Vue router does the same through
`meta.permission`. This is courtesy, not security: the server has already refused, and
`UserResource` sends `grantedPermissionKeys()`, so a refinement whose parent is missing never
reaches a client at all and the client's own `can()` agrees with the server by construction.
None of the six narrowed keys appears anywhere in
`backend/resources/js` or `mobile/lib`: `/subscriptions` is gated on `sales.view`, `/outlook` and
`/what-if` on `dashboard.view` and `finance.view`, `/admin/tax` on `admin.manage_settings` — the
key for *changing* a tax setting, while the page's first two calls are the reads that need
`finance.view_tax` — and the assistant's attach and microphone controls are offered to anyone
holding `ai.use`. So a reader without one of the six is offered the screen or the control and then
refused by the server. That is the right way round — the boundary holds — but it is a worse screen
than it should be, and
the Vue router's `meta.permission`, the Flutter shell's destination list and the assistant
composer on both surfaces are where it is fixed.

The permission centre has the same gap from the other side: nothing in the admin API or in
`PermissionCenterPage.vue` reads `Permissions::refinements()`, so a refinement is offered to the
owner as an ordinary row with no sign that it needs its parent. `Permissions::refines()` has
exactly one caller in the application code — `User::grantedPermissionKeys()`, at
`app/Models/User.php:150`, with only `RegisterGateConsistencyTest` and `SubscriptionInsightTest`
asking it anything else — which is the shape of the gap: the rule is applied in one place and
described in none of the screens that hand out the keys.

---

## 6. Reading this as an owner

Five questions this table answers:

1. *Who can see my margins?* `finance.view_profit`, `finance.view_expenses`,
   `products.view_cost`, `purchases.view_supplier_pricing` and `inventory.view_valuation` — all
   sensitive, all on Accountant and on nobody else by default. Note that profit is **one** grant
   covering gross and net, and that the net figure additionally needs `finance.view_expenses`,
   because it is gross profit less that figure; §3 explains why that is not two profit keys.
2. *Who can see what is in the bank?* `finance.view_bank_balances`, sensitive, Accountant only.
3. *Who can change what the system does?* The nine `admin.*` permissions, none of which any
   system role but Owner carries, with the single exception of `admin.view_sync_health` —
   knowing whether the data is current is not an administrative power.
4. *Who can send a file of mine out to a model?* `ai.use_attachments`, which Manager and
   Accountant carry because both already held `ai.use`, and which Sales viewer and Inventory
   viewer do not because neither holds the assistant at all. Withdrawing it from a person with a
   `granted = false` override also closes files they attached while they held it.
5. *Who can see what the business is worth and what it might become?* `sales.view_subscriptions`
   for the recurring-revenue book, `dashboard.view_forecasts` for the projections and
   `finance.view_simulations` for the suppositions. Manager and Accountant hold all three; Sales
   viewer holds the first two; Inventory viewer holds the forecast alone. Each is a refinement, so
   withholding it per person is subtraction from a role rather than a grant nobody has — and
   withholding its parent withholds it too.

---

Last checked against the code on 2026-12-19: 44 permissions, 11 sensitive, 11 groups, 6
refinements, 5 system roles, and role totals of 25 / 28 / 9 / 6 — read back out of
`Permissions::catalogue()`, `Permissions::refinements()` and `Roles::catalogue()` rather than
retyped. `php artisan test --filter='NamedPermissionGateTest|NarrowedGrantTest|RoleTest|PermissionTest'`
— **71 passed** (454 assertions), of which `NamedPermissionGateTest` is 31 cases (90 assertions)
and `NarrowedGrantTest` is 13 (100 assertions).
