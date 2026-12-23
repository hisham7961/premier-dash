# Faults a machine found on the pages

Written by q3 on 23 December over its own tree and its own demonstration. The web: 328 pages in 2041 openings as the owner (and as whoever alone may open a page), both languages, widths and themes; 1674 openings as a reader, an adviser, a company with nothing recorded and a guest; 1839 with answers held back, broken, refused and cut off and with every press (Arabic, light, phone). No 5xx, no error in the console, no word missing from a dictionary and no text under WCAG AA was left. The last whole looks: 1051 openings of 332 pages in the two combinations that were left, and 530 of 332 (Arabic, light, phone) over the joined tree with the shorter pages; both 0 faults, exit 0. As the other readers 1118 openings: the doors named below are all that is left.

The phone: 214 pages and forms in 3757 looks in all eight corners as the owner and a guest; the adviser in both languages, light; the company with nothing recorded and the held back answers in Arabic, light. The last whole walks: 2340 looks (English, dark, larger text) with three small faults, mended since, and 2364 looks at 224 pages and forms (Arabic, light) over the joined tree with the shorter pages; the latter names only pages nothing led to, so its exit code is 1.

What was one line and in a file nobody had open is mended already and is not in the list. What is
left is in the list at the end, each fault once, under the file it is thought to be in: the kind, what
was seen, the place in the page, the addresses, and the reader, language, theme and width where it was
not in all of them. For the web that is the last look, at only what had been left; for the phone it is the
pages that none of the walks has opened.

To see whether something is still so: `SHOT_DIR` as it was and `--again`, or `--only='^/the/address'`.
The commands are in `tools/screens/README.md` and in `reports/q3.md`.

## What a person has to decide

1. **A door that asks for less than the server behind it.** The menu and the router let somebody in
   whom the server then refuses the main answer. The page says so, and it is no leak, but nobody
   should be offered it. Found with one account for each door, holding exactly what the door asks for.
   `beforeTheCenter.test.mjs` holds all of them but the last two to what they asked before the center, so changing
   them is a decision of the owner and an entry in its `DECIDED_SINCE`.

   | Page | The router asks | The server also asks |
   | --- | --- | --- |
   | `/sales`, `/subscriptions` | `sales.view` | `dashboard.view`; for subscriptions `sales.view_subscriptions` too |
   | `/reorder` | `inventory.view` | `dashboard.view` |
   | `/cash-flow` | `finance.view` | `dashboard.view` |
   | `/what-if` | `finance.view` | `dashboard.view`, `finance.view_simulations` |
   | `/outlook` | `dashboard.view` | `dashboard.view_forecasts` |
   | `/abc` | `dashboard.view` | the permission of the figure that is ranked, `sales.view` for the one it begins with |
   | `/payments` | `finance.view` | `finance.view_receivables` or `finance.view_payables` |
   | `/invoices/N` of a supplier's bill, which a finding of the books links to | `finance.view` | `finance.view_payables`; the page then says that it is not here |
   | `/finance/consolidation/N`: a report, a line, a part, the pairs, an entry | `finance.view_consolidation` | profit, expenses, payroll, receivables, payables, bank balances |
   | `/admin/thresholds` | `inventory.manage_thresholds` | its list of brands asks for `products.manage_brands`, so it stays empty |

## How long the pages are

Over the joined tree, with the pages that `reports/pages.md` has shortened. The end of each tour's
`faults.md` says it anew: above 4,000 points at a desk and 8,000 on a phone, which is no fault by
itself. In Arabic, light.

