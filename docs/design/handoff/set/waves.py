"""The pieces that were not begun, cut into parts a designer carries to the end. Read by wave.py."""

def more(piece_):
    def piece(*args, parts=(), **more_):
        small = []
        for pages, say in parts:
            some = pages.split(' | ')
            small += [(one, say if at == 0 or say.startswith('Each ') or say.startswith('Opened as') else '') for at, one in enumerate(some)]
        piece_(*args, parts=small, **more_)

    L = 'The names here are without `legal.`.'
    S = 'The names here are without `strategy.`.'
    W = 'The names here are without `workforce.`. The building of the virtual office and the pages it is arranged on keep their design.'
    E = 'The names here are without `enterprise.`.'
    brief = lambda key: f'Read docs/design/handoff/pieces/{key}.md and the brief of the centre beside it first: what the pages are asked, and what to watch. '
    F = 'Built before the owner\'s last word.'

    piece('dl4', 'legal', 8516, 'products, borders and the advisers (27 pages)', say=brief('dl4') + L, parts=[
        ('`products`, `product`, `product-file`, `product-parties` | `product-reports`, `product-report`, `product-recalls`, `product-recall`', ''),
        ('`cross-border`, `crossing-class`, `crossing-document`, `expansion`, `expansionStudy` | `advisors`, `advisor`, `engagements`, `engagement`, `pack`', ''),
        ('`portal`, `portal.room`, `portal.papers`, `portal.requests`, `portal.reports` | `portal.review`, `portal.reviews`, `portal.notes`, `portal.log`', 'Opened as the adviser and not as the owner; on a phone from the first page to the handing in.'),
    ], judge=[
        ('`products` and every `product…`, `cross-border`, `crossing-class`, `crossing-document`, `expansion`, `expansionStudy`', ''),
        ('`advisors`, `advisor`, `engagements`, `engagement`, `pack`, `portal` and every `portal.…`', ''),
    ])
    piece('ds2', 'strategy', 8517, 'markets, partners, chances, the group and what goes wrong (27 pages)', say=brief('ds2') + S, parts=[
        ('`markets`, `market`, `entry`, `expansion` | `partners`, `partner`, `opportunities`, `opportunity`', ''),
        ('`portfolio`, `portfolioRecords`, `portfolioRecord`, `portfolioCompare`, `portfolioCapital` | `capitalOptions`, `capitalOption`, `initiatives`, `forecasts`', ''),
        ('`papers`, `paper`, `analyses`, `analysis`, `guard`, `guardian` | `incidents`, `incident`, `remedies`, `site`, and whatever page of the centre has no line in any file of `done/`', ''),
    ], judge=[
        ('`markets`, `market`, `entry`, `expansion`, `partners`, `partner`, `opportunities`, `opportunity`, `papers`, `paper`, `analyses`, `analysis`, `initiatives`, `forecasts`', ''),
        ('`portfolio…`, `capitalOption…`, `guard`, `guardian`, `incidents`, `incident`, `remedies`, `site`', ''),
    ])
    piece('dw2', 'workforce', 8518, 'costs, quality, memory, projects, schedules and the rules (26 pages)', say=brief('dw2') + W, parts=[
        ('`projects`, `projects.item`, `schedules`, `schedules.item`, `health` | `costs`, `costs.budgets`, `costs.lines`, `costs.load`', ''),
        ('`quality`, `quality.item`, `quality.reviews`, `quality.rules` | `performance`, `performance.item`, `performance.advice`, `models`', ''),
        ('`memory`, `memoryItem`, `preferences`, `publicKnowledge`, `governance` | `emergency`, `trail`, `settings`, `assistant`', ''),
    ], judge=[
        ('`projects`, `schedules`, `health`, `costs` and every page under them', ''),
        ('`quality`, `performance`, `models`, `memory`, `memoryItem`, `preferences`, `publicKnowledge`, `governance`, `emergency`, `trail`, `settings`, `assistant` and every page under them', ''),
    ])
    piece('dn2', 'enterprise', 8519, 'what is connected, what came in, and what is matched (27 pages)', say=brief('dn2') + E, parts=[
        ('`connect` with its steps, `consent`, `catalogue`, `provider`, `accounts` | `source`, `holders`, `hosts`, `keeping`, `stops`', ''),
        ('`account` with its tabs, sixteen dialogs and fourteen questions, `connectors`, `connector.version`, `connector.writing` | `events`, `event`, `messages`, `follows`, `files`, `file`', ''),
        ('`matches`, `match`, `thing`, `cases`, `case` | `money`, `money.way`, `tolerances`, `authority`, `conflict`, `questions`', ''),
    ], judge=[
        ('`connect`, `consent`, `catalogue`, `provider`, `account`, `accounts`, `source`, `holders`, `hosts`, `keeping`, `stops`, `connectors`, `connector.…`', ''),
        ('`events`, `event`, `messages`, `follows`, `files`, `file`, `matches`, `match`, `thing`, `cases`, `case`, `money`, `money.way`, `tolerances`, `authority`, `conflict`, `questions`', ''),
    ])
    piece('dn3', 'enterprise', 8520, 'the records that people write (29 pages)', say=brief('dn3') + E, parts=[
        ('`improvement`, `improvement.new`, `leak`, `price_rules` | `experiments`, `experiment`, `creative_themes`, `supply_rules`, `cost_rules`', ''),
        ('`project_plans`, `project_plan`, `processes`, `budgets`, `budget` | `agreements`, `agreement`, `things_we_need`, `plans`, `plan`', ''),
        ('`procedure`, `procedure.new`, `procedure.writing`, and whatever page of the centre has no line in any file of `done/`', 'Then hold the three parts of the piece beside each other: a rule, a plan and an agreement look like one house, and yet each like what it is.'),
    ], judge=[
        ('`improvement…`, `leak`, `price_rules`, `experiments`, `experiment`, `creative_themes`, `supply_rules`, `cost_rules`, `processes`', ''),
        ('`project_plan…`, `budgets`, `budget`, `agreements`, `agreement`, `things_we_need`, `plans`, `plan`, `procedure…`', ''),
    ])
    piece('dp0', 'shared', 8521, 'what all pages share, what is printed, and what is sent', say=brief('dp0'), parts=[
        ('the parts of `components/ui`, `components/ui/table`, `components/layout`, `components/current` and the round of the page (`components/frame`, `SideNav`, `TopBar`)', 'Each seen alone and in place; what is wrong for everybody is mended here once. Their lines stand under `shared`.'),
        ('the drawings (`components/charts`, `components/marks` and what stands beside them)', 'Each with the longest words, the largest figures, below nought, with one point and with none.'),
        ('the nine papers and every file the server draws (`backend/resources/views/**`), the letters and notices by mail', 'Lines called `paper:`, `file:` and `letter:`. They are proven by `tools/screens/prove-files.mjs`.'),
    ], judge=[
        ('the parts of `components/**` and `composables/**` that `mine.mjs dp0` names, but the drawings', ''),
        ('the drawings (`components/charts`, `components/marks`, and what stands beside them)', ''),
        ('the papers, files and letters', 'Open each as it is drawn: the PDF page by page, the sheet, the letter without its pictures.'),
    ])

    P = lambda key: f'Read docs/design/handoff/pieces/_phone.md and docs/design/handoff/pieces/{key}.md first. '
    piece('mb0', 'sales', 8531, 'the app: trade, the assistant, and the way in (30 screens; centres `sales`, `customers`, `stock`, `supply`, `forecasts`, `assistant`, `entrance`, each with its own files)', phone=True, say=P('mb0'), parts=[
        ('ShellScreen (the frame of the whole app: its bar, its map, its switch of companies), LockScreen, LoginScreen | TwoFactorScreen, SecondFactorScreen, ForcePasswordScreen, SetupScreen, UnreachedScreen, UpdateScreen, WayBackScreen, StopRecoveryScreen', ''),
        ('SalesScreen, OrdersScreen, CustomersScreen, CustomerDetailScreen | InventoryScreen, ProductsScreen, StockScreen, DeliveriesScreen, PurchaseOrdersScreen, PurchaseOrderDetailScreen, SuppliersScreen, SupplierDetailScreen', ''),
        ('BudgetsScreen, OutlookScreen, ReorderScreen, WhatIfScreen, AssistantScreen, ConversationScreen, NotificationsScreen', ''),
    ], judge=[
        ('the frame, the way in, the assistant and the notices', ''),
        ('sales, customers, stock, supply and forecasts', ''),
    ])
    piece('mc0', 'settings', 8532, 'the app: the settings and the closing of the books (29 screens; centres `settings` and `closing`, each with its own files)', phone=True, say=P('mc0'), parts=[
        ('SettingsScreen, UsersScreen, UserFormScreen, PersonPermissionsScreen, SetPasswordScreen, OdooAccountsScreen, AccountSyncScreen | DataQualityScreen, ErrorsScreen, AlertRulesScreen, BrandsScreen, ComparisonScreen, FilesSetAsideScreen, RecoveriesScreen, RecoveryScreen', ''),
        ('ClosingScreen, ClosingPeriodScreen, ClosingPeopleScreen, ClosingFindingScreen, ClosingCleanChecksScreen, AuditScreen, AuditPage | AuditYearScreen, AuditCheckScreen, AuditComparisonScreen, AuditDutiesScreen, AuditFindingScreen, OwnFindingScreen, AuditRecordPage', ''),
    ], judge=[
        ('SettingsScreen, UsersScreen, UserFormScreen, PersonPermissionsScreen, SetPasswordScreen, OdooAccountsScreen, AccountSyncScreen, DataQualityScreen, ErrorsScreen, AlertRulesScreen, BrandsScreen, ComparisonScreen, FilesSetAsideScreen, RecoveriesScreen, RecoveryScreen', ''),
        ('ClosingScreen, ClosingPeriodScreen, ClosingPeopleScreen, ClosingFindingScreen, ClosingCleanChecksScreen, AuditScreen, AuditPage, AuditYearScreen, AuditCheckScreen, AuditComparisonScreen, AuditDutiesScreen, AuditFindingScreen, OwnFindingScreen, AuditRecordPage', ''),
    ])
    piece('ml0', 'legal', 8533, 'the app: the front rooms of the law, its risks and its cases (27 screens)', phone=True, say=P('ml0') + 'The web of these pages is of `dl0`.', parts=[
        ('LegalPage, ControlTowerScreen, StatusScreen, DutyScreen, CalendarScreen | InboxScreen, EverybodysWorkScreen, ApprovalsScreen, OutsideScreen, WorkspaceScreen', 'First of all `mobile/lib/ui/screens/legal/each_company.dart`: some fourteen screens of the centre show the same matter for every company with it, still as the old table. On a phone a company is one row: its name, where it stands in a word and a shape, the one figure or day that differs, and the rest under it when pressed; on a tablet the companies stand beside each other. And on a tablet (834, 1024) the front rooms of the centre stand in two columns and not in one: what leads and waits on one side, the rest beside it.'),
        ('ExecutiveReviewScreen, ExecutiveReviewsScreen, LegalHistoryScreen, OfficerScreen, OfficerRunScreen | RisksScreen, RiskScreen, CasesScreen, CaseScreen', ''),
        ('ActivityScreen, LawSearchScreen, CompanyLawSearchScreen, WhatAppliesScreen, CustomReportScreen, FoundPagesScreen, PlainPage, CenterSettingsScreen', ''),
    ], judge=[
        ('LegalPage, ControlTowerScreen, StatusScreen, DutyScreen, CalendarScreen, InboxScreen, EverybodysWorkScreen, ApprovalsScreen, OutsideScreen, WorkspaceScreen, and what every company is shown with (`each_company.dart`)', ''),
        ('the other seventeen', ''),
    ])
    piece('ml1', 'legal', 8534, 'the app: taxes and filings (27 screens)', phone=True, say=P('ml1') + 'The web of these pages is of `dl1`.', parts=[
        ('TaxStandingScreen, TaxRegistrationsScreen, OtherTaxesScreen, TaxWithholdingScreen, TreatiesScreen, TreatyScreen | ThresholdsScreen, SupplyKindsScreen, FilingsScreen, FilingScreen, FilingAdjustmentsScreen, FilingReportsScreen', ''),
        ('TaxLedgerScreen, TaxRegisterScreen, TaxWorkingsScreen, TaxWorkingScreen, TaxReconciliationScreen, TaxMattersScreen | TaxPositionScreen, TaxAlternativesScreen, TaxSettingsScreen, AccountRolesScreen, AmountPartsScreen, PricingFilesScreen, PricingFileScreen, DealingsScreen, DealingRecordsScreen', ''),
    ], judge=[
        ('TaxStandingScreen, TaxRegistrationsScreen, OtherTaxesScreen, TaxWithholdingScreen, TreatiesScreen, TreatyScreen, ThresholdsScreen, SupplyKindsScreen, FilingsScreen, FilingScreen, FilingAdjustmentsScreen, FilingReportsScreen', ''),
        ('TaxLedgerScreen, TaxRegisterScreen, TaxWorkingsScreen, TaxWorkingScreen, TaxReconciliationScreen, TaxMattersScreen, TaxPositionScreen, TaxAlternativesScreen, TaxSettingsScreen, AccountRolesScreen, AmountPartsScreen, PricingFilesScreen, PricingFileScreen, DealingsScreen, DealingRecordsScreen', ''),
    ])
    piece('ml2', 'legal', 8535, 'the app: rules, what keeps them, and what would happen if (29 screens)', phone=True, say=P('ml2') + 'The web of these pages is of `dl2`.', parts=[
        ('RulesScreen, RuleVersionScreen, WriteRuleScreen, SourcesScreen, SourceScreen, TextScreen, JurisdictionsScreen, JurisdictionScreen | IndustriesScreen, IndustryCoverageScreen, MonitoringScreen, SubjectScreen, ChangeScreen, DiscoveryScreen, PresenceScreen', ''),
        ('ComplianceScreen, ComplianceAreaScreen, ComplianceRecordPage, ComplianceEntryScreen, ComplianceRequirementScreen, ComplianceRunScreen, GovernanceScreen | GuardrailsScreen, GuardrailPolicyScreen, GuardrailDecisionScreen, WhyScreen, SimulatorScreen, ScenarioScreen, ScenarioCompareScreen', ''),
    ], judge=[
        ('RulesScreen, RuleVersionScreen, WriteRuleScreen, SourcesScreen, SourceScreen, TextScreen, JurisdictionsScreen, JurisdictionScreen, IndustriesScreen, IndustryCoverageScreen, MonitoringScreen, SubjectScreen, ChangeScreen, DiscoveryScreen, PresenceScreen', ''),
        ('ComplianceScreen, ComplianceAreaScreen, ComplianceRecordPage, ComplianceEntryScreen, ComplianceRequirementScreen, ComplianceRunScreen, GovernanceScreen, GuardrailsScreen, GuardrailPolicyScreen, GuardrailDecisionScreen, WhyScreen, SimulatorScreen, ScenarioScreen, ScenarioCompareScreen', ''),
    ])
    piece('ml3', 'legal', 8536, 'the app: the companies, their papers and their contracts (30 screens)', phone=True, say=P('ml3') + 'The web of these pages is of `dl3`.', parts=[
        ('EntitiesScreen, EntitiesComparedScreen, CompaniesScreen, CompanyPage, CompanyDayScreen, CompanyLifeScreen, CompanyPartScreen | BookScreen, MonthScreen, EntityAccessScreen, EntityFileScreen, RelatedPartiesScreen, RelatedPartyScreen, OnboardingScreen, OnboardingStepsScreen', ''),
        ('DocumentsScreen, DocumentScreen, RecordPage, DecisionScreen, LetterScreen, WritingScreen, CorrespondenceScreen | AgreementsScreen, AgreementScreen, ContractTextsScreen, ContractTextScreen, ContractWritingScreen, RedactedCopyScreen, DataRoomsScreen, DataRoomScreen', ''),
    ], judge=[
        ('EntitiesScreen, EntitiesComparedScreen, CompaniesScreen, CompanyPage, CompanyDayScreen, CompanyLifeScreen, CompanyPartScreen, BookScreen, MonthScreen, EntityAccessScreen, EntityFileScreen, RelatedPartiesScreen, RelatedPartyScreen, OnboardingScreen, OnboardingStepsScreen', ''),
        ('DocumentsScreen, DocumentScreen, RecordPage, DecisionScreen, LetterScreen, WritingScreen, CorrespondenceScreen, AgreementsScreen, AgreementScreen, ContractTextsScreen, ContractTextScreen, ContractWritingScreen, RedactedCopyScreen, DataRoomsScreen, DataRoomScreen', ''),
    ])
    piece('ml4', 'legal', 8537, 'the app: products, borders and the advisers (23 screens)', phone=True, say=P('ml4') + 'The web of these pages is of `dl4`.', parts=[
        ('ProductsScreen, ProductFileScreen, ProductMakersScreen, ProductMarketsScreen, ProductReportsScreen, ProductReportScreen, ProductRecallsScreen, ProductRecallScreen | CrossBorderScreen, CrossingScreen, ExpansionScreen, ExpansionStudyScreen, ExpansionSubjectScreen', ''),
        ('AdvisersScreen, AdviserScreen, EngagementScreen, PackScreen, ReviewScreen, RequestScreen | PortalScreen, PortalRoomScreen, PortalPartScreen, PortalReportsScreen', ''),
    ], judge=[
        ('ProductsScreen, ProductFileScreen, ProductMakersScreen, ProductMarketsScreen, ProductReportsScreen, ProductReportScreen, ProductRecallsScreen, ProductRecallScreen, CrossBorderScreen, CrossingScreen, ExpansionScreen, ExpansionStudyScreen, ExpansionSubjectScreen', ''),
        ('AdvisersScreen, AdviserScreen, EngagementScreen, PackScreen, ReviewScreen, RequestScreen, PortalScreen, PortalRoomScreen, PortalPartScreen, PortalReportsScreen', ''),
    ])
    piece('ms0', 'strategy', 8538, 'the app: the front rooms of the strategy, its board and its plans (28 screens)', phone=True, say=P('ms0') + 'The web of these pages is of `ds0`.', parts=[
        ('StrategyPage, TowerScreen, OfficerScreen, WorkspaceScreen, OfficeScreen | BriefingsScreen, BriefingScreen, BriefScreen, WarRoomScreen, SessionScreen', 'On a tablet (834, 1024) the front rooms of the centre stand in two columns and not in one: what leads and waits on one side, the rest beside it.'),
        ('DecisionsScreen, DecisionScreen, RequestScreen, AccountabilityScreen, PlansScreen, PlanScreen, ObjectivesScreen | HealthScreen, InitiativesScreen, OnboardingScreen, StrategySettingsScreen | AnalysesScreen, AnalysisScreen, BudgetScreen, PapersScreen, PaperScreen, PipelineScreen, OpportunityScreen', ''),
    ], judge=[
        ('StrategyPage, TowerScreen, OfficerScreen, WorkspaceScreen, OfficeScreen, BriefingsScreen, BriefingScreen, BriefScreen, WarRoomScreen, SessionScreen', ''),
        ('DecisionsScreen, DecisionScreen, RequestScreen, AccountabilityScreen, PlansScreen, PlanScreen, ObjectivesScreen, HealthScreen, InitiativesScreen, OnboardingScreen, StrategySettingsScreen, AnalysesScreen, AnalysisScreen, BudgetScreen, PapersScreen, PaperScreen, PipelineScreen, OpportunityScreen', ''),
    ])
    piece('ms1', 'strategy', 8539, 'the app: what we know, the rivals and looking outside (28 screens)', phone=True, say=P('ms1') + 'The web of these pages is of `ds1`.', parts=[
        ('RivalsScreen, RivalScreen, RivalItemScreen, RivalAnswerScreen, RivalChangesScreen, CompareScreen, EffectScreen | BrandsScreen, BrandScreen, OfferScreen, AssetsScreen, AssetScreen, SiteScreen, ReadPageScreen', ''),
        ('KnowPage, KnowledgeScreen, FactScreen, VersionScreen, SourcesScreen, ExclusionsScreen | FindsScreen, FindScreen, ResearchScreen, ResearchRunScreen, CoverageScreen, WatchedScreen, WatchlistScreen, WatchlistsScreen', ''),
    ], judge=[
        ('RivalsScreen, RivalScreen, RivalItemScreen, RivalAnswerScreen, RivalChangesScreen, CompareScreen, EffectScreen, BrandsScreen, BrandScreen, OfferScreen, AssetsScreen, AssetScreen, SiteScreen, ReadPageScreen', ''),
        ('KnowPage, KnowledgeScreen, FactScreen, VersionScreen, SourcesScreen, ExclusionsScreen, FindsScreen, FindScreen, ResearchScreen, ResearchRunScreen, CoverageScreen, WatchedScreen, WatchlistScreen, WatchlistsScreen', ''),
    ])
    piece('ms2', 'strategy', 8540, 'the app: markets, presence, the group and what goes wrong (33 screens)', phone=True, say=P('ms2') + 'The web of these pages is of `ds1` (presence) and `ds2` (the rest).', parts=[
        ('MarketsScreen, MarketScreen, MarketListsPage, MarketRecordPage, EntryScreen, ExpansionScreen, GapsScreen, GapScreen | PartnersScreen, PartnerScreen, PresenceScreen, SiteScreen | ChannelsScreen, ChannelScreen, BrandScoreScreen, ReputationScreen', ''),
        ('MentionScreen, FindingScreen, AdviceScreen, OneAdviceScreen | PortfolioScreen, PortfolioRecordsScreen, PortfolioRecordScreen, CompareScreen, CapitalScreen, CapitalOptionsScreen, CapitalOptionScreen, ForecastsScreen | GuardiansScreen, GuardianScreen, IncidentsScreen, IncidentScreen, RemediesScreen', ''),
    ], judge=[
        ('MarketsScreen, MarketScreen, MarketListsPage, MarketRecordPage, EntryScreen, ExpansionScreen, GapsScreen, GapScreen, PartnersScreen, PartnerScreen, PresenceScreen, SiteScreen, ChannelsScreen, ChannelScreen, BrandScoreScreen, ReputationScreen', ''),
        ('MentionScreen, FindingScreen, AdviceScreen, OneAdviceScreen, PortfolioScreen, PortfolioRecordsScreen, PortfolioRecordScreen, CompareScreen, CapitalScreen, CapitalOptionsScreen, CapitalOptionScreen, ForecastsScreen, GuardiansScreen, GuardianScreen, IncidentsScreen, IncidentScreen, RemediesScreen', ''),
    ])
    piece('mw0', 'workforce', 8541, 'the app: the office of the AI employees, who works on what (30 screens)', phone=True, say=P('mw0') + 'The web of these pages is of `dw0`. OfficeScreen and the building keep their design.', parts=[
        ('WorkforcePage, TowerScreen, DayScreen, CountScreen, GiveWorkScreen, MineScreen, OrderScreen | ResultScreen, ResultsScreen, WorkScreen, EmployeeScreen, EmployeesScreen, DepartmentScreen, OrganisationScreen', 'On a tablet (834, 1024) the front rooms of the centre stand in two columns and not in one: what leads and waits on one side, the rest beside it.'),
        ('PeopleScreen, PersonScreen, CallMeetingScreen, MeetingScreen | MeetingsScreen, MessageScreen, MessagesScreen, MyAssistantScreen, OfficeApprovalScreen, OfficeApprovalsScreen | EmergencyScreen, GovernanceScreen, TrailScreen, OfficeSettingsScreen, QuestionsScreen, OfficeScreen', ''),
    ], judge=[
        ('WorkforcePage, TowerScreen, DayScreen, CountScreen, GiveWorkScreen, MineScreen, OrderScreen, ResultScreen, ResultsScreen, WorkScreen, EmployeeScreen, EmployeesScreen, DepartmentScreen, OrganisationScreen', ''),
        ('PeopleScreen, PersonScreen, CallMeetingScreen, MeetingScreen, MeetingsScreen, MessageScreen, MessagesScreen, MyAssistantScreen, OfficeApprovalScreen, OfficeApprovalsScreen, EmergencyScreen, GovernanceScreen, TrailScreen, OfficeSettingsScreen, QuestionsScreen, OfficeScreen', ''),
    ])
    piece('mw1', 'workforce', 8542, 'the app: the academy, the studio, the skills and the rooms (25 screens)', phone=True, say=P('mw1') + 'The web of these pages is of `dw1`.', parts=[
        ('AcademyScreen, AddPaperScreen, ExercisesScreen, FeedbackScreen, LearnerScreen, LessonScreen, LessonsScreen | PaperScreen, PapersScreen, TrialScreen, SkillsScreen, SkillScreen, SkillReviewsScreen', ''),
        ('StudioScreen, NewEmployeeScreen, StepScreen, PreviewScreen, CompareScreen | TemplatesScreen, TemplateScreen, VersionScreen; RoomsScreen, VersionsScreen, MyLookScreen, EmployeeLookScreen', 'Each that draws the building or those who are in it (RoomsScreen, VersionsScreen, MyLookScreen, EmployeeLookScreen) keeps its design there; only what is broken in it is mended.'),
    ], judge=[
        ('AcademyScreen, AddPaperScreen, ExercisesScreen, FeedbackScreen, LearnerScreen, LessonScreen, LessonsScreen, PaperScreen, PapersScreen, TrialScreen, SkillsScreen, SkillScreen, SkillReviewsScreen', ''),
        ('StudioScreen, NewEmployeeScreen, StepScreen, PreviewScreen, CompareScreen, TemplatesScreen, TemplateScreen, VersionScreen; RoomsScreen, VersionsScreen, MyLookScreen, EmployeeLookScreen', ''),
    ])
    piece('mw2', 'workforce', 8543, 'the app: costs, quality, memory, projects and schedules (24 screens)', phone=True, say=P('mw2') + 'The web of these pages is of `dw2`.', parts=[
        ('CostScreen, BudgetsScreen, CostLinesScreen, LoadScreen, ProjectsScreen, ProjectScreen | PlanVersionScreen, AskScreen, SchedulesScreen, ScheduleScreen, SetScheduleScreen, HealthScreen', ''),
        ('QualityScreen, ReviewsScreen, ReviewScreen, QualityRulesScreen, PerformanceScreen, PerformanceOfScreen | AdviceScreen, ModelsScreen, MemoryScreen, MemoryItemScreen, PreferencesScreen, PublicKnowledgeScreen', ''),
    ], judge=[
        ('CostScreen, BudgetsScreen, CostLinesScreen, LoadScreen, ProjectsScreen, ProjectScreen, PlanVersionScreen, AskScreen, SchedulesScreen, ScheduleScreen, SetScheduleScreen, HealthScreen', ''),
        ('QualityScreen, ReviewsScreen, ReviewScreen, QualityRulesScreen, PerformanceScreen, PerformanceOfScreen, AdviceScreen, ModelsScreen, MemoryScreen, MemoryItemScreen, PreferencesScreen, PublicKnowledgeScreen', ''),
    ])
    piece('mn0', 'enterprise', 8544, 'the app: the areas of the connected companies, what is connected and what came in (33 screens)', phone=True, say=P('mn0') + 'The web of these pages is of `dn1` and `dn2`.', parts=[
        ('EnterprisePage, AreaScreen, ViewPage with its hundred and two views, KeptScenarioScreen | QuestionScreen, AlertScreen, RequestScreen, WeightsScreen, EnterpriseSettingsScreen', 'On a tablet (834, 1024) the front rooms of the centre stand in two columns and not in one: what leads and waits on one side, the rest beside it.'),
        ('AccountScreen, CatalogueScreen, SeenPage, ConnectScreen, HoldersScreen, HostsScreen, KeepingScreen | ProviderScreen, SourceScreen, StopsScreen, ConnectorsScreen, VersionScreen', ''),
        ('AuthorityScreen, ConflictScreen, QuestionsScreen, MatchScreen, MatchesScreen, ThingScreen | EventScreen, EventsScreen, FollowsScreen, MessagesScreen, FileScreen, FilesScreen', ''),
    ], judge=[
        ('EnterprisePage, AreaScreen, ViewPage with every view, KeptScenarioScreen, QuestionScreen, AlertScreen, RequestScreen, WeightsScreen, EnterpriseSettingsScreen', ''),
        ('the other 24', ''),
    ])
    piece('mn1', 'enterprise', 8545, 'the app: what people write about the connected companies (27 screens)', phone=True, say=P('mn1') + 'The web of these pages is of `dn3`, and for the way of money and the accounts of `dn2`.', parts=[
        ('BeginImprovementScreen, ImprovementScreen, LeakScreen, PriceRulesScreen, HangsOnScreen, keep/PlanScreen, keep/PlansScreen | ProcedureScreen, WriteProcedureScreen, ExperimentScreen, ExperimentsScreen, ThemesScreen, ProcessesScreen', ''),
        ('BudgetScreen, BudgetsOfCompanyScreen, SupplyRulesScreen, CostRulesScreen, tech/PlanScreen, tech/PlansScreen | AgreementScreen, AgreementsScreen, CaseScreen, CasesScreen, MoneyScreen, TolerancesScreen, WayScreen, AccountsScreen', ''),
    ], judge=[
        ('BeginImprovementScreen, ImprovementScreen, LeakScreen, PriceRulesScreen, HangsOnScreen, keep/PlanScreen, keep/PlansScreen, ProcedureScreen, WriteProcedureScreen, ExperimentScreen, ExperimentsScreen, ThemesScreen, ProcessesScreen', ''),
        ('BudgetScreen, BudgetsOfCompanyScreen, SupplyRulesScreen, CostRulesScreen, tech/PlanScreen, tech/PlansScreen, AgreementScreen, AgreementsScreen, CaseScreen, CasesScreen, MoneyScreen, TolerancesScreen, WayScreen, AccountsScreen', ''),
    ])