# What is left of the other two directions

Written by `node docs/design/coverage.mjs`. The design is the Control Room alone (`SYSTEM.md`, 28 December): a surface that still has one of these three is not finished, whatever else is written about it, and no exception closes it. `node docs/design/coverage.mjs --borrowed=CENTER` says for each surface every place.

| What | Places in the source | Lines of the register that have it | Of these, built of the new parts already |
|---|--:|--:|--:|
| Ruled paper (`paper`) | 228 | 1209 | 149 |
| A flow in bands (`flow`) | 5 | 45 | 4 |
| A heading that states the finding (`finding`) | 18 | 22 | 10 |
| Any of the three | 251 | 1211 of 2844 | 150 |

## Where mending reaches furthest

A place in a shared part goes from every surface at once.

- paper, `components/DateFilterSheet.vue:406`: .group--titled has a line of its own (523 lines)
- paper, `screens/legal/compliance_pieces.dart:858`: a line over each row (432 lines)
- paper, `screens/legal/compliance_pieces.dart:520`: a line over each row (278 lines)
- paper, `screens/legal/searched_list.dart:678`: a line over each row (192 lines)
- paper, `screens/legal/paper_pieces.dart:550`: a line over each row (178 lines)
- paper, `components/charts/ChartFrame.vue:125`: .drawn__table :is(th, td) has a line of its own (124 lines)
- paper, `components/layout/SheetPart.vue:37`: .part + .part has a line of its own (77 lines)
- paper, `screens/legal/paper_pieces.dart:629`: a line between one row and the next (61 lines)
- flow, `components/charts/Network.vue:109`: a shape with edges that curve (43 lines)
- flow, `components/charts/Network.vue:119`: a shape with edges that curve (43 lines)
- paper, `widgets/figures.dart:412`: a line between one row and the next (39 lines)
- paper, `components/AnswerTurn.vue:503`: .block-table td has a line of its own (34 lines)
- paper, `screens/legal/audit_pieces.dart:323`: a line over each row (23 lines)
- paper, `components/workforce/office/FigurePanel.vue:176`: .part has a line of its own (21 lines)
- paper, `screens/legal/market_pieces.dart:246`: a line between one row and the next (20 lines)
- paper, `screens/legal/audit_pieces.dart:514`: a line between one row and the next (18 lines)
- paper, `components/enterprise/SourcesCovered.vue:50`: .source + .source has a line of its own (17 lines)
- paper, `components/enterprise/blocks/FiguresBlock.vue:111`: .rest__one + .rest__one has a line of its own (15 lines)
- paper, `components/enterprise/blocks/FoundBlock.vue:41`: .one + .one has a line of its own (15 lines)
- paper, `components/enterprise/blocks/LeadsBlock.vue:27`: .leads li + li has a line of its own (15 lines)
- paper, `components/enterprise/blocks/StepsBlock.vue:48`: .line has a line of its own (15 lines)
- paper, `screens/consolidation/group_pieces.dart:482`: a line between one row and the next (14 lines)
- paper, `screens/workforce/parts/further_pages.dart:58`: a line between one row and the next (11 lines)
- paper, `components/legal/compliance/RequirementGroups.vue:116`: .group + .group has a line of its own (10 lines)
- paper, `components/legal/compliance/RequirementGroups.vue:122`: .row has a line of its own (10 lines)
- paper, `components/legal/compliance/WorkflowRun.vue:93`: .step + .step has a line of its own (10 lines)
- paper, `components/legal/compliance/RunRows.vue:56`: .runs > li has a line of its own (9 lines)
- paper, `screens/legal/company_pieces.dart:304`: a line over each row (9 lines)
- paper, `screens/legal/legal_basis.dart:81`: a line between one row and the next (8 lines)
- paper, `components/legal/compliance/panels/ReportsPanel.vue:231`: .kept li + li has a line of its own (7 lines)
- paper, `components/MetricNotes.vue:58`: .notes__item + .notes__item has a line of its own (7 lines)
- paper, `components/StatementTable.vue:145`: .statement tbody + tbody .is-owner th has a line of its own (7 lines)
- paper, `kit/rows.dart:159`: a line between one row and the next (7 lines)
- paper, `components/frame/DataState.vue:68`: .told__note has a line of its own (6 lines)
- paper, `components/legal/compliance/panels/KnowledgePanel.vue:116`: .found li has a line of its own (6 lines)
- paper, `screens/legal/compliance_evidence.dart:117`: a line between one row and the next (6 lines)
- paper, `screens/legal/compliance_lists.dart:257`: a line over each row (6 lines)
- paper, `screens/legal/compliance_lists.dart:258`: a line between one row and the next (6 lines)
- paper, `screens/legal/portal_screen.dart:516`: a line between one row and the next (6 lines)
- paper, `screens/strategy/parts/statement.dart:66`: a line between one row and the next (6 lines)

