# Permission matrix

V3 §27 asks for granular permissions that **deny unless authorised**, and §28 for a screen on
which the owner can read what each one opens. This is the map: every permission the platform
has, what it reveals, which system role carries it, and where it is enforced.

**Rule: this file is generated from the code and checked against it.** The catalogue lives in
`app/Domain/Access/Permissions.php` and the roles in `app/Domain/Access/Roles.php`, not in the
database — `database/seeders/RolePermissionSeeder.php` mirrors both into `permissions` and
`permission_role`. `tests/Feature/Access/PermissionCatalogueTest.php` holds the seeded rows to
the catalogue, so a permission added in code and forgotten in the seeder fails the suite.

---

## 1. What a permission is, and what it is not

A permission says **which figures a reader may see**. It says nothing about **whose figures**.

Those are two separate gates and both must open:

| Gate | Decided by | Enforced in |
|---|---|---|
| May this reader see this *kind* of figure? | the permission catalogue below | `EnsurePermission` middleware, plus `hasPermission()` checks inside controllers |
| May this reader see *this company's* figures? | `company_user` access rows, and the account the company belongs to | `ResolveCompanyContext` middleware and the scoped query builders |

Holding `finance.view_profit` does not let a reader see profit for a company they have no
access to, and access to every company does not let a reader without `finance.view_profit` see
profit for any of them. `tests/Feature/Access/CompanyIsolationTest.php` and
`ConnectionIsolationTest.php` prove the second gate; the tests named in §4 below prove the first.

**A frontend filter is never the boundary.** V3 §58 states it and the architecture obeys it: the
server omits a withheld figure from the payload rather than sending it with a flag for the client
to hide. A reader without `finance.view_profit` receives a response in which profit is absent,
not a response in which it is present and greyed out.

---

## 2. The catalogue

38 permissions in 11 groups; 11 are marked **sensitive**, which is the flag the permission
screen uses to warn an owner before granting. Sensitive means *the owner may not want every
viewer to see this*: unit cost, margin, profit, bank and cash balances, supplier pricing, and
the audit trail.

The four system roles are the columns. **Owner** is not a column: an owner holds everything by
construction — `User::permissionKeys()` returns the whole table for an owner and the owner role
carries no `permission_role` rows at all, so a permission added next year cannot lock an owner
out of their own business.

### Dashboard

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `dashboard.view` | View dashboard / عرض لوحة التحكم | no | yes | yes | yes | yes |

### Sales

| Permission | Name (en / ar) | Sensitive | Manager | Accountant | Sales viewer | Inventory viewer |
|---|---|---|---|---|---|---|
| `sales.view` | View sales / عرض المبيعات | no | yes | yes | yes | — |
| `sales.view_order_detail` | View order detail / عرض تفاصيل الطلب | no | yes | yes | yes | — |
| `sales.view_customers` | View customers / عرض العملاء | no | yes | yes | yes | — |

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
| `ai.manage` | Configure the AI / ضبط الذكاء الاصطناعي | **yes** | — | — | — | — |

---

## 3. The authorities nobody has by default

Two permissions sit on **no system role but the owner's**, and that is deliberate rather than an
oversight:

| Permission | Why it is granted one person at a time |
|---|---|
| `inventory.decide_reorder` | The authority to say *buy this*. Managing thresholds is the authority to say *warn me when*; deciding a recommendation is a purchasing judgement with the owner's money behind it. Granting it to Manager or Inventory viewer on the morning it shipped would have handed every existing holder of those roles a new authority over spending that nobody asked for. |
| `finance.plan_cash` | The authority to put a figure **into** the cash forecast. Reading a cash statement reports what the records say; adding a planning assumption adds money to the forecast on nobody's evidence but a person's word. The row keeps the name of whoever entered, approved, rejected or withdrew it. |

Neither writes to Odoo. §58's "never automatically create purchase orders" and "never write to
Odoo" both hold: a decision is a local record of what a named person decided.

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

---

## 5. Where it is enforced

**On the route.** `EnsurePermission` is registered as `permission:<key>` and listed on the route,
not on the group. That distinction is a test of its own:
`Route::prefix(…)->group(…)->middleware('permission:…')` reads as though the group is gated and is
not — the group's closure runs when `group()` is called, so every route inside is registered
before the `middleware()` chained after it is evaluated, and the declaration is silently
discarded. `tests/Feature/Access/RouteGroupPermissionTest.php` does not inspect the routes file;
it signs in as a reader holding no permission at all and knocks on each door.

**Inside the payload.** Where one endpoint carries figures of several kinds — a dashboard, a
report, an AI answer — the permission is checked per figure as the payload is assembled.
`AuthorizationTest.php` and the AI isolation suite cover those.

**Before a sensitive action.** `EnsureRecentAuthentication` requires a fresh sign-in for the
permission and role screens themselves; `ReauthenticationTest.php` covers it.

**At the client.** The web and the handset both hide what the reader cannot open — the Flutter
shell gates each destination on a permission, and the Vue router on the same keys. This is
courtesy, not security: the server has already refused.

---

## 6. Reading this as an owner

Three questions this table answers:

1. *Who can see my margins?* `finance.view_profit`, `finance.view_expenses`,
   `products.view_cost`, `purchases.view_supplier_pricing` and `inventory.view_valuation` — all
   sensitive, all on Accountant and on nobody else by default.
2. *Who can see what is in the bank?* `finance.view_bank_balances`, sensitive, Accountant only.
3. *Who can change what the system does?* The nine `admin.*` permissions, none of which any
   system role but Owner carries, with the single exception of `admin.view_sync_health` —
   knowing whether the data is current is not an administrative power.

---

Last checked against the code on 2026-12-18: 38 permissions, 11 sensitive, 5 system roles.
`php artisan test tests/Feature/Access` — **179 passed** (1,228 assertions).
