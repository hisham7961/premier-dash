# Feature parity matrix — web and handset

V3 §46: *"The Flutter application must be a complete business application, not a reduced
companion… Sensitive administration such as credential management may remain web-only.
Document this intended exception."*

This is that document. It lists every destination on both clients, says which permission each
is gated on, and names what is deliberately on one surface only and why.

**Rule: a row says what is there, not what is planned.** A screen that does not exist says so.

Last checked 2026-12-18, against `backend/resources/js/components/SideNav.vue`,
`backend/resources/js/router.js` and `mobile/lib/ui/screens/shell_screen.dart`.

---

## 1. The shape of each client

The web has a side navigation of four content groups and an administration group. The handset
has four bottom tabs for the screens an owner opens between meetings, and a sheet holding the
same four groups the web uses, in the same order, so a reader who has learned one client has
learned the other.

| | Web | Handset |
|---|---|---|
| Primary navigation | Side rail, five groups | Four bottom tabs + a "More" sheet |
| Content destinations | 31 | 33 |
| Administration destinations | 15 | 0 — see §4 |
| Search | A box in the top bar | A destination of its own |
| Settings | `/settings` | A destination of its own |

The handset's two extra content destinations are **Search** and **Settings**, which the web
carries in its chrome rather than as pages in the rail.

---

## 2. Business screens — both surfaces

Every row below exists on both clients, reads the same endpoint, and is gated on the same
permission on both. Where the two clients name a thing differently, both names are given.

### Overview

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Dashboard / Home | `dashboard.view` | yes | yes (tab) |
| Statistics | `dashboard.view` | yes | yes |
| Explorer | `dashboard.view` | yes | yes |
| Outlook | `dashboard.view` | yes | yes |
| Worth attention (Insights) | `dashboard.view` | yes | yes |
| My decisions | `dashboard.view` | yes | yes |
| Sales | `sales.view` | yes | yes (tab) |
| Subscriptions | `sales.view` | yes | yes |
| Finance | `finance.view` | yes | yes (tab) |
| Inventory | `inventory.view` | yes | yes (tab) |
| Dashboards (builder) | `dashboard.view` | yes (Tools) | yes (Overview) |
| Targets | `targets.view` | yes (Tools) | yes (Overview) |

### Planning

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Cash flow | `finance.view` | yes | yes |
| Budgets | `targets.view` | yes | yes |
| What if | `finance.view` | yes | yes |
| Reorder | `inventory.view` | yes | yes |
| Concentration (ABC) | `dashboard.view` | yes | yes |

### Records

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Orders | `sales.view` | yes | yes |
| Customers | `sales.view_customers` | yes | yes |
| Purchases | `purchases.view` | yes | yes |
| Suppliers | `purchases.view` | yes | yes |
| Invoices | `finance.view` | yes | yes |
| Payments | `finance.view` | yes | yes |
| Products | `products.view` | yes | yes |
| Stock | `inventory.view` | yes | yes |
| Deliveries | `inventory.view` | yes | yes |

Each record list opens a detail screen on both clients, and the batch/lot view lives inside
Stock on the handset where it is a segment of that screen rather than a destination.

### Tools

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Assistant | `ai.use` | yes | yes |
| Reports | `reports.view` | yes | yes |
| Exports | `reports.export` | yes | yes |
| Alerts | none | yes | yes |
| Definitions | none | yes | yes |
| Search | none | top bar | destination |
| Settings | none | `/settings` | destination |

---

## 3. Two defects this comparison found

Writing this matrix is what turned them up; both are fixed.

1. **Budgets was gated on `finance.view` on the web** — in the router meta and in the side
   navigation — while the server gates `GET /budgets` on `targets.view`. A reader holding
   `targets.view` and not `finance.view` could not see the link to a screen they were allowed
   to open; a reader holding `finance.view` and not `targets.view` saw the link and met a 403.
2. **Reports was gated on `dashboard.view` on the handset**, while the server gates the reports
   catalogue on `reports.view`. Same failure in the other direction: the entry was offered to
   readers who were refused the moment they opened it.

Both clients now name the permission the server actually enforces. The client-side gate is
courtesy — the server has already refused — but a courtesy that points at the wrong door is
worse than none.

---

## 4. Web-only, and why

§46 permits sensitive administration to stay on the web. These fifteen screens are web-only:

| Screen | Permission | Why web-only |
|---|---|---|
| Users | `admin.manage_users` | Creating and disabling people's access. |
| Permission centre | `admin.manage_users` | Granting and denying per person, per company. |
| Roles | `admin.manage_roles` | Editing what a role carries. |
| Companies | `admin.manage_companies` | Which companies exist and who may reach them. |
| Odoo connections | `admin.manage_odoo` | **Credential management.** The URL, database and API key of a live ERP. This is the screen §46 names explicitly. |
| Sync health | `admin.view_sync_health` | Running and watching a sync. |
| AI Core | `ai.manage` | Approving a provider decides what leaves the building. |
| AI benchmarks | `ai.manage` | Starts paid model runs; see §40's authorisation rule. |
| Data quality | `admin.view_sync_health` | A long findings table meant to be worked through at a desk. |
| Reconciliation | `admin.view_sync_health` | Compares the mirror against Odoo, record by record. |
| Account classification | `admin.manage_settings` | Mapping a chart of accounts. |
| Tax rules | `admin.manage_settings` | Tax treatment per company. |
| Audit log | `admin.view_audit_log` | Sensitive by its own permission's definition. |
| Brands | `products.manage_brands` | **Operational, not administrative** — see below. |
| Thresholds | `inventory.manage_thresholds` | **Operational, not administrative** — see below. |

Thirteen of the fifteen are administration in the sense §46 means, and are intentionally
web-only: each is a sit-down task on a wide screen, several are destructive, and one of them
holds a live ERP's credentials.

**Two are not.** Managing brands and setting stock thresholds are things an owner does about
the business rather than about the software, and §46's exception does not really cover them.
They are **not built on the handset**, which is a gap rather than a decision. The handset reads
both — a product's brand appears on the product, and the reorder screen prints the thresholds
and the policy behind every recommendation — but it cannot change either. Recorded here rather
than left for someone to discover.

---

## 5. What the handset proves about itself

`mobile/test/handset_layout_test.dart` lays all 33 destinations out at 390×844 with real
fonts — Arabic and English, light and dark, at the default text size and at 1.5× — and asserts
that nothing was thrown. 165 cases. A Flutter overflow is an exception rather than a quietly
clipped pixel, which makes that the cheapest honest answer to "has this been looked at": a card
that cannot hold a Kuwaiti dinar at 1.5× in Arabic fails there, loudly, rather than on
somebody's phone.

It found 52 failures across twelve screens the first time it was run, all of them fixed.

`mobile/test/navigation_test.dart` proves the four groups appear in the web's order and that a
destination the reader's permissions do not cover is absent rather than present and refused.
