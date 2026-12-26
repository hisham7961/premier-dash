# Feature parity matrix — web and handset

V3 §46: *"The Flutter application must be a complete business application, not a reduced
companion… Sensitive administration such as credential management may remain web-only.
Document this intended exception."*

This is that document. It lists every destination on both clients, says which permission each
is gated on, and names what is deliberately on one surface only and why.

**Rule: a row says what is there, not what is planned.** A screen that does not exist says so.

Last checked 2026-12-22, against `backend/resources/js/components/SideNav.vue`,
`backend/resources/js/router.js`, `mobile/lib/ui/screens/shell_screen.dart` and — for the panel
widgets that open a screen of their own — `backend/app/Domain/Dashboards/WidgetKind.php` beside
`mobile/lib/ui/screens/dashboards_screen.dart`.

---

## 1. The shape of each client

The web has a side navigation of five content groups and an administration group. The handset
has four bottom tabs for the screens an owner opens between meetings, and a sheet holding the
same five groups the web uses, in the same order, so a reader who has learned one client has
learned the other.

| | Web | Handset |
|---|---|---|
| Primary navigation | Side rail, six groups | Four bottom tabs + a "More" sheet |
| Content destinations | 32 | 34 |
| Administration destinations | 16 | 7, and 9 on the web alone: see §4 |
| Search | A box in the top bar | A destination of its own |
| Settings | `/settings` | A destination of its own |

The handset's two extra content destinations are **Search** and **Settings**, which the web
carries in its chrome rather than as pages in the rail. Seven of the web's administration pages are
on the handset as well: **Brands**, **Data quality**, **Synchronisation**, **Source reconciliation**,
**Errors** and **Odoo accounts** stand in the sheet beside the screens they belong with, and **Users**
is reached from Settings.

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
| Alerts, and which of them arrive and from what limit | none | yes | yes |
| Definitions | none | yes | yes |
| Search | none | top bar | destination |
| Settings | none | `/settings` | destination |

### Legal & Compliance

One destination on both clients, with its pages in the same groups and the same order. **Every page of
it, with its screen on the handset and what is on the web only, is in
[`docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`](../v4/LEGAL_NAVIGATION_AND_PARITY.md)**, which a test holds to
the router and to the handset's own list. The pages are listed in
`backend/resources/js/lib/legalModules.js` and in `mobile/lib/ui/screens/legal/legal_modules.dart`, and
`mobile/test/legal_frame_test.dart` fails where a page, its group or its permission is on one client only
and no reason is given.

Checked 2026-12-22, for the pages in this table:

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Compliance status, and one duty with its evidence | `legal.view` | yes | yes |
| Official sources, one source, and one changed text | `legal.view` | yes | yes |
| Legal calendar | `legal.view` | yes, with the months above it on a wide screen | yes, as an agenda |
| My work, and work that comes round | `legal.view` | yes | yes |
| Monitoring, and one watched subject | `legal.view` | yes | yes |

What a person does on these pages is on both as well: evidence is recorded, accepted and corrected,
another status is asked for, work is handed out and answered, a text is brought, and a change is read
and decided on. Each act keeps the permission the server asks for it. What is not on both is in §4.

### Administration

Reached with `admin.view` and the permission named here.

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Users | `admin.manage_users` | yes | yes, from Settings |
| Brands | `products.manage_brands` | yes | yes (Records) |
| Data quality | `admin.view_sync_health` | yes | yes (Tools) |
| Synchronisation | `admin.view_sync_health` | yes | reads it, with where an account's invoice lines stand, and fetches what Odoo changed (Tools, from an account, and from a finding of data quality) |
| Source reconciliation | `admin.view_sync_health` | yes | yes (Tools, and from an account) |
| Errors | `admin.view_errors` | yes | yes (Tools, and from Settings) |
| Odoo accounts | `admin.manage_odoo` | yes | reads them (Tools, and from Settings), and closes the way to an Odoo inside a private network. Asking for one, approving, testing and opening stay on the web |

An act that asks for the password again asks for it on both clients. The handset does so in
`ReauthSheet`, whichever screen the act is on.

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

§46 permits sensitive administration to stay on the web. **Twelve** rows are web-only: nine screens,
the writing half of the Odoo connections, which the handset reads, and two rows of the heavier readings
of an account, which the handset watches. Users moved to the handset in V4 and is recorded below the table.
Each of them asks for `admin.view` as well.

