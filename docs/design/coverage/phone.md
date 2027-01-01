# Every surface of the phone

Written by `node docs/design/coverage.mjs`; nothing here is typed by hand. The marks of a line: r rethought, s seen, w whole, k works, j judged by another; a dot is open. What stands under a line is seen only there and is spoken of in it.

Counts of everything are in `web.md`.

## Entrance (13 lines, 10 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:LockScreen` | screen | screens/lock_screen.dart | refused |
| r···j | `phone:LoginScreen` | screen | screens/login_screen.dart | sending, refused |
| r···j | `phone:TwoFactorScreen` | screen | screens/login_screen.dart | empty, sending, refused |
| r···j | `phone:ForcePasswordScreen` | screen | screens/password_screen.dart | empty, sending, refused |
| r···j | `phone:SecondFactorScreen` | screen | screens/second_factor_screen.dart | empty, sending, refused |
| | `phonetabs:SecondFactorScreen.build` | tabs | in it | |
| | `phonepart:TwoGates`* | part | in it | |
| r···j | `phone:SetupScreen` | screen | screens/setup_screen.dart |  |
| | `phoneform:setup_screen` | form | in it | |
| r···j | `phone:ShellScreen` | screen | screens/shell_screen.dart | empty, refused, waiting |
| | `phonesheet:filters.companies`* | sheet | in it | |
| | `phonepart:PlaceBar`*, `phonepart:AskDisc`*, `phonepart:WhoseKey`*, `phonepart:Dock`*, `phonepart:WaitingCount`*, `phonepart:CompanySwitch`* | part | in it | |
| r···j | `phone:UnreachedScreen` | screen | screens/unreached_screen.dart |  |
| r···j | `phone:UpdateScreen` | screen | screens/update_screen.dart | refused |
| r···j | `phone:WayBackScreen` | screen | screens/way_back_screens.dart, not reached: no address and no press led to it | empty, sending, refused |
| r···j | `phone:StopRecoveryScreen` | screen | screens/way_back_screens.dart, not reached: no address and no press led to it | empty, sending, refused |
| rs··j | `phoneform:login_screen` | form | screens/login_screen.dart, on 2 pages |  |
| rs··j | `phoneform:way_back_screens` | form | screens/way_back_screens.dart, on 2 pages |  |

## Dashboard and analysis (36 lines, 32 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `phone:_FindSheet` | sheet | kit/page/register.dart, not reached: its screen was not opened |  |
| r···j | `phone:ConcentrationScreen` | screen | screens/concentration_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| | `phonepart:Carry`* | part | in it | |
| r···j | `phone:DashboardScreen` | screen | screens/dashboard_screen.dart | loading, error, forbidden, offline, old, empty, refused, waiting |
| | `phonepart:River`* | part | in it | |
| ····j | `phone:DashboardsScreen` | screen | screens/dashboards_screen.dart | loading, error, forbidden, offline, old, empty, sending, refused |
| | `phonesheet:builder.dashboard`, `phonesheet:builder.addTitle` | sheet | in it | |
| | `phonepart:WidgetCard`*, `phonepart:PartOfAView`*, `phonepart:LegalBrief`*, `phonepart:TowerInShort`* | part | in it | |
| ····j | `phone:screens/DecisionsScreen` | screen | screens/decisions_screen.dart | loading, error, forbidden, offline, old, empty |
| | `phonesheet:targets.period` | sheet | in it | |
| r···j | `phone:DefinitionsScreen` | screen | screens/definitions_screen.dart | loading, error, forbidden, offline, old, empty |
| ····j | `phone:ExplorerScreen` | screen | screens/explorer_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| | `phonesheet:explorer.figures`, `phonesheet:explorer.breakdown`, `phonesheet:explorer.how`, `phonesheet:explorer.savedTitle` | sheet | in it | |
| | `phoneform:explorer_screen` | form | in it | |
| r···j | `phone:ExportsScreen` | screen | screens/exports_screen.dart | loading, error, forbidden, offline, old, empty |
| ····· | `phone:_FilterSheet` | sheet | screens/filter_sheet.dart, not reached: its screen was not opened | refused |
| | `phonesheet:HeadPill.showFilterSheet` | sheet | in it | |
| | `phonesheet:FilterSheet._pickRange` | picker | in it | |
| ·swkj | `phone:FinancePage` | screen | screens/finance_page.dart, not reached: no address and no press led to it | empty, refused |
| | `phonesheet:finance.accounts`* | sheet | in it | |
| | `phonepart:Ages`* | part | in it | |
| ····j | `phone:InsightsScreen` | screen | screens/insights_screen.dart | loading, error, forbidden, offline, old, empty, refused, waiting |
| | `phonesheet:insights.decision.whenPrompt` | picker | in it | |
| ·s··j | `phone:ReauthSheet` | sheet | screens/reauth_sheet.dart, not reached: its screen was not opened | empty, refused |
| | `phonesheet:reauth_sheet`* | sheet | in it | |
| | `phoneform:reauth_sheet`* | form | in it | |
| ····j | `phone:RecordDetailScreen` | screen | screens/record_detail_screens.dart | loading, error, forbidden, offline, old, empty, refused, waiting |
| | `phonepart:SubjectHead`*, `phonepart:CrossingLink`, `phonepart:ProductMarketsCard`*, `phonepart:MarketRow` | part | in it | |
| ····j | `phone:ReportsScreen` | screen | screens/reports_screen.dart | loading, error, forbidden, offline, old, empty, waiting |
| | `phonesheet:reports.pickTitle`, `phonesheet:reports.savedTitle`, `phonesheet:reports.deliveriesTitle`, `phonesheet:reports.scheduleTitle`, `phonesheet:reports.export` | sheet | in it | |
| | `phoneform:reports_screen` | form | in it | |
| | `phonepart:LedgerView`* | part | in it | |
| r···j | `phone:SearchScreen` | screen | screens/search_screen.dart | empty, waiting |
| r···j | `phone:StatisticsScreen` | screen | screens/statistics_screen.dart | loading, error, forbidden, offline, old, empty |
| rswkj | `phone:PanelScreen` | screen | screens/statistics_screen.dart, not reached: no address and no press led to it | loading, error, forbidden, offline, old, empty, refused |
| r···j | `phone:SubscriptionsScreen` | screen | screens/subscriptions_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| r···j | `phone:TargetsScreen` | screen | screens/targets_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| rs··j | `phone:_TargetSheet` | sheet | screens/targets_screen.dart, not reached: its screen was not opened | empty, refused |
| rs··j | `phonesheet:sheet` | sheet | kit/sheet.dart, on 347 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:kit.day.title` | picker | kit/sheet.dart, on 347 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:SheetFoot.askToLeave` | sheet | kit/sheet.dart, on 347 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:list.view@list_screens` | sheet | screens/list_screens.dart, on 3 pages |  |
| rs··j | `phonesheet:stock.sortBy@list_screens` | sheet | screens/list_screens.dart, on 3 pages |  |
| ····· | `phonesheet:explorer.ways` | sheet | screens/statistics_screen.dart, on 2 pages |  |
| ····· | `phonesheet:targets.company` | sheet | screens/targets_screen.dart, on 2 pages |  |
| ····· | `phonesheet:targets.deleteAsk` | question | screens/targets_screen.dart, on 2 pages |  |
| ····· | `phonesheet:targets.startsIn` | picker | screens/targets_screen.dart, on 2 pages |  |
| rs··j | `phonetabs:CenterFrame.build` | tabs | screens/center/center_frame.dart, on 4 pages |  |
| rs··j | `phoneform:targets_screen` | form | screens/targets_screen.dart, on 2 pages |  |
| ····· | `phone:screens/filter_sheet/_FilterSheet` | gone | screens/filter_sheet.dart |  |
| rswkj | `phonesheet:center_nav._choose` | gone | screens/center/center_nav.dart |  |
| rswkj | `phonesheet:statistics.taxPresentation` | gone | screens/statistics_screen.dart |  |
| rswkj | `phonesheet:TargetsScreen._create` | gone | screens/targets_screen.dart |  |
| rswkj | `phonesheet:TargetsScreen._edit` | gone | screens/targets_screen.dart |  |

## Forecasts and planning (4 lines, 3 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:screens/BudgetsScreen` | screen | screens/budgets_screen.dart | loading, error, forbidden, offline, old, empty |
| r···j | `phone:OutlookScreen` | screen | screens/outlook_screen.dart | loading, error, forbidden, offline, old, empty |
| r···j | `phone:ReorderScreen` | screen | screens/reorder_screen.dart | loading, error, forbidden, offline, old, empty, waiting |
| | `phonepart:BuyingDecision` | part | in it | |
| r···j | `phone:WhatIfScreen` | screen | screens/what_if_screen.dart | empty, refused |
| | `phonepart:BusinessQuestions`, `phonepart:LeverPanel`* | part | in it | |

## Finance (15 lines, 17 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:AccountKindsScreen` | screen | screens/account_kinds_screen.dart | loading, error, forbidden, offline, old, empty, refused, waiting |
| | `phonesheet:AccountKindsScreen._ask` | sheet | in it | |
| r···j | `phone:FinanceScreen` | screen | screens/analytics_screens.dart |  |
| r···j | `phone:GroupEntriesScreen` | screen | screens/consolidation/entries_screen.dart | empty, waiting |
| r···j | `phone:GroupPage` | screen | screens/consolidation/group_pieces.dart | empty, refused |
| | `phonesheet:GroupRecord.askAndSettle` | sheet | in it | |
| | `phonetabs:GroupPage.build` | tabs | in it | |
| | `phonepart:NotThere`* | part | in it | |
| r···j | `phone:GroupScreen` | screen | screens/consolidation/group_screen.dart | empty, waiting |
| r···j | `phone:GroupsScreen` | screen | screens/consolidation/groups_screen.dart | empty, waiting |
| | `phonesheet:GroupsScreen._new` | sheet | in it | |
| | `phonetabs:GroupsScreen.build` | tabs | in it | |
| rswkj | `phone:GroupLineScreen` | screen | screens/consolidation/line_screen.dart, not reached: no address and no press led to it | empty |
| r···j | `phone:GroupMatchesScreen` | screen | screens/consolidation/matches_screen.dart | empty, refused, waiting |
| | `phonesheet:filters.title@matches_screen` | sheet | in it | |
| | `phonepart:DocumentLines`, `phonepart:LoneDocuments`*, `phonepart:GroupContacts`* | part | in it | |
| r···j | `phone:consolidation/PaperScreen` | screen | screens/consolidation/paper_screen.dart | empty, refused, waiting |
| | `phonepart:ChartBody`, `phonepart:Placings`*, `phonepart:EntryBody`, `phonepart:StructureBody` | part | in it | |
| rswkj | `phone:GroupPartScreen` | screen | screens/consolidation/part_screen.dart, not reached: no address and no press led to it | empty |
| rs··j | `phone:consolidation/_AskSheet` | sheet | screens/consolidation/report_asking.dart, not reached: its screen was not opened |  |
| r···j | `phone:GroupReportScreen` | screen | screens/consolidation/report_screen.dart | empty |
| | `phonepart:Against`*, `phonepart:AmountRow`, `phonepart:ReportPart` | part | in it | |
| r···j | `phone:GroupReportsScreen` | screen | screens/consolidation/reports_screen.dart | empty |
| r···j | `phone:consolidation/VersionsScreen` | screen | screens/consolidation/versions_screen.dart | empty |
| r···j | `phone:InvoicesScreen` | screen | screens/list_screens.dart | empty, refused |

## Treasury (2 lines, 6 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····j | `phone:CashFlowScreen` | screen | screens/cash_flow_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| | `phonesheet:cashFlow.ways` | sheet | in it | |
| | `phonepart:LegalPayments`, `phonepart:ScenarioPayments`*, `phonepart:ScenarioNotLaidIn`*, `phonepart:TaxPayments`, `phonepart:PlannedCash` | part | in it | |
| r···j | `phone:PaymentsScreen` | screen | screens/logistics_screens.dart | empty, refused |

## Sales (2 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:SalesScreen` | screen | screens/analytics_screens.dart | empty, refused, waiting |
| r···j | `phone:OrdersScreen` | screen | screens/list_screens.dart | empty, refused, waiting |

## Customers (3 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:CustomersScreen` | screen | screens/customers_screen.dart | loading, error, forbidden, offline, old, empty |
| r···j | `phone:CustomerDetailScreen` | screen | screens/customers_screen.dart | loading, error, forbidden, offline, old, empty |
| rs··j | `phonesheet:customers.title` | sheet | screens/customers_screen.dart, on 2 pages |  |

## Stock and products (3 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:InventoryScreen` | screen | screens/analytics_screens.dart | empty, refused |
| r···j | `phone:screens/ProductsScreen` | screen | screens/list_screens.dart | empty |
| r···j | `phone:StockScreen` | screen | screens/logistics_screens.dart | empty, sending, waiting |

## Supply (10 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:DeliveriesScreen` | screen | screens/logistics_screens.dart | empty, refused |
| r···j | `phone:PurchaseOrdersScreen` | screen | screens/purchase_orders_screen.dart | empty, refused, waiting |
| r···j | `phone:PurchaseOrderDetailScreen` | screen | screens/purchase_orders_screen.dart | loading, error, forbidden, offline, old, empty |
| r···j | `phone:SuppliersScreen` | screen | screens/suppliers_screen.dart | empty |
| r···j | `phone:SupplierDetailScreen` | screen | screens/suppliers_screen.dart | loading, error, forbidden, offline, old, empty, waiting |
| rs··j | `phonesheet:deliveries.allKinds` | sheet | screens/logistics_screens.dart, on 3 pages |  |
| rs··j | `phonesheet:stock.allWarehouses` | sheet | screens/logistics_screens.dart, on 3 pages |  |
| rs··j | `phonesheet:stock.sortBy@logistics_screens` | sheet | screens/logistics_screens.dart, on 3 pages |  |
| rs··j | `phonesheet:list.scopeTitle` | sheet | screens/logistics_screens.dart, on 3 pages |  |
| rs··j | `phonesheet:list.view@purchase_orders_screen` | sheet | screens/purchase_orders_screen.dart, on 2 pages |  |

