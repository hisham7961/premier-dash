# Dashboard builder

> V3 §38. What one person arranged for themselves, and why a dashboard they shared cannot hand
> anybody a figure or a company they did not already hold.

---

## 1. What §38 asks for, and where each part is

| §38 asks for | Where it is | State |
|---|---|---|
| Multiple dashboards per user | `dashboards.user_id`, `GET /api/v1/dashboards` | Done — §2 |
| Company-specific dashboards | `dashboards.company_id`, narrowed in `DashboardRenderer::scope()` | Done — §4 |
| Connection-specific dashboards | `dashboards.odoo_connection_id` | Stored and shown; it labels the dashboard, and the figures are already scoped by company — §4 |
| Business-profile templates | `DashboardTemplates`, keyed to `ActivityRegistry` | Done — §3 |
| Role-specific dashboards | Every widget re-authorises per reader, so one layout serves every role — §5 | Done — §5 |
| Authorized shared dashboards | `dashboards.shared`, `Dashboard::isVisibleTo()` | Done — §5 |
| A reusable widget registry | `WidgetKind` — 18 kinds, 8 query-shaped and 10 panels | Done — §3 |
| Add, remove, reorder, resize | `DashboardBuilderPage.vue`, `DashboardLayout::bounded()` | Done — §6 |
| Change metrics, dimensions, chart type | The widget settings sheet; `swapOptions` offers only kinds the current question fits | Done — §6 |
| Change date ranges, comparison periods, currency, tax presentation | Per widget, stored by name — §4 | Done — §4 |
| Save, duplicate, rename, reset, default | `store`, `duplicate`, `update`, `reset`, `makeDefault` | Done — §2 |
| Structured validated configuration, no custom JavaScript or SQL | `DashboardLayout::validate()` | Done — §4 |
| Revalidate authorization for every widget execution | `DashboardRenderer::one()` | Done — §5 |
| Shared dashboards must not grant restricted companies or metrics | §5, and `DashboardBuilderTest` | Done — §5 |
| Mobile layouts that are not a desktop grid shrunk | The web grid's own breakpoints; the Flutter screen — §8 | Web done — §6; Flutter analysed and tested, not run on a device — §8 |

---

## 2. What a dashboard is

A row in `dashboards`:

```
id, user_id, name, name_ar, company_id, odoo_connection_id,
widgets (jsonb), layout_version, is_default, shared, template, timestamps
```

`widgets` is the whole of it. There is no table of widget rows, because a widget has no
identity worth keeping between saves — the layout is one document, written and read whole,
and a partial write is the one failure mode that would leave somebody's screen half-arranged.

Two database constraints carry rules the application would otherwise have to remember:

* `unique (user_id, name)` — a person cannot end up with two dashboards called "Sales".
* `CREATE UNIQUE INDEX dashboards_one_default_per_user ON dashboards (user_id) WHERE is_default`
  — a partial unique index, so "one dashboard opens first" is true even if two requests try to
  set it at the same moment.

---

## 3. The widget registry

`WidgetKind` holds every kind the product offers, each with a bilingual name, a sentence of
description, the permission that opens it, and the bounds of what it can be asked.

Two shapes:

**Query widgets** — `kpi`, `scorecard`, `line_chart`, `area_chart`, `bar_chart`, `donut_chart`,
`ranking`, `data_table`. These carry a question: figures, groupings, a bucket, a comparison, a
period, a currency, a tax presentation. They are answered by the same `QueryEngine` and
`ComparisonEngine` that answer the Data Explorer, through `AnalyticsQuery::fromArray`, so a
dashboard cannot ask anything the Explorer could not ask, and cannot get a different answer to
the same question.

**Panel widgets** — `financial_summary`, `subscription_metrics`, `forecast`,
`cash_flow_forecast`, `abc_analysis`, `smart_reorder`, `data_quality`, `insights`,
`expense_analysis`, `target_achievement`. These stand for a whole engine's own screen. The
widget carries the engine's NAME; the route to it is chosen in the browser from a fixed map in
`resources/js/lib/widgets.js`, keyed by the `source` the server sent from the registry. A stored
widget therefore cannot aim anybody at a path its author chose, and the panel's own endpoint
re-checks its own permission and resolves its own company scope when it is opened.

`DashboardTemplates` holds six starting points — executive, sales, finance, inventory,
subscriptions, blank — each tagged with the `ActivityRegistry` activities it suits, and each
run through `DashboardLayout::validate()` by its own test, so a template cannot ship a widget
the validator would refuse.

---

## 4. What is stored, and what is deliberately not

`DashboardLayout::validate()` is the only way widgets reach the database. Everything that
survives it is an identifier from a registry, a number inside a declared bound, or a title
somebody typed. The widget keys are fixed and ordered:

```
id, kind, title, title_ar, width, height, range,
metrics, dimensions, grain, compare, tax, currency, limit, sort, direction
```

Anything else in the submitted object is dropped rather than stored. `DashboardBuilderTest`
asserts exactly that, by sending a widget carrying `sql`, `script`, `company_ids`, `permission`
and `source` and reading back a row that holds none of them.

Not stored, each for a reason:

* **Companies.** §38: *"Prevent shared dashboards from granting access to restricted companies
  or metrics."* A widget that remembered a company would hand that company to whoever opened
  the dashboard next. The scope comes from the request, every time.