| Screen | Permission | Why web-only |
|---|---|---|
| Permission centre | `admin.manage_users` | Granting and denying per person, per company. |
| Roles | `admin.manage_roles` | Editing what a role carries. |
| Companies | `admin.manage_companies` | Which companies exist and who may reach them. |
| Odoo connections, changing them | `admin.manage_odoo` | **Credential management.** The URL, database and API key of a live ERP. This is the screen §46 names explicitly. |
| Reading an account's whole history again, how often it is read, and its checks | `admin.run_sync` | Hours of work on somebody's accounting server, and decided beside its schedule. The handset shows how each account's reading goes and why it stands still, and fetches what Odoo changed since the last one. |
| Reading an account's invoice lines again, and marking as gone those Odoo no longer returns | `admin.run_sync` | The same work, and a decision about what every quantity counts. The handset shows where the lines stand, which of the two comes next, and what it would do to the amounts. |
| AI Core | `ai.manage` | Approving a provider decides what leaves the building. |
| AI benchmarks | `ai.manage` | Starts paid model runs; see §40's authorisation rule. |
| Account classification | `admin.manage_settings` | Mapping a chart of accounts into expenses and revenues. Which account is an owner's, a lender's, next year's income or the warehouse's is said on the handset too, from the checks of the books that wait for it. |
| Audit log | `admin.view_audit_log` | Sensitive by its own permission's definition. |
| Integrations | `admin.manage_integrations` | **Credential management.** Connecting an outside service, and deciding what may be sent to it. |
| Thresholds | `inventory.manage_thresholds` | **Operational, not administrative** — see below. |

The tax settings used to stand in this table. They moved into Legal & Compliance (`/legal/tax`; the old
address `/admin/tax` leads there), with the permissions they had, and the handset has them as well.

### Parts of Legal & Compliance

The screens above are whole screens. These are parts of the legal pages, and exceptions. The others,
each with its reason, are in
[`docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`](../v4/LEGAL_NAVIGATION_AND_PARITY.md):

| Part | Permission | Why web-only |
|---|---|---|
| Recording a place's weekend and its official holidays | `legal.manage_jurisdictions` | An exception. A year's list is copied from a notice, day by day, and a date can move because of it. The handset shows what is on record, which years nobody recorded, and every date that falls on a day off. |

### Users reached the handset in V4

The row that used to head this table said "Creating and disabling people's access", which was
true of what the screen does and silent about why the phone could not do it. The real reason
was one layer down and is worth recording, because it was a gap rather than a decision:

> every act under `/admin/users` that changes access sits behind `reauth` — the password typed
> again inside a short window — and **the Flutter app had no way to ask for a password again**.
> A 403 `reauth_required` surfaced as a bare refusal with nothing to do about it, so the honest
> thing was to ship no screen rather than one whose buttons all answered 403.

V4 added `ReauthSheet`: `ApiClient` turns that 403 into a password prompt, with the second
factor where the account has one and a recovery code as the alternative, and re-sends the one
request that provoked it — once — only after the server confirms. The routes keep their gate;
nothing was relaxed to reach the screen. `mobile/test/reauth_test.dart` pins that down,
including that a dismissed prompt leaves the act undone and that a window which will not open
is reported rather than looped on.

With the mechanism in place, **Users, the create form and Set password are now on both
surfaces**, which closes the note ٤ item the V3 report listed as unfinished:

| Screen | Permission | Web | Handset |
|---|---|---|---|
| Users (list, search, switched-off accounts, restore) | `admin.view` + `admin.manage_users` | yes | **yes (V4)** |
| New account (username or e-mail, chosen password) | `admin.view` + `admin.manage_users` | yes | **yes (V4)** |
| Edit account (name, identifiers, role, companies, active) | `admin.view` + `admin.manage_users` | yes | **yes (V4)** |
| Set password for somebody | `admin.view` + `admin.manage_users` | yes | **yes (V4)** |
| Permission centre (per-permission overrides) | `admin.manage_users` | yes | no — a wide grid of toggles; the handset shows the overrides a row carries and does not edit them |

**Odoo connections stays web-only, and now for one reason rather than two.** The second reason
was the missing mechanism, which no longer holds. The first stands on its own and is the one
§46 names: a handset in a pocket is not where a live ERP's API key is first installed. The
screen reads; it does not write.