## AI assistant and notices (10 lines, 4 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `phone:screens/_AskSheet` | sheet | screens/ask_sheet.dart, not reached: its screen was not opened | empty, sending, refused, waiting |
| | `phonesheet:AskAboutButton.showAskSheet` | sheet | in it | |
| | `phoneform:ask_sheet` | form | in it | |
| rs··j | `phone:AttachmentSheet` | sheet | screens/assistant_files.dart, not reached: its screen was not opened | empty, refused |
| | `phonepart:PageCertainty`* | part | in it | |
| r···j | `phone:AssistantScreen` | screen | screens/assistant_screen.dart | loading, error, forbidden, offline, old, empty |
| r···j | `phone:ConversationScreen` | screen | screens/assistant_screen.dart | loading, error, forbidden, offline, old, empty, sending, refused, waiting |
| r···j | `phone:NotificationsScreen` | screen | screens/notifications_screen.dart | empty, waiting |
| | `phonepart:WaitingAlerts`* | part | in it | |
| rs··j | `phonesheet:assistant.fileRemoveAsk` | question | screens/assistant_screen.dart, on 2 pages |  |
| rs··j | `phonesheet:assistant.filesTitle` | sheet | screens/assistant_screen.dart, on 2 pages |  |
| rs··j | `phonesheet:assistant.delete` | question | screens/assistant_screen.dart, on 2 pages |  |
| rs··j | `phoneform:assistant_screen` | form | screens/assistant_screen.dart, on 2 pages |  |
| ····· | `phonesheet:ConversationScreen._manage` | gone | screens/assistant_screen.dart |  |

## Legal: audit and closing (25 lines, 13 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `phone:AuditCheckScreen` | screen | screens/legal/audit_check_screen.dart | empty, sending, refused |
| | `phonetabs:Found.build` | filter | in it | |
| | `phonepart:FigureTable`* | part | in it | |
| ····· | `phone:_StartSheet` | sheet | screens/legal/audit_comparison_screen.dart, not reached: its screen was not opened | empty, sending, refused |
| ····· | `phone:AuditComparisonScreen` | screen | screens/legal/audit_comparison_screen.dart | empty, sending, refused |
| ····· | `phone:AuditDutiesScreen` | screen | screens/legal/audit_duties_screen.dart, not reached: no address and no press led to it | empty |
| ····· | `phone:AuditFindingScreen` | screen | screens/legal/audit_finding_screen.dart | empty, sending, refused |
| rs··· | `phone:CorrectionSheet` | sheet | screens/legal/audit_finding_screen.dart, not reached: its screen was not opened | empty, sending, refused |
| ····· | `phone:_ExplainSheet` | sheet | screens/legal/audit_finding_screen.dart, not reached: its screen was not opened | empty, sending, refused |
| r···· | `phone:AuditPage` | screen | screens/legal/audit_pieces.dart |  |
| ····· | `phone:AuditRecordPage` | screen | screens/legal/audit_pieces.dart | empty |
| r···· | `phone:AuditScreen` | screen | screens/legal/audit_screen.dart | empty, sending, refused |
| rs··· | `phone:legal/_FileSheet` | sheet | screens/legal/audit_screen.dart, not reached: its screen was not opened | loading, error, forbidden, offline, old, sending, refused |
| ····· | `phone:AuditYearScreen` | screen | screens/legal/audit_year_screen.dart, not reached: no address and no press led to it |  |
| ····· | `phone:_LookBackSheet` | sheet | screens/legal/audit_year_screen.dart, not reached: its screen was not opened | sending, refused |
| r···· | `phone:OwnFindingScreen` | screen | screens/legal/closing_finding_screen.dart |  |
| r···· | `phone:ClosingFindingScreen` | screen | screens/legal/closing_finding_screen.dart |  |
| r···· | `phone:ClosingCleanChecksScreen` | screen | screens/legal/closing_finding_screen.dart |  |
| r···· | `phone:ClosingPeopleScreen` | screen | screens/legal/closing_people_screen.dart | empty |
| | `phonepart:Signers`*, `phonepart:PartsHeld`* | part | in it | |
| ····· | `phone:ClosingPeriodScreen` | screen | screens/legal/closing_period_screen.dart | empty, refused, waiting |
| | `phonepart:ClosingAdvice`, `phonepart:ClosingExceptions`, `phonepart:ClosingFigures`*, `phonepart:ClosingPast`*, `phonepart:ClosingPapers`*, `phonepart:ClosingSignatures`*, `phonepart:ClosingWork` | part | in it | |
| r···· | `phone:ClosingScreen` | screen | screens/legal/closing_screen.dart | empty, refused, waiting |
| | `phonepart:MonthShelf`*, `phonepart:MonthsClosed`* | part | in it | |
| ····· | `phonesheet:AuditComparisons._compare` | sheet | screens/legal/audit_comparison_screen.dart, on 2 pages |  |
| rs··· | `phonesheet:AuditStanding.showAct` | sheet | screens/legal/audit_pieces.dart, on 2 pages |  |
| ····· | `phonetabs:StartSheet.build` | filter | screens/legal/audit_comparison_screen.dart, on 2 pages |  |
| ····· | `phonetabs:StartSheet.ActSheet` | filter | screens/legal/audit_comparison_screen.dart, on 2 pages |  |
| rs··· | `phonetabs:CorrectionSheet.ActSheet` | filter | screens/legal/audit_finding_screen.dart, on 3 pages |  |
| ····· | `phoneform:audit_finding_screen` | form | screens/legal/audit_finding_screen.dart, on 3 pages |  |