- Web, on a phone: `/legal/privacy` 8,079; `/cash-flow` 7,994; `/legal` 7,596; `/legal/rules` 7,507; `/legal/inbox/everybody` 7,249; `/legal/expansion/4` 7,143; `/legal/products` 7,097; `/admin/sync` 7,042; `/invoices` 7,017; `/purchase-orders` 7,007; `/products` 6,938; `/legal/expansion/2` 6,921; `/legal/inbox` 6,854; `/legal/simulator/3` 6,821.
- Phone, with what a press unfolds: OfficerRunScreen (الرئيسية, "السجلات الـ 200 التي قرأها") 21,949; SourcesScreen (التدفق النقدي, "اعرض المصادر كلها:") 17,517; InboxScreen (/legal/inbox, "عرض الكل (44)") 14,397; ExecutiveReviewScreen (/legal/workspace/reviews/1?entity=1, "عرض الكل (35)") 12,531; JurisdictionScreen (/legal/audit/years/2025, "عرض الكل (47)") 11,718; ControlTowerScreen (مركز الشؤون القانونية والامتثال, "الغرامات المفروضة لا مجموع لها مفروض أو متفق عليه، حتى 23 د…") 11,175; ProductsScreen (مركز الشؤون القانونية والامتثال, "عرض المزيد") 10,513; CenterSettingsScreen (/legal/settings, "حفظ") 10,075; PersonPermissionsScreen (الإعدادات, "عرض الكل (9)") 9,453; ApprovalsScreen (/legal/approvals, "عرض الكل (42)") 9,342; ExpansionStudyScreen (/legal/expansion, "كيف تغيّر السؤال النسخة") 8,350; EverybodysWorkScreen (/legal/inbox/everybody, "عرض المزيد") 8,286; CalendarScreen (مركز الشؤون القانونية والامتثال, "التقويم") 7,939; CashFlowScreen (التدفق النقدي, "30 يوماً") 7,232.

## What is no fault, though a machine says so

A technical name shown on purpose is marked in the page now (`data-code`): the names Odoo gives its
tables on `/admin/odoo` and in where a figure comes from, the variables for its hosts, the period of a
duty as a file writes it. The rest stands in `tools/screens/tour/known.json`, each with why.

## The web

4 pages, 4 openings, as reader. 4 different faults in 4 files.

| What | Different | Seen |
| --- | ---: | ---: |
| An answer of the server that refused or failed | 4 | 4 |

### backend/resources/js/pages/CashFlowPage.vue

- **answer** 403 GET /api/v1/analytics/cash-flow?horizon=30&basis=expected&scenario=base&companies[]=1: You do not have permission to view this. `/cash-flow`; en; phone

### backend/resources/js/pages/InvoiceDetailPage.vue

- **answer** 404 GET /api/v1/invoices/1123?companies[]=2: That does not exist. `/invoices/1123?company=2`; en; phone

### backend/resources/js/pages/PaymentsPage.vue

- **answer** 403 GET /api/v1/payments?page=1&per_page=25&sort=date&direction=desc&companies[]=1: Viewing payments requires permission to view receivables or payables. `/payments`; en; phone

### backend/resources/js/pages/WhatIfPage.vue

- **answer** 403 GET /api/v1/analytics/what-if/levers?companies[]=1: You do not have permission to view this. `/what-if`; en; phone

## The phone

224 pages, 2364 openings, as owner, guest. 7 different faults in 7 files.

| What | Different | Seen |
| --- | ---: | ---: |
| A page that was not opened | 7 | 7 |

### mobile/lib/ui/screens/assistant_screen.dart

- **closed** nothing led to ConversationScreen: the demonstration has no record of this kind, or no page and no address opens it. `ConversationScreen`; as owner

### mobile/lib/ui/screens/legal/activity_screen.dart

- **closed** nothing led to ActivityScreen: the demonstration has no record of this kind, or no page and no address opens it. `ActivityScreen`; as owner

### mobile/lib/ui/screens/legal/audit_duties_screen.dart

- **closed** nothing led to AuditDutiesScreen: the demonstration has no record of this kind, or no page and no address opens it. `AuditDutiesScreen`; as owner

### mobile/lib/ui/screens/legal/closing_finding_screen.dart

- **closed** nothing led to OwnFindingScreen: the demonstration has no record of this kind, or no page and no address opens it. `OwnFindingScreen`; as owner

### mobile/lib/ui/screens/legal/monitoring_screen.dart

- **closed** nothing led to _LookScreen: the demonstration has no record of this kind, or no page and no address opens it. `_LookScreen`; as owner

### mobile/lib/ui/screens/legal/portal_screen.dart

- **closed** nothing led to PortalReportsScreen: the demonstration has no record of this kind, or no page and no address opens it. `PortalReportsScreen`; as owner

### mobile/lib/ui/screens/legal/scenario_compare_screen.dart

- **closed** nothing led to ScenarioCompareScreen: the demonstration has no record of this kind, or no page and no address opens it. `ScenarioCompareScreen`; as owner