## A flow, or a heading that states the finding

- finding, `components/access/RoleRecord.vue:54`: "{n} permissions" (1 lines)
- flow, `components/charts/flow.js:136`: a shape with edges that curve (1 lines)
- flow, `components/charts/Network.vue:109`: a shape with edges that curve (43 lines)
- flow, `components/charts/Network.vue:119`: a shape with edges that curve (43 lines)
- finding, `components/enterprise/builder/PreviewResult.vue:38`: "{n} rows refused" (4 lines)
- finding, `components/enterprise/builder/ProposedLines.vue:48`: "Filled in by themselves: {n}. Look at them." (1 lines)
- finding, `components/legal/law/TriedOut.vue:50`: "{n} cases came out wrong" (1 lines)
- flow, `kit/draw/flow.dart:209`: a shape with edges that curve (1 lines)
- flow, `kit/draw/flow.dart:211`: a shape with edges that curve (1 lines)
- finding, `pages/admin/BenchmarksPage.vue:273`: "No corpus is installed" (1 lines)
- finding, `pages/admin/ErrorsPage.vue:268`: "The last {count} occurrences" (1 lines)
- finding, `pages/admin/PermissionCenterPage.vue:319`: "Companies this person may read" (1 lines)
- finding, `pages/admin/ReconciliationPage.vue:361`: "The comparison did not begin" (1 lines)
- finding, `pages/admin/SyncPage.vue:421`: "This account is not synchronised for now" (1 lines)
- finding, `pages/admin/SyncPage.vue:427`: "Data sets are failing for one reason" (1 lines)
- finding, `pages/AssistantPage.vue:714`: "Tick the ones this question is about — up to {n}." (1 lines)
- finding, `pages/legal/RisksPage.vue:211`: "Only one of these can be charged" (1 lines)
- finding, `screens/enterprise/treasury/accounts_screen.dart:215`: "{n} that ended" (1 lines)
- finding, `screens/legal/approvals_screen.dart:181`: "{n} waiting" (1 lines)
- finding, `screens/legal/company_books.dart:313`: "{n} entries" (1 lines)
- finding, `screens/legal/company_months.dart:275`: "{n} entries" (2 lines)
- finding, `screens/legal/cost_of_change.dart:112`: "No amount is worked out for these" (3 lines)
- finding, `screens/legal/risks_screen.dart:603`: "Only one of these can be charged" (1 lines)

## Entrance (2 of 36 lines)

2 that wait for their redesign.

## Dashboard and analysis (24 of 128 lines)

Built of the new parts, and not finished:

- `web:dashboard`: paper ×5; first components/DateFilterSheet.vue:406
- `web:abc`: paper ×3; first components/DateFilterSheet.vue:406
- `web:subscriptions`: paper ×2; first components/DateFilterSheet.vue:406
- `phone:RowSheet`: paper ×1; first kit/rows.dart:159
- `phone:DashboardScreen`: paper ×2; first screens/dashboard_screen.dart:415
- `phone:FinancePage`: paper ×2; first screens/finance_page.dart:283
- `phone:RecordDetailScreen`: paper ×4; first screens/legal/product_markets_card.dart:80
- `phonesheet:legal.letter.write.leave@steps`: paper ×1; first kit/rows.dart:159
- `phonepart:FlowDown`: flow ×2; first kit/draw/flow.dart:209
- `phonepart:StepForm`: paper ×1; first kit/rows.dart:159