## Legal and compliance (203 lines, 259 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:AccountRolesScreen` | screen | screens/legal/account_roles_screen.dart | empty, sending, refused |
| | `phonetabs:AccountRolesScreen.build` | tabs | in it | |
| | `phonepart:PressedMark`* | part | in it | |
| rs··j | `phone:ActSheet` | sheet | screens/legal/act_sheet.dart | empty, sending, refused |
| rs··j | `phone:FormSheet` | sheet | screens/legal/act_sheet.dart | empty, sending, refused, waiting |
| r···j | `phone:ActivityScreen` | screen | screens/legal/activity_screen.dart, not reached: no address and no press led to it | empty, waiting |
| r···j | `phone:legal/ReviewScreen` | screen | screens/legal/advice_screens.dart | empty |
| r···j | `phone:legal/RequestScreen` | screen | screens/legal/advice_screens.dart |  |
| r···j | `phone:AdviserScreen` | screen | screens/legal/adviser_screen.dart | empty |
| r···j | `phone:AdvisersScreen` | screen | screens/legal/advisers_screen.dart | empty, waiting |
| r···· | `phone:legal/AgreementScreen` | screen | screens/legal/agreement_screen.dart | empty |
| | `phonepart:ReliefHere`* | part | in it | |
| r···· | `phone:legal/AgreementsScreen` | screen | screens/legal/agreements_screen.dart | empty |
| r···j | `phone:AmountPartsScreen` | screen | screens/legal/amount_parts_screen.dart | empty |
| | `phonetabs:AmountPartsScreen.build` | tabs | in it | |
| rs··j | `phone:ApprovalSheet` | sheet | screens/legal/approval_sheet.dart, not reached: its screen was not opened | empty, sending, refused, waiting |
| | `phonesheet:legal.approval.takeBack` | sheet | in it | |
| r···j | `phone:ApprovalsScreen` | screen | screens/legal/approvals_screen.dart | empty, waiting |
| | `phonesheet:ApprovalsScreen._open`, `phonesheet:Queue._open` | sheet | in it | |
| | `phonepart:WaitedBand`* | part | in it | |
| r···j | `phone:CalendarScreen` | screen | screens/legal/calendar_screen.dart | empty, refused |
| | `phonepart:WorkingDays` | part | in it | |
| r···j | `phone:legal/CaseScreen` | screen | screens/legal/case_screen.dart | empty |
| | `phonepart:CaseCorrection`*, `phonepart:CasePapers`*, `phonepart:CaseFine`, `phonepart:CaseStep`*, `phonepart:WholeMatter`* | part | in it | |
| r···j | `phone:legal/CasesScreen` | screen | screens/legal/cases_screen.dart | empty, refused |
| | `phonesheet:filters.title@cases_screen` | sheet | in it | |
| | `phonepart:NextDayOfCases`*, `phonepart:LateCases`*, `phonepart:CaseRows`* | part | in it | |
| r···j | `phone:CenterSettingsScreen` | screen | screens/legal/center_settings_screen.dart | empty, sending, refused |
| | `phonesheet:CenterParts._change` | sheet | in it | |
| | `phonepart:CenterParts`, `phonepart:WhatStaysOwed`* | part | in it | |
| r···j | `phone:ChangeScreen` | screen | screens/legal/change_screen.dart | empty, refused, waiting |
| | `phonesheet:ChangeScreen.ActRow` | sheet | in it | |
| | `phonepart:OnlyObserved`* | part | in it | |
| rs··j | `phone:AskSheet` | sheet | screens/legal/choosing.dart, not reached: its screen was not opened |  |
| rs··j | `phone:ReadySheet` | sheet | screens/legal/choosing.dart, not reached: its screen was not opened | empty |
| rs··j | `phone:_ChooseSheet` | sheet | screens/legal/choosing.dart, not reached: its screen was not opened | empty, waiting |
| r···· | `phone:CompaniesScreen` | screen | screens/legal/companies_screen.dart | empty |
| r···· | `phone:BookScreen` | screen | screens/legal/company_books.dart, not reached: no address and no press led to it | empty, refused |
| r···· | `phone:CompanyDayScreen` | screen | screens/legal/company_day_screen.dart | empty |
| | `phonesheet:legal.onADay.link` | picker | in it | |
| | `phonetabs:CompanyDayScreen.build` | tabs | in it | |
| ····· | `phone:BoxSheet` | sheet | screens/legal/company_forms.dart, not reached: its screen was not opened | empty, sending, refused |
| ····· | `phone:_ChoiceSheet` | sheet | screens/legal/company_forms.dart, not reached: its screen was not opened | empty, sending, refused |
| r···j | `phone:CompanyLawSearchScreen` | screen | screens/legal/company_law_search_screen.dart | empty |
| r···· | `phone:CompanyLifeScreen` | screen | screens/legal/company_life_screen.dart | empty, refused, waiting |
| | `phonesheet:Timeline.Happening` | sheet | in it | |
| | `phonetabs:ChangesPanel.build` | filter | in it | |
| | `phonepart:ChangesPanel`, `phonepart:CasePanel` | part | in it | |
| r···· | `phone:MonthScreen` | screen | screens/legal/company_months.dart, not reached: no address and no press led to it | empty |
| ····· | `phone:EntrySheet` | sheet | screens/legal/company_months.dart, not reached: its screen was not opened | empty |
| ····· | `phone:CompanyPartScreen` | screen | screens/legal/company_part_screen.dart | empty, waiting |
| | `phonesheet:legal.bank.papers`, `phonesheet:legal.bank.answer` | sheet | in it | |
| | `phonepart:BankRequests`, `phonepart:BooksFootprint`*, `phonepart:PartLacks`*, `phonepart:DividendsPanel`*, `phonepart:FormOfCompany`* | part | in it | |
| r···· | `phone:CompanyPage` | screen | screens/legal/company_pieces.dart | empty |
| | `phonetabs:CompanyPage.build` | tabs | in it | |
| r···j | `phone:ComplianceAreaScreen` | screen | screens/legal/compliance_area_screen.dart | empty, waiting |
| | `phonesheet:filters.apply@compliance_register` | sheet | in it | |
| | `phonepart:ControlsPanel`, `phonepart:RegistersOfEvery`*, `phonepart:KnowledgePanel`*, `phonepart:LawChanged`, `phonepart:RegisterCard`, `phonepart:CostPanel`*, `phonepart:ScreeningPanel`*, `phonepart:WorkflowsPanel`*, `phonepart:DecidedLikenesses`* | part | in it | |
| ····· | `phone:QuestionSheet` | sheet | screens/legal/compliance_form.dart, not reached: its screen was not opened | loading, error, forbidden, offline, old, empty, sending, refused |
| ····· | `phone:_PickSheet` | sheet | screens/legal/compliance_form.dart, not reached: its screen was not opened | empty |
| r···j | `phone:ComplianceRecordPage` | screen | screens/legal/compliance_pieces.dart | empty, refused |
| | `phonesheet:compliance_pieces.ask` | sheet | in it | |
| | `phonetabs:ComplianceRecordPage.build` | tabs | in it | |
| r···j | `phone:ComplianceEntryScreen` | screen | screens/legal/compliance_record_screen.dart | empty, waiting |
| | `phonepart:NoticesCard`, `phonepart:ReadInItsPaper`, `phonepart:EntryDates`, `phonepart:ItsDraft`, `phonepart:ReadRow` | part | in it | |
| r···j | `phone:ComplianceRequirementScreen` | screen | screens/legal/compliance_requirement_screen.dart | empty |
| r···j | `phone:ComplianceRunScreen` | screen | screens/legal/compliance_run_screen.dart, not reached: no address and no press led to it | empty, waiting |
| r···j | `phone:ComplianceScreen` | screen | screens/legal/compliance_screen.dart | empty |
| r···· | `phone:ContractTextScreen` | screen | screens/legal/contract_text_screen.dart | empty, refused, waiting |
| | `phonesheet:Clause._askModel` | sheet | in it | |
| | `phonepart:ContractWords`, `phonepart:RecordNote`* | part | in it | |
| r···j | `phone:ContractTextsScreen` | screen | screens/legal/contract_texts_screen.dart | empty, refused, waiting |
| | `phonesheet:ContractTextsScreen._begin` | sheet | in it | |
| r···· | `phone:ContractWritingScreen` | screen | screens/legal/contract_writing.dart, not reached: no address and no press led to it | empty, sending, refused, waiting |
| r···j | `phone:ControlTowerScreen` | screen | screens/legal/control_tower_screen.dart | empty |
| | `phonepart:NeedsYou`, `phonepart:AcrossCompanies`*, `phonepart:ShareFold`, `phonepart:CompaniesOwing`, `phonepart:DutiesByStanding`*, `phonepart:AmountFold`, `phonepart:WorkInHand`, `phonepart:PlacesInScope`, `phonepart:NotMeasured`, `phonepart:FoldedFigure`, `phonepart:FoldEnd`, `phonepart:FoldSays`*, `phonepart:PartName`, `phonepart:NamedFigure`*, `phonepart:CountedRows`* | part | in it | |
| r···· | `phone:CorrespondenceScreen` | screen | screens/legal/correspondence_screen.dart | empty, waiting |
| | `phonesheet:Inbox.record` | sheet | in it | |
| | `phonepart:LetterRow`* | part | in it | |
| r···j | `phone:CrossBorderScreen` | screen | screens/legal/cross_border_screen.dart | empty |
| | `phonepart:BorderGate`* | part | in it | |
| r···j | `phone:CrossingScreen` | screen | screens/legal/crossing_screen.dart | empty, refused |
| r···j | `phone:CustomReportScreen` | screen | screens/legal/custom_report_screen.dart | empty |
| | `phonesheet:remove` | sheet | in it | |
| | `phonepart:ReportOnShow`*, `phonepart:ReportFile`*, `phonepart:AboutReport`* | part | in it | |
| ····· | `phone:DataRoomScreen` | screen | screens/legal/data_room_screen.dart | empty, sending, refused, waiting |
| | `phoneform:data_room_screen` | form | in it | |
| | `phonepart:LogTile` | part | in it | |
| r···· | `phone:DataRoomsScreen` | screen | screens/legal/data_rooms_screen.dart | empty, waiting |
| | `phonesheet:DataRoomsScreen._make` | sheet | in it | |
| r···j | `phone:DealingRecordsScreen` | screen | screens/legal/dealing_records_screen.dart, not reached: no address and no press led to it | empty |
| | `phonetabs:DealingRecordsScreen.build`* | tabs | in it | |
| r···j | `phone:DealingsScreen` | screen | screens/legal/dealings_screen.dart | empty |
| | `phonepart:AcrossBorder`*, `phonepart:WayLane`*, `phonepart:ComesToNought`*, `phonepart:HowFound`*, `phonepart:WhatIsTraded` | part | in it | |
| r···j | `phone:legal/DecisionScreen` | screen | screens/legal/decision_screen.dart | empty, waiting |
| | `phonepart:DividendOwners`*, `phonepart:PaymentDue`*, `phonepart:DecidedLead`* | part | in it | |
| r···j | `phone:DiscoveryScreen` | screen | screens/legal/discovery_screen.dart | empty |
| ····· | `phone:LinkSheet` | sheet | screens/legal/document_acts.dart, not reached: its screen was not opened | empty, refused |
| | `phonesheet:PaperField.PressField`* | sheet | in it | |
| | `phonepart:PaperChooser`* | part | in it | |
| r···· | `phone:DocumentScreen` | screen | screens/legal/document_screen.dart | empty, waiting |
| r···· | `phone:DocumentsScreen` | screen | screens/legal/documents_screen.dart | empty, waiting |
| | `phonesheet:BeingWritten.RowPanel`, `phonesheet:Register.add` | sheet | in it | |
| rs··j | `phone:LoadedSheet` | sheet | screens/legal/duty_pieces.dart, not reached: its screen was not opened | empty, refused |
| r···j | `phone:DutyScreen` | screen | screens/legal/duty_screen.dart | empty, sending, refused |
| r···j | `phone:EngagementScreen` | screen | screens/legal/engagement_screen.dart | empty |
| | `phonepart:AssignedPart` | part | in it | |
| r···· | `phone:EntitiesComparedScreen` | screen | screens/legal/entities_compared_screen.dart | empty, sending, refused |
| r···j | `phone:EntitiesScreen` | screen | screens/legal/entities_screen.dart | empty |
| | `phonepart:CompanyOverview`* | part | in it | |
| r···· | `phone:EntityAccessScreen` | screen | screens/legal/entity_access_screen.dart | empty |
| | `phonesheet:title@adviser_acts`*, `phonesheet:title@adviser_acts~2`* | sheet | in it | |
| | `phonepart:SignInField`* | part | in it | |
| r···· | `phone:EntityFileScreen` | screen | screens/legal/entity_file_screen.dart | empty, sending, refused |
| | `phonetabs:EntityFileScreen.FilledButton` | tabs | in it | |
| | `phonepart:FileColumns`*, `phonepart:FileRows`* | part | in it | |
| r···j | `phone:EverybodysWorkScreen` | screen | screens/legal/everybodys_work_screen.dart | empty |
| | `phonesheet:filters.title@everybodys_work_screen` | sheet | in it | |
| | `phonepart:DuePosts`* | part | in it | |
| r···j | `phone:ExecutiveReviewScreen` | screen | screens/legal/executive_review_screen.dart | empty |
| | `phonepart:StepsOnWay`*, `phonepart:ReviewSteps`* | part | in it | |
| r···j | `phone:ExecutiveReviewsScreen` | screen | screens/legal/executive_reviews_screen.dart | empty |
| | `phonesheet:Reviews._ask` | sheet | in it | |
| r···j | `phone:legal/ExpansionScreen` | screen | screens/legal/expansion_screen.dart | empty, refused |
| | `phonepart:PlacesAsked`*, `phonepart:PlaceBlock`*, `phonepart:PlacesOf`* | part | in it | |
| r···j | `phone:ExpansionStudyScreen` | screen | screens/legal/expansion_study_screen.dart | empty |
| | `phonesheet:legal.expansion.rulesOn` | picker | in it | |
| | `phonepart:PlacesBoard`*, `phonepart:WhatFollows` | part | in it | |
| r···j | `phone:ExpansionSubjectScreen` | screen | screens/legal/expansion_subject_screen.dart | empty |
| | `phonetabs:ExpansionSubjectScreen.build` | tabs | in it | |
| | `phonepart:SubjectAnswers`*, `phonepart:AnswerField`*, `phonepart:SilentPlaces`*, `phonepart:StepMark`*, `phonepart:RiskMarks` | part | in it | |
| r···j | `phone:FilingAdjustmentsScreen` | screen | screens/legal/filing_adjustments_screen.dart | empty |
| | `phonepart:EitherWay`*, `phonepart:PlacesOfProfit`* | part | in it | |
| r···j | `phone:FilingReportsScreen` | screen | screens/legal/filing_reports_screen.dart | empty |
| r···j | `phone:FilingScreen` | screen | screens/legal/filing_screen.dart | empty, sending, waiting |
| r···j | `phone:FilingsScreen` | screen | screens/legal/filings_screen.dart | empty, refused |
| | `phonepart:FilingStairs`*, `phonepart:FilingMarks`* | part | in it | |
| ····· | `phone:PickSheet` | sheet | screens/legal/form_asks.dart, not reached: its screen was not opened | empty |
| | `phonesheet:form_asks.Function`, `phonesheet:PickField.PressField@form_asks`, `phonesheet:legal.form.add` | sheet | in it | |
| | `phonepart:AmountField`, `phonepart:RowsField` | part | in it | |
| r···j | `phone:FoundPagesScreen` | screen | screens/legal/found_pages_screen.dart | empty, waiting |
| r···j | `phone:legal/GovernanceScreen` | screen | screens/legal/governance_screen.dart | empty, refused, waiting |
| | `phonepart:TwoLanes`* | part | in it | |
| r···j | `phone:GuardrailDecisionScreen` | screen | screens/legal/guardrail_decision_screen.dart | empty, waiting |
| rs··j | `phone:AnswerSheet` | sheet | screens/legal/guardrail_pieces.dart, not reached: its screen was not opened | empty, sending, refused |
| r···j | `phone:GuardrailPolicyScreen` | screen | screens/legal/guardrail_policy_screen.dart | empty, refused, waiting |
| r···j | `phone:WhyScreen` | screen | screens/legal/guardrail_why.dart | empty |
| | `phonetabs:WhyScreen.build` | tabs | in it | |
| r···j | `phone:GuardrailsScreen` | screen | screens/legal/guardrails_screen.dart | empty, waiting |
| | `phonesheet:filters.title@guardrails_screen` | sheet | in it | |
| r···j | `phone:InboxScreen` | screen | screens/legal/inbox_screen.dart | empty, waiting |
| | `phonesheet:filters.title@inbox_screen`, `phonesheet:Recurring._add` | sheet | in it | |
| | `phonepart:FigureBeside`*, `phonepart:NarrowedTo`* | part | in it | |
| r···j | `phone:IndustriesScreen` | screen | screens/legal/industries_screen.dart | empty, waiting |
| | `phonepart:DatedRecord` | part | in it | |
| r···j | `phone:IndustryCoverageScreen` | screen | screens/legal/industry_coverage_screen.dart | empty |
| r···j | `phone:JurisdictionScreen` | screen | screens/legal/jurisdiction_screen.dart | empty, waiting |
| | `phonesheet:ask@drafts_from_texts`, `phonesheet:ask@place_walks`, `phonesheet:ask@sources_looked_for` | sheet | in it | |
| | `phonepart:BesideTheLaw`*, `phonepart:DraftsFromTexts`, `phonepart:FormsOfPlace`, `phonepart:PlaceWalks`, `phonepart:PublishedRates`, `phonepart:SourcesLookedFor` | part | in it | |
| r···j | `phone:JurisdictionsScreen` | screen | screens/legal/jurisdictions_screen.dart | empty |
| | `phonepart:PlacesActs` | part | in it | |
| r···j | `phone:LawSearchScreen` | screen | screens/legal/law_search_screen.dart | empty, refused |
| r···j | `phone:LegalHistoryScreen` | screen | screens/legal/legal_history_screen.dart | empty |
| | `phonesheet:filters.title@legal_history_screen` | sheet | in it | |
| | `phonepart:HistoryDays`* | part | in it | |
| r···j | `phone:LegalPage` | screen | screens/legal/legal_page.dart | empty, refused |
| | `phonepart:LegalNav`, `phonepart:RegisterAtRest`*, `phonepart:WhatItNeeds`, `phonepart:PeriodPick`* | part | in it | |
| r···· | `phone:LetterScreen` | screen | screens/legal/letter_screen.dart | empty, waiting |
| | `phonepart:LetterReply`*, `phonepart:LetterLead`* | part | in it | |
| r···· | `phone:WritingScreen` | screen | screens/legal/letter_writing.dart, not reached: no address and no press led to it | empty, sending, refused |
| rs··· | `phone:SourceSheet` | sheet | screens/legal/letter_writing.dart, not reached: its screen was not opened | empty, sending, refused |
| r···j | `phone:PlainPage` | screen | screens/legal/market_pieces.dart | empty, waiting |
| | `phonesheet:PlainPage._add`, `phonesheet:filters.title@market_pieces` | sheet | in it | |
| | `phonetabs:PlainPage.ThumbBar` | tabs | in it | |
| | `phonepart:NothingRecorded`* | part | in it | |
| r···j | `phone:MonitoringScreen` | screen | screens/legal/monitoring_screen.dart | empty |
| r···j | `phone:SubjectScreen` | screen | screens/legal/monitoring_screen.dart | empty |
| r···j | `phone:OfficerRunScreen` | screen | screens/legal/officer_run_screen.dart | empty |
| | `phonepart:RunCourse`* | part | in it | |
| r···j | `phone:legal/OfficerScreen` | screen | screens/legal/officer_screen.dart | refused, waiting |
| | `phonepart:OfficerHours`*, `phonepart:OperationLine`*, `phonepart:SuggestionsInTurn`*, `phonepart:SuggestionLists`* | part | in it | |
| r···· | `phone:legal/OnboardingScreen` | screen | screens/legal/onboarding_screen.dart | empty, sending, refused |
| r···· | `phone:OnboardingStepsScreen` | screen | screens/legal/onboarding_steps_screen.dart | empty |
| | `phonetabs:OnboardingStepsScreen.Scaffold` | tabs | in it | |
| r···j | `phone:OtherTaxesScreen` | screen | screens/legal/other_taxes_screen.dart | empty, refused, waiting |
| r···j | `phone:OutsideScreen` | screen | screens/legal/outside_screen.dart | empty, waiting |
| | `phonesheet:Outside._ask` | sheet | in it | |
| | `phonepart:StagesOnWay`* | part | in it | |
| ·s··· | `phone:_DaysSheet` | sheet | screens/legal/own_books.dart, not reached: its screen was not opened | empty, sending, refused |
| | `phonesheet:OverDays.ScopeLine` | sheet | in it | |
| | `phonetabs:StatementsPanel._OverDays` | filter | in it | |
| r···j | `phone:PackScreen` | screen | screens/legal/pack_screen.dart | empty |
| | `phonepart:RulePairs`, `phonepart:VersionEffect`*, `phonepart:VersionInFull`* | part | in it | |
| r···· | `phone:RecordPage` | screen | screens/legal/paper_pieces.dart | loading, error, forbidden, offline, old, empty, sending, refused, waiting |
| | `phonesheet:ActRow.setState` | sheet | in it | |
| | `phonetabs:RecordPage.build` | tabs | in it | |
| | `phonepart:TurningWords`* | part | in it | |
| ····· | `phone:_PlaceSheet` | sheet | screens/legal/place_acts.dart, not reached: its screen was not opened | empty |
| r···j | `phone:PortalRoomScreen` | screen | screens/legal/portal_room_screen.dart, not reached: no address and no press led to it | empty |
| | `phonetabs:PortalRoomScreen.build`* | tabs | in it | |
| r···j | `phone:PortalScreen` | screen | screens/legal/portal_screen.dart | empty, refused |
| r···j | `phone:PortalReportsScreen` | screen | screens/legal/portal_screen.dart, not reached: no address and no press led to it |  |
| r···j | `phone:PortalPartScreen` | screen | screens/legal/portal_screen.dart | empty |
| r···j | `phone:legal/PresenceScreen` | screen | screens/legal/presence_screen.dart | empty, refused, waiting |
| r···j | `phone:PricingFileScreen` | screen | screens/legal/pricing_file_screen.dart | empty, waiting |
| r···j | `phone:PricingFilesScreen` | screen | screens/legal/pricing_files_screen.dart | empty |
| r···j | `phone:ProductRecallsScreen` | screen | screens/legal/product_cases_screen.dart | empty |
| r···j | `phone:ProductReportsScreen` | screen | screens/legal/product_cases_screen.dart | empty |
| r···j | `phone:ProductFileScreen` | screen | screens/legal/product_file_screen.dart | empty |
| | `phonepart:FileAnswer`*, `phonepart:FileLacks`*, `phonepart:FileForAPerson`*, `phonepart:FileMeets`* | part | in it | |
| r···j | `phone:ProductMakersScreen` | screen | screens/legal/product_makers_screen.dart | empty |
| r···j | `phone:ProductMarketsScreen` | screen | screens/legal/product_markets_screen.dart | empty |
| | `phonepart:IngredientRow`*, `phonepart:SellsWhere`*, `phonepart:SoldRestsOn`* | part | in it | |
| r···j | `phone:ProductRecallScreen` | screen | screens/legal/product_recall_screen.dart | empty |
| r···j | `phone:ProductReportScreen` | screen | screens/legal/product_report_screen.dart | empty |
| r···j | `phone:legal/ProductsScreen` | screen | screens/legal/products_screen.dart | empty |
| | `phonepart:CountedWays`* | part | in it | |
| r···· | `phone:RedactedCopyScreen` | screen | screens/legal/redacted_copy_screen.dart, not reached: no address and no press led to it | loading, error, forbidden, offline, old, empty |
| | `phonesheet:legal.redaction.choose`* | sheet | in it | |
| | `phonepart:PaperLeaf`* | part | in it | |
| r···j | `phone:RelatedPartiesScreen` | screen | screens/legal/related_parties_screen.dart | empty, refused, waiting |
| r···· | `phone:RelatedPartyScreen` | screen | screens/legal/related_party_screen.dart | empty, refused |
| rs··j | `phone:EstimateSheet` | sheet | screens/legal/risk_acts.dart, not reached: its screen was not opened | empty, sending, refused, waiting |
| rs··j | `phone:RuleSheet` | sheet | screens/legal/risk_rule.dart, not reached: its screen was not opened | empty, sending, refused |
| r···j | `phone:RiskScreen` | screen | screens/legal/risk_screen.dart | empty |
| | `phonepart:RiskFine`*, `phonepart:RiskLead`*, `phonepart:RiskPlace`*, `phonepart:RiskEvidence`, `phonepart:BrokenRule` | part | in it | |
| r···j | `phone:RisksScreen` | screen | screens/legal/risks_screen.dart | empty, refused |
| | `phonesheet:Register.record`, `phonesheet:filters.title@risks_screen` | sheet | in it | |
| | `phonepart:RiskForecast`, `phonepart:RiskGrid`, `phonepart:GridKey`*, `phonepart:RiskCells`*, `phonepart:WhatTheyMayCost`*, `phonepart:ConfirmedRisks`*, `phonepart:BehindTheCost`*, `phonepart:RiskRows`* | part | in it | |
| r···j | `phone:RuleVersionScreen` | screen | screens/legal/rule_version_screen.dart | empty |
| | `phonesheet:legal.law.tryIt` | sheet | in it | |
| | `phonepart:RuleTexts`* | part | in it | |
| r···j | `phone:RulesScreen` | screen | screens/legal/rules_screen.dart | empty, waiting |
| | `phonepart:BringPack`* | part | in it | |
| r···j | `phone:ScenarioCompareScreen` | screen | screens/legal/scenario_compare_screen.dart, not reached: no address and no press led to it | empty |
| ····· | `phone:KindSheet` | sheet | screens/legal/scenario_forms.dart, not reached: its screen was not opened | empty |
| r···j | `phone:ScenarioScreen` | screen | screens/legal/scenario_screen.dart | empty, waiting |
| | `phonepart:RecordHead`*, `phonepart:NotKnownYet`, `phonepart:SaidOfAll`, `phonepart:ScenarioLead`*, `phonepart:WhatWasSupposed`*, `phonepart:DutiesAsked`, `phonepart:NoRuleSays`*, `phonepart:CostsAndDates`, `phonepart:WhatCouldGoWrong`, `phonepart:IfDifferent`, `phonepart:Reliefs`, `phonepart:Findings`* | part | in it | |
| r···j | `phone:SimulatorScreen` | screen | screens/legal/simulator_screen.dart | empty, refused, waiting |
| | `phonesheet:finance.view`, `phonesheet:legal.scenario.side.title` | sheet | in it | |
| | `phonepart:Roads`* | part | in it | |
| r···j | `phone:TextScreen` | screen | screens/legal/source_pieces.dart | loading, error, forbidden, offline, old, empty |
| r···j | `phone:legal/SourceScreen` | screen | screens/legal/source_screen.dart | empty, refused, waiting |
| | `phonepart:FoundSource`*, `phonepart:SourceTexts`* | part | in it | |
| r···j | `phone:legal/SourcesScreen` | screen | screens/legal/sources_screen.dart | empty, waiting |
| | `phonesheet:filters.title@sources_screen` | sheet | in it | |
| | `phonepart:LineBetween`* | part | in it | |
| r···j | `phone:StatusScreen` | screen | screens/legal/status_screen.dart | empty, waiting |
| | `phonesheet:filters.title@status_screen` | sheet | in it | |
| | `phonepart:MissingLines`* | part | in it | |
| r···j | `phone:SupplyKindsScreen` | screen | screens/legal/supply_kinds_screen.dart | empty, waiting |
| | `phonesheet:Next._classify` | sheet | in it | |
| r···j | `phone:TaxAlternativesScreen` | screen | screens/legal/tax_alternatives_screen.dart | empty, refused |
| r···j | `phone:TaxLedgerScreen` | screen | screens/legal/tax_ledger_screen.dart | empty, refused |
| | `phonepart:BalancesOfEvery`*, `phonepart:TaxInLedger`*, `phonepart:RecordsOfTax`*, `phonepart:LatenessPanels` | part | in it | |
| r···j | `phone:TaxMattersScreen` | screen | screens/legal/tax_matters_screen.dart | empty |
| | `phonepart:CompanyFileLink` | part | in it | |
| r···j | `phone:TaxPositionScreen` | screen | screens/legal/tax_position_screen.dart | empty |
| | `phonepart:KindsOfSale`*, `phonepart:MissingData`, `phonepart:SalesTaxedAbroad`*, `phonepart:TaxesAbroad`*, `phonepart:TaxReports`* | part | in it | |
| r···j | `phone:TaxReconciliationScreen` | screen | screens/legal/tax_reconciliation_screen.dart | empty |
| r···j | `phone:TaxRegisterScreen` | screen | screens/legal/tax_register_screen.dart | empty, waiting |
| | `phonepart:HeldBackAbroad` | part | in it | |
| r···j | `phone:TaxRegistrationsScreen` | screen | screens/legal/tax_registrations_screen.dart | empty |
| | `phonepart:RegistrationPlate`* | part | in it | |
| r···j | `phone:TaxSettingsScreen` | screen | screens/legal/tax_settings_screen.dart | empty, waiting |
| | `phonesheet:Company._ask` | sheet | in it | |
| r···j | `phone:TaxStandingScreen` | screen | screens/legal/tax_standing_screen.dart | empty, waiting |
| | `phonesheet:QuestionsToAsk.Column`* | sheet | in it | |
| | `phonepart:StandingBoard`*, `phonepart:BoardField`*, `phonepart:QuestionsToAsk`*, `phonepart:AnswerHead`*, `phonepart:AnswerSaid`*, `phonepart:AnswerWords`*, `phonepart:RulesAsked`* | part | in it | |
| r···j | `phone:TaxWithholdingScreen` | screen | screens/legal/tax_withholding_screen.dart | empty, refused |
| r···j | `phone:TaxWorkingScreen` | screen | screens/legal/tax_working_screen.dart, not reached: no address and no press led to it | empty, refused |
| r···j | `phone:TaxWorkingsScreen` | screen | screens/legal/tax_workings_screen.dart | empty, refused |
| r···j | `phone:ThresholdsScreen` | screen | screens/legal/thresholds_screen.dart | empty |
| | `phonepart:WayToLimit`* | part | in it | |
| r···j | `phone:TreatiesScreen` | screen | screens/legal/treaties_screen.dart | empty, waiting |
| | `phonepart:TreatyWays`* | part | in it | |
| r···j | `phone:TreatyScreen` | screen | screens/legal/treaty_screen.dart | empty, waiting |
| | `phonepart:RatesOverVersions`* | part | in it | |
| r···j | `phone:WhatAppliesScreen` | screen | screens/legal/what_applies_screen.dart | empty, waiting |
| | `phonesheet:filters.title@what_applies_screen` | sheet | in it | |
| | `phonepart:UncoveredSubjects` | part | in it | |
| r···j | `phone:legal/WorkspaceScreen` | screen | screens/legal/workspace_screen.dart | empty, sending, refused, waiting |
| | `phonepart:QuestionBox`* | part | in it | |
| r···j | `phone:WriteRuleScreen` | screen | screens/legal/write_rule_screen.dart | empty, sending, refused |
| | `phonesheet:legal.law.addCondition`*, `phonesheet:legal.law.addLook`, `phonesheet:legal.law.caseOf` | sheet | in it | |
| | `phonepart:ConditionEditor`*, `phonepart:RuleSoFar`* | part | in it | |
| ····· | `phonesheet:UnderWay.build` | sheet | screens/legal/act_sheet.dart, on 2 pages |  |
| rs··j | `phonesheet:DayField._choose` | picker | screens/legal/act_sheet.dart, on 2 pages |  |
| rs··j | `phonesheet:add_duty.addDuty` | sheet | screens/legal/add_duty.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:DigestFact.showLinkOnce` | sheet | screens/legal/adviser_pieces.dart, on 8 pages |  |
| rs··j | `phonesheet:choosing.chooseOne` | sheet | screens/legal/choosing.dart, on 3 pages, not reached: its screen was not opened |  |
| rs··j | `phonesheet:choosing.chooseSeveral` | sheet | screens/legal/choosing.dart, on 3 pages, not reached: its screen was not opened |  |
| rs··j | `phonesheet:ChooseField.build` | sheet | screens/legal/choosing.dart, on 3 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:legal.shared.addOne` | sheet | screens/legal/choosing.dart, on 3 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:BoxSheet._field` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:ChoiceSheet.tell` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:ChoiceSheet.open` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:legal.shared.why` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:ChoiceSheet.sure` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:legal.record.end.title` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:legal.record.companies.confirm` | sheet | screens/legal/company_forms.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:legal.lifecycle.open.action` | sheet | screens/legal/company_life_acts.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:legal.succession.add` | sheet | screens/legal/company_life_acts.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:legal.record.companies.link` | sheet | screens/legal/company_links.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:legal.record.companies.undo` | sheet | screens/legal/company_links.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:MomentField._choose` | picker | screens/legal/compliance_form.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:legal.compliance.workflow.addStep` | sheet | screens/legal/compliance_form.dart, on 2 pages, not reached: its screen was not opened |  |
| ····· | `phonesheet:PickField.PressField@compliance_form` | sheet | screens/legal/compliance_form.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonesheet:filters.apply@compliance_reports` | sheet | screens/legal/compliance_reports.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:ItsDraft._begin` | sheet | screens/legal/contract_pieces.dart, on 2 pages |  |
| ····· | `phonesheet:make` | sheet | screens/legal/data_room_acts.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:legal.decision.proof.body` | sheet | screens/legal/decision_acts.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:legal.decision.led.title` | sheet | screens/legal/decision_acts.dart, not reached: it is on no screen that is known |  |
| rs··· | `phonesheet:legal.dividend.payment.add` | sheet | screens/legal/decision_dividend.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonesheet:LetterPart.Column` | sheet | screens/legal/letter_parts.dart, not reached: it is on no screen that is known |  |
| rs··· | `phonesheet:WritingScreen._cite` | sheet | screens/legal/letter_writing.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonesheet:PortalPartScreen._press` | sheet | screens/legal/portal_screen.dart, on 3 pages |  |
| ····· | `phonesheet:file` | sheet | screens/legal/pricing_acts.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:filters.title@searched_list` | sheet | screens/legal/searched_list.dart, on 182 pages |  |
| ····· | `phonesheet:legal.owners.transfer.body` | sheet | screens/legal/share_transfer.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:signing_pieces.askOver` | sheet | screens/legal/signing_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phoneform:act_sheet` | form | screens/legal/act_sheet.dart, on 2 pages |  |
| ····· | `phonetabs:CompletePanel._months` | filter | screens/legal/books_complete.dart, on 2 pages |  |
| rs··j | `phoneform:choosing` | form | screens/legal/choosing.dart, on 3 pages, not reached: its screen was not opened |  |
| ····· | `phonetabs:MonthsPanel.listOf` | filter | screens/legal/company_months.dart, on 2 pages |  |
| rs··j | `phonetabs:GuardrailPolicyForm.build` | tabs | screens/legal/guardrail_policy_form.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonetabs:LookScreen.build` | tabs | screens/legal/monitoring_screen.dart, on 2 pages |  |
| rs··j | `phonetabs:PortalScreen.ListenableBuilder` | tabs | screens/legal/portal_screen.dart, on 3 pages |  |
| rs··j | `phonetabs:PortalReportsScreen.build` | tabs | screens/legal/portal_screen.dart, on 3 pages |  |
| rs··j | `phonetabs:PortalPartScreen.Doing` | tabs | screens/legal/portal_screen.dart, on 3 pages |  |
| ····· | `phonesheet:LetterPart.ActRow` | gone | screens/legal/letter_parts.dart |  |
| ····· | `phonesheet:Start.t` | gone | screens/legal/portal_screen.dart |  |

## Strategy (123 lines, 102 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:AccountabilityScreen` | screen | screens/strategy/board/accountability_screen.dart | empty, waiting |
| | `phonesheet:Asks.answer` | sheet | in it | |
| r···j | `phone:strategy/board/DecisionScreen` | screen | screens/strategy/board/decision_screen.dart | empty, refused, waiting |
| | `phonepart:VersionDifferences`*, `phonepart:DecisionLead`*, `phonepart:DecisionNext`*, `phonepart:DecisionOutcome`*, `phonepart:BoardSays`* | part | in it | |
| r···j | `phone:strategy/board/DecisionsScreen` | screen | screens/strategy/board/decisions_screens.dart | empty, waiting |
| r···j | `phone:strategy/board/RequestScreen` | screen | screens/strategy/board/decisions_screens.dart, not reached: no address and no press led to it | empty, refused, waiting |
| r···j | `phone:WarRoomScreen` | screen | screens/strategy/board/war_room_screens.dart | empty |
| r···j | `phone:SessionScreen` | screen | screens/strategy/board/war_room_screens.dart |  |
| r···j | `phone:OpportunityScreen` | screen | screens/strategy/chances/opportunity_screen.dart | empty, refused, waiting |
| | `phonepart:ChanceHead`*, `phonepart:ChancePriority`*, `phonepart:ChanceSides`*, `phonepart:StageRun`* | part | in it | |
| r···j | `phone:strategy/chances/PapersScreen` | screen | screens/strategy/chances/papers_screens.dart | empty, waiting |
| r···j | `phone:strategy/chances/PaperScreen` | screen | screens/strategy/chances/papers_screens.dart | empty |
| r···j | `phone:PipelineScreen` | screen | screens/strategy/chances/pipeline_screen.dart | empty |
| | `phonepart:ChanceRow`, `phonepart:ChanceRows`*, `phonepart:ChancesOnTheWay`*, `phonepart:NextOnTheWay`* | part | in it | |
| r···j | `phone:strategy/cso/OfficerScreen` | screen | screens/strategy/cso/officer_screen.dart | empty, waiting |
| | `phonepart:AsksForAYes`*, `phonepart:OfficerDay`, `phonepart:OfficerDays`, `phonepart:DaysOfWork`*, `phonepart:MandateFacts`, `phonepart:MandateWaiting`, `phonepart:OfficerMandate`, `phonepart:OneMandate`*, `phonepart:OfficerLists`, `phonepart:Dotted` | part | in it | |
| r···j | `phone:strategy/cso/WorkspaceScreen` | screen | screens/strategy/cso/workspace_screen.dart | empty |
| | `phoneform:workspace_screen` | form | in it | |
| r···j | `phone:strategy/fetch/SiteScreen` | screen | screens/strategy/fetch/site_screens.dart | empty |
| r···j | `phone:ReadPageScreen` | screen | screens/strategy/fetch/site_screens.dart | empty |
| r···j | `phone:strategy/fetch/SourcesScreen` | screen | screens/strategy/fetch/sources_screens.dart | empty |
| | `phonesheet:sources_screens.askOfSite` | sheet | in it | |
| ····· | `phone:CapitalScreen` | screen | screens/strategy/group/capital_screens.dart | empty, refused |
| ····· | `phone:CapitalOptionsScreen` | screen | screens/strategy/group/capital_screens.dart | empty |
| ····· | `phone:CapitalOptionScreen` | screen | screens/strategy/group/capital_screens.dart | empty |
| r···j | `phone:strategy/group/CompareScreen` | screen | screens/strategy/group/compare_screen.dart | refused |
| | `phonesheet:CompareScreen.pickOf` | sheet | in it | |
| | `phonepart:WhatTheyExpect`*, `phonepart:DaysRefused`*, `phonepart:HowTheyDid`*, `phonepart:WhereTheySell`*, `phonepart:AddedUp`*, `phonepart:Vessel`*, `phonepart:MonthsRun`* | part | in it | |
| rs··j | `phone:_RecordSheet` | sheet | screens/strategy/group/group_forms.dart, not reached: its screen was not opened | empty, sending |
| | `phonesheet:group_forms._ask`*, `phonesheet:RecordSheet._chosen`*, `phonesheet:write.orderTitle`* | sheet | in it | |
| r···· | `phone:PortfolioScreen` | screen | screens/strategy/group/portfolio_screen.dart | empty |
| rs··· | `phone:strategy/group/_FileSheet` | sheet | screens/strategy/group/portfolio_screen.dart, not reached: its screen was not opened | empty |
| ····· | `phone:PortfolioRecordsScreen` | screen | screens/strategy/group/records_screens.dart |  |
| ····· | `phone:PortfolioRecordScreen` | screen | screens/strategy/group/records_screens.dart | empty |
| ····· | `phone:ForecastsScreen` | screen | screens/strategy/guard/forecasts_screen.dart | empty, waiting |
| | `phonepart:FiguresOf` | part | in it | |
| r···j | `phone:GuardiansScreen` | screen | screens/strategy/guard/guardians_screens.dart | empty, waiting |
| r···j | `phone:GuardianScreen` | screen | screens/strategy/guard/guardians_screens.dart | empty, waiting |
| r···j | `phone:IncidentScreen` | screen | screens/strategy/guard/incident_screen.dart | empty, refused, waiting |
| | `phonepart:RemedyWork`, `phonepart:WaysCompared`, `phonepart:HangsOnPlans` | part | in it | |
| ····· | `phone:IncidentsScreen` | screen | screens/strategy/guard/incidents_screen.dart |  |
| ····· | `phone:RemediesScreen` | screen | screens/strategy/guard/incidents_screen.dart | refused |
| r···j | `phone:FactScreen` | screen | screens/strategy/know/fact_screen.dart | empty, refused |
| | `phonesheet:askTitle` | sheet | in it | |
| | `phonepart:ConflictPairs`* | part | in it | |
| r···j | `phone:KnowPage` | screen | screens/strategy/know/know_parts.dart | empty, sending, refused, waiting |
| | `phonesheet:strategy.parts.decision.reason@know_parts` | sheet | in it | |
| r···j | `phone:KnowledgeScreen` | screen | screens/strategy/know/knowledge_screen.dart | empty, waiting |
| r···j | `phone:strategy/know/VersionScreen` | screen | screens/strategy/know/knowledge_screen.dart |  |
| r···j | `phone:strategy/know/OnboardingScreen` | screen | screens/strategy/know/onboarding_screen.dart | empty, sending, refused, waiting |
| | `phonesheet:strategy.know.onboarding.purposeHint` | sheet | in it | |
| r···j | `phone:strategy/know/BrandsScreen` | screen | screens/strategy/know/registers_screens.dart | empty, refused, waiting |
| r···j | `phone:BrandScreen` | screen | screens/strategy/know/registers_screens.dart | empty, waiting |
| r···j | `phone:OfferScreen` | screen | screens/strategy/know/registers_screens.dart | waiting |
| r···j | `phone:AssetsScreen` | screen | screens/strategy/know/registers_screens.dart | empty, waiting |
| r···j | `phone:AssetScreen` | screen | screens/strategy/know/registers_screens.dart | waiting |
| r···j | `phone:FindsScreen` | screen | screens/strategy/look/finds_screens.dart | empty, waiting |
| r···j | `phone:FindScreen` | screen | screens/strategy/look/finds_screens.dart | empty |
| r···j | `phone:ExclusionsScreen` | screen | screens/strategy/look/finds_screens.dart | empty |
| r···j | `phone:ResearchScreen` | screen | screens/strategy/look/research_screens.dart | empty |
| r···j | `phone:ResearchRunScreen` | screen | screens/strategy/look/research_screens.dart | empty |
| r···j | `phone:WatchlistsScreen` | screen | screens/strategy/look/watch_screens.dart | empty |
| r···j | `phone:WatchlistScreen` | screen | screens/strategy/look/watch_screens.dart | empty |
| r···j | `phone:WatchedScreen` | screen | screens/strategy/look/watch_screens.dart | empty, refused, waiting |
| r···j | `phone:CoverageScreen` | screen | screens/strategy/look/watch_screens.dart | empty, refused |
| r···j | `phone:strategy/markets/ExpansionScreen` | screen | screens/strategy/markets/expansion_screens.dart | empty |
| r···j | `phone:EntryScreen` | screen | screens/strategy/markets/expansion_screens.dart | empty |
| r···j | `phone:GapsScreen` | screen | screens/strategy/markets/gaps_screens.dart | empty, waiting |
| r···j | `phone:GapScreen` | screen | screens/strategy/markets/gaps_screens.dart | empty |
| r···j | `phone:MarketListsPage` | screen | screens/strategy/markets/market_desk.dart |  |
| r···j | `phone:MarketRecordPage` | screen | screens/strategy/markets/market_desk.dart |  |
| ····· | `phone:strategy/markets/PaperSheet` | sheet | screens/strategy/markets/market_desk.dart, not reached: its screen was not opened | empty |
| r···j | `phone:MarketsScreen` | screen | screens/strategy/markets/markets_screens.dart | empty |
| r···j | `phone:MarketScreen` | screen | screens/strategy/markets/markets_screens.dart | empty |
| r···j | `phone:PartnersScreen` | screen | screens/strategy/markets/partners_screens.dart | empty, waiting |
| r···j | `phone:PartnerScreen` | screen | screens/strategy/markets/partners_screens.dart | empty |
| r···j | `phone:BriefingScreen` | screen | screens/strategy/office/briefing_screen.dart | empty, refused, waiting |
| | `phonesheet:briefing.grave` | sheet | in it | |
| | `phonepart:HowToldPart`* | part | in it | |
| r···j | `phone:BriefingsScreen` | screen | screens/strategy/office/briefings_screens.dart | empty, refused |
| r···j | `phone:BriefScreen` | screen | screens/strategy/office/briefings_screens.dart |  |
| r···j | `phone:strategy/office/OfficeScreen` | screen | screens/strategy/office/meeting_screen.dart | empty, sending, refused, waiting |
| | `phonesheet:Reports._add` | sheet | in it | |
| | `phonepart:QuestionsAhead`*, `phonepart:MeetingAnswers`* | part | in it | |
| r···j | `phone:strategy/office/TowerScreen` | screen | screens/strategy/office/tower_screen.dart | empty, sending, refused, waiting |
| | `phonepart:StandingPiles`*, `phonepart:StandingLane`*, `phonepart:TowerTile` | part | in it | |
| r···j | `phone:AnalysesScreen` | screen | screens/strategy/plans/analyses_screen.dart | empty, waiting |
| | `phonepart:KindShape`* | part | in it | |
| r···j | `phone:AnalysisScreen` | screen | screens/strategy/plans/analysis_screen.dart | empty, waiting |
| | `phonepart:DrawnLead`*, `phonepart:CaseFigures`*, `phonepart:OwnBooks`* | part | in it | |
| r···j | `phone:ObjectivesScreen` | screen | screens/strategy/plans/goals_part.dart | empty |
| r···j | `phone:strategy/plans/HealthScreen` | screen | screens/strategy/plans/health_screen.dart | empty |
| r···j | `phone:InitiativesScreen` | screen | screens/strategy/plans/initiatives_screen.dart | empty |
| r···j | `phone:strategy/plans/PlanScreen` | screen | screens/strategy/plans/plan_screen.dart | empty |
| | `phonepart:StepMatrix`*, `phonepart:KeyOfWay`*, `phonepart:ObjectiveRow`*, `phonepart:PlanReviews`*, `phonepart:PlanLinks`*, `phonepart:PlanAbout`*, `phonepart:PlanHeld`*, `phonepart:PlanGrounds`*, `phonepart:PlanLead`*, `phonepart:ResultsStanding`*, `phonepart:VersionLight`*, `phonepart:PlanVersions`*, `phonepart:DifferenceCard`* | part | in it | |
| r···j | `phone:strategy/plans/PlansScreen` | screen | screens/strategy/plans/plans_screen.dart | empty, refused |
| | `phonesheet:PlansScreen.chosen` | sheet | in it | |
| | `phonepart:PlansLead`*, `phonepart:PlansInTime`*, `phonepart:PlansCompared`* | part | in it | |
| r···· | `phone:strategy/presence/AdviceScreen` | screen | screens/strategy/presence/advice_screens.dart | empty |
| r···· | `phone:OneAdviceScreen` | screen | screens/strategy/presence/advice_screens.dart | empty |
| r···j | `phone:ChannelsScreen` | screen | screens/strategy/presence/channel_screens.dart | empty |
| r···j | `phone:ChannelScreen` | screen | screens/strategy/presence/channel_screens.dart | empty |
| r···· | `phone:FindingScreen` | screen | screens/strategy/presence/finding_screen.dart |  |
| r···· | `phone:MentionScreen` | screen | screens/strategy/presence/mention_screen.dart | empty |
| r···j | `phone:ReputationScreen` | screen | screens/strategy/presence/reputation_screens.dart | empty, waiting |
| | `phonepart:SpokenOfUs`*, `phonepart:RecurringConcerns`*, `phonepart:MentionsByStanding`* | part | in it | |
| r···j | `phone:BrandScoreScreen` | screen | screens/strategy/presence/score_screen.dart |  |
| | `phonepart:ScoreDays`*, `phonepart:ScoreLead`*, `phonepart:HoldsItBack`*, `phonepart:ScoreParts`*, `phonepart:ScoreCourse`* | part | in it | |
| r···j | `phone:strategy/presence/PresenceScreen` | screen | screens/strategy/presence/site_screens.dart | empty |
| r···j | `phone:strategy/presence/SiteScreen` | screen | screens/strategy/presence/site_screens.dart |  |
| r···j | `phone:RivalChangesScreen` | screen | screens/strategy/rivals/ahead_screens.dart | empty |
| r···j | `phone:EffectScreen` | screen | screens/strategy/rivals/ahead_screens.dart | empty |
| r···j | `phone:RivalAnswerScreen` | screen | screens/strategy/rivals/ahead_screens.dart, not reached: no address and no press led to it | empty |
| r···j | `phone:strategy/rivals/CompareScreen` | screen | screens/strategy/rivals/compare_screen.dart | empty, refused |
| | `phonesheet:strategy.phone.rivals.price`, `phonesheet:phone.choose`, `phonesheet:differences` | sheet | in it | |
| r···j | `phone:RivalScreen` | screen | screens/strategy/rivals/rival_screens.dart | empty |
| r···j | `phone:RivalItemScreen` | screen | screens/strategy/rivals/rival_screens.dart | empty, refused |
| r···j | `phone:RivalsScreen` | screen | screens/strategy/rivals/rivals_screen.dart | empty, refused |
| | `phonepart:LatelyChanged`*, `phonepart:PlaceMark`* | part | in it | |
| r···j | `phone:StrategySettingsScreen` | screen | screens/strategy/settings_screen.dart | empty |
| r···j | `phone:strategy/spend/BudgetScreen` | screen | screens/strategy/spend/budget_screen.dart | empty, waiting |
| | `phonesheet:Title`, `phonesheet:advice.acceptTitle`*, `phonesheet:still.pauseBody` | sheet | in it | |
| | `phonepart:RoomLeft`*, `phonepart:LimitsPanel`*, `phonepart:WorkPanel`*, `phonepart:SourcesPanel`*, `phonepart:BudgetsPart`, `phonepart:WaitingBudget`*, `phonepart:EveryCompany`*, `phonepart:ModelAdvice`*, `phonepart:PausesPart`, `phonepart:SaidFigure`* | part | in it | |
| r···j | `phone:StrategyPage` | screen | screens/strategy/strategy_page.dart | empty, refused |
| | `phonepart:SavedViews`*, `phonepart:StrategyNav` | part | in it | |
| rs··j | `phonesheet:LookFirst.due` | sheet | screens/strategy/board/decisions_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:requests.title` | sheet | screens/strategy/board/decisions_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:open.title` | sheet | screens/strategy/board/session_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:strategy.phone.room.unsettled` | sheet | screens/strategy/board/war_room_screens.dart, on 2 pages |  |
| rs··j | `phonesheet:CenterSwitch.t` | sheet | screens/strategy/center_switch.dart, on 2 pages |  |
| rs··· | `phonesheet:PortfolioScreen.told` | sheet | screens/strategy/group/portfolio_screen.dart, on 2 pages |  |
| rs··j | `phonesheet:makeTitle` | sheet | screens/strategy/know/knowledge_screen.dart, on 2 pages |  |
| rs··j | `phonesheet:statement_form.t` | sheet | screens/strategy/know/statement_form.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:look_words.PageAct` | sheet | screens/strategy/look/look_words.dart, on 23 pages |  |
| rs··j | `phonesheet:watch_forms.ofList` | sheet | screens/strategy/look/watch_forms.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:choose` | sheet | screens/strategy/markets/expansion_screens.dart, on 2 pages |  |
| rs··j | `phonesheet:Comparison.why` | sheet | screens/strategy/markets/expansion_screens.dart, on 2 pages |  |
| ····· | `phonesheet:PaperField.build` | sheet | screens/strategy/markets/market_desk.dart, on 3 pages |  |
| rs··j | `phonesheet:BriefActs.RoundAct` | sheet | screens/strategy/office/brief_head.dart, on 3 pages |  |
| rs··j | `phonesheet:write.title` | sheet | screens/strategy/office/write_brief.dart, on 4 pages |  |
| rs··j | `phonesheet:write.on` | picker | screens/strategy/office/write_brief.dart, on 4 pages |  |
| rs··j | `phonesheet:asked_acts.keepTyped` | sheet | screens/strategy/parts/asked_acts.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:asking.saidIn` | sheet | screens/strategy/parts/asking.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:strategy.parts.decision.reason@decide` | sheet | screens/strategy/parts/decide.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:filters.title@listing` | sheet | screens/strategy/parts/listing.dart, on 91 pages |  |
| rs··j | `phonesheet:CenterList._choose` | sheet | screens/strategy/parts/listing.dart, on 91 pages |  |
| rs··· | `phonesheet:filters.title@narrowed` | sheet | screens/strategy/parts/narrowed.dart, on 2 pages |  |
| rs··j | `phonesheet:strategy.parts.evidence.openOf` | sheet | screens/strategy/parts/statement.dart, on 51 pages |  |
| rs··j | `phonesheet:phone.case` | sheet | screens/strategy/rivals/ahead_screens.dart, on 3 pages |  |
| rs··j | `phonesheet:several_companies.chooseSeveral` | sheet | screens/strategy/several_companies.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:ViewBar.setState` | sheet | screens/strategy/view_bar.dart, on 2 pages |  |
| rs··j | `phonesheet:ViewBar.build` | sheet | screens/strategy/view_bar.dart, on 2 pages |  |
| ····· | `phonesheet:sources_screens._ask` | gone | screens/strategy/fetch/sources_screens.dart |  |
| rswkj | `phonesheet:Comparison.RowTile` | gone | screens/strategy/markets/expansion_screens.dart |  |
| ····· | `phonesheet:form.paper` | gone | screens/strategy/markets/market_desk.dart |  |
| ····· | `phonesheet:ViewBar.ChoiceCell` | gone | screens/strategy/view_bar.dart |  |

## AI workforce and virtual office (94 lines, 182 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `phone:workforce/academy/PaperSheet` | sheet | screens/workforce/academy/academy_drawings.dart, not reached: its screen was not opened | empty |
| r···j | `phone:AcademyScreen` | screen | screens/workforce/academy/academy_screen.dart | empty, waiting |
| | `phonepart:SkillTowers`* | part | in it | |
| r···j | `phone:AddPaperScreen` | screen | screens/workforce/academy/add_paper.dart | empty |
| r···j | `phone:ExercisesScreen` | screen | screens/workforce/academy/exercises_screen.dart | empty |
| | `phonepart:CurriculumForm`, `phonepart:PracticeBooks` | part | in it | |
| r···j | `phone:FeedbackScreen` | screen | screens/workforce/academy/feedback_screen.dart | empty |
| r···j | `phone:LearnerScreen` | screen | screens/workforce/academy/learner_screen.dart | empty |
| | `phonepart:ExerciseRing`*, `phonepart:TrialRow`* | part | in it | |
| r···j | `phone:LessonScreen` | screen | screens/workforce/academy/lesson_screen.dart | empty |
| r···j | `phone:LessonsScreen` | screen | screens/workforce/academy/lessons_screen.dart | empty, refused |
| | `phonepart:LessonForm`* | part | in it | |
| r···j | `phone:workforce/academy/PaperScreen` | screen | screens/workforce/academy/paper_screen.dart | empty |
| r···j | `phone:workforce/academy/PapersScreen` | screen | screens/workforce/academy/papers_screen.dart | empty |
| | `phonepart:PapersLaid`* | part | in it | |
| r···j | `phone:TrialScreen` | screen | screens/workforce/academy/trial_screen.dart | empty |
| r···j | `phone:workforce/cost/BudgetsScreen` | screen | screens/workforce/cost/budgets_screen.dart | empty, refused, waiting |
| | `phonepart:BudgetRow`, `phonepart:PlannedBar`* | part | in it | |
| r···j | `phone:CostScreen` | screen | screens/workforce/cost/cost_screen.dart | empty, waiting |
| | `phonepart:NearestLimit`*, `phonepart:WaitingForMoney` | part | in it | |
| r···j | `phone:CostLinesScreen` | screen | screens/workforce/cost/lines_screen.dart | empty |
| | `phonepart:CallsOfMonth`* | part | in it | |
| r···j | `phone:LoadScreen` | screen | screens/workforce/cost/load_screen.dart | empty, waiting |
| r···j | `phone:OfficeApprovalScreen` | screen | screens/workforce/gov/approval_screen.dart | empty, refused, waiting |
| | `phonesheet:OfficeApprovalScreen.t` | sheet | in it | |
| | `phonepart:LessonTold`, `phonepart:AskedLead`*, `phonepart:WhoseWord`*, `phonepart:AskedInFull`*, `phonepart:WhoDecides`*, `phonepart:WhatHappened`*, `phonepart:MovedSince`* | part | in it | |
| r···j | `phone:OfficeApprovalsScreen` | screen | screens/workforce/gov/approvals_screen.dart | empty, waiting |
| | `phonepart:WaitingForMe`*, `phonepart:WaitingByCenter`*, `phonepart:FirstToDecide`*, `phonepart:AfterIt`* | part | in it | |
| r···j | `phone:EmergencyScreen` | screen | screens/workforce/gov/emergency_screen.dart | empty |
| | `phonepart:WhatToStop`*, `phonepart:RestsNow`*, `phonepart:HoldRow`, `phonepart:TurnRow`* | part | in it | |
| r···j | `phone:workforce/gov/GovernanceScreen` | screen | screens/workforce/gov/governance_screen.dart | empty |
| | `phonepart:LevelsToStandOn`*, `phonepart:Because`*, `phonepart:RuleRow`*, `phonepart:TimeLeft`*, `phonepart:GrantRow` | part | in it | |
| r···j | `phone:TrailScreen` | screen | screens/workforce/gov/trail_screen.dart | empty |
| | `phonepart:TrailScore`*, `phonepart:TrailDays`* | part | in it | |
| r···j | `phone:MemoryItemScreen` | screen | screens/workforce/memory/item_screen.dart | empty, refused, waiting |
| | `phonepart:LifeOfIt`* | part | in it | |
| r···j | `phone:MemoryScreen` | screen | screens/workforce/memory/memory_screen.dart | empty, refused, waiting |
| | `phonesheet:stand` | sheet | in it | |
| | `phonepart:KnownPart`*, `phonepart:KnownRow`*, `phonepart:PreviewPart`*, `phonepart:ReadsByDay`*, `phonepart:TermsDrawn`*, `phonepart:WaitsToBeKept`*, `phonepart:ItemWords`*, `phonepart:WhoHolds`* | part | in it | |
| r···j | `phone:PreferencesScreen` | screen | screens/workforce/memory/preferences_screen.dart | empty |
| | `phonepart:WishesKept`*, `phonepart:WishesOpen`* | part | in it | |
| r···j | `phone:PublicKnowledgeScreen` | screen | screens/workforce/memory/public_screen.dart | empty, refused, waiting |
| | `phonesheet:PublicKnowledgeScreen.ScopePick` | sheet | in it | |
| | `phonepart:CommonShelf`*, `phonepart:CommonWords`* | part | in it | |
| r···j | `phone:EmployeeLookScreen` | screen | screens/workforce/office/look_screens.dart |  |
| r···j | `phone:MyLookScreen` | screen | screens/workforce/office/look_screens.dart | empty, sending, refused |
| r···j | `phone:workforce/office/OfficeScreen` | screen | screens/workforce/office/office_screen.dart | empty |
| | `phonesheet:workforce.parts.stop.stopTitle.work`*, `phonesheet:HowAllStand.officeSay`* | sheet | in it | |
| | `phonepart:OfficeStage`, `phonepart:FigureCard`*, `phonepart:OfficeList`*, `phonepart:AtWorkNow`*, `phonepart:NeedsSomebody`*, `phonepart:HowAllStand`*, `phonepart:PeopleCard`, `phonepart:MeetingsNow`, `phonepart:RoomCard`*, `phonepart:RoomsHere`, `phonepart:FloorsRow`, `phonepart:HousesCard`*, `phonepart:OfficePlan`* | part | in it | |
| r···j | `phone:RoomsScreen` | screen | screens/workforce/office/rooms_screen.dart | empty |
| | `phonesheet:seats.title` | sheet | in it | |
| r···j | `phone:workforce/office/VersionsScreen` | screen | screens/workforce/office/versions_screen.dart | empty |
| r···j | `phone:CountScreen` | screen | screens/workforce/ops/count_screen.dart | empty |
| | `phonepart:CountedRow`, `phonepart:WaitsSince`*, `phonepart:ScheduleRow` | part | in it | |
| r···j | `phone:DayScreen` | screen | screens/workforce/ops/day_screen.dart | empty |
| | `phonesheet:which` | picker | in it | |
| | `phonepart:DueWay`* | part | in it | |
| r···j | `phone:workforce/ops/HealthScreen` | screen | screens/workforce/ops/health_screen.dart | empty, refused, waiting |
| | `phonepart:RunningWay`* | part | in it | |
| r···j | `phone:ScheduleScreen` | screen | screens/workforce/ops/schedule_screen.dart | empty |
| | `phonepart:CameTo`, `phonepart:TimesOfIt`*, `phonepart:EveryTime`* | part | in it | |
| r···j | `phone:SchedulesScreen` | screen | screens/workforce/ops/schedules_screen.dart | empty |
| | `phonesheet:schedules.last` | sheet | in it | |
| | `phonepart:ComingDays`*, `phonepart:HeardOf`*, `phonepart:HoursOfDay`*, `phonepart:ApartKey`*, `phonepart:ScheduleLine`* | part | in it | |
| r···j | `phone:SetScheduleScreen` | screen | screens/workforce/ops/set_schedule.dart | empty |
| | `phonepart:SentenceToSet`*, `phonepart:ChoiceKeys`* | part | in it | |
| r···j | `phone:workforce/ops/TowerScreen` | screen | screens/workforce/ops/tower_screen.dart | empty, waiting |
| | `phonepart:NeedRow`*, `phonepart:WorkWay`*, `phonepart:OfficesWay`*, `phonepart:CountGrid`*, `phonepart:CountLine`, `phonepart:TowersBeside`* | part | in it | |
| r···j | `phone:workforce/parts/QuestionsScreen` | screen | screens/workforce/parts/questions.dart | empty, refused |
| r···j | `phone:EmployeeScreen` | screen | screens/workforce/people/employee_screen.dart | empty, sending |
| | `phonesheet:act`, `phonesheet:title@employee_screen` | sheet | in it | |
| | `phonepart:HoldsOf`, `phonepart:TestedPart`*, `phonepart:WorksWith`*, `phonepart:LevelLead`*, `phonepart:HeldLead`*, `phonepart:OfficerPart`*, `phonepart:LearnedPart`*, `phonepart:SkillsPiece`*, `phonepart:ResultsOfSomebody` | part | in it | |
| r···j | `phone:EmployeesScreen` | screen | screens/workforce/people/employees_screen.dart | empty, refused |
| | `phonepart:TeamNow`*, `phonepart:FellShort`* | part | in it | |
| rs··j | `phone:MoveSheet` | sheet | screens/workforce/people/move_sheet.dart, not reached: its screen was not opened | empty, sending, refused |
| | `phonesheet:ChoiceMenu.build` | sheet | in it | |
| | `phonepart:ChangesList`*, `phonepart:ChooserRow` | part | in it | |
| r···j | `phone:OrganisationScreen` | screen | screens/workforce/people/organisation_screen.dart | empty |
| r···j | `phone:DepartmentScreen` | screen | screens/workforce/people/organisation_screen.dart | empty |
| r···j | `phone:PeopleScreen` | screen | screens/workforce/people/people_screen.dart | empty, sending, refused |
| r···j | `phone:PersonScreen` | screen | screens/workforce/people/person_screen.dart | empty |
| | `phonepart:PersonLead`*, `phonepart:AroundThem`*, `phonepart:MaySayYes`* | part | in it | |
| r···j | `phone:AskScreen` | screen | screens/workforce/plan/ask_screen.dart | empty, refused |
| | `phoneform:ask_screen` | form | in it | |
| | `phonepart:PlanWaits`*, `phonepart:WaysAtOnce`* | part | in it | |
| r···j | `phone:ProjectScreen` | screen | screens/workforce/plan/project_screen.dart | empty |
| r···j | `phone:PlanVersionScreen` | screen | screens/workforce/plan/project_screen.dart, not reached: no address and no press led to it | empty, refused |
| r···j | `phone:ProjectsScreen` | screen | screens/workforce/plan/projects_screen.dart | empty |
| | `phonepart:ProjectsAlong`* | part | in it | |
| r···j | `phone:workforce/quality/AdviceScreen` | screen | screens/workforce/quality/advice_screen.dart | empty |
| | `phonepart:AdviceDrawn`*, `phonepart:AdviceFollowed`* | part | in it | |
| r···j | `phone:ModelsScreen` | screen | screens/workforce/quality/models_screen.dart | empty |
| | `phonepart:ModelLevels`*, `phonepart:ModelEvidence`* | part | in it | |
| r···j | `phone:PerformanceOfScreen` | screen | screens/workforce/quality/performance_of_screen.dart | empty |
| | `phonepart:MeasuresLead`*, `phonepart:LaidBeside`*, `phonepart:MeasureTold`* | part | in it | |
| r···j | `phone:PerformanceScreen` | screen | screens/workforce/quality/performance_screen.dart | empty |
| | `phonepart:MeasureCells`*, `phonepart:MeasureKey`*, `phonepart:MeasureBar`*, `phonepart:MeasureLine`*, `phonepart:OnTheirTables`* | part | in it | |
| r···j | `phone:QualityScreen` | screen | screens/workforce/quality/quality_screen.dart | empty, refused, waiting |
| | `phonepart:WaitingResults`* | part | in it | |
| r···j | `phone:workforce/quality/ReviewScreen` | screen | screens/workforce/quality/review_screen.dart | empty, waiting |
| | `phonesheet:title@review_screen` | sheet | in it | |
| | `phonepart:TwoResults`*, `phonepart:VerdictToGive`*, `phonepart:VerdictGiven`*, `phonepart:VerdictOfAnother`* | part | in it | |
| r···j | `phone:ReviewsScreen` | screen | screens/workforce/quality/reviews_screen.dart | empty, waiting |
| | `phonepart:WithWhom`* | part | in it | |
| r···j | `phone:QualityRulesScreen` | screen | screens/workforce/quality/rules_screen.dart | empty |
| | `phonepart:StrictStairs`* | part | in it | |
| r···j | `phone:OfficeSettingsScreen` | screen | screens/workforce/shell/settings_screen.dart | empty |
| | `phonepart:DoorMark`*, `phonepart:OfficeDoors`* | part | in it | |
| r···j | `phone:SkillReviewsScreen` | screen | screens/workforce/skills/reviews_screen.dart | empty, waiting |
| r···j | `phone:SkillScreen` | screen | screens/workforce/skills/skill_screen.dart | empty |
| r···j | `phone:SkillsScreen` | screen | screens/workforce/skills/skills_screen.dart | empty, waiting |
| r···j | `phone:workforce/studio/CompareScreen` | screen | screens/workforce/studio/compare_screen.dart, not reached: no address and no press led to it | empty |
| | `phonepart:VersionsMeet`* | part | in it | |
| r···j | `phone:NewEmployeeScreen` | screen | screens/workforce/studio/new_employee_screen.dart | empty |
| r···j | `phone:PreviewScreen` | screen | screens/workforce/studio/preview_screen.dart, not reached: no address and no press led to it | empty, refused |
| rs··j | `phone:workforce/studio/_Sheet` | sheet | screens/workforce/studio/step_drawings.dart, not reached: its screen was not opened |  |
| r···j | `phone:StepScreen` | screen | screens/workforce/studio/steps.dart | empty |
| | `phonepart:AnswerDrawn`* | part | in it | |
| r···j | `phone:StudioScreen` | screen | screens/workforce/studio/studio_screen.dart | empty, refused |
| | `phonepart:ProposalsPart`, `phonepart:ApproversPart`, `phonepart:StageRoad`* | part | in it | |
| r···j | `phone:TemplatesScreen` | screen | screens/workforce/studio/templates_screen.dart | empty |
| r···j | `phone:TemplateScreen` | screen | screens/workforce/studio/templates_screen.dart | empty |
| r···j | `phone:workforce/studio/VersionScreen` | screen | screens/workforce/studio/version_screen.dart | empty, refused |
| | `phonepart:WayOfOne`* | part | in it | |
| r···j | `phone:CallMeetingScreen` | screen | screens/workforce/talk/call_meeting.dart | empty |
| | `phoneform:call_meeting` | form | in it | |
| r···j | `phone:MeetingScreen` | screen | screens/workforce/talk/meeting_screen.dart | empty |
| | `phonepart:PointOfMinutes`, `phonepart:PointsCard`, `phonepart:OnTheTableEdge`*, `phonepart:RecordCard`, `phonepart:WhoTookPart`, `phonepart:MeetingLead`* | part | in it | |
| r···j | `phone:MeetingsScreen` | screen | screens/workforce/talk/meetings_screen.dart | empty |
| | `phonepart:Seats`*, `phonepart:SeatsInWords`*, `phonepart:TableOfSeats`*, `phonepart:MeetingDays`* | part | in it | |
| r···j | `phone:MessageScreen` | screen | screens/workforce/talk/message_screen.dart | empty |
| | `phonepart:MessageWhole`, `phonepart:BecameWork`* | part | in it | |
| r···j | `phone:workforce/talk/MessagesScreen` | screen | screens/workforce/talk/messages_screen.dart | empty |
| | `phonepart:MessageDays`* | part | in it | |
| r···j | `phone:MyAssistantScreen` | screen | screens/workforce/talk/my_assistant_screen.dart | empty |
| | `phonepart:EmptyPlace`*, `phonepart:MyAssistant`*, `phonepart:WayToWork`*, `phonepart:NoAssistantYet`*, `phonepart:WaitsForMe`*, `phonepart:MaySeeAndUse`*, `phonepart:HoldsAlways`* | part | in it | |
| r···j | `phone:GiveWorkScreen` | screen | screens/workforce/work/give_work.dart | empty, refused |
| | `phonepart:SentenceField`*, `phonepart:WhomPiece`* | part | in it | |
| r···j | `phone:MineScreen` | screen | screens/workforce/work/mine_screen.dart | empty, waiting |
| r···j | `phone:OrderScreen` | screen | screens/workforce/work/order_screen.dart | empty |
| | `phonepart:WorkIsHeld`*, `phonepart:AnswerHere`, `phonepart:RunSteps`*, `phonepart:RunsBefore`*, `phonepart:AroundIt`, `phonepart:SaidOfIt`, `phonepart:AimOfIt`*, `phonepart:StepBeads`* | part | in it | |
| r···j | `phone:ResultScreen` | screen | screens/workforce/work/result_screen.dart | empty |
| | `phonepart:ResultCounts`* | part | in it | |
| r···j | `phone:ResultsScreen` | screen | screens/workforce/work/results_screen.dart | empty |
| | `phonepart:ResultDays`* | part | in it | |
| r···j | `phone:WorkScreen` | screen | screens/workforce/work/work_screen.dart | empty |
| | `phonepart:WorkColumns`*, `phonepart:WaitsForYou`*, `phonepart:WorkLines`* | part | in it | |
| r···j | `phone:WorkforcePage` | screen | screens/workforce/workforce_page.dart | refused |
| | `phonesheet:OfficeBar.setState`, `phonesheet:workforce.shell.saved` | sheet | in it | |
| | `phonepart:ClosedOffice`*, `phonepart:HeldNote`*, `phonepart:OfficeBar`, `phonepart:WorkforceNav` | part | in it | |
| rs··j | `phonesheet:workforce.parts.stop.reason` | sheet | screens/workforce/parts/put_to_rest.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:leftOver` | sheet | screens/workforce/people/hand_over.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:handTitle@hand_over` | sheet | screens/workforce/people/hand_over.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:handTitle@hand_over~2` | sheet | screens/workforce/people/hand_over.dart, not reached: it is on no screen that is known |  |
| ····· | `phonesheet:new.whose` | sheet | screens/workforce/studio/begin_with.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:title@skills_field` | sheet | screens/workforce/studio/skills_field.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:meeting.parts.write` | sheet | screens/workforce/talk/meeting_acts.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:write_message.writeMessage` | sheet | screens/workforce/talk/write_message.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonesheet:give.whoLegend` | sheet | screens/workforce/work/give_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonesheet:DuePick._other` | picker | screens/workforce/work/give_parts.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phone:_Sheet` | gone | screens/workforce/office/office_plan.dart |  |
| ····· | `phonesheet:CountsCard.SignMark` | gone | screens/workforce/office/office_pieces.dart |  |