Eleven of the twelve are administration in the sense §46 means, and are intentionally
web-only: each is a sit-down task on a wide screen, several are destructive, and two of them
hold credentials. **None of the twelve is named in §46's improve list** — which is
the test this section failed for one release, and the reason the sentence now says so. §46's
exception is for sensitive administration; it is not a licence to classify a screen the section
names by name as administration because it is filed under `/admin` on the web.

**One is not.** Setting stock thresholds is something an owner does about the business rather
than about the software, and §46's exception does not really cover it. It is **not built on the
handset**, which is a gap rather than a decision. The handset reads them — the reorder screen
prints the thresholds and the policy behind every recommendation — but it cannot change them.
Recorded here rather than left for someone to discover.

The threshold builder is four levels deep (global, company, category, product) across seventeen
fields, and each level states which of the ones above it is overriding. That is a form to work
through at a desk, not one to thumb through between meetings; building it on a phone would mean
either a worse version of the same form or a simplified one that silently sets fewer fields than
the owner thinks. Until there is a reason to do otherwise, it stays on the web and this entry
stays here.

**Brands used to be the second.** It is now built on the handset — `BrandsScreen`, reached from
Records — because a brand is a fact about what the owner sells rather than about who may log in,
and the rules that claim products (`sku_prefix`, `category`, `name_contains`) are each one line.
The screen creates, edits, activates, deactivates and deletes a brand, and adds and removes its
rules. Two things it deliberately does not do: assigning individual products by hand, which is a
two-pane search that belongs on the web, and deleting a brand products already carry — the
server refuses that with `brand_in_use`, and the screen says so *before* asking and offers the
deactivation the owner wanted, rather than sending a request it knows will fail. The behaviour is
pinned by `mobile/test/brands_test.dart`, which asserts among other things that the delete never
reaches the server for a brand with products on it.

**Data quality was the third, and it should never have been on this list at all.** §46's improve
list names it — between Dashboard Builder and AI Chat — so the one screen the section asks for by
name was counted inside the thirteen this page said §46's administration exception permitted. The reason
given was "a long findings table meant to be worked through at a desk", which is a claim about
the web's layout rather than about the screen's nature: reading it writes nothing, starts
nothing, and contacts Odoo not at all. It is now built — `DataQualityScreen`, reached from Tools
beside *How figures work*, gated on `admin.view_sync_health`, which is what the server gates
`GET /admin/data-quality` on and what the web router gates the page on.

The table did not become narrow; it became a list. Each finding is a row carrying the two facts
that decide whether it matters — its severity and what it is — with the paragraph, the evidence,
the figures it makes wrong and the remediation behind one tap, and the state group and severity
band in a bottom sheet with the current selection printed on the screen behind it. Three things
the handset keeps from §30 because dropping any of them would be the point of the module gone:
no quality percentage is published and the refusal is printed in words; an unknown check is
counted and named rather than folded into healthy; and an answer with no checks in it is drawn as
"nothing is known", never as a nought. `mobile/test/data_quality_test.dart` pins all three, along
with the permission gate and the company scope the report is asked for.

The gate assertion earns that sentence only since this branch's review. The More sheet is a
lazily built list, and the absence of the Data quality row was asserted before the sheet had been
scrolled to where the row would be — so `findsNothing` matched nothing whatever the gate said,
and the test passed with the permission replaced by `null`. It now scrolls to the row's
neighbours on either side, *How figures work* and *Settings*, and asserts the absence with the
place the row would occupy built and on screen; with the permission removed it fails.
`mobile/test/navigation_test.dart` had the same hole and it is closed too. Its absence
assertions were measured rather than assumed: with each entry's permission replaced by `null` in
turn, Orders and Suppliers failed as they should, because those rows are built without scrolling,
while Assistant still passed — that row was below the fold, so `findsNothing` matched an unbuilt
list rather than a withheld destination. The Assistant assertion now comes last, after a scroll to
*Settings* and a positive check that *How figures work* — Assistant's neighbour in the Tools group
— is on screen, so the place the row would occupy has been built before its absence is asserted.
Measured again afterwards: dropping `'ai.use'` from the reader's grant fails the case.