And 14 that wait for their redesign.

## Forecasts and planning (5 of 11 lines)

Built of the new parts, and not finished:

- `web:outlook`: paper ×3; first components/DateFilterSheet.vue:406
- `web:budgets`: paper ×2; first components/DateFilterSheet.vue:406
- `web:what-if`: paper ×8, flow ×2; first components/layout/SheetPart.vue:37
- `web:reorder`: paper ×3; first components/MetricNotes.vue:58

And 1 that wait for their redesign.

## Finance (41 of 75 lines)

Built of the new parts, and not finished:

- `web:finance`: paper ×5; first components/DateFilterSheet.vue:406
- `web:invoices`: paper ×3; first components/records/InvoiceRecord.vue:372
- `part:records/InvoiceRecord`: paper ×2; first components/records/InvoiceRecord.vue:372

And 38 that wait for their redesign.

## Treasury (6 of 6 lines)

Built of the new parts, and not finished:

- `web:cash-flow`: paper ×3; first components/layout/SheetPart.vue:37
- `web:payments`: paper ×2; first components/layout/SheetPart.vue:37
- `part:records/PaymentRecord`: paper ×1; first components/layout/SheetPart.vue:37
- `phone:PaymentsScreen`: paper ×1; first screens/legal/searched_list.dart:678

And 2 that wait for their redesign.

## Sales (4 of 6 lines)

Built of the new parts, and not finished:

- `web:sales`: paper ×4; first components/DateFilterSheet.vue:406
- `web:orders`: paper ×3; first components/records/OrderRecord.vue:260
- `part:records/OrderRecord`: paper ×2; first components/records/OrderRecord.vue:260

And 1 that wait for their redesign.

## Customers (3 of 4 lines)

Built of the new parts, and not finished:

- `web:customer`: paper ×3; first components/DateFilterSheet.vue:406
- `web:customers`: paper ×3; first components/DateFilterSheet.vue:406
- `phone:CustomersScreen`: paper ×1; first screens/legal/searched_list.dart:678

## Stock and products (5 of 7 lines)

Built of the new parts, and not finished:

- `web:product`: paper ×4; first components/DateFilterSheet.vue:406
- `web:inventory`: paper ×5; first components/DateFilterSheet.vue:406
- `web:products`: paper ×1; first components/DateFilterSheet.vue:406
- `web:stock`: paper ×2; first components/MetricNotes.vue:58
- `phone:StockScreen`: paper ×1; first screens/legal/searched_list.dart:678

## Supply (11 of 13 lines)

Built of the new parts, and not finished:

- `web:supplier`: paper ×3; first components/DateFilterSheet.vue:406
- `web:purchase-orders`: paper ×3; first components/records/PurchaseOrderRecord.vue:203
- `web:suppliers`: paper ×1; first components/DateFilterSheet.vue:406
- `web:deliveries`: paper ×2; first components/layout/SheetPart.vue:37
- `part:records/DeliveryRecord`: paper ×1; first components/layout/SheetPart.vue:37
- `part:records/PurchaseOrderRecord`: paper ×2; first components/records/PurchaseOrderRecord.vue:203
- `phone:DeliveriesScreen`: paper ×1; first screens/legal/searched_list.dart:678
- `phone:PurchaseOrdersScreen`: paper ×1; first screens/legal/searched_list.dart:678
- `phone:SuppliersScreen`: paper ×1; first screens/legal/searched_list.dart:678

And 2 that wait for their redesign.

## AI assistant and notices (10 of 23 lines)

10 that wait for their redesign.

## Legal: audit and closing (40 of 78 lines)

40 that wait for their redesign.

## Legal and compliance (374 of 767 lines)

Built of the new parts, and not finished:

- `web:legal.review`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.officerRun`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.inbox.everybody`: paper ×1; first components/DateFilterSheet.vue:406
- `web:legal.outside`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.duty`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.risk`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.case`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.status`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.calendar`: paper ×2; first components/layout/SheetPart.vue:37
- `web:legal.inbox`: paper ×1; first components/DateFilterSheet.vue:406
- `web:legal.risks`: finding ×1, paper ×2; first pages/legal/RisksPage.vue:211
- `web:legal.approvals`: paper ×1; first components/DateFilterSheet.vue:406
- `web:legal.workspace`: paper ×2; first components/AnswerTurn.vue:503
- `web:legal.overview`: paper ×2; first components/layout/SheetPart.vue:37
- `phone:ComplianceRecordPage`: paper ×2; first screens/legal/compliance_pieces.dart:520
- `phone:RecordPage`: paper ×3; first screens/legal/paper_pieces.dart:550
- `phone:RisksScreen`: paper ×9, finding ×1; first screens/legal/risks_screen.dart:455
- `phonesheet:filters.title@searched_list`: paper ×2; first widgets/figures.dart:412
- `phonepart:RowsCard`: paper ×2; first screens/legal/compliance_pieces.dart:520
- `phonepart:FewRows`: paper ×1; first screens/legal/compliance_pieces.dart:858
- `phonepart:ConfirmedFindings`: paper ×2; first screens/legal/duty_pieces.dart:89
- `phonepart:MissingPieces`: paper ×2; first screens/legal/paper_pieces.dart:550
- `phonepart:UncoveredSubjects`: paper ×1; first screens/legal/paper_pieces.dart:629
- `phonepart:Panel`: paper ×2; first screens/legal/paper_pieces.dart:550
- `phonepart:FoldedParts`: paper ×1; first screens/legal/paper_pieces.dart:629
- `phonepart:SearchedList`: paper ×2; first widgets/figures.dart:412
- `phonepart:legal/PagedList`: paper ×1; first screens/legal/searched_list.dart:678
- `phonepart:PagedRows`: paper ×1; first screens/legal/searched_list.dart:678

And 346 that wait for their redesign.

## Strategy (208 of 416 lines)

Built of the new parts, and not finished:

- `phonesheet:filters.title@listing`: paper ×1; first screens/legal/searched_list.dart:678
- `phonepart:CenterList`: paper ×1; first screens/legal/searched_list.dart:678

And 206 that wait for their redesign.

## AI workforce and virtual office (236 of 669 lines)

Built of the new parts, and not finished:

- `web:workforce.employees`: paper ×2; first components/charts/ChartFrame.vue:125
- `web:workforce.people`: paper ×1; first components/DateFilterSheet.vue:406
- `web:workforce.results`: paper ×1; first components/DateFilterSheet.vue:406
- `web:workforce.day`: paper ×1; first components/DateFilterSheet.vue:406
- `web:workforce.meetings`: paper ×1; first components/DateFilterSheet.vue:406
- `web:workforce.messages`: paper ×1; first components/DateFilterSheet.vue:406
- `web:workforce.approvals`: paper ×1; first components/DateFilterSheet.vue:406
- `tabs:MeetingsPage.part`: paper ×1; first components/DateFilterSheet.vue:406
- `tabs:MessagesPage.box`: paper ×1; first components/DateFilterSheet.vue:406
- `filter:ApprovalsPage`: paper ×1; first components/DateFilterSheet.vue:406
- `filter:EmployeesPage`: paper ×2; first components/charts/ChartFrame.vue:125
- `filter:ResultsPage`: paper ×1; first components/DateFilterSheet.vue:406
- `part:charts/Dots`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Gauge`: paper ×1; first components/charts/ChartFrame.vue:125

And 222 that wait for their redesign.

## Enterprise center (V7) (138 of 214 lines)

Built of the new parts, and not finished:

- `web:enterprise.provider`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.account`: finding ×1, paper ×2; first components/enterprise/builder/PreviewResult.vue:38
- `web:enterprise.source`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.experiment`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.catalogue`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.keeping`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.holders`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.price_rules`: paper ×1; first components/DateFilterSheet.vue:406
- `web:enterprise.follows`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.experiments`: paper ×1; first components/DateFilterSheet.vue:406
- `web:enterprise.creative_themes`: paper ×1; first components/DateFilterSheet.vue:406
- `web:enterprise.supply_rules`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.tolerances`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.settings`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.events`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.matches`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.money`: paper ×3; first pages/enterprise/ties/MoneyPage.vue:120
- `web:enterprise.questions`: paper ×2; first components/layout/SheetPart.vue:37
- `web:enterprise.authority`: paper ×2; first components/layout/SheetPart.vue:37
- `part:enterprise/AreasOfTheCenter`: paper ×1; first components/layout/SheetPart.vue:37
- `part:enterprise/CompaniesOfTheCenter`: paper ×1; first components/layout/SheetPart.vue:37
- `phone:AccountsScreen`: finding ×1, paper ×1; first screens/enterprise/treasury/accounts_screen.dart:215
- `phonepart:ViewBlockCard`: paper ×2; first screens/legal/compliance_pieces.dart:520

And 115 that wait for their redesign.

## Settings and administration (29 of 47 lines)

Built of the new parts, and not finished:

- `web:admin.recovery`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.users`: paper ×1; first components/DateFilterSheet.vue:406
- `web:admin.permissions`: finding ×1, paper ×1; first pages/admin/PermissionCenterPage.vue:319
- `web:admin.recoveries`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.files`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.roles`: finding ×1, paper ×1; first components/access/RoleRecord.vue:54
- `web:admin.companies`: paper ×1; first components/DateFilterSheet.vue:406
- `web:admin.odoo`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.sync`: finding ×2, paper ×2; first pages/admin/SyncPage.vue:421
- `web:admin.brands`: paper ×1; first components/DateFilterSheet.vue:406
- `web:admin.thresholds`: paper ×1; first components/DateFilterSheet.vue:406
- `web:admin.ai`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.benchmarks`: finding ×1, paper ×2; first pages/admin/BenchmarksPage.vue:273
- `web:admin.dataQuality`: paper ×1; first components/DateFilterSheet.vue:406
- `web:admin.reconciliation`: finding ×1, paper ×1; first pages/admin/ReconciliationPage.vue:361
- `web:admin.accounts`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.audit`: paper ×2; first components/layout/SheetPart.vue:37
- `web:admin.errors`: finding ×1, paper ×2; first pages/admin/ErrorsPage.vue:268
- `web:admin.integrations`: paper ×2; first components/layout/SheetPart.vue:37
- `web:settings`: paper ×2; first components/layout/SheetPart.vue:37

And 9 that wait for their redesign.

## Between the centers (75 of 344 lines)

Built of the new parts, and not finished:

- `dialog:Stacks.read@Stacks`: paper ×1; first components/charts/ChartFrame.vue:125
- `dialog:Stacks.read@Stacks~2`: paper ×1; first components/charts/ChartFrame.vue:125
- `steps:Funnel`: paper ×1; first components/charts/ChartFrame.vue:125
- `steps:Waterfall`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Bars`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Bullet`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/ChartFrame`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Columns`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Course`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Flow`: paper ×1, flow ×1; first components/charts/ChartFrame.vue:125
- `part:charts/HeatGrid`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Network`: flow ×2, paper ×1; first components/charts/Network.vue:109
- `part:charts/Points`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Radar`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Range`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/SmallMultiples`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Stacks`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Timeline`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:charts/Treemap`: paper ×1; first components/charts/ChartFrame.vue:125
- `part:layout/SheetPart`: paper ×1; first components/layout/SheetPart.vue:37
- `part:legal/LegalPage`: paper ×1; first components/DateFilterSheet.vue:406
- `phonepart:FigureStrip`: paper ×1; first widgets/figures.dart:412

And 53 that wait for their redesign.