## Enterprise center (V7) (62 lines, 94 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| r···j | `phone:AreaScreen` | screen | screens/enterprise/area_screen.dart | empty |
| r···j | `phone:BeginImprovementScreen` | screen | screens/enterprise/assure/begin_improvement_screen.dart | empty |
| r···j | `phone:ImprovementScreen` | screen | screens/enterprise/assure/improvement_screen.dart, not reached: no address and no press led to it | empty |
| | `phonepart:WorthSaid`* | part | in it | |
| r···j | `phone:LeakScreen` | screen | screens/enterprise/assure/leak_screen.dart, not reached: no address and no press led to it |  |
| r···j | `phone:ConnectorsScreen` | screen | screens/enterprise/builder/connectors_screen.dart | empty, refused, waiting |
| r···j | `phone:enterprise/builder/VersionScreen` | screen | screens/enterprise/builder/version_screen.dart, not reached: no address and no press led to it | empty, refused, waiting |
| r···j | `phone:PriceRulesScreen` | screen | screens/enterprise/commerce/price_rules_screen.dart | empty, waiting |
| | `phonepart:StoresOfRules`* | part | in it | |
| r···j | `phone:AccountScreen` | screen | screens/enterprise/connect/account_screen.dart | empty, refused, waiting |
| | `phonepart:RightOfAccount`*, `phonepart:StorageOfAccount`*, `phonepart:WordsNobodyKnows`* | part | in it | |
| r···j | `phone:CatalogueScreen` | screen | screens/enterprise/connect/catalogue_screen.dart | empty |
| | `phonepart:SocketRow`*, `phonepart:SocketKey`* | part | in it | |
| r···j | `phone:ConnectScreen` | screen | screens/enterprise/connect/connect_screen.dart, not reached: no address and no press led to it | empty |
| r···j | `phone:HoldersScreen` | screen | screens/enterprise/connect/holders_screen.dart | empty |
| | `phonesheet:enterprise.center.holders.shownN` | sheet | in it | |
| | `phonepart:RightMark`* | part | in it | |
| r···j | `phone:HostsScreen` | screen | screens/enterprise/connect/hosts_screen.dart | empty, refused, waiting |
| r···j | `phone:KeepingScreen` | screen | screens/enterprise/connect/keeping_screen.dart | empty, sending, refused |
| r···j | `phone:ProviderScreen` | screen | screens/enterprise/connect/provider_screen.dart | empty, waiting |
| | `phonepart:HowFarBack`* | part | in it | |
| r···j | `phone:SeenPage` | screen | screens/enterprise/connect/seen_page.dart, not reached: no address and no press led to it | empty, refused |
| r···j | `phone:enterprise/connect/SourceScreen` | screen | screens/enterprise/connect/source_screen.dart, not reached: no address and no press led to it | empty, refused |
| r···j | `phone:StopsScreen` | screen | screens/enterprise/connect/stops_screen.dart | empty |
| r···j | `phone:EnterprisePage` | screen | screens/enterprise/enterprise_page.dart | empty, refused |
| | `phonepart:EnterpriseNav`, `phonepart:Notice` | part | in it | |
| r···j | `phone:FileScreen` | screen | screens/enterprise/files/file_screen.dart, not reached: no address and no press led to it | empty, sending, refused, waiting |
| | `phonesheet:undoTitle`*, `phonesheet:given`*, `phonesheet:letGoTitle`* | sheet | in it | |
| | `phoneform:file_screen`* | form | in it | |
| | `phonepart:FileLines`* | part | in it | |
| r···j | `phone:FilesScreen` | screen | screens/enterprise/files/files_screen.dart | empty, sending, refused, waiting |
| | `phonesheet:source.open`, `phonesheet:bring.title` | sheet | in it | |
| | `phonepart:ReachLanes`*, `phonepart:NextFile`* | part | in it | |
| r···j | `phone:EventScreen` | screen | screens/enterprise/hub/event_screen.dart | empty |
| | `phonepart:EventWay`*, `phonepart:HeardBy`* | part | in it | |
| r···j | `phone:EventsScreen` | screen | screens/enterprise/hub/events_screen.dart | empty |
| | `phonepart:EventDays`*, `phonepart:EventRow`*, `phonepart:HubHealth` | part | in it | |
| r···j | `phone:FollowsScreen` | screen | screens/enterprise/hub/follows_screen.dart | empty, sending, refused |
| | `phonepart:KindsSetOff`* | part | in it | |
| r···j | `phone:enterprise/hub/MessagesScreen` | screen | screens/enterprise/hub/messages_screen.dart | empty, refused, waiting |
| | `phonepart:ThreadsAtDoors`*, `phonepart:DoorLane`*, `phonepart:NextAtDoors`* | part | in it | |
| r···j | `phone:HangsOnScreen` | screen | screens/enterprise/keep/hangs_on_screen.dart | empty |
| | `phonepart:HoursWithout`* | part | in it | |
| r···j | `phone:enterprise/keep/PlanScreen` | screen | screens/enterprise/keep/plan_screen.dart, not reached: no address and no press led to it | empty, waiting |
| | `phonepart:FirstHours`*, `phonepart:WhatIsDone`*, `phonepart:WhoIsCalled`*, `phonepart:WhatItChanges`*, `phonepart:Trials`*, `phonepart:VersionsBefore`* | part | in it | |
| r···j | `phone:enterprise/keep/PlansScreen` | screen | screens/enterprise/keep/plans_screen.dart | empty |
| | `phonepart:BackInTime`*, `phonepart:BackInTimeKey`*, `phonepart:HowSoon`*, `phonepart:WantedPlan`* | part | in it | |
| r···j | `phone:ProcedureScreen` | screen | screens/enterprise/keep/procedure_screen.dart, not reached: no address and no press led to it | empty, waiting |
| | `phonepart:WhenItHeld`*, `phonepart:ProcedureChanges`*, `phonepart:HowFollowed`* | part | in it | |
| r···j | `phone:WriteProcedureScreen` | screen | screens/enterprise/keep/write_procedure_screen.dart | empty |
| r···j | `phone:MatchScreen` | screen | screens/enterprise/links/match_screen.dart | empty |
| | `phonepart:FaceToFace`* | part | in it | |
| r···j | `phone:MatchesScreen` | screen | screens/enterprise/links/matches_screen.dart | empty |
| | `phonepart:MatchRow`* | part | in it | |
| r···· | `phone:ThingScreen` | screen | screens/enterprise/links/thing_screen.dart | empty |
| | `phonepart:Strand`* | part | in it | |
| r···j | `phone:ExperimentScreen` | screen | screens/enterprise/marketing/experiment_screen.dart, not reached: no address and no press led to it |  |
| r···j | `phone:ExperimentsScreen` | screen | screens/enterprise/marketing/experiments_screen.dart | empty, waiting |
| | `phonepart:HowCompared`* | part | in it | |
| r···j | `phone:ThemesScreen` | screen | screens/enterprise/marketing/themes_screen.dart | empty, waiting |
| r···j | `phone:ProcessesScreen` | screen | screens/enterprise/ops/processes_screen.dart | empty |
| | `phonepart:ProcessNext`*, `phonepart:AgreedNow`*, `phonepart:WhatWouldChange`*, `phonepart:ProcessTargets`*, `phonepart:ProcessThoughts`*, `phonepart:WayAgreed`* | part | in it | |
| r···j | `phone:enterprise/plan/BudgetScreen` | screen | screens/enterprise/plan/budget_screen.dart, not reached: no address and no press led to it | empty, waiting |
| | `phonepart:WhereItGoes`*, `phonepart:WhatItPlans`*, `phonepart:YearAgainst`* | part | in it | |
| r···j | `phone:BudgetsOfCompanyScreen` | screen | screens/enterprise/plan/budgets_of_company_screen.dart | empty, waiting |
| | `phonepart:BudgetYears`* | part | in it | |
| r···j | `phone:EnterpriseSettingsScreen` | screen | screens/enterprise/settings_screen.dart | empty |
| r···j | `phone:SupplyRulesScreen` | screen | screens/enterprise/supply/supply_rules_screen.dart | empty, waiting |
| r···j | `phone:CostRulesScreen` | screen | screens/enterprise/tech/cost_rules_screen.dart | empty, waiting |
| r···j | `phone:enterprise/tech/PlanScreen` | screen | screens/enterprise/tech/plan_screen.dart, not reached: no address and no press led to it | empty |
| | `phonepart:Skyline`* | part | in it | |
| r···j | `phone:enterprise/tech/PlansScreen` | screen | screens/enterprise/tech/plans_screen.dart | empty, waiting |
| | `phonepart:Street`* | part | in it | |
| r···j | `phone:enterprise/terms/AgreementScreen` | screen | screens/enterprise/terms/agreement_screen.dart, not reached: no address and no press led to it | empty |
| r···j | `phone:enterprise/terms/AgreementsScreen` | screen | screens/enterprise/terms/agreements_screen.dart | empty, waiting |
| | `phonepart:StairOfEnds`* | part | in it | |
| r···j | `phone:enterprise/ties/CaseScreen` | screen | screens/enterprise/ties/case_screen.dart | empty |
| | `phonepart:BothSides`*, `phonepart:KeptBack`*, `phonepart:CaseSteps`*, `phonepart:CaseDecision`* | part | in it | |
| r···j | `phone:enterprise/ties/CasesScreen` | screen | screens/enterprise/ties/cases_screen.dart | empty, waiting |
| | `phonepart:CasesOverDays`* | part | in it | |
| r···j | `phone:MoneyScreen` | screen | screens/enterprise/ties/money_screen.dart | empty |
| | `phonepart:WayToBank`*, `phonepart:BesideTheWay`*, `phonepart:CannotBeTied`* | part | in it | |
| r···j | `phone:TolerancesScreen` | screen | screens/enterprise/ties/tolerances_screen.dart | empty, waiting |
| | `phonepart:Gates`*, `phonepart:OneOrTwo`* | part | in it | |
| r···j | `phone:WayScreen` | screen | screens/enterprise/ties/way_screen.dart | empty |
| | `phonesheet:pages.way`* | sheet | in it | |
| | `phonepart:WayStations`*, `phonepart:WayDisagrees`*, `phonepart:SaleWords`* | part | in it | |
| r···· | `phone:AlertScreen` | screen | screens/enterprise/tower/alert_screen.dart | empty |
| r···j | `phone:enterprise/tower/RequestScreen` | screen | screens/enterprise/tower/request_screen.dart, not reached: no address and no press led to it | empty, waiting |
| r···j | `phone:WeightsScreen` | screen | screens/enterprise/tower/weights_screen.dart | empty, waiting |
| r···j | `phone:AccountsScreen` | screen | screens/enterprise/treasury/accounts_screen.dart | empty |
| | `phonepart:AccountsFree`*, `phonepart:AccountCard` | part | in it | |
| r···j | `phone:AuthorityScreen` | screen | screens/enterprise/trust/authority_screen.dart | empty, refused, waiting |
| | `phonepart:BeadStrings`*, `phonepart:BelievedLead`*, `phonepart:SourcesOf`*, `phonepart:BeforeAfter`* | part | in it | |
| r···j | `phone:ConflictScreen` | screen | screens/enterprise/trust/conflict_screen.dart, not reached: no address and no press led to it | empty |
| r···j | `phone:enterprise/trust/QuestionsScreen` | screen | screens/enterprise/trust/questions_screen.dart | empty, sending, refused, waiting |
| | `phonepart:ChangesLead`*, `phonepart:ChangeInHand`*, `phonepart:SourceChanges`* | part | in it | |
| r···j | `phone:ViewPage` | screen | screens/enterprise/views/view_page.dart | empty, refused |
| | `phonepart:ViewOpening`*, `phonepart:OtherFigures`*, `phonepart:CoverageLine` | part | in it | |
| r···j | `phone:KeptScenarioScreen` | screen | screens/enterprise/whatif/kept_screen.dart, not reached: no address and no press led to it | empty, sending, refused |
| | `phonesheet:KeptScenarioScreen._board`*, `phonesheet:KeptScenarioScreen._forget`* | sheet | in it | |
| r···· | `phone:QuestionScreen` | screen | screens/enterprise/whatif/question_screen.dart | empty, sending, refused |
| | `phonesheet:QuestionScreen._keep`, `phonesheet:QuestionScreen._addPart` | sheet | in it | |
| | `phonepart:LeverRows`*, `phonepart:LeverRow`*, `phonepart:TriedBox`* | part | in it | |
| rs··· | `phonesheet:view_file._asking` | sheet | screens/enterprise/views/view_file.dart, not reached: it is on no screen that is known |  |
| rs··· | `phonesheet:view_filters.ChoiceCell` | sheet | screens/enterprise/views/view_filters.dart, not reached: it is on no screen that is known |  |