Each finding's evidence is a set of label-and-value pairs, and the labels are the handset's own
words rather than the server's: 149 of them, one for every array key the quality checks under
`backend/app/Domain/Quality/` write, in English and in Arabic. Sixteen were translated when the
screen was built and the rest printed their own spelling — `missing_fields` and `fields_available`,
the two most frequent keys in the captured report, read as English words beside a correctly
translated *نموذج أودو*. A key that arrives anyway is not prettified into words: it is named as
the field it is (*الحقل ⁨some_key⁩*), because "some key" reads as a label somebody forgot to
translate. The residue is the server's free text, which cannot be enumerated and is not
translated: a finding's `dataset`, and the `company` and `connection` names it was evaluated
against, are printed as the server sent them.

---

## 5. What the handset proves about itself

`mobile/test/handset_layout_test.dart` lays 36 destinations out at 390×844 with real
fonts — Arabic and English, light and dark, at the default text size and at 1.5×, every one of
the eight combinations — and asserts that nothing was thrown. 288 cases. Errors and the pages of
Legal & Compliance are not among them: their own tests lay them out. A Flutter overflow is an exception rather than a quietly
clipped pixel, which makes that the cheapest honest answer to "has this been looked at": a card
that cannot hold a Kuwaiti dinar at 1.5× in Arabic fails there, loudly, rather than on
somebody's phone.

It found 52 failures across twelve screens the first time it was run, all of them fixed.

The combination list was five of the eight until the pre-review audit of this branch, and the
three it omitted — English dark at either size, and Arabic light at 1.5× — were the three a
reader of this page would have assumed were covered, because the sentence above named both
languages, both themes and both sizes. Filling the cross product took the suite from 170 cases
to 272 — 288 now, with Data quality and Odoo accounts — and found nothing: those layouts were already sound, merely
unmeasured. That is the ordinary outcome of closing a coverage gap, and it is still worth the 102
cases — the claim now means what it says, and an English dark regression would be caught rather
than shipped.

`mobile/test/navigation_test.dart` proves the groups appear in the web's order and that a
destination the reader's permissions do not cover is absent rather than present and refused.

---

## 6. Dashboard panels, and where each one opens

§38's builder offers eleven **panel** widgets: a panel does not hold an answer, it holds a pointer
to the screen that owns the figure, and the pointer is the `source` the SERVER sends from
`WidgetKind::catalogue()` — never anything a stored layout asked for, because a shared dashboard
must not be able to send a reader somewhere its author chose.

All eleven resolve to a handset screen:

| Panel | Source | Handset screen |
|---|---|---|
| Financial summary | `finance` | Finance (tab) |
| Subscriptions | `subscriptions.movement` | Subscriptions |
| Forecast | `analytics.forecast` | Outlook |
| Cash flow | `cash-flow.statement` | Cash flow |
| ABC analysis | `analytics.abc` | Concentration |
| Reorder | `analytics.reorder` | Reorder |
| Data quality | `admin.data-quality` | Data quality |
| What needs you | `insights` | Insights |
| Expenses | `finance.expenses` | Finance (tab) |
| Targets | `targets` | Targets |
| Legal and compliance | `legal.control-tower` | Legal and compliance |
| Strategic control tower | `strategy.control-tower` | Strategic Intelligence Center |
| Part of a page of the connectivity center | `enterprise.view` | None yet: the pages of the center are not on the phone, so the panel says that it opens on the web |

**Five of the first ten used to say "This panel opens on the web."** The mapping in
`dashboards_screen.dart` covered the other five — in four arms, because `finance` and
`finance.expenses` share one — and Subscriptions, Cash flow, Concentration, Reorder and Data
quality each arrived on the handset afterwards without anybody re-reading it. A panel telling a
reader their screen is on the web, while that screen is on the phone they are holding, is a worse
failure than one honestly saying it has none — the reader stops looking.

Two tests hold the two halves of that mapping together, and it took both:

* `mobile/test/data_quality_test.dart` renders a dashboard made of all eleven panels and asserts
  each one offers its screen rather than the web-only sentence. Its list is copied by hand, and the recorded `dashboard-catalogue` fixture it fetches carries no `source` key at
  all, so it cannot notice a source the registry gains.
* `backend/tests/Feature/Dashboards/PanelParityTest.php` reads `_panelScreen()` out of
  `mobile/lib/ui/screens/dashboards_screen.dart` as text and compares it with
  `WidgetKind::catalogue()` in both directions — a panel source with no arm, and an arm for a
  source the registry no longer sends. It also checks the table above against the registry, so
  the page cannot drift from the code either. Another panel source added to the registry
  fails there, which is where the registry is, rather than being discovered by a reader who
  followed a panel to a web page already on their phone.
