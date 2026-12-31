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
    # What pieces of the first wave left, taken up again under their own names: the same tree, the same notes.
    piece('dw0', 'workforce', 8512, 'the office of the AI employees: its two last pages, and the lines nobody has spoken for', say=W + ' Twenty pages of the piece stand and are judged; `notes/dw0.md` says what was settled and what is open.', parts=[
        ('`results.item`, `ask`', 'Both are still the build of before the owner\'s last word, and a judge sent them back. **`results.item`**: the first line of the result and its leading figure on ink; draft or final with the review and its one act on lime; the figures that are known drawn or large, those that are not known said once with their reason; the notices folded with their count; the sources beside what they carry. **`ask`**: the question on ink in large letters with "Show the plan" as the one act; a few ways that fit this office now, the rest folded and grouped by matter with their names; the plan answers beside the question. Nothing either page says or does today is lost.'),
        ('the parts, windows, filters and tabs of the pages of this piece that have no words (`mine.mjs dw0 --words`; those of costs, quality, memory, projects, schedules and the rules are of `dw2` and stay)', 'Open each where it lives, look whether it is of the language of `SYSTEM.md`, mend what is not, and write why it is as it is, each in words of its own. Then: the reasons for what the proofs still name on `mine`, `work`, `tower`, `employee`, `results`, `work.item` (each held against the page, or put back on it); a sky piece on `meetings` with one single row keeps its own height; `/workforce/meetings?part=held` and every other page with parts falls back to the first part where the address names one that is not there; the windows that end or decide on these pages say what they are about (`about`).'),
    ], judge=[
        ('`results.item`, `ask`, the window behind Fill on `organisation` (a judge built it anew and could not judge it), and the parts, windows, filters and tabs of `workforce`, `office`, `tower`, `tower.count`, `day`, `employees`, `employee`, `people`, `person`', ''),
        ('the parts, windows, filters and tabs of `mine`, `work`, `work.item`, `results`, `meetings`, `messages`, `approvals` and of what is asked and decided there', 'The pages themselves are judged; what stands in them is not.'),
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
        ('a page on its first day: the shared empty state (`StateBlock`, `ResourceState`, `ui/StateScene`, `legal/LegalPage`, `legal/NothingYet`) and the pages whose first window it fills, in all centres', 'The first section of your piece says what is wanted and where the pictures of all of them lie. Settle the shared part first, look at it in ten pages of five centres in both houses, then go through every address of `seen.tsv` that says less than half of its window: most are settled by the shared part and by how the page asks for it. The designer of a page that is being rebuilt now (`mine.mjs --map` names the pieces; `git log -3 -- FILE` says who was there last) keeps its layout; you change how it is empty. Commit and join after each centre, for others wait for it. Write the rule into `SYSTEM.md` in one paragraph.'),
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
    piece('mc0', 'settings', 8532, 'the app: the settings (15 screens)', phone=True, say=P('mc0'), parts=[
        ('SettingsScreen, UsersScreen, UserFormScreen, PersonPermissionsScreen, SetPasswordScreen, OdooAccountsScreen, AccountSyncScreen | DataQualityScreen, ErrorsScreen, AlertRulesScreen, BrandsScreen, ComparisonScreen, FilesSetAsideScreen, RecoveriesScreen, RecoveryScreen', ''),
    ], judge=[
        ('SettingsScreen, UsersScreen, UserFormScreen, PersonPermissionsScreen, SetPasswordScreen, OdooAccountsScreen, AccountSyncScreen, DataQualityScreen, ErrorsScreen, AlertRulesScreen, BrandsScreen, ComparisonScreen, FilesSetAsideScreen, RecoveriesScreen, RecoveryScreen', ''),
    ])
    piece('mc1', 'closing', 8547, 'the app: the closing of the books (14 screens)', phone=True, say=P('mc1'), parts=[
        ('ClosingScreen, ClosingPeriodScreen, ClosingPeopleScreen, ClosingFindingScreen, ClosingCleanChecksScreen, AuditScreen, AuditPage | AuditYearScreen, AuditCheckScreen, AuditComparisonScreen, AuditDutiesScreen, AuditFindingScreen, OwnFindingScreen, AuditRecordPage', ''),
    ], judge=[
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
    piece('ms2', 'strategy', 8540, 'the app: markets and presence (16 screens)', phone=True, say=P('ms2') + 'The web of these pages is of `ds1` (presence) and `ds2` (the rest).', parts=[
        ('MarketsScreen, MarketScreen, MarketListsPage, MarketRecordPage, EntryScreen, ExpansionScreen, GapsScreen, GapScreen | PartnersScreen, PartnerScreen, PresenceScreen, SiteScreen | ChannelsScreen, ChannelScreen, BrandScoreScreen, ReputationScreen', ''),
    ], judge=[
        ('MarketsScreen, MarketScreen, MarketListsPage, MarketRecordPage, EntryScreen, ExpansionScreen, GapsScreen, GapScreen, PartnersScreen, PartnerScreen, PresenceScreen, SiteScreen, ChannelsScreen, ChannelScreen, BrandScoreScreen, ReputationScreen', ''),
    ])
    piece('ms3', 'strategy', 8546, 'the app: what is said of us, the group and what goes wrong (17 screens, three of them built)', phone=True, say=P('ms3') + 'The web of these pages is of `ds1` (what is said) and `ds2` (the rest).', parts=[
        ('MentionScreen, FindingScreen, AdviceScreen, OneAdviceScreen | PortfolioScreen, PortfolioRecordsScreen, PortfolioRecordScreen, CompareScreen, ForecastsScreen | CapitalScreen, CapitalOptionsScreen, CapitalOptionScreen, IncidentsScreen, RemediesScreen', ''),
    ], judge=[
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
    piece('mn0', 'enterprise', 8544, 'the app: the areas of the connected companies and what is asked of them (15 screens)', phone=True, say=P('mn0') + 'The web of these pages is of `dn1` and `dn2`.', parts=[
        ('EnterprisePage, AreaScreen, EnterpriseSettingsScreen | ViewPage with its hundred and two views | KeptScenarioScreen, QuestionScreen, AlertScreen, RequestScreen, WeightsScreen | AuthorityScreen, ConflictScreen, QuestionsScreen, MatchScreen, MatchesScreen, ThingScreen', 'On a tablet (834, 1024) the front rooms of the centre stand in two columns and not in one: what leads and waits on one side, the rest beside it.'),
    ], judge=[
        ('EnterprisePage, AreaScreen, EnterpriseSettingsScreen, ViewPage with every view, KeptScenarioScreen, QuestionScreen, AlertScreen, RequestScreen, WeightsScreen, AuthorityScreen, ConflictScreen, QuestionsScreen, MatchScreen, MatchesScreen, ThingScreen', ''),
    ])
    piece('mn2', 'enterprise', 8548, 'the app: what is connected to the companies and what came in (18 screens)', phone=True, say=P('mn2') + 'The web of these pages is of `dn1` and `dn2`.', parts=[
        ('ConnectScreen, ProviderScreen, CatalogueScreen, AccountScreen, SeenPage | HoldersScreen, HostsScreen, KeepingScreen, StopsScreen, enterprise/connect/SourceScreen | EventsScreen, EventScreen, FollowsScreen, enterprise/hub/MessagesScreen | FilesScreen, FileScreen, ConnectorsScreen, enterprise/builder/VersionScreen', ''),
    ], judge=[
        ('ConnectScreen, ProviderScreen, CatalogueScreen, AccountScreen, SeenPage, HoldersScreen, HostsScreen, KeepingScreen, StopsScreen, enterprise/connect/SourceScreen, EventsScreen, EventScreen, FollowsScreen, enterprise/hub/MessagesScreen, FilesScreen, FileScreen, ConnectorsScreen, enterprise/builder/VersionScreen', ''),
    ])
    piece('mn1', 'enterprise', 8545, 'the app: what people write about the connected companies (27 screens)', phone=True, say=P('mn1') + 'The web of these pages is of `dn3`, and for the way of money and the accounts of `dn2`.', parts=[
        ('BeginImprovementScreen, ImprovementScreen, LeakScreen, PriceRulesScreen, HangsOnScreen, keep/PlanScreen, keep/PlansScreen | ProcedureScreen, WriteProcedureScreen, ExperimentScreen, ExperimentsScreen, ThemesScreen, ProcessesScreen', ''),
        ('BudgetScreen, BudgetsOfCompanyScreen, SupplyRulesScreen, CostRulesScreen, tech/PlanScreen, tech/PlansScreen | AgreementScreen, AgreementsScreen, CaseScreen, CasesScreen, MoneyScreen, TolerancesScreen, WayScreen, AccountsScreen', ''),
    ], judge=[
        ('BeginImprovementScreen, ImprovementScreen, LeakScreen, PriceRulesScreen, HangsOnScreen, keep/PlanScreen, keep/PlansScreen, ProcedureScreen, WriteProcedureScreen, ExperimentScreen, ExperimentsScreen, ThemesScreen, ProcessesScreen', ''),
        ('BudgetScreen, BudgetsOfCompanyScreen, SupplyRulesScreen, CostRulesScreen, tech/PlanScreen, tech/PlansScreen, AgreementScreen, AgreementsScreen, CaseScreen, CasesScreen, MoneyScreen, TolerancesScreen, WayScreen, AccountsScreen', ''),
    ])
    # The last round: what is left of a centre once its pieces are closed (docs/design/handoff/LEFT.md).
    R = lambda key: f'Read docs/design/handoff/pieces/_rest.md, docs/design/handoff/pieces/{key}.md and the two sections of docs/design/handoff/LEFT.md they name; the list there is the piece. '
    piece('rh0', 'dashboard', 8551, 'what is left of home, finance, trade, settings, the way in and the notices (centres `dashboard`, `closing`, `finance`, `treasury`, `sales`, `customers`, `stock`, `supply`, `forecasts`, `settings`, `entrance`, `assistant`, each with its own files)', say=R('rh0'), parts=[
        ('`what-if` (centre `forecasts`), and the files of `what-if`, `budgets` and `reorder`', 'The page went back twice: what its judge asked for stands in LEFT.md. What a lever decides leads, the try and its answer are the page, the rest of the levers is folded with its usual value said.'),
        ('the pages under /admin (centre `settings`): `dataQuality`, `sync`, `odoo`, `ai`, `accounts`, `thresholds`, `errors`, `benchmarks`, `audit`, `integrations`, `brands`', 'They stand and are judged. What the proofs still name is held against the page as it is now: back on it, or a narrow reason.'),
        ('everything else in your section of LEFT.md, and every line `mine.mjs rh0` names as wanting words or a look', ''),
    ], judge=[
        ('`what-if`; the pages under /admin that were changed; and every line `mine.mjs rh0` names as wanting a judge', ''),
    ])
    piece('rl0', 'legal', 8552, 'what is left of the law', say=R('rl0'), parts=[
        ('`workspace` (it goes back), `risks` and `officer`', 'The room of questions leads with what the reader would ask about, not with an empty box.'),
        ('everything else in your section of LEFT.md, and every line `mine.mjs rl0` names as wanting words or a look', ''),
    ], judge=[
        ('`workspace`; the pages that were changed; and every line `mine.mjs rl0` names as wanting a judge', ''),
    ])
    piece('rs0', 'strategy', 8553, 'what is left of the strategy', say=R('rs0'), parts=[
        ('everything in your section of LEFT.md, `onboarding` first, and every line `mine.mjs rs0` names as wanting words or a look', ''),
    ], judge=[
        ('the pages that were changed; and every line `mine.mjs rs0` names as wanting a judge', ''),
    ])
    piece('rw0', 'workforce', 8554, 'what is left of the workforce', say=R('rw0'), parts=[
        ('`rooms.versions` (the arrangement in force leads, drawn), then everything else in your section of LEFT.md, and every line `mine.mjs rw0` names as wanting words or a look', ''),
    ], judge=[
        ('`rooms.versions`; the pages that were changed; and every line `mine.mjs rw0` names as wanting a judge', ''),
    ])
    piece('rn0', 'enterprise', 8555, 'what is left of the connected companies', say=R('rn0'), parts=[
        ('everything in your section of LEFT.md, and every line `mine.mjs rn0` names as wanting words or a look', ''),
    ], judge=[
        ('the pages that were changed; and every line `mine.mjs rn0` names as wanting a judge', ''),
    ])
    piece('rp0', 'dashboard', 8556, 'what is left of the app (every centre, each with its own files)', phone=True, say=R('rp0') + 'Read docs/design/handoff/pieces/_phone.md first. ', parts=[
        ('everything in your section of LEFT.md, and every line `mine.mjs rp0` names as wanting words or a look', ''),
    ], judge=[
        ('the screens that were changed; and every line `mine.mjs rp0` names as wanting a judge', ''),
    ])

    # Taken up again on 31 December: what LEAD.md names as open. Each says only what is left of it.
    PATCH = ' What the one before you had open is committed in your tree already (`git log -3 --stat`); it was never tested as a whole, so begin with `near.mjs` or `near-phone.py` over it.'
    piece_('dn3', 'enterprise', 8520, 'the records that people write (29 pages)', say=brief('dn3') + E + ' Four parts of six stand (`notes/dn3.md`).', runs=[
        '52873173431: project_plans, project_plan, processes, budgets, budget', '52865607375: creative_themes, supply_rules, cost_rules (read in part, see the notes)', '52860782310: experiments, experiment', '52855949301: improvement, improvement.new, leak, price_rules',
    ], left=[
        '`creative_themes`: the choice "All creatives", the word "Not said", the columns of the account and the theme for a reader who may not write; `cost_rules`: "Holds", what "End" is called, what the form sends, the code `cloud_hours` a person reads: each held against the release before, back on the page or given its reason',
        '`budgets`: its first figure stands at 396 of 844 on a phone, and it moves by 0.026 when the outlook comes',
        'the widths 768, 1180 and 1280, an answer that fails and one that is refused, for the pages of the first four parts',
        '`BudgetsPage`, `tech/PlansPage`, `AgreementsPage`: a sentence given to the slot of `NothingYet` belongs into `means`',
    ], parts=[
        ('`agreements`, `agreement`, `things_we_need`, `plans`, `plan`', 'The agreements and one agreement are built, `things_we_need` (`keep/HangsOnPage`) and `plans` (`keep/PlansPage` with `BackInTime`, `ThingRow`, `WithoutIt`) had begun.' + PATCH + ' The guards still name `HoldingStairs`, `TermRows` and `TermDays`: put right what they say. Two tests of `pages/enterprise/keep/keep.test.mjs` press "Confirm" and "Connect", which are called after their row now or stand behind a word: they are held to how the page says it, with everything they check still checked. Then see these pages through to their end, and `plan` with them.'),
        ('`procedure`, `procedure.new`, `procedure.writing`, and whatever page of the centre has no line in any file of `done/`', 'Then hold the parts of the piece beside each other: a rule, a plan and an agreement look like one house, and yet each like what it is.'),
    ], judge=[
        ('`improvement`, `improvement.new`, `leak`, `price_rules`, `experiments`, `experiment`, `creative_themes`, `supply_rules`, `cost_rules`, `processes`', ''),
        ('`project_plans`, `project_plan`, `budgets`, `budget`, `agreements`, `agreement`, `things_we_need`, `plans`, `plan`, `procedure`, `procedure.new`, `procedure.writing`', ''),
    ])
    piece_('dw2', 'workforce', 8518, 'costs, quality, memory, projects, schedules and the rules (26 pages)', say=brief('dw2') + W + ' All eight parts are built (`notes/dw2.md`), none is judged.', runs=[
        '52875915689: assistant', '52867873769: memoryItem, preferences, publicKnowledge', '52862220943: memory', '52856827936: models, performance, performance.item, performance.advice', '52850622980: the four pages of quality',
    ], left=[
        '`memoryItem`: a short sentence leaves the middle of the black lead empty; `preferences`: "Take back" breaks into two lines at 1440 in English; `publicKnowledge`: its first figure stands at 677 of 844 on a phone, and a tab with nothing in it says "Nothing fits what is chosen" where no filter is set',
        '`quality.rules` is 3,870 long at 390; `assistant` with six kinds waiting leaves the foot of its lead partly empty; `settings` says "On" under every office although all are',
    ], parts=[
        ('every line `mine.mjs dw2` names as wanting words or a look: the shell of the centre (`OfficeBar`, `OfficeSheet`, `KeptViews`, `ClosedOffice`, `HeldNote`, `WorkforceNav`, `WorkforceCenter`, `LeadTile`, `ResultCard`, `ReviewNote`), the parts, tabs, filters and forms of `memory`, the five windows of `useGovernanceActs`', 'The pages stand; what stands in them has no words yet.' + PATCH + ' Look at each where it lives, mend what is not of the language of `SYSTEM.md`, and say why it is as it is. Then the five proofs nobody has read, with a reason or a mend for each thing they name on `quality`, `models`, `performance.advice`, `memory`, `memoryItem`, `preferences`, `publicKnowledge`, `governance`, `assistant`.'),
    ], judge=[
        ('`projects`, `projects.item`, `schedules`, `schedules.item`, `health`, `costs`, `costs.budgets`, `costs.lines`, `costs.load`, the shell of the centre, and what stands in all of them', ''),
        ('`quality`, `quality.item`, `quality.reviews`, `quality.rules`, `performance`, `performance.item`, `performance.advice`, `models`, `memory`, `memoryItem`, `preferences`, `publicKnowledge`, `governance`, `emergency`, `trail`, `settings`, `assistant`, and what stands in all of them', ''),
    ])
    piece_('dp0', 'shared', 8521, 'what all pages share, what is printed, and what is sent', say=brief('dp0') + ' It is built, judged and mended twice (`notes/dp0.md`); its last judge had begun and handed nothing in.', runs=[
        '52873343473: read by nobody', '52862708376: read in part', '52814014852: seven lines of `enterprise.commerce` without a reason',
    ], left=[
        'the registers of compliance as pdf are 1,010 points wide where A4 lying has 842; `BooksAudit.export` as pdf is about a hundred sheets: what a reader needs on paper leads, and the rest is said to stand in the workbook only if the release before did so; no line of any paper is lost',
    ], judge=[
        ('every line `mine.mjs dp0` names as wanting a judge (some thirty: parts of `components/**`, windows, papers and files, `SheetFoot.askToLeave` of the app), and the state of a first day in ten pages of five centres, in both houses (`first-day.sh`)', 'Open each file as it is drawn: the PDF page by page, the sheet, the letter without its pictures. For the sheet of the app: `phone.sh`, any form of the law with something typed in it.'),
    ])
    piece_('rl0', 'legal', 8552, 'what is left of the law', say=R('rl0') + 'Its first part stands (`notes/rl0.md`), its second had begun.', runs=[
        '52869511329: workspace, risks, officer',
    ], left=[
        '`workspace` at 390 in Arabic light moves by 0.064 while it comes: the matters under the questions stand at 656 first and at 539 then; `officer` moves by 0.024 at 390 in Arabic',
        '`workspace`, `risks` and `officer` were not looked at as `reader` or `preparer`',
    ], parts=[
        ('everything else in your section of LEFT.md that `notes/rl0.md` does not name as done, and every line `mine.mjs rl0` names as wanting words or a look', ''),
    ], judge=[
        ('`workspace`, `risks`, `officer`; the pages that were changed (`notes/rl0.md` names them); and every line `mine.mjs rl0` names as wanting a judge', ''),
    ])
    piece_('ml2', 'legal', 8535, 'the app: rules, what keeps them, and what would happen if (29 screens)', phone=True, say=P('ml2') + 'The web of these pages is of `dl2`. Twenty screens have passed (`notes/ml2.md`); the others went back twice, because the old page stood there in new colours.', runs=[
        '52865360591', '52853477448', '52812239178', '52805825577', '52781415258', '52837070990', '52821654307',
    ], parts=[
        ('SimulatorScreen, ScenarioScreen, ScenarioCompareScreen, ComplianceRunScreen', 'All four are thought anew.' + PATCH + ' `legal_simulator_test.dart` still looks for the pages of before in sixteen of its tests: hold it to what the pages say now, every single thing it asked still asked, nothing taken out. Then see the four pages through to their end: seen, their words, their proof.'),
        ('ComplianceEntryScreen, ComplianceRequirementScreen, GovernanceScreen, ComplianceAreaScreen with ComplianceRecordPage and the panels under it', 'The form, the record, the requirement and the governance had begun. What each is meant to lead with stands in the notes and in the list "Judged on 31 December" there. Nine tests of `legal_governance_test.dart` and two of `legal_compliance_test.dart` still look for the pages of before: held to what the pages say now, everything they asked still asked, nothing taken out.'),
        ('every line `mine.mjs ml2` names as wanting words or a look, and the proofs nobody has worked through', 'With what LEFT.md and the notes name: the empty state and the first day of DiscoveryScreen (it has no test of its own: it gets one), PresenceScreen on a tablet and with several countries, RulesScreen for the adviser from outside.'),
    ], judge=[
        ('SimulatorScreen, ScenarioScreen, ScenarioCompareScreen, ComplianceRunScreen, ComplianceEntryScreen, ComplianceRequirementScreen, GovernanceScreen, ComplianceAreaScreen, ComplianceRecordPage, and every other line `mine.mjs ml2` names as wanting a judge', 'They went back twice. Hold each against its page on the web (`dl2`) and against the notes.'),
    ])
    piece_('ml3', 'legal', 8536, 'the app: the companies, their papers and their contracts (30 screens)', phone=True, say=P('ml3') + 'The web of these pages is of `dl3`. The companies, their days and their books stand (`notes/ml3.md`).', runs=['52870284097', '52866154983'], left=[
        'still as before inside the pages of a company: `MonthsPanel`, `BooksPanel`, `HandPanel`, `CompletePanel`, `MonthEvidence`, `StatementsPanel`, `BooksRightsPart`, `EntrySheet`, `BankRequests`, `BooksFootprint`, `DividendsPanel`; in the violet block of a company that is not on Odoo the amounts are hard to read',
        'a licence that ends after 409 days has the amber of one that ends after 25, as the server sends no limit: the first of them alone has the colour',
    ], parts=[
        ('EntityAccessScreen, EntityFileScreen, RelatedPartiesScreen, RelatedPartyScreen, OnboardingScreen, OnboardingStepsScreen', 'They are thought anew.' + PATCH + ' With them four files of tests (`legal_cross_border_test`, `legal_entity_access_test`, `legal_entity_file_test`, `legal_onboarding_test`). See the six through to their end, then the panels named as still as before, which stand in the pages of the parts before you.'),
        ('DocumentsScreen, DocumentScreen, RecordPage, DecisionScreen, LetterScreen, WritingScreen, CorrespondenceScreen', ''),
        ('AgreementsScreen, AgreementScreen, ContractTextsScreen, ContractTextScreen, ContractWritingScreen, RedactedCopyScreen, DataRoomsScreen, DataRoomScreen', ''),
    ], judge=[
        ('EntitiesScreen, EntitiesComparedScreen, CompaniesScreen, CompanyPage, CompanyDayScreen, CompanyLifeScreen, CompanyPartScreen, BookScreen, MonthScreen, EntityAccessScreen, EntityFileScreen, RelatedPartiesScreen, RelatedPartyScreen, OnboardingScreen, OnboardingStepsScreen', ''),
        ('DocumentsScreen, DocumentScreen, RecordPage, DecisionScreen, LetterScreen, WritingScreen, CorrespondenceScreen, AgreementsScreen, AgreementScreen, ContractTextsScreen, ContractTextScreen, ContractWritingScreen, RedactedCopyScreen, DataRoomsScreen, DataRoomScreen', ''),
    ])
    piece_('ms0', 'strategy', 8538, 'the app: the front rooms of the strategy, its board and its plans (28 screens)', phone=True, say=P('ms0') + 'The web of these pages is of `ds0`, of the four below `ds2`. Twenty-four screens have passed (`notes/ms0.md`).', runs=[
        '52873988417', '52839894303', '52824424309', '52806520546', '52794309837',
    ], parts=[
        ('PipelineScreen, OpportunityScreen, PaperScreen, PapersScreen', 'PipelineScreen is thought anew with `chance_way.dart`, the other three are not.' + PATCH + ' What each is to lead with stands in the notes under "Not thought anew yet". Two tests of the pipeline ("begin with what somebody saw", "never have a place in the order without how much is known") still look for the page of before: held to what it says now, everything they asked still asked.'),
        ('every line `mine.mjs ms0` names as wanting words or a look: the shared parts of the strategy in the app (`CenterSwitch`, `CenterList`, `CenterTabs`, `RecordSection`, `ConfidenceNote`, `EvidenceList`, `ScoreCard`, `WaysOut`, `Calculation`, `SideTile` and the others, some forty-five)', 'Each stands on many screens of `ms1` and `ms2` as well, which are built after you: look at each in place, bring it into the language of `SYSTEM.md` where it is of the old one, so that those who come after you find it right, and say why it is as it is. A part no screen will need once those pieces are built is named in the notes, not polished. Then the proofs nobody has worked through.'),
    ], judge=[
        ('PipelineScreen, OpportunityScreen, PaperScreen, PapersScreen, `MarkField`, `LessonRows`, `OutcomeFacts`, and every other line `mine.mjs ms0` names as wanting a judge', ''),
    ])