## Settings and administration (27 lines, 28 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| ····· | `phone:AccountSyncScreen` | screen | screens/account_sync_screen.dart | empty, sending, refused, waiting |
| | `phonetabs:AccountSyncScreen.build` | tabs | in it | |
| | `phonepart:AccountChoice`, `phonepart:AccountHealthNote`, `phonepart:InvoiceLines` | part | in it | |
| r···· | `phone:AlertRulesScreen` | screen | screens/alert_rules_screen.dart | empty, sending, refused |
| | `phonesheet:Alert.build` | sheet | in it | |
| | `phonetabs:AlertRulesScreen.build` | tabs | in it | |
| r···· | `phone:screens/BrandsScreen` | screen | screens/brands_screen.dart | empty, refused |
| rs··· | `phone:_BrandSheet` | sheet | screens/brands_screen.dart, not reached: its screen was not opened | empty, refused |
| rs··· | `phone:_RuleSheet` | sheet | screens/brands_screen.dart, not reached: its screen was not opened | empty, refused |
| r···· | `phone:ComparisonScreen` | screen | screens/comparison_screen.dart | empty, sending, refused |
| | `phonesheet:run` | sheet | in it | |
| | `phonetabs:ComparisonScreen.Scaffold` | tabs | in it | |
| | `phonepart:LeadOfBooks`* | part | in it | |
| r···· | `phone:DataQualityScreen` | screen | screens/data_quality_screen.dart | loading, error, forbidden, offline, old, empty, waiting |
| | `phonepart:SpoiltFigures`*, `phonepart:FoundHeaps`* | part | in it | |
| r···· | `phone:ErrorsScreen` | screen | screens/errors_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| | `phonesheet:errors.moves.ignored` | sheet | in it | |
| | `phoneform:errors_screen` | form | in it | |
| | `phonepart:LegalWorkHealth` | part | in it | |
| r···· | `phone:FilesSetAsideScreen` | screen | screens/files_set_aside_screen.dart | empty, waiting |
| | `phonesheet:FilesSetAsideScreen._decide` | sheet | in it | |
| | `phonetabs:FilesSetAsideScreen.build` | tabs | in it | |
| | `phonepart:FileSieve`* | part | in it | |
| r···· | `phone:OdooAccountsScreen` | screen | screens/odoo_accounts_screen.dart | loading, error, forbidden, offline, old, empty, refused |
| | `phonepart:ProtocolRow`*, `phonepart:ReleaseRow`*, `phonepart:AccountOutlet`*, `phonepart:PrivateOdooCard` | part | in it | |
| r···· | `phone:PersonPermissionsScreen` | screen | screens/person_permissions_screen.dart, not reached: no address and no press led to it | empty, refused, waiting |
| | `phonesheet:state.inherit`* | sheet | in it | |
| r···· | `phone:RecoveriesScreen` | screen | screens/recoveries_screen.dart | empty, refused, waiting |
| | `phonesheet:RecoveriesScreen._open`, `phonesheet:recovery.terms.change` | sheet | in it | |
| | `phonetabs:RecoveriesScreen.build` | tabs | in it | |
| r···· | `phone:RecoveryScreen` | screen | screens/recovery_screen.dart | empty, waiting |
| r···· | `phone:SettingsScreen` | screen | screens/settings_screen.dart | empty, refused, waiting |
| | `phonepart:LockRings`*, `phonepart:ThemePages`* | part | in it | |
| r···· | `phone:UserFormScreen` | screen | screens/user_form_screen.dart | empty, refused |
| r···· | `phone:SetPasswordScreen` | screen | screens/user_form_screen.dart, not reached: no address and no press led to it | empty, refused |
| r···· | `phone:UsersScreen` | screen | screens/users_screen.dart | loading, error, forbidden, offline, old, empty, refused, waiting |
| | `phonesheet:UsersScreen._act` | sheet | in it | |
| rs··· | `phonesheet:BrandsScreen._write` | sheet | screens/brands_screen.dart, on 3 pages |  |
| rs··· | `phonesheet:BrandsScreen._addRule` | sheet | screens/brands_screen.dart, on 3 pages |  |
| rs··· | `phonesheet:app.cancel` | sheet | screens/settings_pieces.dart, on 5 pages, not reached: no press led to it |  |
| rs··· | `phonesheet:users.roleLabel` | sheet | screens/user_form_screen.dart, on 2 pages |  |
| rs··· | `phonetabs:BrandsScreen.Scaffold` | tabs | screens/brands_screen.dart, on 3 pages |  |
| rs··· | `phoneform:brands_screen` | form | screens/brands_screen.dart, on 3 pages |  |
| rs··· | `phoneform:user_form_screen` | form | screens/user_form_screen.dart, on 2 pages |  |
| ····· | `phone:screens/data_quality_screen/_FilterSheet` | gone | screens/data_quality_screen.dart |  |
| rswkj | `phonesheet:BrandsScreen._create` | gone | screens/brands_screen.dart |  |
| rswkj | `phonesheet:BrandsScreen._edit` | gone | screens/brands_screen.dart |  |

## Between the centers (6 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `phonesheet:hint.index` | sheet | widgets/metric_hint.dart, on 495 pages |  |
| rs··j | `phonesheet:ranking.export` | sheet | widgets/ranking.dart, on 3 pages |  |
| rs··j | `phonesheet:ranking.order` | sheet | widgets/ranking.dart, on 3 pages |  |
| rs··j | `phonetabs:OwnPage.build` | tabs | widgets/own_page.dart, on 22 pages |  |
| rswkj | `phonesheet:ranking.exportAll` | gone | widgets/ranking.dart |  |
| ····· | `phonesheet:RankingPanel._metricName` | gone | widgets/ranking.dart |  |