* **A permission, a role or any other grant.**
* **The endpoint a panel reads** — see §3.
* **Results.** A dashboard is a question, like a saved analysis. The answer is computed for
  whoever opened it.
* **Two fixed dates for a comparison.** `ComparisonMode::CUSTOM` is coerced to `PREVIOUS`: a
  dashboard is re-run whenever it is opened, and a pair of fixed dates would quietly age.

A period IS stored, by name — `{"preset": "this_month"}` — so "this month" is still this month
when the dashboard is opened in March. A custom range is the one case where dates are kept,
because that is what was asked for.

A currency is checked through `Currency::codeRules()`, the one currency validation in the
codebase, against the currencies this installation has actually synchronised — not against a
three-letter pattern, which would store a code with no rate behind it and produce a widget that
fails every time it is drawn.

---

## 5. Why a shared dashboard is safe

`DashboardRenderer::render()` answers each widget separately, against the person who opened it:

1. **The scope is the reader's.** `$companyIds` comes from `CompanyContext`, resolved for this
   request. If the dashboard names a company, the two are INTERSECTED — a dashboard can only
   narrow. A dashboard about a company the reader does not hold produces an empty scope, and
   every widget on it answers `no_company_in_scope`.
2. **The coarse permission is checked here**, against the reader, from the registry.
3. **The figure-level gates are checked again inside the engine**, against the same reader. A
   metric their role does not open raises `InvalidAnalyticsQuery` with a 403, which the renderer
   reports as `not_permitted` — a permission on the dashboard, not a fault.
4. **One widget's failure is that widget's.** Each is caught and returned as a stated reason, so
   a reader can tell "no data" from "this did not run", and eleven answered widgets are not lost
   with the twelfth.

The five states a widget comes back as: `ok`, `panel`, `not_permitted`, `no_company_in_scope`,
`failed`.

**A refused widget is drawn, saying so.** It is not hidden. Hiding it would leave the reader
believing they had seen the whole picture — which is worse than a tile that says "Closed to
you", and much worse for the person who shared it, who can then be told that their colleague is
seeing less than they are.

---

## 6. The builder on the web

`/dashboards` — `DashboardBuilderPage.vue`.

Reading mode draws the answers. "Arrange" opens the builder over a COPY of the layout, so
discarding costs nothing; add, remove, reorder and resize all work on the copy, and "Save"
writes it and re-asks the server. A widget added but not yet saved is drawn as a placeholder
that says it will be answered once saved — the server answers the stored layout, and borrowing
the figure from the tile beside it would be a fabrication.

The grid is four columns, and a widget spans the width it asked for. A span wider than the grid
is **not** clamped by the browser — it adds implicit columns — so every span is narrowed
explicitly at each breakpoint: three columns under 1100px, two under 860px, and two on a phone,
where anything wider than a single figure takes the full width. Four figures stacked in one
column is most of a screen of scrolling before the first chart; side by side they are one
glance, which is the whole point of a figure.

There is no separate "manage dashboards" permission. §27 offers one as an example, and it would
be a gate over the act of arranging tiles rather than over any figure: every widget is already
gated by the data it draws, and a reader who may not see profit cannot build a profit tile by
rearranging their own screen. `dashboard.view` opens the module; the figures gate themselves.

---

## 7. The API

| Route | What it does |
|---|---|
| `GET /api/v1/dashboards` | This reader's dashboards, and anything shared |
| `GET /api/v1/dashboards/catalogue` | Widget kinds with `permitted` per reader, templates, dimensions, grains, comparisons, presets, limits |
| `POST /api/v1/dashboards` | New, from a template or empty |
| `GET /api/v1/dashboards/{id}` | One, with its layout |
| `PATCH /api/v1/dashboards/{id}` | Rename, re-scope, share, or replace the layout |
| `DELETE /api/v1/dashboards/{id}` | Delete — the arrangement only |
| `POST /api/v1/dashboards/{id}/duplicate` | A copy owned by whoever copied it, shared with nobody |
| `POST /api/v1/dashboards/{id}/reset` | Back to the template it started from |
| `POST /api/v1/dashboards/{id}/default` | Which one opens first |
| `GET\|POST /api/v1/dashboards/{id}/render` | The answers, one per widget |

All behind `dashboard.view` and the session's second factor where the group requires it. Only
the author may edit, reset or delete; anybody the dashboard is shared with may read it and
duplicate it.

Metrics are **not** listed by the catalogue. `/analytics/metrics` already answers that, filtered
to what the reader may see, and a second list would be a second place for it to fall out of
step.

---

## 8. Known limits

* **Flutter is analysed and tested, not held in a hand.** Flutter 3.50.3 — the version CI
  pins — was installed in the build container, so `dart format`, `flutter analyze` and
  `flutter test` all ran against this code: clean, clean, and 510 passing. What has *not*
  happened is a build on a real phone; no screenshot of the mobile builder exists, and
  nothing here claims device verification.
* **Panels are signposts, not inline panels.** A panel widget names its engine and offers the
  way through to its screen. Drawing each engine's own panel inside a dashboard tile would mean
  ten more requests per open and ten more components to keep in step; the signpost is honest
  and cheap, and the engine's screen is one tap away.
* **No drag-and-drop.** Reordering is two buttons per widget. They work with a keyboard and on
  a touch screen without a drag library, which a pointer-only drag does not.
* **A dashboard's connection is a label.** Isolation is enforced by company, which is what the
  figures are recorded against; naming a connection records which installation the dashboard was
  built for.
