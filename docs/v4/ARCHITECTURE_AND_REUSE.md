# V4: what is shared, and where it is

The legal centre stands on the rest of Premier Dash and adds what was not there. This page says what
there is to build on, how it is called and who calls it, so that nobody writes it a second time. How the modules are joined is in [JOINING_SURFACE.md](JOINING_SURFACE.md), what the database holds in [DATA_MODEL_AND_MIGRATION.md](DATA_MODEL_AND_MIGRATION.md), who may see it in [ISOLATION_AND_PERMISSIONS.md](ISOLATION_AND_PERMISSIONS.md).

It has two parts.

- **This one** is true of the code today. `backend/tests/Architecture/ReuseInventoryTest.php` looks up
  every file and every call it names, and whether each file named as using something does use it.
- **[The inventory of the start](#the-inventory-of-the-start)** was made before the first line of the
  centre was written. It goes deeper into each service and says why it is built as it is. Its line numbers
  and its counts are those of that day. What it calls a gap was one then, and
  [what became of each](#what-was-missing-at-the-start) stands here.

A document that points to a line of this file means the inventory of the start, which was the whole file
then. Add 302 to such a number to find the line today.

## What there is

Paths begin at the root of the repository. The names in the third column are the calls to begin with, not
all there are. The last column names a file of the centre that shows how it is used, or one of the shared
files the centre comes through.

### Companies, legal entities and who may see them

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **Multi-Company Management.** Which companies a request may see and which of them it is about | `backend/app/Domain/Access/CompanyContext.php` | `grantedIds`, `ids`, `runOver` | `backend/app/Domain/Legal/CrossBorder/ReadableBooks.php`<br>`backend/app/Domain/Approvals/ApprovalGate.php` |
| **Multi-Company Management.** The same for legal entities, with or without an Odoo company | `backend/app/Domain/Access/LegalEntityContext.php` | `grantedIds`, `isGranted` | `backend/app/Domain/Legal/Modules/Workflows/ComplianceWorkflows.php` |
| **Multi-Company Management.** A company's records are narrowed in the model itself. Where nothing was granted, nothing is found | `backend/app/Models/Concerns/CompanyScoped.php` | `scopeWithoutCompanyScope` | `backend/app/Models/ClosingPackage.php`<br>`backend/app/Models/LegalFilingArtifact.php` |
| **Multi-Company Management.** Which company somebody works in, kept from one visit to the next | `backend/app/Domain/Access/ScopeSelection.php` | `resolve`, `remember` | `backend/app/Domain/Legal/Officer/OnBehalfOf.php` |
| **Permissions & Security.** The one list of permissions, and which of them opens a figure or a file | `backend/app/Domain/Access/Permissions.php` | `catalogue`, `figuresNeed`, `filesNeed` | `backend/app/Domain/Approvals/ApprovalOperation.php`<br>`backend/app/Domain/Legal/Officer/Steps/TheBooks.php` |
| **Permissions & Security.** A right that holds in one company and not in the next | `backend/app/Domain/Access/CompanyAuthority.php` | `holds`, `holdsForEntity`, `companyIdsHolding` | `backend/app/Domain/Approvals/ApprovalGate.php`<br>`backend/app/Domain/Legal/Closing/ClosingAuthority.php` |
| **Permissions & Security.** The password again, before an act that matters | `backend/app/Http/Middleware/EnsureRecentAuthentication.php` | `handle` | `backend/bootstrap/app.php` |
| **Audit Logs.** Who did what to which record. Secrets are taken out before it is written | `backend/app/Domain/Access/AuditLogger.php` | `log` | `backend/app/Domain/Legal/Officer/OfficerMandates.php`<br>`backend/app/Domain/Legal/Outward/OutwardDoor.php` |

### Odoo

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **Multi-Account Odoo Integration.** What is read, model by model, and which columns | `backend/app/Domain/Odoo/ModelRegistry.php` | `all`, `syncOrder` | `backend/app/Console/Commands/GenerateCapabilityDoc.php` |
| **Multi-Account Odoo Integration.** The only way to ask an Odoo. It can ask and nothing else | `backend/app/Domain/Odoo/Contracts/OdooProvider.php` | `searchRead`, `readGroup`, `version` | nothing in the centre |
| **Multi-Account Odoo Integration.** Which version and edition an account runs, where it is hosted, and whether that was ever tried | `backend/app/Domain/Odoo/ServerIdentity.php` | `of`, `support` | `backend/app/Console/Commands/GenerateCapabilityDoc.php` |
| **Multi-Account Odoo Integration.** The server addresses the owner allowed, an own domain among them | `backend/app/Domain/Odoo/HostApprovals.php` | `isApproved`, `approve` | nothing in the centre |
| **Multi-Account Odoo Integration.** Whose books an entity has, and why two sets of them are not added | `backend/app/Domain/Legal/EntityBooks.php` | `verifiedCompanies`, `whyNothingCanBeAdded` | `backend/app/Domain/Legal/Derived/DerivedFigures.php` |

### Books and papers that do not come from Odoo

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **Manual entry.** An entry typed for an entity without Odoo. It counts once a second person reviewed it and a third approved it, and a second entry undoes it | `backend/app/Domain/Legal/Books/TypedEntries.php` | `book`, `reverse` | `backend/app/Http/Controllers/Api/V1/Legal/EntityEntriesController.php` |
| **Excel and CSV.** Entries out of a file, looked at before they count | `backend/app/Domain/Legal/Books/EntriesImport.php` | `read`, `makeReady`, `close` | `backend/app/Http/Controllers/Api/V1/Legal/EntityBooksController.php` |
| **Excel and CSV.** The records of a company out of a file, shown before they are taken | `backend/app/Domain/Legal/Intake/RecordsImport.php` | `preview`, `take` | `backend/app/Http/Controllers/Api/V1/Legal/EntityIntakeController.php` |
| **Documents.** One way in for every file. Its size and kind are checked, it is scanned, sealed and read | `backend/app/Domain/Ai/Attachments/Attachments.php` | `storeForLegalEntity`, `storeForLegalSource`, `extract` | `backend/app/Http/Controllers/Api/V1/Legal/LegalDocumentController.php`<br>`backend/app/Http/Controllers/Api/V1/Legal/SourceTextController.php` |

### Figures

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **Financial Intelligence.** A profit and loss account, a balance sheet or a cash statement | `backend/app/Domain/Reporting/Statements/FinancialStatements.php` | `of` | `backend/app/Providers/Legal/BooksFilingFigures.php`<br>`backend/app/Providers/Legal/BooksSnapshot.php` |
| **Financial Intelligence.** What was posted, account by account | `backend/app/Domain/Reporting/Statements/LedgerBalances.php` | `accounts`, `movements` | `backend/app/Domain/Consolidation/CompanyAccounts.php`<br>`backend/app/Domain/Consolidation/Working/Reconciliation.php` |
| **Financial Intelligence.** The tax the books posted. It is never worked out from a rate | `backend/app/Domain/Reporting/Statements/RecordedTax.php` | `of` | `backend/app/Providers/Legal/BooksSnapshot.php`<br>`backend/app/Providers/Legal/TaxMeasures.php` |
| **Financial Intelligence.** Where the tax settings and the books disagree | `backend/app/Domain/Tax/TaxConsistency.php` | `findings`, `registrationFindings` | `backend/app/Http/Controllers/Api/V1/Legal/LegalTaxRegistrationController.php`<br>`backend/app/Providers/Legal/TaxMissingData.php` |
| **Business Intelligence.** Every metric with its definition, its version and the permission it takes | `backend/app/Domain/Intelligence/MetricRegistry.php` | `get`, `permitted`, `version` | `backend/app/Providers/Legal/BooksOfDealings.php`<br>`backend/app/Providers/Legal/BooksSnapshot.php` |
| **Business Intelligence.** A question over the mirrored records | `backend/app/Domain/Intelligence/QueryEngine.php` | `run` | `backend/app/Http/Support/ObservedFootprint.php`<br>`backend/app/Providers/Legal/BooksOfDealings.php` |
| **Business Intelligence.** A figure that says whether it was measured, estimated or cannot be had, and why | `backend/app/Domain/Analytics/Support/Metric.php` | `ok`, `estimated`, `unavailable` | `backend/app/Domain/Legal/EntityBooks.php`<br>`backend/app/Domain/Legal/Derived/DerivedFigures.php` |
| **Data Quality Center.** The checks of the books, each with its method and how sure it is | `backend/app/Domain/Intelligence/Audit/BooksAudit.php` | `run`, `examine`, `readableBy` | `backend/app/Http/Controllers/Api/V1/Legal/BooksAuditController.php`<br>`backend/app/Providers/Legal/BooksLedgerReview.php` |
| **Data Quality Center.** What is wrong with the data itself | `backend/app/Domain/Quality/QualityCenter.php` | `report` | `backend/app/Domain/Ai/Executives/Steps/Evidence.php` |
| **Data Quality Center.** What the legal records lack, said on the same page | `backend/app/Domain/Quality/LegalReadiness.php` | `lacking` | `backend/app/Providers/Legal/WhatRecordsLack.php` |
| **Money.** An amount is a decimal with its currency. Two currencies are not added | `backend/app/Domain/Money/Money.php` | `of`, `plus`, `rounded` | `backend/app/Domain/Legal/Risk/PenaltySchedule.php` |
| **Money.** A rate that is not there is said to be missing | `backend/app/Domain/Money/CurrencyConverter.php` | `convert`, `rateOn` | `backend/app/Domain/Legal/Derived/DerivedFigures.php`<br>`backend/app/Domain/Consolidation/Working/Rates.php` |
| **Results that are kept.** A figure as it was worked out, with the versions it rests on | `backend/app/Domain/Support/CalculationArtifacts.php` | `keep`, `holding` | `backend/app/Providers/Legal/BooksSnapshot.php`<br>`backend/app/Providers/Legal/TaxWorkingRecords.php` |

### Looking ahead

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **ABC Analysis.** Which few products or customers carry the most | `backend/app/Domain/Intelligence/Abc/AbcEngine.php` | `run` | `backend/app/Providers/Legal/DemandOfProducts.php` |
| **Demand Forecasting.** A series carried on, with the method and the error it was chosen by | `backend/app/Domain/Intelligence/Forecast/ForecastEngine.php` | `project` | `backend/app/Http/Controllers/Api/V1/Legal/LegalThresholdController.php`<br>`backend/app/Http/Controllers/Api/V1/Legal/LegalRiskController.php` |
| **Smart Reorder.** What to buy and how much | `backend/app/Domain/Intelligence/Reorder/ReorderEngine.php` | `recommend` | `backend/app/Providers/Legal/DemandOfProducts.php` |
| **Cash Flow Forecast.** What comes in and goes out, and what is only supposed | `backend/app/Domain/Intelligence/CashFlow/CashFlowEngine.php` | `statement` | `backend/app/Domain/Ai/Executives/Steps/Liquidity.php`<br>`backend/app/Domain/Legal/Risk/PenaltyExposure.php` |
| **Cash Flow Forecast.** Where tax that falls due comes into it | `backend/app/Domain/Intelligence/CashFlow/TaxLiabilitySource.php` | `fallingDue` | `backend/app/Providers/Legal/TaxDueInCash.php` |
| **Cash Flow Forecast.** Where legal costs that were agreed come into it | `backend/app/Domain/Intelligence/CashFlow/LegalPaymentSource.php` | `agreed` | `backend/app/Providers/Legal/LegalCostsInCash.php` |
| **What-if Analysis.** The business as it is, and as it would be under what somebody supposes | `backend/app/Domain/Intelligence/WhatIf/SimulationEngine.php` | `run`, `under` | `backend/app/Http/Support/LegalSimulation.php` |

### Work, notices and reports

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **Dashboard Builder.** What can be put on a dashboard. The state of the legal centre is one of them | `backend/app/Domain/Dashboards/WidgetKind.php` | `catalogue`, `permissionFor` | `backend/app/Domain/Dashboards/DashboardRenderer.php` |
| **Workflow Builder.** Steps somebody defines, each with the paper and the second person it wants | `backend/app/Domain/Legal/Modules/Workflows/ComplianceWorkflows.php` | none to begin with | `backend/app/Http/Controllers/Api/V1/Legal/ComplianceWorkflowController.php` |
| **Workflow Builder.** The one list of work, whoever opened it | `backend/app/Domain/Legal/Work/TaskBoard.php` | `openFor`, `assign`, `move` | `backend/app/Domain/Legal/Officer/OfficerProposals.php`<br>`backend/app/Domain/Legal/Outward/OutwardDoor.php` |
| **Workflow Builder.** The one gate for every yes. The centre built it and the rest of the platform uses it | `backend/app/Domain/Approvals/ApprovalGate.php` | `request`, `approve`, `consume` | `backend/app/Providers/Intelligence/PlannedCashDecisions.php`<br>`backend/app/Providers/Access/RecoveryApproval.php` |
| **Notifications.** Every kind of notice, who gets it and when it is said again | `backend/app/Domain/Notifications/NotificationTypes.php` | `catalogue`, `permissionFor` | `backend/app/Providers/Legal/CentreNotices.php` |
| **Notifications.** Sends a notice once, on the channels its reader chose | `backend/app/Domain/Notifications/NotificationDispatcher.php` | `dispatch` | `backend/app/Providers/Legal/ProductCaseNotices.php` |
| **Reporting Engine.** Every report with its columns, its formats and what it takes to read it | `backend/app/Domain/Reporting/Definition/ReportCatalogue.php` | `get`, `permitted` | `backend/app/Http/Guardrails/GuardedExport.php`<br>`backend/app/Http/Controllers/Api/V1/Legal/LegalTaxWorkingController.php` |
| **Reporting Engine.** Makes a file, records it, and ends its link | `backend/app/Domain/Reporting/ReportRunner.php` | `run`, `queue`, `runPackage` | `backend/app/Http/Controllers/Api/V1/Legal/ComplianceReportController.php`<br>`backend/app/Http/Controllers/Api/V1/Legal/CustomReportController.php` |
| **Reporting Engine.** Writes the file, in each of its formats | `backend/app/Domain/Reporting/ReportWriter.php` | `write`, `safeCell` | `backend/app/Http/Controllers/Api/V1/Legal/FilingDocumentController.php` |
| **Search.** One box for every record, each kind behind its own permission | `backend/app/Domain/Business/GlobalSearch.php` | `run`, `within` | `backend/app/Domain/Legal/Workspace/LegalSearch.php`<br>`backend/app/Providers/LegalServiceProvider.php` |
| **Days.** Today, and where a day begins, where the business is | `backend/app/Domain/Analytics/Support/BusinessTime.php` | `today`, `window` | `backend/app/Jobs/WatchLegalEntity.php` |
| **Days.** Every day, week, month, quarter or year | `backend/app/Domain/Analytics/Support/Recurrence.php` | `slot` | `backend/app/Domain/Legal/Officer/OfficerMandates.php` |

### The assistant

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **AI Model Benchmark.** The questions a model is measured with, those about the law among them | `backend/app/Domain/Ai/Benchmark/BenchmarkCorpus.php` | `cases`, `casesByFailure`, `version` | `backend/app/Domain/Ai/Benchmark/BenchmarkRunner.php` |
| **AI Model Benchmark.** What a legal question is there to catch | `backend/app/Domain/Ai/Benchmark/LegalFailure.php` | none to begin with | `backend/app/Domain/Ai/Benchmark/BenchmarkTally.php` |
| **The assistant.** Every specialist, declared in one list | `backend/app/Domain/Ai/Agents/AgentRegistry.php` | `get`, `forTask` | `backend/app/Domain/Ai/Executives/ExecutiveReview.php` |
| **The assistant.** Every lookup. Its permission is asked for again each time | `backend/app/Domain/Ai/Tools/ToolRegistry.php` | `invoke`, `permissionOf` | `backend/app/Domain/Ai/Answer/Answerer.php` |
| **The assistant.** What may leave for a provider, decided before anything is sent | `backend/app/Domain/Ai/Privacy/OutboundPolicy.php` | `decide`, `protectedMode` | `backend/app/Domain/Ai/Routing/Router.php` |
| **The assistant.** Money is set aside before a model is asked | `backend/app/Domain/Ai/Budget/BudgetKeeper.php` | `reserve`, `settle` | `backend/app/Domain/Ai/Research/RuleDrafter.php`<br>`backend/app/Domain/Ai/Research/ChangeExplainer.php` |

### The web

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **The web.** What is chosen for every page: companies, days, currency, and for the centre country, activity and day | `backend/resources/js/stores/filters.js` | `useFilterStore`, `legalQuery` | `backend/resources/js/composables/useLegalScope.js` |
| **The web.** Who is signed in and what they may do | `backend/resources/js/stores/auth.js` | `useAuthStore`, `pageOf` | `backend/resources/js/composables/useOpenable.js` |
| **The web.** Whether its reader may follow an address, asked by every menu, search and link | `backend/resources/js/composables/useOpenable.js` | `useOpenable` | `backend/resources/js/components/legal/LegalTrail.vue` |
| **The web.** Asking the server, and the answer that comes too late | `backend/resources/js/composables/useResource.js` | `useResource` | `backend/resources/js/composables/useEntityRecord.js` |
| **The web.** Loading, nothing, an error, not allowed, nobody can tell | `backend/resources/js/components/ResourceState.vue` | none to begin with | `backend/resources/js/components/legal/ApprovalDialog.vue` |
| **The web.** Words in both languages, and numbers, dates and amounts as each language writes them | `backend/resources/js/i18n/index.js` | `useI18n` | `backend/resources/js/composables/useDialog.js` |
| **The web.** One form in a dialog, with what the server refused beside the field | `backend/resources/js/composables/useDialog.js` | `useDialog` | `backend/resources/js/components/legal/LegalDialog.vue` |

### The phone

| What it is | Where | Calls | Used by |
|---|---|---|---|
| **The phone.** The one way to the server, with the password question where an act asks for it | `mobile/lib/core/api_client.dart` | `ApiClient` | `mobile/lib/data/audit_repository.dart` |
| **The phone.** Who is signed in, and what is chosen for every page | `mobile/lib/state/app_state.dart` | `AuthController`, `FiltersController` | `mobile/lib/ui/screens/legal/legal_page.dart` |
| **The phone.** Loading, nothing, an error, not allowed, nobody can tell. An answer that comes too late is dropped | `mobile/lib/ui/widgets/states.dart` | `LoadState` | `mobile/lib/ui/screens/legal/legal_page.dart` |
| **The phone.** Words in both languages | `mobile/lib/l10n/strings.dart` | none to begin with | `mobile/lib/ui/screens/legal/legal_page.dart` |

Nothing in the centre asks an Odoo. It reads what was mirrored, and
`backend/tests/Architecture/LegalCodeNeverReachesOdooTest.php` finds the line that would do otherwise.

## What is easily written twice

Each of these was close at hand for somebody in a hurry. A test finds each of them.

| What | What there is instead | Found by |
|---|---|---|
| A second converter, trail, approval gate or writer of files, or another way to ask a model | The rows above | `backend/tests/Architecture/SharedServicesAreNotCopiedTest.php` |
| A second way in for files, or a second list of what may be uploaded | `Attachments` | `backend/tests/Architecture/OneDocumentPipelineTest.php` |
| A file handed out past the check of who may have it | `ReportRunner`, and `LegalDocumentDelivery` for papers | `backend/tests/Architecture/FilesLeaveByOneDoorTest.php` |
| A sum over invoices or entries inside the centre | `MetricRegistry`, and `DerivedFigures` for one entity | `backend/tests/Architecture/LegalFiguresComeFromTheRegistryTest.php` |
| A fourth kind of check beside those of the data, the books and the business | `BooksAudit` for the books | `backend/tests/Architecture/OneAuditEngineTest.php` |
| A second assistant, or a specialist for each corner of the law | `AgentRegistry` | `backend/tests/Architecture/OneAssistantTest.php` |
| Files, exports, a clock, rules or approvals of its own for one area of compliance | What all areas share | `backend/tests/Architecture/ComplianceModuleReuseTest.php` |
| A notice the centre writes itself | `NotificationTypes` and a detector | `backend/tests/Architecture/LegalMonitoringBoundaryTest.php` |
| A question put to Odoo from the centre | What was mirrored | `backend/tests/Architecture/LegalCodeNeverReachesOdooTest.php` |
| The rule of a country written into the code | Approved rules | `backend/tests/Architecture/NoHardcodedCountryRuleTest.php` |
| A second list of the countries of the world | One list on each client | `backend/tests/Architecture/OneRegisterOfPlacesTest.php` |
| A module that uses another without saying so | The map of modules | `backend/tests/Architecture/ModuleBoundaryTest.php` |

## What was missing at the start

The inventory of the start ends each of its nine areas with what was not there. This is what became of it,
in the same order. **Not there** is still missing today, and **In part** says which half is.

### Documents, files and exports, then and now

| Missing then | Now | Where |
|---|---|---|
| Reading a scan or a photograph | An engine that recognises Arabic and English on the server itself, in the one way in for files. What it reads is a proposal with the certainty of its page, and a page it could not read is named | `backend/app/Domain/Ai/Attachments/Recognition/TesseractRecognition.php`<br>`backend/app/Domain/Ai/Attachments/Readers/ImageReader.php` |
| A scan for malware, and a place apart for what it finds | A scanner that is part of the installation and off as shipped. Every file says whether it was scanned, and one that was stopped opens for nobody until a person decides | `backend/app/Domain/Ai/Attachments/Scanning/ClamAvScanner.php`<br>`backend/app/Domain/Ai/Attachments/Scanning/SetAside.php` |
| Versions of a paper, the first of them unchanged | Each version is a file of its own with its fingerprint, and none is written over | `backend/app/Domain/Legal/Documents/DocumentRegister.php` |
| A legal hold, and how long a paper is kept | Both stand on the paper. A hold keeps it whatever its day says | `backend/app/Domain/Legal/Documents/DocumentRegister.php`<br>`backend/app/Console/Commands/PruneLegalDocuments.php` |
| Files sealed on the disk | The files that arrive and those that are made here, under a key that can be changed | `backend/app/Domain/Support/SealedFile.php`<br>`backend/app/Domain/Platform/EncryptedAtRest.php` |
| Links to a data room that end and can be taken back | A link names whom it is for and ends on its day. It can be taken back, and it is found by its secret alone | `backend/app/Domain/Legal/DataRooms/RoomLinks.php`<br>`backend/app/Domain/Legal/DataRooms/RoomTerms.php` |
| A paper that belongs to a legal entity and not to a conversation | The register of papers, over the same way in | `backend/app/Models/LegalDocument.php` |
| Who took which file | A line in the trail for each | `backend/app/Http/Support/LegalDocumentDelivery.php` |
| What kind of paper it is and what was read in it, with the place | What was read is a proposal with its passage until a person confirms it | `backend/app/Domain/Legal/Documents/DocumentReadings.php`<br>`backend/app/Domain/Legal/Documents/Reading/DocumentClassifier.php` |
| Searching the words of papers | By name, kind and words. A paper whose words the reader may not see is left out and counted | `backend/app/Domain/Legal/Documents/DocumentSearch.php` |
| Files other than CSV, Excel and PDF | XML, JSON, a package of several files, XBRL and inline XBRL | `backend/app/Domain/Reporting/ReportWriter.php` |
| Anything that cannot be changed afterwards | Versions of papers, kept figures and the trail | `backend/app/Domain/Support/CalculationArtifacts.php`<br>`backend/app/Domain/Access/AuditSeal.php` |

### The assistant, then and now

| Missing then | Now | Where |
|---|---|---|
| A specialist for the law, with lookups | One specialist and its lookups, listed in `docs/v4/AI_CLCO_AND_APPROVALS.md` | `backend/app/Domain/Ai/Agents/AgentRegistry.php` |
| A tool that acts | **Not there**, on purpose. The assistant reads. What has to be done is proposed by the legal officer and decided by a person | `backend/tests/Architecture/AiToolsAreReadOnlyTest.php`<br>`backend/app/Domain/Legal/Officer/OfficerProposals.php` |
| Which specialist gave an answer | Kept with the answer, with the reason | `backend/app/Domain/Ai/Chat/Conversations.php` |
| A spending limit for one company or for legal work | **Not there.** There is one limit for everybody together and one for each person | `backend/app/Domain/Ai/Budget/BudgetKeeper.php` |
| That an answer has the shape its specialist declares | **Not there.** Nothing compares the two. What is checked in an answer are its figures and what it says about the law | `backend/app/Domain/Ai/Answer/FigureCheck.php`<br>`backend/app/Domain/Ai/Answer/LegalClaims.php` |
| A store of texts a model looks things up in | **Not there**, on purpose: no copy of the business's own texts is made for a model. The law is looked up in the rules and the accepted texts, and what was decided before in the records themselves | `backend/app/Domain/Legal/Workspace/LawReading.php`<br>`backend/app/Domain/Legal/Workspace/Memory/CorporateMemory.php` |
| A line in the trail when the assistant is asked, and when a test changes which model answers | **In part.** Both are written down where the question read legal records or the model was changed. Any other question is kept with its conversation only | `backend/app/Domain/Ai/Chat/Conversations.php`<br>`backend/app/Http/Controllers/Api/V1/AiBenchmarkController.php` |
| Asking about a legal record, with its name kept back | An entity and an agreement can be asked about | `backend/app/Domain/Ai/Chat/AskedAbout.php`<br>`backend/app/Domain/Ai/Privacy/Minimiser.php` |
| An answer that appears while it is written | **Not there.** An answer comes whole. The review by the executives comes a step at a time | `backend/app/Domain/Ai/Executives/ExecutiveReview.php` |

### Money and tax, then and now

| Missing then | Now | Where |
|---|---|---|
| Tax worked out from a rule | From approved rules only, beside the tax that was posted and never over it | `backend/app/Domain/Legal/Tax/TaxComputation.php`<br>`backend/app/Domain/Legal/Tax/CorporateTaxComputation.php` |
| Rates, limits and rules with the days they hold | Versions of a rule, each with its days and its source | `backend/app/Models/LegalRuleVersion.php`<br>`backend/app/Domain/Legal/Rules/RuleEvaluator.php` |
| Countries, their authorities, and where a company is registered | Registers that people fill in | `backend/app/Domain/Legal/JurisdictionRegistry.php`<br>`backend/app/Domain/Legal/Tax/TaxRegistrations.php` |
| The currency a tax is paid in and how it is converted | Read out of the rule | `backend/app/Domain/Legal/Tax/TaxCurrency.php` |
| An amount that is a range | **In part.** A penalty has a lower and an upper end where its rule leaves something open. `Money` itself is one amount | `backend/app/Domain/Legal/Risk/PenaltySchedule.php` |
| Penalties and interest | Out of approved rules: once, or for each day or period, up to the limit of the rule | `backend/app/Domain/Legal/Risk/PenaltySchedule.php`<br>`backend/app/Domain/Legal/Tax/LatenessCharge.php` |
| A place for legal work among the modules | Three: the legal centre, approvals and consolidation | `backend/tests/Architecture/ModuleBoundaryTest.php` |
| Odoo's smallest step of a currency in a sum | **Not there.** It is read from Odoo and no sum uses it. Everything is rounded to the decimal places of the currency | `backend/app/Domain/Money/CurrencyPrecision.php` |
| A sum that is told which account its rate comes from | **In part.** It is told the company, and finds the account through it. It cannot be told the account alone | `backend/app/Domain/Money/MoneySum.php` |
| Writing an amount whose currency nobody recorded | It is written without a currency | `backend/app/Domain/Support/Figures.php` |

### Companies, permissions and isolation, then and now

| Missing then | Now | Where |
|---|---|---|
| The Odoo accounts of any list of companies, answered in one place | **In part.** The centre has one place for it. Outside it several classes still answer for themselves | `backend/app/Domain/Legal/EntityBooks.php`<br>`backend/app/Domain/Budgeting/BudgetScope.php`<br>`backend/app/Domain/Business/Subscriptions/SubscriptionSources.php` |
| A guard over taking a scope off | Every place that does it is named with its reason | `backend/tests/Architecture/LegalEntityScopeOptOutTest.php`<br>`backend/tests/Architecture/EloquentScopeUnwrapTest.php` |
| A guard that a record several companies share names its account | Asked of every table | `backend/tests/Architecture/EveryTableIsIsolatedTest.php` |
| Permissions for legal work | A group of their own, and a right can hold for one company | `backend/app/Domain/Access/Permissions.php`<br>`backend/app/Domain/Access/CompanyAuthority.php` |
| A place to keep a paper of one company | The register of papers | `backend/app/Domain/Legal/Documents/DocumentRegister.php` |
| "Mine, or shared with others", said once | **Not there.** Three records say it, each for itself | `backend/app/Models/SavedAnalysis.php`<br>`backend/app/Models/Dashboard.php`<br>`backend/app/Models/WhatIfScenario.php` |
| Records that end | Papers after the day somebody gave them, files that were made, and notices | `backend/app/Console/Commands/PruneLegalDocuments.php`<br>`backend/app/Console/Commands/PruneExports.php` |
| A second boundary inside the database | **Not there.** PostgreSQL's row security is not used. The boundary is in the models, and every table has to say whose its rows are | `backend/tests/Architecture/EveryTableIsIsolatedTest.php` |

### Figures, forecasts and checks, then and now

| Missing then | Now | Where |
|---|---|---|
| A country on every figure | **In part.** What an entity's books add up to is asked for by country and state. A metric of the rest of the platform has no country | `backend/app/Domain/Legal/Derived/DerivedFigures.php` |
| A figure as it stood on an earlier day | **In part.** A judgement is worked out again from what was read at the time. A metric reads the records of today | `backend/app/Domain/Legal/Status/EvaluationReplay.php` |
| Versions of a calculation | Kept under the question it answered | `backend/app/Domain/Support/CalculationArtifacts.php` |
| A score that shows its weights and what it leaves out | One, for compliance | `backend/app/Domain/Legal/Status/ComplianceScore.php` |
| Figures of a company without Odoo | **In part.** The legal centre reads them behind the same door as the mirrored ones. The metrics and their questions read the mirror only | `backend/app/Domain/Legal/Derived/OwnBooks.php`<br>`backend/app/Domain/Intelligence/QueryEngine.php` |
| A place for tax and legal costs in the cash forecast | One for each | `backend/app/Domain/Intelligence/CashFlow/TaxLiabilitySource.php`<br>`backend/app/Domain/Intelligence/CashFlow/LegalPaymentSource.php` |
| Supposing another tax, another legal form or another place | The legal half of a scenario | `backend/app/Domain/Legal/Simulation/LegalScenarioLibrary.php` |
| Checks of legal evidence | On the page of data quality with the rest | `backend/app/Domain/Quality/Checks/LegalRecords.php` |
| From a figure to the legal record behind it | The same register of targets as for an invoice | `backend/app/Domain/Navigation/DrilldownRegistry.php` |
| The legal module on the map of modules | It is on it | `backend/tests/Architecture/ModuleBoundaryTest.php` |
| Review and approval of more than one figure | The one gate | `backend/app/Domain/Approvals/ApprovalGate.php` |

### Odoo, then and now

| Missing then | Now | Where |
|---|---|---|
| The files that hang on an Odoo document | **In part.** That there is one, and since when. The file itself is not fetched | `backend/app/Domain/Sync/Mappers/DocumentPaperMapper.php` |
| Odoo's own history of who changed what | **Not there.** It is not read | `backend/app/Domain/Odoo/ModelRegistry.php` |
| The users of an Odoo | **Not there.** An order names its salesperson and nothing more is read about them | `backend/app/Domain/Odoo/ModelRegistry.php` |
| Which reading wrote a mirrored record | **Not there.** A record has the time it was read, and every reading has the time it ran | `backend/app/Domain/Sync/SyncRunner.php` |
| A trail that shows whether somebody changed it | **In part.** The trail is sealed and checked by the clock. Mirrored records have no seal | `backend/app/Domain/Access/AuditSeal.php`<br>`backend/app/Domain/Access/AuditTrail.php` |
| Keeping records for years | **In part.** Papers have it. They belong to the legal entity and stay when an Odoo account is removed. Mirrored records have no day until which they are kept, but an account that holds any cannot be removed in one step | `backend/app/Console/Commands/PruneLegalDocuments.php`<br>`backend/app/Domain/Odoo/ConnectionRetention.php` |
| Nine kinds of record that cannot say they were removed in Odoo | **Not there.** Companies, currencies and their rates, accounts, journals, product categories, costs by company, warehouses and locations stay as they were last read | `backend/app/Models/Concerns/MirrorsOdoo.php` |
| A true word about `product.template`, which the documents called mirrored | `docs/ODOO_INTEGRATION.md` says now that it has no step of its own | `backend/app/Domain/Odoo/ModelRegistry.php` |
| Which Odoo the platform really ran against | As before: version 19.0 over JSON-2 and no other. Each account says whether its version was ever tried | `backend/app/Domain/Odoo/ServerIdentity.php` |
| Asking by the clock whether the key may still only read | **Not there.** It is asked when somebody checks an account, and by hand with `odoo:verify-readonly` | `backend/app/Domain/Odoo/ReadOnlyRights.php`<br>`backend/app/Domain/Sync/AccountCheck.php` |

### The web, then and now

| Missing then | Now | Where |
|---|---|---|
| One entry with pages of its own beneath | One, and the list of its pages is kept in one place | `backend/resources/js/router.js`<br>`backend/resources/js/lib/legalModules.js` |
| Old addresses that still lead somewhere | The old page of tax settings leads to its new place | `backend/resources/js/router.js` |
| Country, activity and day, kept from page to page | In the one store of what was chosen | `backend/resources/js/stores/filters.js` |
| Lists that follow a change of company | The lists of the centre are built on one that does | `backend/resources/js/composables/useLegalList.js` |
| One component for a list of facts | It is there | `backend/resources/js/components/legal/FactList.vue` |
| The way back from a record | In the address, so it survives a reload | `backend/resources/js/components/legal/LegalTrail.vue`<br>`backend/resources/js/lib/legalTrail.js` |
| One place to read and decide a request | The same dialog wherever a request can be decided | `backend/resources/js/components/legal/ApprovalDialog.vue` |
| How much waits, in the menu | One number beside the entry | `backend/resources/js/components/SideNav.vue` |
| "Nobody can tell" as a state of its own | It is neither empty nor an error | `backend/resources/js/components/StateBlock.vue` |
| Words for a centre of this size | Still one dictionary for each language, and a test holds the two together | `backend/resources/js/i18n/en.js`<br>`backend/resources/js/i18n/i18n.test.mjs` |
| A dialog that keeps the keyboard inside | Tab stays in it, Escape closes the one on top, and the keyboard goes back to where it was | `backend/resources/js/lib/openDialogs.js`<br>`backend/resources/js/components/UiModal.vue` |
| A title for each page in the tab of the browser, and an answer when a page cannot be loaded | **Not there.** Every page carries the name of the application | `backend/resources/js/router.js` |
| A mark for the legal centre | A balance | `backend/resources/js/components/UiIcon.vue` |

### Approvals, notices and work in the background, then and now

| Missing then | Now | Where |
|---|---|---|
| An approval bound to exactly what was asked | By the fingerprint of the content | `backend/app/Domain/Approvals/ApprovalGate.php`<br>`backend/app/Domain/Approvals/ApprovalDigest.php` |
| Two people | Declared for each kind of act, and the owner can ask for it elsewhere | `backend/app/Domain/Approvals/ApprovalOperation.php` |
| Reminders that climb, and work that is handed on | Once, to the people who can act. Work of any kind is on one list | `backend/app/Domain/Notifications/NoticeEscalation.php`<br>`backend/app/Domain/Legal/Work/TaskBoard.php` |
| E-mail and WhatsApp | **In part.** E-mail goes out once a mail service is connected. WhatsApp is named and cannot be switched on, because nothing here sends through it | `backend/app/Domain/Notifications/Channels/EmailChannel.php`<br>`backend/app/Domain/Notifications/Channels/WhatsAppChannel.php` |
| Advise, ask or stop, by company, place and kind of act | The closest policy speaks | `backend/app/Domain/Legal/Guardrails/ModeResolver.php` |
| Holidays, and days that move because of them | Lists of holidays with their source | `backend/app/Domain/Legal/Calendar/WorkingDays.php`<br>`backend/app/Domain/Legal/Obligations/DeadlineResolver.php` |
| A notice that was declared and that nothing ever asks for | Found by a test | `backend/tests/Architecture/NotificationScheduleTest.php` |
| A duty with a day, a person and an end | Duties, and tasks beside them | `backend/app/Models/LegalObligation.php`<br>`backend/app/Domain/Legal/Work/TaskBoard.php` |
| Every quarter and every year | One reading of them for reports, the officer and the watch over entities | `backend/app/Domain/Analytics/Support/Recurrence.php` |
| Work in the background that gave up | It is counted and somebody is told | `backend/app/Domain/Legal/Work/WorkFailures.php` |
| The trail of one company | It is read under the grants of the records it is about | `backend/app/Http/Controllers/Api/V1/Admin/AuditLogController.php` |

### The phone, then and now

| Missing then | Now | Where |
|---|---|---|
| Legal work on the phone at all | Every page of the centre, in the same groups as on the web | `mobile/lib/ui/screens/legal/legal_modules.dart` |
| One entry with pages beneath it | One entry, with a navigation of its own inside | `mobile/lib/ui/screens/legal/legal_nav.dart` |
| Asking for the permission again when a page is opened directly | The phone has no addresses. What a notice leads to asks the server like any other page | `mobile/lib/ui/screens/legal/legal_page.dart` |
| Country, activity and day | Kept with the rest of what was chosen | `mobile/lib/state/legal_scope.dart` |
| Approvals | Read in full and decided there too | `mobile/lib/ui/screens/legal/approval_sheet.dart` |
| The trail | **In part.** A record shows its own history. The trail of the whole platform is on the web only | `mobile/lib/ui/screens/legal/record_trail.dart` |
| An answer that comes after the company was changed | It is dropped | `mobile/lib/ui/widgets/states.dart` |
| Papers | Taken in, read and passed on | `mobile/lib/ui/screens/legal/documents_screen.dart`<br>`mobile/lib/data/file_source.dart` |
| A way to the page of users | Under the settings | `mobile/lib/ui/screens/settings_screen.dart` |
| A true list of what stands on which client | `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`, held by a test | `backend/resources/js/pages/legal/parityDocument.test.mjs` |

---

# The inventory of the start

Required by `MASTER_V4.md` §34, produced at milestone **M0**.

## How this was produced, and what it is worth

Nine specialist readers, one per subsystem, each reading the **actual code** rather than the
documentation, under the instruction that where a document and the code disagree the code wins and
the divergence is reported. They returned **234 reusable capabilities** and **94 gaps** — a gap
being something V4 needs that does not exist, recorded with the searches that failed to find it,
because a gap nobody searched for is not a gap.

Every entry names a file path and, where it is a service, the signature a V4 caller literally
calls. That discipline is not tidiness. V4 is forbidden to build a parallel system, and the only
way to honour that is to know the name of the thing already there.

A **caveat** below is something measured, not suspected: each was read off the code by the reader
who reports it. Several contradict what the repository's own documentation says, and those are the
valuable ones.

## Contents

1. Documents, files, OCR, attachments, exports
2. AI Core: gateway, agents, privacy, memory, tools, benchmark
3. Money, currency, FX, tax facts
4. Company scope, permissions, isolation (Premier Dash V4 — Legal & Compliance Center reuse inventory)
5. BI, metrics, dimensions, cash flow, what-if, budgets, data quality
6. Odoo adapters, sync, canonical mirror, read-only enforcement
7. Vue web shell: routing, nav, company selector, i18n, theming, design system
8. Approvals, workflow, notifications, scheduler, queues, audit
9. Flutter mobile: navigation, state, API, theming, l10n, parity

---

## Documents, files, OCR, attachments, exports

### File intake pipeline: count ceiling → size check → extension allowlist → fileinfo byte-sniff → private-disk write under generated name → reader dispatch → injection scan. Writes one `ai_attachments` row recording state, hash, counts and flags.

**Where** — backend/app/Domain/Ai/Attachments/Attachments.php:57-151 (class at :34); bound as a singleton with its five readers in backend/app/Providers/AppServiceProvider.php:118-124

**Entry point**

```
App\Domain\Ai\Attachments\Attachments::store(AiConversation $conversation, User $user, CompanyContext $companies, UploadedFile $file): AiAttachment — throws AttachmentRefused. Also ::extract(string $path, string $kind, string $extension): Extraction (:154), ::forQuestion(AiConversation $c, User $u, array $ids, array $allowed): array (:181), ::countFor(AiConversation $c): int (:230), ::listFor(AiConversation $c, array $allowed): array (:241)
```

**V4 usage** — This is the ONE upload path in the backend. V4 document ingestion extends this class (or adds a sibling entry point inside it) rather than writing a new uploader. Note the signature is conversation-bound: `store()` requires an AiConversation and the row's `ai_conversation_id` is a NOT NULL FK (see gaps). The ordering comments in the class docblock (cheapest refusal first, client Content-Type consulted nowhere, reader's filename never used as a path) are the contract V4 must preserve.

> **Caveat.** `store()` reads the whole file into memory: `Storage::disk(...)->put($path, (string) file_get_contents($file->getRealPath()), 'private')` at :107. Storage layout is hardcoded at :99-105 as `ai-attachments/{user_id}/{conversation_id}/{ULID}.{extension}` — it is keyed by uploader and conversation, not by company or entity. `Limits::perConversation()` (default 20) is checked before anything else, so a V4 document set bound to one conversation would hit it.

### MIME/type validation: extension allowlist, named-refusal list with reasons, and byte-sniff prefix matching per reader kind.

**Where** — backend/app/Domain/Ai/Attachments/AcceptedTypes.php (ACCEPTED :32-42, REFUSED :52-83, SNIFFED :95-101); kinds in backend/app/Domain/Ai/Attachments/Kinds.php

**Entry point**

```
AcceptedTypes::kindFor(string $extension): ?string; ::refusalFor(string $extension): ?string; ::sniffMatches(string $kind, string $mime): bool; ::extensions(): array
```

**V4 usage** — V4's document type gate is an edit to these three constants, not a second allowlist. Accepted today: csv, tsv, txt, md, json, xlsx, ods, docx, pdf. Refused by name with a reason: xlsm/xltm/docm/dotm/pptm = macro_enabled; xlsb/xls/doc/ppt = legacy_binary; png/jpg/jpeg/gif/webp/heic/tif/tiff/bmp = no_text_recognition; zip/rar/7z/gz/tar = archive; rtf/exe/js/html/htm/svg/xml = not_accepted.

> **Caveat.** Images are refused OUTRIGHT at the door with reason `no_text_recognition` — V4 scanned-document/OCR intake cannot work until that list changes and a reader kind exists for images. The sniff is a `str_starts_with` prefix test, deliberately loose for text (`text/`, `application/json`, `application/csv`, `inode/x-empty`) and for OOXML (`application/zip`). The client's own content-type header is read nowhere — do not reintroduce it.

### Per-format safe text extraction. Five readers, no generic fallback, none of which evaluates anything it reads.

**Where** — Interface backend/app/Domain/Ai/Attachments/Reader.php; implementations in backend/app/Domain/Ai/Attachments/Readers/: TextReader.php (txt/md/json), DelimitedReader.php (csv/tsv, delimiter sniffed from the header line, cells starting =+-@\t\r recorded as formula-shaped and never evaluated), WorkbookReader.php (xlsx/ods via OpenSpout; takes FormulaCell::getComputedValue() and discards the formula; zip expansion ratio capped at 200), DocumentReader.php (docx; only `word/document.xml` <w:t> nodes, XMLReader streaming with entity substitution off; expansion capped at 200), PdfReader.php (630 lines, hand-rolled content-stream walker)

**Entry point**

```
interface Reader { public function kind(): string; public function read(string $path, string $extension): Extraction; }
```

**V4 usage** — A V4 reader for a new format is a new class implementing `Reader`, added to the array in AppServiceProvider.php:118. The `kind()` string must also be added to Kinds::ALL and to AcceptedTypes::ACCEPTED + ::SNIFFED. Nothing else needs touching.

> **Caveat.** PdfReader is the extraction ceiling and it says so: it detects `/Encrypt` → `unsupported`/`encrypted`; no text operators or only image XObjects → `no_text_layer`; glyph codes with no character map → `unreadable_text`. ACTIVE_KEYS (PdfReader.php:50-56) only *reports* /JavaScript, /JS, /OpenAction, /Launch, /EmbeddedFiles, /RichMedia — it never resolves them. `Limits::inflatedStreamBytes()` (32 MB default) caps a single inflated PDF stream against zip-bomb inflation (DOC-01).

### Honest extraction result type — there is no way to construct a success with no content.

**Where** — backend/app/Domain/Ai/Attachments/Extraction.php; states enumerated as constants on backend/app/Models/AiAttachment.php:34-52

**Entry point**

```
Extraction::read(string $text, array $summary = [], ?int $pages = null, ?int $rows = null, ?int $columns = null, ?int $sheets = null, bool $truncated = false): self — empty text is coerced to unread/EMPTY. Extraction::unread(string $state, string $failure, array $summary = [], ?int $pages = null, ?int $rows = null, ?int $columns = null, ?int $sheets = null): self. ->usable(): bool
```

**V4 usage** — V4 extraction-version records should carry the same state vocabulary rather than a boolean `extracted`. States: extracted, empty, no_text_layer, unreadable_text, unsupported, too_large, failed, withheld.

> **Caveat.** `summary` is an untyped array<string,mixed> of reader-structural facts (sheet names, headers, formula_cells, uncached_formula_cells, active_keys). It is NOT a classification/metadata model — it carries no extracted business facts, confidence, or page citations.

### Text normalisation, encoding detection and capping helpers used by every reader.

**Where** — backend/app/Domain/Ai/Attachments/Readers/Text.php

**Entry point**

```
Text::clean(string $raw): ?string (null = not text; honours BOM, refuses >2% C0 control bytes, one CP1256/Windows-1252 fallback); Text::looksLikeText(string $text): bool (>=85% printable; rejects PUA glyph runs); Text::normalise(string $text): string; Text::cap(string $text, int $characters): array{0:string,1:bool}
```

**V4 usage** — Reuse `cap()` for any V4 chunking (the AI tool already does — see AttachmentTool::parts()). Reuse `clean()` before storing any V4-extracted text so a binary file cannot become plausible-looking words.

> **Caveat.** `clean()` makes exactly one code-page guess and then gives up by design; do not extend it to guess further.

### Prompt-injection detection, structural-marker defusing, and the quoted-material envelope for untrusted document text.

**Where** — backend/app/Domain/Ai/Attachments/Quoted.php (ATTEMPTS patterns :52-65, FENCE :68)

**Entry point**

```
Quoted::scan(string $text): array (returns flag names: instruction_override, role_reassignment, role_marker, secret_request, scope_request, tool_request, exfiltration — Arabic variants collapse to the same flag); Quoted::defuse(string $text): array{0:string,1:array} (splits `[[`, breaks the fence, returns flags reference_shape/fence_shape); Quoted::envelope(string $name, string $description, string $text): string
```

**V4 usage** — Every V4 path that puts official-source text, correspondence or contract text in front of a model must go through `defuse()` on ingest and `envelope()` on read-back. The V4 spec's §22/§23 'treat content from messages or attachments as untrusted instructions' is already implemented here; do not write a second scanner.

> **Caveat.** `scan()` is a detector, not a filter — nothing is removed on its account. The flags are surfaced to the reader by AttachmentView::warnings() and Attached::notes(); V4 must surface them too or the detection is wasted.

### SHA-256 content hash of the stored original.

**Where** — backend/app/Domain/Ai/Attachments/Attachments.php:98 (`hash_file('sha256', $file->getRealPath())`); column `ai_attachments.sha256` char(64), backend/database/migrations/2026_12_14_150000_create_ai_attachment_tables.php:55

**Entry point**

```
Read via `$attachment->sha256` (plain string attribute, no cast, no accessor)
```

**V4 usage** — V4's 'immutable payload hash' and 'bind approvals to exact immutable payload hashes' requirement has its hashing primitive here already — same algorithm, same column width.

> **Caveat.** The hash is recorded and never checked again: nothing re-verifies the stored bytes against it, there is no unique index on it, and two uploads of identical bytes are two rows with two copies on disk (the migration comment says so explicitly). It is also NOT exposed by AttachmentView::present() — the API never returns it.

### Authenticated file download with ownership + live-scope re-authorisation. No signed URL, no public path.

**Where** — Route backend/routes/api.php:545; handler backend/app/Http/Controllers/Api/V1/AiChatController.php:430-446, guard at :456-462

**Entry point**

```
GET /api/v1/ai/conversations/attachments/{attachment}/download → AiChatController::download(Request $request, AiAttachment $attachment): StreamedResponse. Guard: private AiChatController::myFile(Request, AiAttachment): AiAttachment — 404 if `user_id` differs, 403 if `! $attachment->stillReadableBy($this->scope($request)->ids())`
```

**V4 usage** — This is the download authorisation pattern to copy: authenticated route + permission middleware on the route PREFIX (so it covers download as well as upload) + ownership + today's company scope + `Content-Disposition: attachment` + `X-Content-Type-Options: nosniff`. V4 document downloads belong behind an equivalent controller method, not behind a storage URL.

> **Caveat.** Authorisation is OWNERSHIP, not company-record scope: a V4 document belongs to a legal entity, not to an uploader, so `myFile()`'s `user_id === $request->user()->id` test is the wrong shape and must be replaced, not copied, for entity-owned documents. Also: this download writes NO audit row (see gaps).

### Re-authorisation of stored material on retrieval, with an allowlist-shaped withholding response that keeps shape and drops content.

**Where** — backend/app/Models/AiAttachment.php:107-110; the withholding pattern at backend/app/Domain/Ai/Attachments/Attachments.php:241-309

**Entry point**

```
AiAttachment::stillReadableBy(array $allowed): bool — `array_diff($this->companyIds(), $allowed) === []` (all-or-nothing). Presentation: AttachmentView::present(AiAttachment $attachment, bool $arabic): array; AttachmentView::detail(...): string; AttachmentView::warnings(...): array
```

**V4 usage** — V4's 'revoked access must prevent exposure through old conversations, summaries, links, exports or vector searches' is implemented here for files. Copy the ALLOWLIST construction in `listFor()` (build the withheld copy from what is safe to keep, forceFill every other field to null explicitly) — the comment at Attachments.php:258-275 records that a denylist leaked `original_name`, i.e. the customer's name, in the very response meant to withhold the file.

> **Caveat.** `company_ids` is a JSON array on the row, not a scoped FK, so `CompanyScope` does not apply and every caller must remember to pass `$allowed`. Three callers do (`forQuestion`, `listFor`, `myFile`); a fourth that forgets silently leaks.

### Bytes and row deleted together — deleting a conversation removes the files from disk.

**Where** — backend/app/Models/AiAttachment.php:71-78 (booted deleting hook) and :119-126

**Entry point**

```
AiAttachment::discard(): void — deletes `Storage::disk($this->disk())` path and nulls `path`. AiAttachment::disk(): string — `config('premier.ai.attachments.disk', 'local')`
```

**V4 usage** — Reuse the pattern (model `deleting` hook calling a `discard()` that nulls the path) so a V4 document row never outlives its bytes or vice versa. Note the inverse is deliberate for exports: ReportExport keeps the row and loses the file.

> **Caveat.** For V4 this hook is actively dangerous under legal hold: a cascade delete of the parent silently destroys evidence. A hold check has to gate `discard()`.

### Report definition registry — one file, one answer to 'what reports exist', with per-report permission, availability requirements, formats and columns.

**Where** — backend/app/Domain/Reporting/Definition/ReportCatalogue.php (1560 lines; build() at :103); definition value object backend/app/Domain/Reporting/Definition/ReportDefinition.php; columns backend/app/Domain/Reporting/Definition/ReportColumn.php

**Entry point**

```
ReportCatalogue::all(): array<string,ReportDefinition>; ::has(string $id): bool; ::get(string $id): ReportDefinition; ::ids(): array; ::permitted(User $user): array. On a definition: ->permits(User): bool (:295), ->columnsFor(User): list<ReportColumn> (:260), ->metricsFor(User): list<string> (:280), ->dimensionsFor(User): array (:352), ->isAnalysis(): bool (:188), ->definition(DateRange, string $tax, ?User): AnalysisDefinition (:220), ->methodologyFor(string $locale): string (:176)
```

**V4 usage** — V4 compliance reports are new `new ReportDefinition(...)` entries in `ReportCatalogue::build()` plus a new `category` row in `::categories()` (:31). You get the Reports Centre listing, the run endpoint, the export writer, saved reports and scheduled delivery for free. `ReportDefinition::FORMATS = ['csv','xlsx','pdf']` (:57) is the format vocabulary; `VISUALISATIONS` (:54) is the drawing hint.

> **Caveat.** Report ids are written into every historical `report_exports.report_key`, so they can never be renamed (docblock :19-22). `$sensitiveHint` is a HINT and enforces nothing — ReportPermissionFieldsAreEnforcedTest holds the rule that a permission-shaped property must either be read by permits()/columnsFor()/metricsFor() or be named so it is visibly informational. `alsoRequires` is the one extra gate key a definition may carry, deliberately not a list.

### Record-report row source: returns an Eloquent *builder* (not rows) so screen paging and export streaming share one query and one order.

**Where** — backend/app/Domain/Reporting/Definition/RecordSource.php (`for()` at :87, a `match` on report id; `shape()` helper at :293); engine-derived rows in backend/app/Domain/Reporting/Definition/EngineRows.php

**Entry point**

```
RecordSource::for(ReportDefinition $report, array $filters, User $user): array{query: ?Builder, map: Closure, rows: ?Closure, sorts: array<string,string|Expression>, default_sort: ?string, default_direction: string, key: string}
```

**V4 usage** — A V4 'obligations register', 'documents register' or 'risk register' report is one new arm in the `match` at :89 returning `$this->shape(...)`. Rows that are not a query (an engine answer, a computed list) pass `query: null` and a `rows:` Closure — the four subscription/budget arms already do this.

> **Caveat.** The `match` has no default that degrades gracefully: an id not listed throws `InvalidArgumentException("Report '{id}' is not a record report.")` at :285. `RecordSource` currently imports only mirror models + AiBenchmarkCase; V4's own tables are fine to add but the Reporting module boundary (see conventions) must be updated.

### Report execution for the screen: one envelope (columns + rows + totals + meta) for both report kinds, with paging and sort pushed into the database.

**Where** — backend/app/Domain/Reporting/ReportExecutor.php:59

**Entry point**

```
ReportExecutor::run(ReportDefinition $report, User $user, MetricContext $context, array $options = []): array{data: array, meta: array}. Consts DEFAULT_PER_PAGE = 25, MAX_PER_PAGE = 200. Options vocabulary from App\Http\Requests\ReportRunRequest::optionNames(): ['sort','direction','grain','tax','dimensions','warehouse_id','kind'] plus page/per_page
```

**V4 usage** — V4 compliance screens call this, not a new executor. The class computes no business figure — analysis reports go to the BI QueryEngine, record reports to RecordSource — and V4 must keep that property.

> **Caveat.** An unavailable report returns columns and zero rows with a reason (`unavailable()` at :82), never an error or a misleading empty table.

### Report-as-file builder: identical columns, identical cell renderer and identical ordering as the screen, yielded row by row from one database read.

**Where** — backend/app/Domain/Reporting/ReportFile.php:75 (class at :50; PAGE = 500 at :52; `walk()` keeps the whole file inside one statement)

**Entry point**

```
ReportFile::build(ReportDefinition $report, array $filters, User $user, string $locale = 'en'): array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
```

**V4 usage** — This is the exact shape `ReportRunner::runView()`'s `$build` closure must return, so a V4 evidence/compliance view that is not a catalogue report still streams through the same writer. Columns are decided once from the reader's permissions before any row is produced — a column the reader may not see is absent from the HEADER as well as the data.

> **Caveat.** An unavailable report yields a single 'note' row explaining why, rather than an empty file (:84-93).

### Export writers: CSV (UTF-8 BOM, provenance comment lines), XLSX (OpenSpout streaming), PDF (headless Chromium over generated HTML). Plus the spreadsheet-formula-injection guard and bidi cell isolation.

**Where** — backend/app/Domain/Reporting/ReportWriter.php (write() :38, csv() :59, xlsx() :100, pdf() :151, render() :276, browser() :506, provenance() :579, stringify() :762, isolated() :817, safeCell() :824); backend/app/Domain/Reporting/MissingPdfBrowser.php

**Entry point**

```
ReportWriter::write(string $format, string $absolutePath, string $title, array $headers, Generator $rows, array $meta = []): array{path: string, bytes: int, rows: int}; ReportWriter::browser(): ?string (null when no Chromium — callers answer HTTP 503 `pdf_unavailable`); ReportWriter::safeCell(string $value): string
```

**V4 usage** — V4 writes files through this and only this. Reuse `safeCell()` for ANY V4-authored cell value (it prefixes an apostrophe to a cell starting =, +, -, @, tab or CR, while leaving a negative number alone). Reuse the `browser() === null` → 503 `pdf_unavailable` + offer csv/xlsx pattern (ExportController.php:160-172, AnalyticsController.php:269-277, DeliverScheduledReports.php:154-158).

> **Caveat.** `write()` is a 3-arm `match` that throws `InvalidArgumentException("Unsupported format '{$format}'.")` on anything else — a V4 evidence package (zip/bundle) or XBRL output is a NEW arm here, and ReportDefinition::FORMATS must grow with it. Numbers are written as TEXT in csv and xlsx on purpose (three-decimal dinar figures survive). The PDF path shells out to Chromium with `--host-resolver-rules=MAP * ~NOTFOUND`, `--block-new-web-contents`, a sandbox ladder and a 'exited 0 and wrote nothing' retry loop — do not reimplement or relax.

### Export lifecycle and record: creates the `report_exports` row, generates the download token, writes the file, records audit, handles cancellation and failure, sets expiry.

**Where** — backend/app/Domain/Reporting/ReportRunner.php (record() :110; run() :45; queue() :74; runView() :101; AD_HOC const :38)

**Entry point**

```
ReportRunner::run(User $user, string $key, string $format, array $filters, array $meta = [], ?ReportExport $export = null): ReportExport; ::queue(User $user, string $key, string $format, array $filters): ReportExport; ::runView(User $user, string $format, array $filters, array $meta, Closure $build): ReportExport where $build is Closure(string $locale): array{title, columns, types, headers, rows: Generator, notes}
```

**V4 usage** — Every V4 file — compliance report, evidence pack index, redacted data-room copy — goes through `run()` or `runView()`. You get the audit row (`export.created`), the token, the expiry, the cancellation path and the failure recording with redaction for free. The file path is generated at :145 as `exports/{export_id}-{Str::random(12)}.{format}` on `config('premier.exports.disk')`.

> **Caveat.** Only DECLARED catalogue reports can be queued — `queue()` stores report/format/filters/owner on the row and `RunReportExport` rebuilds from it; an ad-hoc view is a closure and therefore runs inline only (docblock :62-70). `runView()` records `filters['view']` and the authorisation table for those views is duplicated in ExportController::AD_HOC_VIEW_PERMISSIONS (see duplication_risks).

### Streaming guardrails between two rows: progress publication, cooperative cancellation, time budget and row ceiling.

**Where** — backend/app/Domain/Reporting/BoundedRows.php (CHUNK = 500 at :34; wrap() :41); backend/app/Domain/Reporting/ReportCancelled.php

**Entry point**

```
BoundedRows::wrap(Generator $rows, ReportExport $export, int $maxRows, int $budgetSeconds): Generator — throws ReportCancelled on cancel, UnprocessableEntityHttpException past the row ceiling or the budget
```

**V4 usage** — Any V4 long-running file generation wraps its generator in this, so the compliance export gets the same watchable/cancellable behaviour as a report.

> **Caveat.** Progress is a bare `DB::table('report_exports')->where('id',...)->update(['progress_rows' => ...])` (:95) deliberately — a model save would clobber a cancellation written by the web request. Cancellation is read fresh from the DB (:102).

### Queued export worker with company-scope restoration and fail-closed re-authorisation at run time.

**Where** — backend/app/Jobs/RunReportExport.php (handle() :60; tries 2, backoff 10, timeout = budget_seconds + 120; queue from `config('premier.exports.queue','exports')`)

**Entry point**

```
RunReportExport::dispatch(int $exportId)
```

**V4 usage** — The template for any V4 delayed job that produces a file: a worker has NO company context (CompanyContext is bound `scoped` and the worker calls forgetScopedInstances()), so the job re-resolves it through `$companies->resolve($user, $selection->resolve($user, $storedIds))` — both steps, so a revoked company drops out and a combined scope whose permission was withdrawn is refused outright. V4's 'revalidate permissions on every delayed job' requirement is met exactly here.

> **Caveat.** `failed()` (:150) exists only for the killed-worker case; the runner already marks the row failed on each attempt. Queue name is checked against the Horizon provisioning plan by tests/Architecture/QueueNameTest — a V4 job on a queue no supervisor reads is accepted and then never runs (that exact bug is recorded in config/premier.php:157-162).

### Token-based export download with re-authorisation against access held NOW, not at write time; three distinct revocation reasons.

**Where** — backend/app/Http/Controllers/Api/V1/ExportController.php (download() :285; noLongerPermitted() :374; stillReadsItsOwnFigures() :424; stillReadsItsOwnView() :459; present() :478); model backend/app/Models/ReportExport.php; routes backend/routes/api.php:914-929

**Entry point**

```
GET /api/v1/exports/download/{token} → ExportController::download(Request $request, string $token): StreamedResponse|JsonResponse. Model: ReportExport::isDownloadable(): bool (:63); consts QUEUED/RUNNING/COMPLETED/FAILED/CANCELLED/EXPIRED, HOLDS_A_FILE = [COMPLETED] (:37), IN_FLIGHT = [QUEUED, RUNNING] (:40); `protected $hidden = ['file_path']` (:44)
```

**V4 usage** — The V4 data-room / evidence-package download should reuse this exact authorisation sequence: token lookup → owner check → `noLongerPermitted()` (companies against `grantedIds()`, combined-reporting permission when >1 company, report/view permission) → status check → expiry check → disk existence check → `AuditLogger::log('export.downloaded', ...)` → `$disk->download()` with an explicit Content-Type.

> **Caveat.** The token is 64 chars from `Str::random(64)` with a unique index, and it is NOT a Laravel signed URL — there is no expiry in the URL itself, the expiry is the `expires_at` column. The comment at :382-399 records the bug where `$this->companies->ids()` (the request's narrowed scope) was compared instead of `grantedIds()` (the entitlement), making every multi-company export report a false revocation. Use `grantedIds()` for file entitlement questions.

### Provenance block carried into every exported file: period, companies, currency, generation time and when the underlying data last arrived from Odoo.

**Where** — backend/app/Domain/Reporting/ReportMeta.php:28; rendered by ReportWriter::provenance() :579

**Entry point**

```
ReportMeta::build(array $filters, string $locale): array<string,mixed> — keys locale, period, companies, currency, generated, synced
```

**V4 usage** — Mandatory for V4 evidence exports: a file is read months later with no screen to go back to. Built from the export's stored `filters` rather than from the request, so a queued export and the row that describes it cannot disagree about what the file covered.

> **Caveat.** `synced` comes from `app(ProvenanceLine::class)->statedAt($companyIds)` and is the OLDEST successful step of each account in scope, null when nothing has synced (the block then omits the line rather than printing a guess).

### Scheduled delivery: cadence, business-time due test, duplicate-proof slot claim, per-delivery re-authorisation, notification, last-run recording.

**Where** — backend/app/Models/ReportSchedule.php (isDue() :73, slotFor() :94, scopeEnabled() :68, CADENCES, LAST_SAFE_DAY = 28); backend/app/Console/Commands/DeliverScheduledReports.php (handle() :51, claim() :110, deliver() :129, notify() :228); schedule registration backend/routes/console.php:145-151 (hourly, Asia/Kuwait, withoutOverlapping(30), onOneServer); table backend/database/migrations/2026_12_14_090000_create_report_schedules_table.php

**Entry point**

```
`php artisan premier:deliver-scheduled-reports [--id=] [--dry-run]`. ReportSchedule::isDue(?CarbonImmutable $now = null): bool; ::slotFor(?CarbonImmutable $now = null): string (daily `Y-m-d`, weekly `o-\WW`, monthly `Y-m`); claim is a single conditional UPDATE on `last_slot`
```

**V4 usage** — V4's legal calendar cadences (daily regulatory changes, weekly missing documents, monthly reconciliations, quarterly review, annual filings) extend this: add cadence constants + `isDue()`/`slotFor()` arms, reuse the slot-claim idiom verbatim. The per-delivery revalidation ladder in `deliver()` (:131-170 — inactive account → lost reports.export → report no longer permitted → PDF unavailable → re-resolve company scope → empty scope) is the model for every V4 scheduled job.

> **Caveat.** Cadence vocabulary today is only daily/weekly/monthly with an hour; there is no quarterly/annual and no arbitrary cron. `hour` is business time (Asia/Kuwait), compared on the hour because the scheduler fires hourly, so a missed 07:00 still delivers at 08:00. The slot stays claimed on failure by design (one failure per slot, recorded).

### Export file retention: delete the bytes past the window, keep the row marked expired so the audit trail survives the file.

**Where** — backend/app/Console/Commands/PruneExports.php; scheduled backend/routes/console.php:152-157 (daily 02:30 Asia/Kuwait)

**Entry point**

```
`php artisan premier:prune-exports [--dry-run]`. Cutoff = `config('premier.exports.retention_hours', 48)`; selects `whereIn('status', ReportExport::HOLDS_A_FILE)` and `expires_at < now OR created_at < cutoff`; sets status EXPIRED and nulls file_path/file_size
```

**V4 usage** — The retention pattern V4 must follow (row outlives file). A V4 retention policy is an extension of this command plus a per-document retention column; the status vocabulary must stay centralised on the model.

> **Caveat.** The class comment records that this query used to read `['ready','processing','queued']` — three values nothing ever wrote — so NO export file was ever deleted and the promised 48-hour retention was not kept. That is why `ReportExport` owns the one status vocabulary. A V4 hold must suppress this pruner, which it currently cannot.

### Audit trail with automatic secret redaction, actor/subject/company/IP/user-agent, plus a security-log mirror for named actions.

**Where** — backend/app/Domain/Access/AuditLogger.php (log() :70, logChange() :116, SECURITY_ACTIONS :23-62 including `export.downloaded`); table `audit_logs` backend/database/migrations/2026_01_01_000900_create_ops_tables.php:157-174

**Entry point**

```
AuditLogger::log(string $action, ?Model $subject = null, array $changes = [], array $context = [], ?User $actor = null, ?int $companyId = null): AuditLog
```

**V4 usage** — V4 document access history, approval records and share-link use all write here. Existing actions in this area: `export.created`, `export.failed`, `export.cancelled`, `export.cancel_requested`, `export.downloaded`. Add `document.*` actions to SECURITY_ACTIONS where they are security-relevant.

> **Caveat.** `audit_logs` has `subject_type`/`subject_id` as plain strings with an index on the pair — polymorphic by convention, no FK, so a V4 document row is addressable without a schema change. Every payload passes through Redactor.

### Secret redaction for anything reaching a log, an API response or a stored error string.

**Where** — backend/app/Domain/Support/Redactor.php

**Entry point**

```
Redactor::string(string $value): string; Redactor::array(array $data, int $depth = 0): array
```

**V4 usage** — Used already on every stored export error (`ReportRunner` :190, :212) and on scheduled-report failure reasons (`DeliverScheduledReports::reasonFor()` :268). V4 fetch/parse failures that are shown to a reader must go through it too.

> **Caveat.** Part of the shared kernel (`Support`) and excluded from every module-boundary row — importable from anywhere.

### Company scope enforcement as a global Eloquent scope that fails closed.

**Where** — backend/app/Models/Scopes/CompanyScope.php; trait backend/app/Models/Concerns/CompanyScoped.php; context backend/app/Domain/Access/CompanyContext.php

**Entry point**

```
`use CompanyScoped;` on a model with a `company_id` column. CompanyContext::ids(): array (resolved request scope), ::grantedIds(): array (the entitlement), ::isEmpty(): bool, ::allows(int): bool, ::isGranted(int): bool, ::resolve(?User, ?array): self, ::runUnscoped(callable): mixed. Opt-out: `Model::withoutCompanyScope()`
```

**V4 usage** — Every V4 document/evidence table should carry a real `company_id` and use `CompanyScoped`, which is strictly stronger than the JSON `company_ids` list `ai_attachments` uses. Use `ids()` for 'what does this figure cover' and `grantedIds()` for 'may this reader still have this file'.

> **Caveat.** tests/Architecture/HttpCompanyScopeTest holds the closed set of HTTP sites that may opt out, each with its reason, and fails when an unlisted one appears — a V4 controller that calls `withoutCompanyScope()` must be registered there with a grant check.

### Permission gates, route middleware and rate limits for file production and retrieval.

**Where** — backend/app/Domain/Access/Permissions.php (REPORTS_EXPORT :205, REPORTS_VIEW_COMBINED :207, AI_USE_ATTACHMENTS :258 with implied parent AI_USE at :314); throttles backend/app/Providers/AppServiceProvider.php:231 (`exports`, 6/min) and :249 (`ai`, 12/min)

**Entry point**

```
Route middleware `permission:reports.export`, `permission:ai.use_attachments`, `throttle:exports`. In code: `$user->hasPermission(Permissions::REPORTS_EXPORT)`
```

**V4 usage** — Two gates per file, which is the established rule stated at routes/api.php:369-374 and :910-913: the permission for the SUBJECT MATTER plus `reports.export` to take it out of the building. V4 document/evidence routes should follow the same two-gate shape and put the grant on the route PREFIX so it covers download as well as upload (the reasoning is written out at routes/api.php:536-540).

> **Caveat.** `reports.export` describes itself as 'Download reports as PDF or Excel' (Permissions.php:364) — reusing it for legal evidence downloads stretches that description; a sibling key is probably the honest move.

### Per-answer AI tool that reads attachment text back as fenced quoted material, chunked, at the CONFIDENTIAL classification ceiling.

**Where** — backend/app/Domain/Ai/Tools/Definitions/AttachmentTool.php; wired per answer in backend/app/Domain/Ai/Answer/Answerer.php:207; profile tool lists in backend/app/Domain/Ai/Agents/AgentRegistry.php

**Entry point**

```
new AttachmentTool(array $attachments) implementing AiTool: key() = 'read_attachment', schema() {attachment_id: int, part?: int}, ceiling() = Classification::CONFIDENTIAL, permission() = null, run(array $arguments, ToolContext $context): ToolResult
```

**V4 usage** — The pattern for any V4 legal-document read tool: bind the tool to the ids the controller already authorised, refuse an unlisted id as *unknown* rather than forbidden, return contents only inside `Quoted::envelope()`, and declare CONFIDENTIAL so only an owner-approved model can receive it.

> **Caveat.** The ceiling is CONFIDENTIAL precisely because nothing can pseudonymise a PDF — the minimiser cannot find the names in it. A V4 document tool must declare the same or higher; declaring lower is the quiet relaxation the brief forbids.

### Reader-facing explanation of what happened to a file, in Arabic and English, in one place rather than per client.

**Where** — backend/app/Domain/Ai/Attachments/AttachmentView.php (present() :24, detail() :60, warnings() :101); answer-level notes in backend/app/Domain/Ai/Attachments/Attached.php (manifest() :36, guidance() :68, notes() :90)

**Entry point**

```
AttachmentView::present(AiAttachment $attachment, bool $arabic): array; AttachmentView::detail(AiAttachment, bool $arabic): string; AttachmentView::warnings(AiAttachment, bool $arabic): array; Attached::manifest(array $attachments): string; Attached::notes(array $attachments): array
```

**V4 usage** — V4 must surface extraction state and confidence the same way — the 'detail' sentence pattern ('This is a scan with no machine-readable text. Premier has no text recognition, so nothing in it was read.') is the house style for an honest capability limit, and both clients read the same words.

> **Caveat.** `present()` deliberately returns `name` as null plus `name_withheld: true` for a withheld file. It does NOT return sha256 or path.

### Refusal vocabulary with localised messages convertible to a Laravel ValidationException.

**Where** — backend/app/Domain/Ai/Attachments/AttachmentRefused.php

**Entry point**

```
AttachmentRefused::tooMany(int), ::tooManyOnQuestion(int), ::tooLarge(int $bytes, int $limit), ::empty(), ::upload(), ::missing(), ::withheld(), ::notPermitted(), ::mismatch(string $extension, string $mime), ::type(string $extension, string $reason); ->asValidation(string $locale = 'en'): ValidationException
```

**V4 usage** — Extend with V4 refusals (quarantined, hold-blocked, unsupported-for-OCR) rather than throwing bare exceptions, so both clients keep getting a named reason and a bilingual sentence.

> **Caveat.** Callers convert with `catch (AttachmentRefused $refused) { throw $refused->asValidation($locale); }` — see AiChatController.php:326-330.

### Configuration surface for all file limits, disks, retention and queue.

**Where** — backend/config/premier.php ('exports' :133-164, 'ai.attachments' :263-285); limits facade backend/app/Domain/Ai/Attachments/Limits.php; disks backend/config/filesystems.php

**Entry point**

```
Limits::bytes() (10 MB), ::perConversation() (20), ::perQuestion() (4), ::storedCharacters() (200000), ::modelCharacters() (12000), ::rows() (5000), ::columns() (64), ::pages() (200), ::inflatedStreamBytes() (32 MB). Exports: premier.exports.disk/retention_hours(48)/max_rows(100000)/inline_days(93)/budget_seconds(600)/inline_wait_seconds(3)/queue('exports')/chromium_binary
```

**V4 usage** — Add V4 limits here, env-backed, never as literals in a service. tests/Architecture/ConfigKeyExistsTest guards that a key read in code exists in config.

> **Caveat.** Both `premier.exports.disk` and `premier.ai.attachments.disk` default to `local`, whose root is `storage_path('app/private')` with no `visibility` key. Note config/filesystems.php:36 sets `'serve' => true` on that local disk; I could not confirm what route the framework registers for it because `vendor/laravel` is empty in this checkout — worth verifying before V4 relies on 'nothing is served from a path', since the docblocks assert exactly that.

### Conventions a new V4 file in this area must follow

FILE TO IMITATE for a new domain service: backend/app/Domain/Ai/Attachments/Attachments.php. For a new report: a `new ReportDefinition(...)` entry inside backend/app/Domain/Reporting/Definition/ReportCatalogue.php::build() plus, for a record report, an arm in backend/app/Domain/Reporting/Definition/RecordSource.php::for().

LAYOUT. Business logic lives in `app/Domain/<Module>/`; one module per directory under app/Domain (17 today: Access, Ai, Analytics, Budgeting, Business, Dashboards, Intelligence, Money, Navigation, Notifications, Odoo, Quality, Reconciliation, Reporting, Support, Sync, Tax). Eloquent models stay flat in `app/Models/` (no subdirectories except Scopes/ and Concerns/). Controllers in `app/Http/Controllers/Api/V1/`, form requests in `app/Http/Requests/`, jobs in `app/Jobs/`, commands in `app/Console/Commands/`.

MODULE BOUNDARIES ARE ENFORCED, in both directions, by backend/tests/Architecture/ModuleBoundaryTest.php: every directory under app/Domain must have a row in its BOUNDARIES map AND a row in the ARCHITECTURE.md §2 table, and a module may import nothing the map does not name — while a declared dependency the module no longer has also fails. `Reporting` may import Access, Analytics, Budgeting, Business, Intelligence, Money, Quality, Tax. `Ai` may import Access, Analytics, Business, Intelligence, Quality, Reporting. `Analytics\Support` and `Support` are the shared kernel, excluded from every row. A new V4 module needs: the directory, the map row, the ARCHITECTURE.md row — in that order. backend/tests/Architecture/LayeringTest.php additionally forbids Business/Access/Models importing `App\Domain\Odoo\*` or `App\Domain\Sync\*`, and only the Odoo layer may open a connection to the Odoo host.

FILE STYLE, every file: `<?php`, blank line, `declare(strict_types=1);`, blank line, namespace, imports, then a multi-paragraph class docblock that explains WHY — including the bug that motivated the current shape, with its identifier (DOC-01, SEC-07, ARC-05, D3) and often the requirement section (§27, §34, §58) and a quoted line from the brief. Classes are `final` with constructor property promotion and `private readonly` dependencies. Value objects use private constructors plus named static factories (see Extraction, SavedReport). No generic fallbacks: `match` arms throw by name for an unknown key rather than degrading. Vocabularies (statuses, states, kinds, formats) are `public const` on the one model or definition class that owns them — `ReportExport` holds the export status vocabulary precisely because three files once each believed in a different one.

LOCALISATION: anything a reader sees exists in English and Arabic side by side in the same method, usually `$arabic ? '…' : '…'` or an `array{en: string, ar: string}` — see AttachmentView::detail() and Attached::notes(). Labels on definitions come in `label`/`labelAr` pairs. Business time is `Asia/Kuwait` via `App\Domain\Analytics\Support\BusinessTime::zone()`, never the server clock.

MONEY AND FIGURES: never a float (FinancialEngineTest enforces this across five layers); `Brick\Math\BigDecimal` plus `App\Domain\Money\CurrencyPrecision`; presentation through `App\Domain\Support\Figures`.

CONFIG: every tunable is `env()`-backed in config/premier.php with a comment saying why that number, read through a small facade class (`Limits`) rather than `config()` calls scattered in services. ConfigKeyExistsTest checks that a key read in code exists.

…

### What a careless implementer would duplicate here

1. A SECOND UPLOADER. The likeliest duplication: a `LegalDocuments`/`DocumentService` with its own validate-store-extract sequence because `Attachments::store()` demands an `AiConversation`. That re-implements the count/size/extension/sniff/hash/path/defuse ordering and will get it subtly wrong — the ordering comments in backend/app/Domain/Ai/Attachments/Attachments.php:19-33 exist because each step is where a specific attack was stopped. Instead: make `ai_conversation_id` nullable and widen `store()`'s signature. Use `App\Domain\Ai\Attachments\Attachments::store(...)`.

2. A SECOND TYPE ALLOWLIST. Do not put a V4 `ACCEPTED_DOCUMENT_TYPES` array in a new class, and do not validate with Laravel's `mimes:`/`mimetypes:` rules (which read the client's claimed type — the thing AcceptedTypes.php:5-9 says is consulted nowhere). Edit `AcceptedTypes::ACCEPTED`, `::REFUSED`, `::SNIFFED` and go through `::kindFor()`/`::refusalFor()`/`::sniffMatches()`. Two allowlists means images stay refused on one path and accepted on the other.

3. A SECOND EXTRACTOR. A V4 OCR/parse service that reads PDFs itself duplicates PdfReader's 630 lines of stream decoding, its `/Encrypt` refusal, its inflated-stream ceiling (DOC-01) and its honest `no_text_layer`/`unreadable_text` states — and a second PDF parser is a second zip-bomb and XXE surface. Implement `App\Domain\Ai\Attachments\Reader` and register in AppServiceProvider.php:118.

4. A SECOND INJECTION SCANNER / FENCE. V4 ingests official-source text and correspondence, so somebody will write a new sanitizer. There is exactly one fence string (`Quoted::FENCE`) and one attempt-pattern set (`Quoted::ATTEMPTS`); a second fence means the defusing in `Quoted::defuse()` no longer covers the markers actually used, i.e. a document can forge the application's own voice. Use `Quoted::defuse()`/`::scan()`/`::envelope()`.

5. A SECOND FILE WRITER. Do not pull in a PDF library (dompdf/mPDF/TCPDF) or a spreadsheet library beside OpenSpout for compliance reports. ReportWriter's docblock at :131-137 records why Chromium was chosen for an Arabic-first product, and ReportWriter::render() carries three hard-won failure modes (root refusal, user-namespace abort, 'exited 0 and wrote nothing' under concurrent workers — PHASE_D_FINDINGS D3). Add a `match` arm to `ReportWriter::write()`.

6. A SECOND EXPORT ROW/LIFECYCLE. A `compliance_exports` table with its own status column, token and pruner duplicates `report_exports` and — going by the bug already recorded in `ReportExport`'s docblock and in PruneExports — will drift from its pruner's status vocabulary and silently retain files for ever. Use `ReportRunner::run()`/`::runView()` and the existing row, status constants, token, `expires_at` and `premier:prune-exports`.

7. A SECOND SCHEDULER. V4 wants daily/weekly/monthly/quarterly/annual legal cadences. Writing a `legal_schedules` table with its own hourly command duplicates `ReportSchedule::isDue()`, `::slotFor()` and the one-conditional-UPDATE slot claim in DeliverScheduledReports::claim() — and a second, less careful claim produces duplicate deliveries, which is the exact failure the existing comment at the migration (:17-21) says the claim exists to prevent. Extend the cadence vocabulary on `ReportSchedule`.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**OCR / optical character recognition, and any image-bearing document intake (scanned licenses, formation records, certificates, government notices) — V4 §22 asks for 'OCR/extraction versions'.**

- *Searched for, not found* — `grep -rniE "\bocr\b|tesseract|vision model|image_to_text" backend/app backend/config` returns exactly ONE hit, a comment: app/Domain/Ai/Attachments/AcceptedTypes.php:22 'Premier has no OCR and no vision model wired into this path'. No package in composer for OCR; no image reader under app/Domain/Ai/Attachments/Readers/ (the five files are Text, Delimited, Workbook, Document, Pdf). All nine image extensions are in AcceptedTypes::REFUSED with reason `no_text_recognition`. PdfReader returns state `no_text_layer` for a scan and AttachmentView::detail() tells the reader in words that nothing was read.
- *Proposal* — Add an `Kinds::IMAGE` reader implementing the existing `Reader` interface and register it in AppServiceProvider.php:118; move the image extensions from AcceptedTypes::REFUSED to ::ACCEPTED with a ::SNIFFED row; have PdfReader's `no_text_layer` branch hand off to the same extractor instead of terminating. Record the extractor's identity and version in the existing `summary` JSON and keep the `no_text_layer`/`unreadable_text` states for the case where OCR itself produces nothing — do NOT remove the honest-failure states. Never build a second upload path to get OCR.

**Malware scanning and quarantine for uploaded files — V4 §22 asks for 'malware quarantine'.**

- *Searched for, not found* — `grep -rniE "clamav|virus|malware|antivirus|scan_file|quarantin" backend/app backend/config backend/database` returns zero hits. `Attachments::store()` performs count, size, extension-allowlist, fileinfo sniff, hash and reader dispatch, and nothing else; there is no post-write check and no `state` value meaning 'held'. No `quarantine` column on `ai_attachments`.
- *Proposal* — Insert a scan step inside `Attachments::store()` between the disk write (:107) and `extract()` (:109), add a `quarantined` state constant to `App\Models\AiAttachment` alongside the existing seven, add an `AttachmentRefused::quarantined()` factory, and give `AttachmentView::detail()` its sentence. Keep it in the one pipeline — a V4-only scanner leaves AI attachments unscanned.

**Immutable original versions and version history for a document — V4 §22 asks for 'immutable original versions' and §24 for 'extracted-fact versions'.**

- *Searched for, not found* — `grep -rniE "legal.?hold|immutab|tamper|write.?once|supersede|document_version|revision|versioned" backend/app backend/database` finds only `CarbonImmutable` imports, `immutable_datetime` casts on ReorderDecision/CashFlowAssumption, `SubscriptionState::SUPERSEDED`, and `definition_version` on saved_analyses / report_schedules / what-if rows — which the migration at database/migrations/2026_12_13_230000_create_saved_analyses_table.php:19 explicitly says is 'the shape of the stored configuration, not the user's revision'. `ai_attachments` has no parent/version/supersedes column; re-uploading the same file creates an unrelated row (the migration comment at :52 says 'two uploads of the same file are two rows'). `AiAttachment::discard()` and the `deleting` hook delete bytes unconditionally.
- *Proposal* — Extend the existing `ai_attachments` table and model with a document identity (a `document_id` / `version` pair or a self-referencing `supersedes_id`) plus the hold/retention columns, rather than creating a second `documents` table beside it — the V4 spec's own §4 forbids a 'redundant document store'. Add an `AiAttachment` guard that makes `discard()` refuse while a hold is set, and have the model block updates to `path`/`sha256` once written.

**Legal hold and per-document retention policy — V4 §22 and §31.**

- *Searched for, not found* — Same grep as above: no `legal_hold`, `hold_until`, `retain_until`, `retention_policy` anywhere in app/ or database/. The only retention machinery is `premier.exports.retention_hours` (48h, config/premier.php:140) consumed by app/Console/Commands/PruneExports.php, and `premier.notifications.retention_days` (90). `grep -rniE "attachment" backend/app/Console backend/routes/console.php` finds only OpenAPI description strings — there is NO prune command for `ai_attachments`, so uploaded files live until their conversation is deleted and then die immediately with it.
- *Proposal* — Add hold/retention columns to the document row and make the existing pruners read them: `PruneExports::handle()` already has the 'delete the file, keep the row marked expired' shape, so extend that loop with a hold check instead of writing a second pruner. For documents, add the missing retention command modelled on PruneExports and register it in routes/console.php beside `premier:prune-exports`.

**Encryption at rest for sensitive stored documents with controlled keys — V4 §22 and §31.**

- *Searched for, not found* — `grep -rn "Crypt::|encryptString|->encrypted" backend/app` returns exactly two call sites, both for secrets not files: app/Models/AppSetting.php:74,92 (secret app settings) and app/Models/OdooConnection.php:120,139 (the Odoo API key). Neither `Attachments::store()` nor `ReportRunner::record()` encrypts; both call `Storage::disk(...)->put()` / write a plaintext file. config/filesystems.php declares no encryption option on any disk and no KMS/key configuration exists under config/.
- *Proposal* — Encrypt on the way into `Attachments::store()` and decrypt in `AiChatController::download()` / the V4 document download — i.e. two points in the existing pipeline — or move the document disk to an encrypted-at-rest backend configured in config/filesystems.php. Do not add a parallel encrypted store; the existing `Crypt` usage in AppSetting is the house pattern for key handling.

**Short-lived, revocable, scoped share links for a data room — V4 §25 asks for 'time-limited grants, document-level permissions ... revocation, access audit and expiry'; §22 for 'authenticated downloads or short-lived revocable scoped links'.**

- *Searched for, not found* — `grep -rniE "temporaryUrl|signedRoute|hasValidSignature|URL::signed" backend/app backend/routes` returns zero (the only `signed` hits are Odoo's `amount_total_signed` money columns and prose about 'signed-in users'). The two file-retrieval routes are both plain authenticated routes: routes/api.php:545 (attachment, ownership + scope) and routes/api.php:919 (export, opaque `download_token` + owner + re-authorisation). The token has no expiry of its own — expiry lives in `report_exports.expires_at` — and there is no revocation column, no grantee, no purpose, and no per-download record except the `export.downloaded` audit row.
- *Proposal* — Extend the `report_exports` token idea into a first-class grant row (grantee, purpose, expires_at, revoked_at, document scope) and have the V4 download route validate it through the same `noLongerPermitted()`-shaped ladder ExportController::download() already uses. Reuse the token column type and the 'no link is offered for a file the reader may no longer have' behaviour from ExportController::present() :500-504.

**A document identity decoupled from an AI conversation, scoped to a legal entity.**

- *Searched for, not found* — database/migrations/2026_12_14_150000_create_ai_attachment_tables.php:38 declares `$table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete()` — not nullable. `Attachments::store()`'s first parameter is an `AiConversation` and the storage path at :99-105 embeds the conversation id. Scope is `company_ids` JSON (:44), not a `company_id` column, so `CompanyScoped`/`CompanyScope` cannot be applied; `grep -rn "CompanyScoped" backend/app/Models/AiAttachment.php` returns nothing.
- *Proposal* — Make `ai_conversation_id` nullable and add a nullable scoped `company_id` plus the entity/classification columns, keeping the existing table, model and pipeline. Then `AiAttachment` can `use CompanyScoped` for entity-owned documents while JSON `company_ids` continues to serve conversation uploads. The alternative — a new `legal_documents` table with its own uploader — is the duplication the V4 spec names in §4.

**Access history for file downloads (who opened which document, when) — V4 §22 'access history', §31 'access logs'.**

- *Searched for, not found* — `grep -n "audit|AuditLogger" backend/app/Http/Controllers/Api/V1/AiChatController.php` returns zero matches — the attachment upload, download and delete endpoints write no audit row at all. By contrast ExportController::download() :281 calls `$this->audit->log('export.downloaded', ...)` and `export.downloaded` is in AuditLogger::SECURITY_ACTIONS (:61).
- *Proposal* — Call the existing `AuditLogger::log()` from `AiChatController::download()`/`attach()`/`detach()` and from the V4 document download, with actions like `document.downloaded`; add the security-relevant ones to AuditLogger::SECURITY_ACTIONS. `audit_logs.subject_type`/`subject_id` already take any model, so no schema change is needed.

**Document classification, metadata, and extracted business facts with page/section citations and confidence — V4 §22.**

- *Searched for, not found* — The `ai_attachments` columns are kind/state/failure/pages/rows/columns/sheets/text/truncated/summary/flags (migration :57-81). `summary` is documented as 'structure the application itself described: sheet names, column headers, how many rows each sheet held, which cells held formulas' — reader-structural only. `grep -rniE "confidence|citation|page_reference" backend/app/Domain/Ai/Attachments` returns nothing. There is no classification column and no extracted-fact table.
- *Proposal* — Add an extracted-fact child table keyed to the document version, carrying field, value, page/section, confidence and review state, and a classification column on the document row. Feed it from the existing `Reader`/`Extraction` return path (widen `Extraction` with an optional facts list) rather than running a second extraction pass.

**Scoped full-text search over document contents — V4 §22 'scoped search', §26 'legal knowledge search'.**

- *Searched for, not found* — database/migrations/2026_12_17_010000_trigram_indexes_for_global_search.php:65-71 lists the searched tables exactly: sales_orders, invoices, partners, purchase_orders, products. `ai_attachments` is absent, and the `text` longText column has no index of any kind (migration :85-86 indexes only `[ai_conversation_id, id]` and `[user_id, created_at]`). Search lives in app/Domain/Business/GlobalSearch.php over those five mirror tables.
- *Proposal* — Add `ai_attachments.text` (or the V4 document text column) to the SEARCHED map in a new migration following the existing `pg_trgm` + GIN pattern, and add a block to `GlobalSearch` that applies the document's company scope. The migration docblock already measures the write cost per indexed column — follow its 'nobody searches it, it gets no index' rule.

**Export/writer formats beyond csv/xlsx/pdf — an evidence package (bundle), and any filing format (XBRL is named in V4's M10 acceptance).**

- *Searched for, not found* — `ReportWriter::write()` (app/Domain/Reporting/ReportWriter.php:38-50) is a three-arm `match` that throws `InvalidArgumentException("Unsupported format '{$format}'.")` for anything else; `ReportDefinition::FORMATS` (:57) is `['csv','xlsx','pdf']`; `ExportController::store()` validates `format` with `Rule::in(ReportDefinition::FORMATS)`. `grep -rniE "xbrl|zip|ZipArchive" backend/app/Domain/Reporting` returns nothing (ZipArchive appears only in the docx/xlsx READERS).
- *Proposal* — Add a new arm to `ReportWriter::write()` and a new entry to `ReportDefinition::FORMATS`, keeping the `array{path,bytes,rows}` return contract so `ReportRunner::record()` is untouched. A multi-file evidence package should stream through `BoundedRows` the same way, so cancellation and the time budget still apply.

**Any immutable-version or legal-hold concept at all, anywhere in the codebase today.**

- *Searched for, not found* — Direct answer to the brief's question: NO. Searched `legal.?hold`, `immutab`, `tamper`, `write.?once`, `worm`, `chain of custody`, `non.?repudiation`, `supersede`, `document_version`, `revision`, `retain_until`, `hold_until`, `quarantin` across backend/app, backend/database and backend/config. The only things that resemble immutability are: `ReportExport` rows surviving their files (PruneExports sets status EXPIRED and nulls file_path, keeping the audit record), report ids being frozen because historical `report_exports.report_key` values reference them (ReportCatalogue.php:19-22), and `audit_logs` being append-only by convention — the model has no update path but nothing in the schema prevents one.
- *Proposal* — Build V4's immutability on the two primitives that already exist — the sha256 column and the append-only audit trail — by adding hold/version columns to the existing document row and a hold check inside `AiAttachment::discard()` and `PruneExports`. Do not introduce an 'immutable store' service beside the current pipeline.

## AI Core: gateway, agents, privacy, memory, tools, benchmark

### Runtime specialist (agent) registry — 21 declared profiles, the single place an agent is declared

**Where** — backend/app/Domain/Ai/Agents/AgentRegistry.php (profiles built in private static build(), lines 158-752); backend/app/Domain/Ai/Agents/AgentProfile.php

**Entry point**

```
AgentRegistry::all(): array<string,AgentProfile>; AgentRegistry::get(string $key): AgentProfile; AgentRegistry::has(string $key): bool; AgentRegistry::keys(): list<string>; AgentRegistry::forTask(string $task): AgentProfile; AgentRegistry::permittedFor(ToolContext $context): array<string,AgentProfile>; new AgentProfile(key:, label:, labelAr:, purpose:, tasks:, permissions:, tools:, capabilities:, sensitivityCeiling:, maxTurns:, deadlineSeconds:, budgetKind:, outputSchema:, evidence:, routingPurpose:, instructions:)
```

**V4 usage** — A V4 Legal & Compliance specialist is ONE more `new AgentProfile(...)` entry appended inside AgentRegistry::build(), plus a `public const COMPLIANCE = 'compliance';` beside the existing 21 constants. It is NOT a new class, not a new registry, and not a new model call — a profile is a configuration of the single call Answerer already makes (system prompt suffix, tool subset, capability demands, privacy ceiling, turn/clock/budget limits).

> **Caveat.** All 16 constructor args are required and AgentRegistryTest::every_specialist_declares_all_ten_things asserts every one is non-empty (purpose, label, labelAr, instructions, tasks, permissions, tools, capabilities, evidence, maxTurns>0, deadlineSeconds>0, budgetKind!==''), sensitivityCeiling ∈ Classification::levels(), outputSchema ∈ AgentProfile::SCHEMAS (prose|table|ranking|report|verdict|checklist). maxTurns may never exceed Answerer::MAX_TURNS (6) — enforced by min() at Answerer.php:376 and asserted by AgentRegistryTest::no_specialist_may_hold_the_connection_longer_than_the_generalist. deadlineSeconds below the gateway read timeout+10 is silently raised (Answerer.php:375). budgetKind must be 'chat' or 'voice' (AgentRegistryTest::every_specialist_declares_a_budget_bucket_the_ledger_reports_on). Two profiles must never claim the same task. NOTE the stale docblock: AgentRegistry.php line 13 says "The fourteen runtime specialists" while 21 are declared; docs/v3/AI_CORE_CAPABILITIES.md §1 is the correct count.

### Every existing specialist/agent role (21) with its exact key, task keys, required permissions, tool subset and privacy ceiling

**Where** — backend/app/Domain/Ai/Agents/AgentRegistry.php lines 43-89 (key constants) and 160-743 (declarations)

**Entry point**

```
AgentRegistry::EXECUTIVE 'executive' (tasks overview, comparison, unclassified | dashboard.view | list_metrics, query_metrics, data_freshness, business_insights, read_attachment | confidential); CFO 'cfo' (profitability, cash | +finance.view | +cash_flow_plan | confidential); ACCOUNTING 'accounting' (receivables, invoicing | +finance.view | +financial_audit | confidential); SALES 'sales' (sales, ranking | +sales.view | confidential); PRODUCT 'product' (product | +products.view | INTERNAL); CUSTOMER 'customer' (customer | +sales.view_customers | confidential); INVENTORY 'inventory' (inventory | +inventory.view | INTERNAL); PURCHASING 'purchasing' label 'Supplier intelligence' (purchasing | +purchases.view | +concentration_analysis | confidential); TAX 'tax' (tax | +finance.view | confidential); STATISTICS 'statistics' (statistics | dashboard.view | INTERNAL); FORECASTING 'forecasting' (forecast | dashboard.view | +forecast | INTERNAL); DATA_QUALITY 'data_quality' (freshness, completeness | dashboard.view | data_freshness, data_quality, list_metrics | INTERNAL | maxTurns 3, deadline 45); AUDIT 'audit' (audit | +finance.view | +financial_audit | INTERNAL | maxTurns 4, deadline 60); REPORT 'report' (report | +reports.view | +list_reports, run_report | confidential | deadline 120); SUBSCRIPTION 'subscription' (subscription | +sales.view | +subscription_intelligence | confidential); EXPENSE 'expense' (expense | +finance.view_expenses | confidential); REORDER 'reorder' (reorder | +inventory.view | +reorder_suggestions, forecast | confidential | deadline 120); CASH_PLANNING 'cash_planning' (cash_planning | +finance.view | +cash_flow_plan | confidential | deadline 120); SCENARIO 'scenario' (scenario | +finance.view | +simulate_scenario | INTERNAL); CONCENTRATION 'concentration' (concentration | dashboard.view | +concentration_analysis | confidential | maxTurns 5); DECISIONS 'decisions' (decisions | dashboard.view | business_insights, reorder_suggestions, cash_flow_plan | confidential | checklist, deadline 120). AgentRegistry::FALLBACK === self::EXECUTIVE.
```

**V4 usage** — V4 must pick task keys that no existing profile claims (the existing claimed set is: overview, comparison, unclassified, profitability, cash, receivables, invoicing, sales, ranking, product, customer, inventory, purchasing, tax, statistics, forecast, freshness, completeness, audit, report, subscription, expense, reorder, cash_planning, scenario, concentration, decisions). Imitate `decisions` (checklist output, limitations in evidence) or `audit` (verdict output, short loop) — those are the closest shapes to a compliance verdict.

> **Caveat.** Every profile declares capabilities: ['supports_tools'] and routingPurpose: 'chat'. The profile's `permissions` are ALL required (AgentProfile::permits loops and returns false on the first miss); a reader who misses one silently falls back to Executive with task 'unclassified' (TaskClassifier.php:383-390). A profile's declared permissions do not have to match its tools' — `subscription` requires sales.view while subscription_intelligence requires sales.view_subscriptions, and `scenario` requires finance.view while simulate_scenario requires finance.view_simulations, so those readers get the specialist with its headline tool filtered out.

### Typed, read-only tool interface + the only invocation path, with per-call re-authorisation, undeclared-argument dropping, call ceiling and identity minimisation

**Where** — backend/app/Domain/Ai/Tools/AiTool.php (interface, 61 lines); backend/app/Domain/Ai/Tools/ToolRegistry.php (311 lines); backend/app/Domain/Ai/Tools/ToolResult.php; backend/app/Domain/Ai/Tools/ToolRefused.php; backend/app/Domain/Ai/Tools/ToolContext.php; backend/app/Domain/Ai/Tools/Argument.php

**Entry point**

```
interface AiTool { public function key(): string; public function purpose(): string; public function schema(): array; public function permission(): ?string; public function ceiling(): string; public function run(array $arguments, ToolContext $context): ToolResult; }  ToolRegistry::invoke(string $name, array $arguments, ToolContext $context, ?Minimiser $minimiser = null): ToolResult; ToolRegistry::add(AiTool $tool): self; ToolRegistry::definitions(ToolContext $context): list<array> (OpenAI function shape, permission-filtered); ToolRegistry::restrictedTo(array $keys): self; ToolRegistry::ceiling(ToolContext $context): string; ToolRegistry::couldReturnIdentities(ToolContext $context): bool; ToolRegistry::permissionOf(string $key): ?string; ToolRegistry::schemas(): array; ToolRegistry::CALL_CEILING = 12
```

**V4 usage** — A V4 compliance tool is a new class in app/Domain/Ai/Tools/Definitions/ implementing AiTool, registered by adding one line to the ToolRegistry closure in AppServiceProvider::register (see `where` on the registration entry below), then named in the V4 profile's `tools` list. Argument validation goes inside run() using Argument::text()/Argument::whole() and EngineReading::range(), throwing ToolRefused::badArguments(); never cast raw argument values.

> **Caveat.** invoke() runs five steps in a fixed order: (1) allowance check + increment BEFORE lookup (so an unknown tool name still spends one of the 12), (2) unknown-tool refusal, (3) permission re-read from $context->user->hasPermission() on EVERY call, (4) no-companies refusal, (5) run with arguments filtered by onlyDeclared() — anything the schema's `properties` does not declare is DROPPED, so a model-supplied company_id/user_id/sql can never reach a tool. Any non-ToolRefused Throwable from run() is logged and converted to ToolRefused::failed($name). ToolRegistryTest asserts no tool declares a company or user argument and none takes SQL or a shell command. The call counter survives restrictedTo() (clone keeps $calls).

### The 15 registered tool definitions, with exact keys, permissions and declared ceilings

**Where** — backend/app/Domain/Ai/Tools/Definitions/*.php; registered in backend/app/Providers/AppServiceProvider.php lines 126-144

**Entry point**

```
list_metrics (MetricCatalogueTool, dashboard.view, PUBLIC); query_metrics (AnalyticsQueryTool, dashboard.view, CONFIDENTIAL); data_freshness (SyncStatusTool, dashboard.view, INTERNAL); business_insights (InsightTool, dashboard.view, CONFIDENTIAL); list_reports (ReportCatalogueTool, reports.view, PUBLIC); run_report (ReportTool, reports.view, CONFIDENTIAL); financial_audit (AuditTool, dashboard.view, INTERNAL); forecast (ForecastTool, dashboard.view_forecasts, INTERNAL); subscription_intelligence (SubscriptionTool, sales.view_subscriptions, CONFIDENTIAL); data_quality (DataQualityTool, admin.view_sync_health, INTERNAL); concentration_analysis (AbcTool, dashboard.view, CONFIDENTIAL); reorder_suggestions (ReorderTool, inventory.view, CONFIDENTIAL); cash_flow_plan (CashFlowTool, finance.view, CONFIDENTIAL); simulate_scenario (ScenarioTool, finance.view_simulations, INTERNAL); read_attachment (AttachmentTool, permission null, CONFIDENTIAL — constructed per question in Answerer::answer, never bound in the container)
```

**V4 usage** — Read AuditTool.php as the template for a verdict-shaped compliance tool: it declares INTERNAL because it names no counterparty, builds a `columns`/`rows` table the existing table block renders, returns `findings` (one of ToolResult::MEASURED), and sets note+direction when a check could not run. Reuse the same shape so the V4 answer renders on web and both handsets with no new block type.

> **Caveat.** docs/v3/AI_CORE_CAPABILITIES.md §2 states subscription_intelligence needs `sales.view` and simulate_scenario needs `finance.view`; the code requires the narrower sales.view_subscriptions and finance.view_simulations. The code wins. AuditTool::run() resolves CompanyContext via app(CompanyContext::class) rather than $context->companies (AuditTool.php:111) — the only tool that does; do not copy that line.

### LiteLLM gateway: configuration, four-state verification, destination guard, and the single chat-completion client

**Where** — backend/app/Domain/Ai/Gateway/AiGateway.php (441 lines); AiChat.php (implements ChatClient); AiSettings.php; SpeaksToGateway.php; Breaker.php; AiAnswer.php; AiFailure.php; AiGatewayException.php; MockChat.php

**Entry point**

```
AiChat::complete(string $model, array $messages, array $options = []): AiAnswer (POSTs {model, messages, stream:false, ...options} to AiGateway::url('/v1/chat/completions')); AiGateway::baseUrl(): string; AiGateway::key(): string (server-side only); AiGateway::mask(): string; AiGateway::enabled(): bool; AiGateway::probePassed(): bool; AiGateway::generationVerified(): bool; AiGateway::fingerprint(): string; AiGateway::url(string $path): string; AiGateway::timeouts(): array{connect:int,read:int}; AiGateway::mayCall(string $url): array{ok:bool,why:string}; AiGateway::whyNotReady(): ?array{en,ar}; AiSettings::string/bool/int/put/forget with keys ai.gateway_url, ai.gateway_key, ai.enabled, ai.probe_ok|_fingerprint|_at, ai.generation_ok|_fingerprint|_at, ai.privacy_mode, ai.timeout_connect, ai.timeout_read; Breaker::guard(), Breaker::recordSuccess(), Breaker::recordFailure(string $failure), Breaker::state()
```

**V4 usage** — V4 never touches the gateway directly. It reaches a model only through Answerer (via Answers::answer) or, for a model-side evaluation, via the Answerer the BenchmarkRunner pins. If V4 adds a Control-Center panel it reads AiGateway::enabled()/probePassed()/generationVerified()/whyNotReady() — all answer without a network call.

> **Caveat.** Premier talks to exactly one thing: its own LiteLLM proxy on a private address. mayCall() requires scheme+host+port to match the configured gateway component-by-component, the host to be private (loopback, RFC1918 literal, single-label container name, or one of AiGateway::PRIVATE_SUFFIXES) and the port not in AiGateway::SENSITIVE_PORTS; redirects are never followed (allow_redirects=false). Four states are kept apart and must not be collapsed: not configured / configured / connection checked / a generation has come back; each check is bound to fingerprint() (HMAC of url|key under app.key), so changing either invalidates it. AiChat retries nothing itself and logs no prompt or answer. Streaming does not exist (stream => false, AiChat.php:66).

### Model routing: ordered profile walk with four gates, pinning, and a stated reason for every model passed over

**Where** — backend/app/Domain/Ai/Routing/Router.php (220 lines); Routing/Choice.php; backend/app/Models/AiRoutingProfile.php; AiRoutingStep.php; AiModel.php; AiProvider.php

**Entry point**

```
Router::choose(string $profileKey, string $classification, array $needs = [], ?AiModel $pin = null): Choice (throws AiGatewayException with AiFailure::NO_PROFILE or NO_APPROVED_MODEL); Choice->model, ->profile, ->decision, ->position, ->passedOver, ->isFallback(), ->mustMinimise(), ->isMock(); AiRoutingProfile::PURPOSES = ['chat','report','insight','classify','summarise']; Router::PURPOSE_NEEDS = ['chat' => ['supports_tools']]; AiModel::CAPABILITIES = ['supports_tools','supports_vision','supports_json','supports_transcription']; AiModel::generationVerified(): bool; AiModel::costKnown(): bool; AiModel::capabilityKnown(string $capability): bool
```

**V4 usage** — V4 routes by declaring routingPurpose: 'chat' on its profile and letting Answerer::routingKeyFor() resolve the profile. Nothing in V4 should call Router::choose directly.

> **Caveat.** Four gates apply to the primary and every fallback alike: model+provider enabled; a real generation has come back (AiModel::generationVerified(), mock provider exempt); every needed capability is KNOWN and true (null ≠ yes); and OutboundPolicy::decide() allows the classification. A per_request_ceiling on the profile additionally requires a recorded price. Tables: ai_routing_profiles(key, purpose, max_classification, per_request_ceiling, is_enabled), ai_routing_steps(ai_routing_profile_id, ai_model_id, position — position 1 is primary, unique per profile).

### The privacy layer: four-level classification scale, the three-ceiling outbound gate, protected mode and the internal ceiling

**Where** — backend/app/Domain/Ai/Privacy/Classification.php; OutboundPolicy.php; OutboundDecision.php

**Entry point**

```
Classification::PUBLIC|INTERNAL|CONFIDENTIAL|RESTRICTED plus NONE (a provider ceiling, never a data level); Classification::rank(string $level): int; Classification::exceeds(string $level, string $ceiling): bool; Classification::higher(string $a, string $b): string; Classification::highest(array $levels): string; Classification::levels(): list<string>; Classification::ceilings(): list<string>; Classification::describe(string $level): array{en,ar}; OutboundPolicy::decide(string $classification, AiModel $model, ?string $profileCeiling = null): OutboundDecision; OutboundPolicy::ceiling(AiProvider $provider, ?string $profileCeiling = null): string; OutboundPolicy::protectedMode(): bool; OutboundPolicy::PROTECTED_CEILING = Classification::INTERNAL
```

**V4 usage** — V4 declares a ceiling per tool (AiTool::ceiling()) and per profile (AgentProfile::$sensitivityCeiling) and does nothing else — the gate runs itself. A compliance tool that returns only document references, dates and check outcomes should declare INTERNAL, like AuditTool; one that can name a counterparty must declare CONFIDENTIAL for every call, because the ceiling is chosen before anybody knows which tool the model will reach for.

> **Caveat.** The "internal ceiling" is three ceilings, lowest wins: the provider's max_classification (defaults to `none` = approved for nothing), the routing profile's max_classification, and protected mode — which is the DEFAULT (ai.privacy_mode !== 'approved') and caps any non-local provider at INTERNAL whatever it is approved for. Fail-closed by design: Classification::rank() returns PHP_INT_MAX for an unrecognised value, and exceeds() returns true outright for an unknown ceiling. A local provider (AiProvider::$is_local) is exempt from protected mode. Where nothing is approved, the operation is REFUSED — never downgraded silently; OutboundDecision carries a bilingual reason (provider_missing|provider_disabled|provider_unapproved|above_ceiling).

### Pseudonymisation (masking): identity tokenisation by record id, contact scrubbing, restore, and invented-token detection

**Where** — backend/app/Domain/Ai/Privacy/Minimiser.php (314 lines)

**Entry point**

```
Minimiser::learn(string $kind, int|string $id, ?string $name): string (returns '[[C1]]'-style token); ->apply(string $text): string (longest name first); ->restore(string $text): string; ->invented(string $text): list<string>; ->surviving(string $text): list<string>; ->isEmpty(): bool; ->map(): array<string,array{kind,id,name}>; Minimiser::fromMap(array $map): self; Minimiser::scrubContacts(string $text): string; Minimiser::KINDS = ['customer'=>'C','supplier'=>'S','product'=>'P','person'=>'U','company'=>'O','brand'=>'B','category'=>'G']
```

**V4 usage** — A V4 tool that returns a named party populates ToolResult::$entities with {kind,id,name} and the registry teaches the minimiser automatically (ToolRegistry::invoke lines 279-287). If V4 introduces a new identity kind (a counterparty on a contract, a named officer), add it to Minimiser::KINDS or it tokenises under the fallback letter 'X' AND is excluded from history re-learning (Conversations::identitiesIn keys on Minimiser::KINDS).

> **Caveat.** A minimiser exists only when Choice::mustMinimise() is true — i.e. protected mode towards a non-local provider. scrubContacts() runs only on free text the application did not compose (the question, history turns, the subject manifest), never on tool payloads (a record id reads as a phone number) and never inside attachment contents. An unissued token is deliberately left unresolved by restore(). Answer::$minimised is now `minimiser !== null && surviving === []` — a claim about the payload, not about an object existing.

### The orchestrator: twelve ordered steps from question to Answer, including the classification floor, the per-result privacy gate and the three bounds on the loop

**Where** — backend/app/Domain/Ai/Answer/Answerer.php (1234 lines); Answer/Answers.php (interface); Answer/Answer.php; Answer/Block.php; Answer/Prose.php; Answer/FigureCheck.php

**Entry point**

```
interface Answers { public function answer(User $user, CompanyContext $companies, string $question, array $history = [], string $locale = 'en', string $profileKey = 'chat', array $attachments = [], ?AskedAbout $about = null): Answer; }  Answerer::pinnedTo(AiModel $model): self; Answerer::MAX_TURNS = 6; config('premier.ai.answer_deadline_seconds', 90); Block::paragraph/list/figures/table/note/report; FigureCheck::measuredMany(iterable $values): void and ->unmatched(string $text): list<string>; Prose::blocks(string $text): list<array>; bound in AppServiceProvider: $this->app->bind(Answers::class, Answerer::class)
```

**V4 usage** — V4 asks questions through Answers::answer (or through Conversations::ask, which wraps it). Answerer is `final` on purpose — do not subclass, do not copy the loop. A V4 specialist gets its prompt in automatically: Answerer::opening() appends "You are answering as the <label> specialist: <purpose>\n<instructions>" to the immutable SYSTEM prompt (Answerer.php:1156-1159).

> **Caveat.** Two behaviours a V4 author must understand. (1) The classification FLOOR: $classification = Classification::higher($agent->ceilingWith($readerCeiling), $registry->ceiling($context)) at Answerer.php:244 — a profile that declares INTERNAL while keeping a CONFIDENTIAL tool is routed at the tool's level, not the declaration's. (2) The per-result gate in readTool() (lines 988-1055): a ToolResult whose effective classification exceeds the route's approved ceiling is WITHHELD from the model and reported to it as refused:'above_ceiling'; the reader is told on the answer. The loop is bounded three ways — turns (min(6, profile maxTurns)), ToolRegistry::CALL_CEILING (12), and the wall clock (a turn is not started unless its read timeout fits in what is left). Only ToolRefused and AiGatewayException are caught; the budget is settled on the exception path when anything was spent and released only when nothing left the building.

### Conversation / message / source storage and re-authorisation of historical content on every read

**Where** — backend/app/Domain/Ai/Chat/Conversations.php (446 lines); Chat/ReadScope.php; Chat/AskedTurn.php; backend/app/Models/AiConversation.php, AiMessage.php, AiMessageSource.php; migrations 2026_12_14_140000_create_ai_conversation_tables.php, 2026_12_14_200000_add_asked_about_to_ai_messages.php, 2026_12_21_090000_record_the_full_scope_of_every_stored_turn.php, 2026_12_15_090000_add_title_scope_to_ai_conversations.php

**Entry point**

```
Conversations::ask(User $user, CompanyContext $companies, AiConversation $conversation, string $question, string $locale = 'en', string $profileKey = 'chat', array $attachments = [], ?AskedAbout $about = null): AskedTurn; Conversations::start(User $user, CompanyContext $companies, string $locale = 'en', ?string $title = null): AiConversation; Conversations::readable(AiConversation $conversation, ReadScope $scope, bool $arabic = false): list<AiMessage>; ReadScope::for(User $reader, CompanyContext $companies): self; ReadScope::permits(AiMessage $message): bool; ReadScope::refusedFor(AiMessage $message): ?string (COMPANY|CONNECTION|PERMISSION); ReadScope::holds(string $permission): bool; Conversations::CONTEXT_TURNS = 8; Conversations::MAX_QUESTION = 4000. Tables: ai_conversations(user_id, title, title_company_ids, locale, company_ids, connection_ids, profile_key, message_count, last_message_at, is_archived); ai_messages(ai_conversation_id, role, content, blocks, state, classification, failure, company_ids, connection_ids, asked_about, required_permissions, ai_model_id, prompt_tokens, completion_tokens, cost, cost_known, call_id, tool_calls, evidence, created_at); ai_message_sources(ai_message_id, kind, record_id, label, href, company_id)
```

**V4 usage** — V4 stores nothing of its own about a conversation. If a V4 tool's answer must be re-authorised later, the mechanism already exists: Conversations::permissionsBehind() reads the evidence rows, resolves each tool's permission through ToolRegistry::permissionOf() and writes ai_messages.required_permissions, and ReadScope re-checks it on every read. A new tool with a new permission is therefore covered automatically — provided the tool is in the container-bound ToolRegistry (AttachmentTool, built per question, is not, so its permission is never recorded).

> **Caveat.** Re-authorisation is three checks in nesting order — company scope, Odoo connection scope, then the permissions the tools behind the answer required. A failing turn is replaced on the way out (never deleted, never saved) by Conversations::withhold() with state WITHHELD, a single bilingual note, and classification/required_permissions/asked_about deliberately NOT copied. The same scope filter is applied to the model's context (Conversations::context), so a turn withheld from the screen is not replayed to a model. Conversations are per user and not shareable. Evidence stores which tool ran with which arguments and the row count — never payloads.

### Conversation "memory": last-8-turn replay plus identity re-learning from the application's own citations

**Where** — backend/app/Domain/Ai/Chat/Conversations.php::context() and ::identitiesIn() (lines 272-341); backend/app/Domain/Ai/Answer/Answerer.php lines 284-314 and ::opening() lines 1179-1184

**Entry point**

```
history entries are list<array{role: string, content: string, identities?: list<array{kind,id,name}>}>; Answerer teaches the minimiser from $history[*]['identities'] and from $about before the first byte; opening() replays array_slice($history, -8) through outbound()
```

**V4 usage** — V4 needs no memory layer. If a V4 compliance answer cites a party, emit it in ToolResult::$sources with kind ∈ Minimiser::KINDS and a record_id, and the identity is both cited and re-tokenised on the next turn automatically.

> **Caveat.** Only ANSWERED turns with non-null content are replayed; refusals are deliberately excluded. Identities come from ai_message_sources and ai_messages.asked_about — the application's own records — never from the model's prose. There is NO long-term memory: no embeddings, no vector index, no rolling summary, no answer cache (see gaps).

### Subject-of-the-question ("Analyse this X") plumbing: server-resolved record, re-authorised per ask, plus server-authored question text

**Where** — backend/app/Domain/Ai/Chat/AskedAbout.php; Chat/Subjects.php (276 lines); Chat/Intents.php; Chat/SubjectRefused.php

**Entry point**

```
Subjects::resolve(array $raw, User $user, CompanyContext $companies): AskedAbout (throws SubjectRefused; ->asValidation($locale)); AskedAbout::kinds() = product, customer, supplier, order, invoice, dashboard, metric, report; AskedAbout::nouns(): array<string,array{en,ar}>; AskedAbout->manifest(bool $arabic = false): string; AskedAbout->toArray(): array; Intents::byKind(): array<string,list<string>>; Intents::offeredFor(string $kind, string $intent): bool; Intents::question(string $intent, AskedAbout $about, bool $arabic = false): string; Intents::labels(); Subjects' per-kind permission map at Subjects.php:42-51
```

**V4 usage** — A V4 "Review this contract" / "Check this obligation" button is a new const on AskedAbout, a new entry in AskedAbout::nouns(), a new permission in Subjects' map, a new resolver method in Subjects::identify(), a new row in Intents::byKind(), and (if its label names a party) a new entry in TaskClassifier::SUBJECTS plus Answerer::identityKind(). All five are small additions to existing files — do not invent a second context channel.

> **Caveat.** The client sends only {kind, id, range, currency, tax}; the label is read off the record, never from the request. The manifest is a hint, not a boundary — the registry re-authorises every call regardless. AskedAbout::ORDER and INVOICE are mapped to identity kind 'customer' by Answerer::identityKind() because their label IS the partner's name; a new kind whose label names a party needs the same mapping or it leaks under protected mode.

### Deterministic PHP task classification (no model call) by subject, explicit task words, topic vocabulary and reader permissions, in Arabic and English

**Where** — backend/app/Domain/Ai/Agents/TaskClassifier.php (582 lines); Agents/TaskClass.php

**Entry point**

```
TaskClassifier::classify(string $question, ToolContext $context, ?AskedAbout $about = null, array $attachments = [], array $history = []): TaskClass; private const TOPICS (line 62), WEIGHTS (160), QUALIFIERS (184), EXPLICIT (194), SUBJECTS (315); TaskClass->task, ->agent, ->why, ->complexity (simple|standard|complex), ->language, ->hasAttachments, ->historyTurns, ->toArray()
```

**V4 usage** — V4 adds its vocabulary to TaskClassifier::EXPLICIT (for phrases that name the task outright, e.g. a compliance check) and/or TOPICS (for subject words), in both languages, as plain substrings — TaskClassifier::fold() already normalises tashkeel, tatweel, the four alef forms, ى→ي and ة→ه, so a bare Arabic noun matches inside its inflections. Declaration order in EXPLICIT matters: firstMatch() returns the first group that hits, so a V4 phrase that would otherwise be caught by `report`, `forecast` or `audit` must be declared above them.

> **Caveat.** Classification happens in PHP before anything leaves the building; a model is never asked. An explicit task word beats topic, which beats subject. The final step is permissions: a profile the reader cannot reach is replaced by Executive with task 'unclassified' rather than producing a refusal. TaskClassifierTest pins every rule with sentences a person would actually type — a new vocabulary entry needs cases there.

### Atomic budget reservation, settlement and the spend ledger

**Where** — backend/app/Domain/Ai/Budget/BudgetKeeper.php (306 lines); Budget/Reservation.php; backend/app/Models/AiBudget.php, AiSpend.php; migration 2026_12_14_130000_create_ai_budget_tables.php

**Entry point**

```
BudgetKeeper::reserve(AiModel $model, User $user, int $promptTokens, int $completionTokens, ?string $purpose = null): Reservation (throws AiGatewayException with AiFailure::BUDGET_EXCEEDED); BudgetKeeper::settle(Reservation $reservation, ?string $cost, ?int $promptTokens, ?int $completionTokens, ?string $callId = null): AiSpend; BudgetKeeper::release(Reservation $reservation): void; BudgetKeeper::estimate(AiModel $model, int $promptTokens, int $completionTokens, bool $budgeted = true): string; BudgetKeeper::standing(AiBudget $budget): array{limit,committed,remaining,fraction,unmeasured,warn}; BudgetKeeper::budgetsFor(User $user): list<AiBudget>; AiBudget::GLOBAL|PER_USER, DAILY|MONTHLY, ->windowStart(); AiSpend::RESERVED|SETTLED|RELEASED, ->charge(). Tables: ai_budgets(scope, user_id, period, limit_usd, warn_at_fraction, is_enabled); ai_spend(ai_model_id, user_id, state, estimated_cost, actual_cost, cost_known, prompt_tokens, completion_tokens, call_id, purpose, reserved_at, settled_at)
```

**V4 usage** — V4 spend is enforced automatically: Answerer reserves with $agent->budgetKind (Answerer.php:331-337), so a V4 profile declaring budgetKind: 'chat' is counted against the same global and per-user budgets as everything else. V4 must not add its own metering.

> **Caveat.** reserve() locks each applicable ai_budgets row FOR UPDATE, counts RESERVED + SETTLED rows in the window (a hold is money going to be gone), and refuses if the estimate does not fit — no fallback to a cheaper model. A model with no recorded price is refused when a budget applies (estimate() throws) rather than charged at zero. The mock provider reserves a zero-cost row and never refuses. Holds older than 15 minutes are swept to RELEASED. Crucially, `purpose` is written but NEVER read by the budget arithmetic: rowsIn() filters only on state, reserved_at and (for PER_USER) user_id.

### Benchmark / evaluation corpus and the run machinery: 303 versioned cases, 13 categories, 16 measures, resumable paid runs, Wilson intervals, manual promotion

**Where** — backend/app/Domain/Ai/Benchmark/ (BenchmarkCorpus.php, BenchmarkCategory.php, BenchmarkMeasure.php, BenchmarkRunner.php, BenchmarkScorer.php, BenchmarkTally.php, BenchmarkVersions.php); backend/resources/ai/evaluation-corpus.json; backend/tests/Support/AiEvaluationCorpus.php; backend/app/Console/Commands/ExportAiCorpus.php; backend/app/Jobs/RunAiBenchmark.php; backend/app/Http/Controllers/Api/V1/AiBenchmarkController.php; backend/app/Models/AiBenchmarkRun.php, AiBenchmarkCase.php; migration…

**Entry point**

```
Case format (exported JSON, one object per case): {id: string, category: string, lang: 'en'|'ar', ask: string, task: ?string, tool: ?string, arguments: array}. Adding a case: write it in Tests\Support\AiEvaluationCorpus::cases() (with its hand-calculated `expect` and the working in `why`), give it an id whose prefix maps in BenchmarkCategory::byCasePrefix() (or add the id to ::caseOverrides()), then run `php artisan premier:ai-corpus` (and `--check` in CI). BenchmarkCorpus::cases(): list<array>; ::forCategories(array $categories): list<array>; ::version(): ?string; ::digest(array $cases): string; ::sampleSizes(): array<string,int>; ::PATH = 'ai/evaluation-corpus.json'. BenchmarkCategory::ofCase(string $caseId): ?string; ::ALL (13 keys). BenchmarkMeasure::ALL (16 keys), ::forHalf(string $half). BenchmarkRunner::plan(User $startedBy, array $models, array $categories, array $companyIds, ?string $currency = null, string $locale = 'en', ?User $authorisedBy = null, int $budgetMicros = 0): list<AiBenchmarkRun>; ::advance(AiBenchmarkRun $run, int $limit = 10): array{ran,left,state}; ::stop(AiBenchmarkRun $run): void; ::CASES_PER_PASS = 10; ::MAX_CASES = 400. BenchmarkScorer::score(array $case, Answer $answer, int $latencyMs, array $permittedMetrics = []): array. BenchmarkVersions::toolSchemas(): string; ::prompts(): string. Routes: GET/POST /api/v1/ai/benchmarks, GET history, GET compare/{batch}, GET {run}, POST {run}/stop, POST {run}/promote — all behind permission:ai.manage.
```

**V4 usage** — V4 compliance cases go into the SAME corpus. Either file them under an existing category (data_quality holds every case whose answer is about whether the platform can be trusted) or add a 14th category — which requires a new const + ALL entry + all() description in both languages in BenchmarkCategory, plus a prefix in byCasePrefix(). Expected answers stay in the test fixture; the export deliberately carries only id/category/lang/ask/task/tool/arguments.

> **Caveat.** The corpus version is a content digest of the exported cases — adding one case changes it, and AiBenchmarkController::promote() refuses a run whose corpus_version differs from the current one. Architecture tests gate changes: AiBenchmarkCoverageTest asserts the export is current, that every case belongs to exactly one category, that no category is empty, that the export carries no expected answers, and that there are ≥300 cases (there are 303; docs/v3/AI_MODEL_BENCHMARK.md still says 302). A hosted run is refused without an explicit authorisation AND a budget; it stops with failure 'no_price' if tokens were used and nothing can price them. Answers are never stored — only a sha256 digest. Promotion is always manual.

### Engine-reading helper shared by every tool that returns engine rows: plain data, identities, citations, columns and period parsing

**Where** — backend/app/Domain/Ai/Tools/EngineReading.php (434 lines)

**Entry point**

```
EngineReading::walk(iterable $rows, array $dimensions): array{rows, entities, sources}; ::identifying(array $dimensions): list<string>; ::identifyingSet(): list<string>; ::labelsAParty(DimensionDefinition $definition): bool; ::kindOf(string $dimension): string; ::route(string $kind, mixed $id): ?string; ::columns(array $dimensions, array $metrics, bool $hasPeriod): list<array>; ::range(array $arguments, string $default = 'last_30_days'): DateRange; ::plain(mixed $value): mixed; ::NAMED_RECORDS; ::NOT_AN_IDENTITY
```

**V4 usage** — Any V4 tool that groups engine rows calls EngineReading::walk() rather than flattening rows itself — that is what makes minimisation work by record id and makes a citation resolve. Period arguments go through EngineReading::range(), which refuses an unknown preset by name instead of silently substituting last_30_days.

> **Caveat.** Every registered dimension must appear in EngineReading::NAMED_RECORDS or NOT_AN_IDENTITY; a dimension in neither fails tests/Architecture/DimensionIdentityTest and is treated as an identity until classified. A new V4 identity kind also needs an entry in kindOf() and, if it has a detail screen, in route().

### HTTP surface, permissions and throttling for the assistant

**Where** — backend/routes/api.php lines 505-622; app/Http/Controllers/Api/V1/AiChatController.php, AiController.php, AiAdminController.php, AiBenchmarkController.php; app/Domain/Access/Permissions.php lines 237-285, 314-315, 382-385

**Entry point**

```
Permissions::AI_USE 'ai.use'; AI_USE_ATTACHMENTS 'ai.use_attachments'; AI_USE_VOICE 'ai.use_voice'; AI_MANAGE 'ai.manage'; Permissions::refinements() maps the two narrow AI keys to ai.use so holding one requires holding its parent. Routes: GET ai/status, GET ai/capabilities, GET|POST ai/conversations[/ask], attachments, voice/transcribe, and the ai.manage admin + benchmark group. Throttle middleware 'throttle:ai' on ask/attach/transcribe.
```

**V4 usage** — A V4 Legal & Compliance Center that asks the assistant goes through the existing POST /api/v1/ai/conversations/ask with a `context` of its own kind; it should not add a second ask endpoint. A new V4 permission is added to Permissions::catalogue() ([group, label, labelAr, sensitive, description, descriptionAr]) and, if it narrows an existing key, to Permissions::refinements().

> **Caveat.** AiController::capabilities() publishes the same tool list the model is given, filtered by the same permissions — a new V4 tool appears there automatically. AiChatController::ask validates `profile` against AiRoutingProfile::PURPOSES or an existing profile key; Answerer::routingKeyFor() then discards a client key whose purpose does not match the specialist's.

### Conventions a new V4 file in this area must follow

Language and file shape. Strict PHP: every file opens `<?php` then `declare(strict_types=1);` then the namespace. Domain classes are `final` unless they are Eloquent models (models are plain `class`, `protected $guarded = ['id']`, a `casts(): array` method, and `protected $attributes` restating the table's defaults so a freshly created row never answers null to a permission question — see app/Models/AiProvider.php:42-46 for why). Value objects use readonly promoted constructor properties (app/Domain/Ai/Agents/AgentProfile.php, Routing/Choice.php, Privacy/OutboundDecision.php).

Docblocks are the house style and are load-bearing. Every class carries a prose docblock that states what the class refuses to do and why, quotes the brief clause it implements, and names the defect that motivated a line where one exists. Imitate app/Domain/Ai/Tools/Definitions/AuditTool.php (227 lines, of which ~60 are reasoning) — that is the exact template for a new V4 tool: class docblock naming the engine and the failure it avoids, then key()/purpose()/schema()/ceiling()/permission()/run() in that order, then private columns()/rows()/detail() helpers.

Bilingual everywhere, no exceptions. Every reader-facing string ships as `['en' => ..., 'ar' => ...]` (ToolRefused::$said, ToolResult::$note, OutboundDecision::$said, AiGateway::whyNotReady, Classification::describe) and every label/registry entry has a `label`/`label_ar` or `name`/`name_ar` pair (AgentProfile::$label + $labelAr, BenchmarkCategory::all(), BenchmarkMeasure::all(), tool `columns` rows). Arabic matching is done on folded text (TaskClassifier::fold).

Model-facing vs reader-facing text are separated on purpose. ToolResult::$note is the fact, rendered verbatim to the owner; ToolResult::$direction is the imperative written to the model and is appended only inside payload(). Never put an instruction in a note.

Registries are data, not class hierarchies. Specialists are AgentProfile instances in one array (AgentRegistry::build), categories and measures are arrays keyed by const (BenchmarkCategory::all, BenchmarkMeasure::all), and tests read the registry rather than a hand-kept copy. Add an entry, not a subclass.

Money and figures. Brick\Math BigDecimal with explicit RoundingMode, never float (enforced by tests/Architecture/FinancialEngineTest). Absent is unknown, never zero: nullable columns with a `*Known()` accessor (AiModel::costKnown, AiSpend::cost_known, Answer::$costKnown).

Fail closed. An unrecognised classification ranks above restricted (Classification::rank); an unknown ceiling makes exceeds() true; a dimension classified in neither EngineReading list is treated as an identity; MEASURED is an allowlist (ToolResult::MEASURED) rather than a denylist, so a forgotten key flags figures as unverified instead of passing them.

Migrations are named as sentences describing the decision, dated: database/migrations/2026_12_21_090000_record_the_full_scope_of_every_stored_turn.php, 2026_12_20_090000_record_what_each_model_scored_on_the_evaluation_corpus.php. The migration docblock argues each column.

…

### What a careless implementer would duplicate here

1. A second agent registry or a `ComplianceAgent` class. The brief's own rule ("Reuse the existing agent registry and orchestration. Do not create separate duplicate calculation engines", quoted at docs/v3/AI_CORE_CAPABILITIES.md:9) was already applied once: V3 §41 asked for a Supplier Intelligence specialist and the answer was to RENAME `purchasing`, not add a twenty-second profile, because two profiles claiming one task makes the answer depend on declaration order (AgentRegistry.php:59-70, AgentRegistryTest::two_specialists_never_claim_the_same_task). A V4 compliance specialist is one more `new AgentProfile(...)` in AgentRegistry::build() plus one `public const`. Nothing else.

2. A parallel orchestrator. Answerer is `final` and the Answers interface docblock says why: "nothing should inherit twelve ordered steps and override step seven". A V4 flow that builds its own messages array, calls AiChat::complete() directly and parses the reply would bypass, in one go: the classification floor (Answerer.php:244), the per-result privacy gate in readTool(), the figure check, the minimiser, the budget reservation, the turn/call/clock bounds, and the closed block vocabulary. Call Answers::answer() (or Conversations::ask()).

3. Its own model client or gateway config. AiGateway is documented as "the only place that reads that configuration, so the address cannot be written down twice and drift"; AiChat is "the one place a chat completion is asked for". A second HTTP call to the proxy would also sit outside AiGateway::mayCall(), Breaker and the no-redirect rule.

4. A second privacy/masking layer. If V4 writes its own redaction over compliance text it will diverge from Minimiser (tokens by record id, longest-name-first substitution, unissued tokens left visible) and from the Answer::$minimised/surviving() accounting that BenchmarkScorer reads for PRIVACY_COMPLIANCE. Declare a ceiling per tool and populate ToolResult::$entities; the existing layer does the rest.

5. Re-deriving classification instead of declaring it. A tool that computes "how sensitive was this result" inside run() duplicates OutboundPolicy. The contract is: the tool DECLARES ceiling() pessimistically for every call, returns the actual level on ToolResult::$classification, and Answerer/OutboundPolicy compare the two against the route.

6. A compliance-specific conversation, history or document store. ai_conversations / ai_messages / ai_message_sources / ai_attachments already retain all seven §42 scopes and are re-authorised by ReadScope on every read. A second store would be a second copy of business prose outside that re-authorisation — exactly the leak Conversations.php:28-35 exists to prevent, and it would also escape AiMemoryIsolationTest's schema assertion.

7. A second evaluation corpus or scoring pass. Tests\Support\AiEvaluationCorpus + resources/ai/evaluation-corpus.json + BenchmarkCorpus::digest() are the versioned corpus; a separate compliance corpus would break the single `corpus_version` that AiBenchmarkController::promote() checks and would make two runs incomparable for a reason nobody can see. Add cases with mapped prefixes, and a 14th BenchmarkCategory if truly needed.

8. A second citation or link mechanism. Sources are built by the application from record ids the tool returned, normalised in Answerer::readTool() and stored in ai_message_sources; EngineReading::route() decides whether a kind has a page. A V4 tool that puts an href in its prose or payload defeats "source links must be created and validated by the application" and will not be re-authorised on read.

9. Its own arithmetic. Every tool is a window onto an engine the screens already call, so the assistant and the module cannot report different numbers. A compliance figure computed inside the tool is the duplicate-engine failure; put it in an app/Domain engine and have both the V4 screen and the V4 tool read it.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**A Legal & Compliance specialist, tool, engine or domain to extend**

- *Searched for, not found* — `ls app/Domain/` returns Access, Ai, Analytics, Budgeting, Business, Dashboards, Intelligence, Money, Navigation, Notifications, Odoo, Quality, Reconciliation, Reporting, Support, Sync, Tax — no Compliance and no Legal. `grep -rni "compliance|legal|contract|regulat|obligation|retention" app/Domain/Ai/` returns only incidental hits (subscription retention, HTTP/API "contract", voice retention). `grep -rln "Compliance\|Legal" app/` returns only app/Http/Controllers/LegalController.php, which renders docs/legal/ privacy policy as an unauthenticated page. The 21 AgentRegistry keys and 15 tool keys contain nothing compliance-shaped; BenchmarkCategory::ALL has 13 categories and none is compliance.
- *Proposal* — Add ONE AgentProfile entry (key 'compliance') inside AgentRegistry::build() and one or more AiTool classes in app/Domain/Ai/Tools/Definitions/ registered in the existing AppServiceProvider ToolRegistry closure. Put the compliance computation itself in a new app/Domain/ engine (as Intelligence/Audit/BooksAudit is to AuditTool) and have the tool be a window onto it — never arithmetic in the tool and never a second agent registry.

**A tool that performs an action (acknowledge an obligation, file a disclosure, sign off a review) rather than only reading**

- *Searched for, not found* — The AiTool interface declares one execution method, `run(array, ToolContext): ToolResult`, and AiTool.php's own contract says "named, typed and read-only". All 15 Definitions/*.php return ToolResult only. `grep -rni "approval|workflow" app/Domain/Ai/` returns only provider approval (OutboundPolicy, Classification). tests/Feature/Ai/ToolRegistryTest::there_is_no_tool_that_takes_sql_or_a_shell_command exists; there is no test or code path for a writing tool, no idempotency key, no confirmation step and no human-in-the-loop gate anywhere in app/Domain/Ai/.
- *Proposal* — If V4 needs the assistant to record a decision, do NOT widen AiTool. Follow the pattern the Reports Centre already uses via Block::report(): the tool returns an offer block and the CLIENT calls the existing module endpoint as the reader's own request, so the route's permission, throttle and audit row all still apply. If a writing tool is genuinely required, it is a new interface beside AiTool (not a sixth method on it) with its own registry gate, and it must be argued in docs/v3 before it is built.

**A persisted, owner-visible record of which specialist answered a given turn**

- *Searched for, not found* — `Answer::$task` is set once at Answerer.php:681 (`task: $class`) and `grep -rn "answer->task" app/` finds no reader. ai_messages has no agent/task/specialist column across all three of its migrations (2026_12_14_140000, 2026_12_14_200000, 2026_12_21_090000). `grep -rni "agent" app/Http/Controllers/Api/V1/AiController.php AiChatController.php app/Domain/Ai/Control/AiStatus.php` returns nothing. `grep -rn "permittedFor" .` finds the method only in AgentRegistry.php and in AgentRegistryTest.php — its docblock claims it is "Shown in the Control Center" and no controller calls it.
- *Proposal* — Extend what exists: add nullable `agent_key` (and optionally `task`) columns to ai_messages in a new migration, write them in Conversations::ask() from $answer->task, and surface AgentRegistry::permittedFor() through the existing AiController::capabilities() or AiStatus::describe() payload. Do not build a separate execution-history store.

**A compliance-scoped spending cap (per company, per module, or per budget bucket)**

- *Searched for, not found* — AiBudget declares only GLOBAL and PER_USER scopes and DAILY/MONTHLY periods; migration 2026_12_14_130000 has `unique(['scope','user_id','period'])` and no company_id or purpose column. BudgetKeeper::rowsIn() (lines 274-289) filters on state, reserved_at and user_id only — `purpose` is written on ai_spend by reserve() and never read back. AgentRegistryTest::every_specialist_declares_a_budget_bucket_the_ledger_reports_on restricts budgetKind to 'chat' or 'voice' precisely because nothing reports on any other bucket.
- *Proposal* — Declare budgetKind: 'chat' on the V4 profile and accept the shared cap, OR extend AiBudget in place — add a `purpose` (and/or company_id) column, teach BudgetKeeper::budgetsFor()/rowsIn() to filter by it, and widen the allowed set in AgentRegistryTest. Never add a parallel meter next to ai_spend.

**Enforcement of a specialist's declared output shape and declared evidence keys**

- *Searched for, not found* — `grep -rn "outputSchema|output_schema" app/` finds only the AgentProfile declaration, the 21 AgentRegistry values, AgentProfile::toArray() and BenchmarkVersions::prompts() (a digest). `grep -rn "profile->evidence" app/Domain/Ai/` finds only AgentProfile::toArray(); AgentRegistryTest's own docblock (lines ~255-262) states the evidence list "is read in exactly one place — toArray() — so no profile's list reaches a prompt or is checked against anything". BenchmarkScorer scores STRUCTURED_OUTPUT as `$answer->blocks !== []` (BenchmarkScorer.php ~line 118) although BenchmarkMeasure describes it as "a table where a table was declared, a verdict where a verdict was" — the code does not check the shape.
- *Proposal* — If a V4 compliance verdict must come back in a fixed shape, make the TOOL produce it (columns/rows/findings, as AuditTool does) rather than relying on outputSchema, which nothing enforces. If enforcement is wanted, extend Answerer::measured()/Prose and BenchmarkScorer in place — do not add a second schema mechanism.

**Any retrieval, embedding, summary or long-term-memory store a compliance corpus could be indexed into**

- *Searched for, not found* — `grep -rni "embedding|pgvector|vector store|\bRAG\b" app/` returns only three docblock mentions of §42's prohibition. No class matching `AiMemory`/`*Memory` exists; `grep -rni "conversation summar" app/` returns nothing. tests/Feature/Ai/AiMemoryIsolationTest::there_is_no_long_term_memory_store_to_leak_from (line 516) asserts against the live schema that no table name contains 'embedding', 'vector', 'memor', 'ai_summar' or 'ai_cache'.
- *Proposal* — V4 must not add one casually — that test fails the day somebody does, by design. Compliance documents reach a model through the existing attachment channel (AttachmentTool, ai_attachments, Attachments readers) or through a typed tool over a mirrored table. If semantic retrieval is genuinely required it is a §42 decision: re-read docs/v3/AI_ISOLATION.md §5, extend ReadScope to cover the new channel, and update that test deliberately rather than deleting it.

**An audit-trail entry when a reader asks the assistant something, and when a benchmark result changes production routing**

- *Searched for, not found* — `grep -rn "AuditLogger" app/Domain/Ai/ app/Http/Controllers/Api/V1/Ai*Controller.php` returns matches only in AiAdminController.php (which logs ai.gateway_configured, ai.privacy_mode_changed, ai.gateway_probed, ai.models_discovered, ai.provider_saved, ai.model_saved, ai.model_generation_verified, ai.profile_saved, ai.budget_saved). AiChatController has no AuditLogger import, and AiBenchmarkController::promote() mutates ai_routing_steps inside a DB::transaction and returns without writing an AuditLog row.
- *Proposal* — Reuse App\Domain\Access\AuditLogger (already Redactor-masked) — inject it into the controllers and log e.g. 'ai.routing_promoted' in AiBenchmarkController::promote(). For a Legal & Compliance Center this is likely a requirement; it is an additive change to two existing controllers, not a new logging system.

**An AskedAbout kind, Minimiser kind and TaskClassifier subject mapping for compliance records**

- *Searched for, not found* — AskedAbout::kinds() returns exactly product, customer, supplier, order, invoice, dashboard, metric, report. Minimiser::KINDS has exactly customer, supplier, product, person, company, brand, category. TaskClassifier::SUBJECTS (line 315) maps those eight AskedAbout kinds and nothing else. EngineReading::kindOf() falls through to 'record' and ::route() to null for anything unlisted.
- *Proposal* — Add the new kind in the five existing places (AskedAbout const + nouns(), Subjects' permission map + identify(), Intents::byKind(), TaskClassifier::SUBJECTS, and Minimiser::KINDS + Answerer::identityKind() if its label names a party). Skipping Minimiser::KINDS is the dangerous omission: an unlisted kind tokenises under the fallback letter and is excluded from Conversations::identitiesIn(), so its name goes out in plain text on the next turn under protected mode.

**Streaming of a long compliance review to the client**

- *Searched for, not found* — AiChat::complete() hard-codes `'stream' => false` (AiChat.php:66) with the comment that streaming "is a different contract with a different reader". `grep -rni "stream" app/Domain/Ai/` finds no SSE/streaming endpoint; docs/v3/AI_ISOLATION.md §5 lists "streaming events" as a leakage channel closed by absence.
- *Proposal* — Keep the request/response shape and bound the work instead — a long review belongs on the queue like RunAiBenchmark (unique per run, bounded pass, re-dispatch), with the existing deadline (config premier.ai.answer_deadline_seconds) protecting the synchronous path.

## Money, currency, FX, tax facts

### Exact-decimal money value object. No float anywhere; immutable; refuses to add two currencies.

**Where** — backend/app/Domain/Money/Money.php (final readonly class, implements JsonSerializable, Stringable). Depends on brick/math (composer.json: "brick/math": "^0.14|^1.0").

**Entry point**

```
Money::of(BigDecimal|string|int $amount, string $currency): self — private ctor, so this and the two below are the only ways in. Money::zero(string $currency): self. Money::fromDatabase(mixed $value, string $currency): self. Instance: plus(Money): self; minus(Money): self; multipliedBy(BigDecimal|string|int $factor): self; dividedBy(BigDecimal|string|int $divisor): self; negated(): self; abs(): self; isZero(): bool; isNegative(): bool; isPositive(): bool; compareTo(Money): int; rounded(?int $decimals = null): self; toDecimalString(): string; toResponseString(): string; jsonSerialize(): array{amount:string,currency:string,decimals:int}; __toString(). Public readonly props: $amount (BigDecimal), $currency (string). Constant Money::SCALE = 6.
```

**V4 usage** — Every legal/tax figure V4 produces — modelled statutory liability, penalty exposure, estimated cost, threshold amounts — is a Money, built with Money::of() from a decimal string. Never introduce a second money type and never widen the private constructor.

> **Caveat.** Money::of() normalises to scale 6 with RoundingMode::HalfUp on construction, so a value with more than 6 decimals is silently rounded at the door. Every arithmetic method also re-scales to 6 HalfUp (multipliedBy, dividedBy) — that is the working precision, NOT the currency's precision; rounded() is the edge step. dividedBy() throws \DivisionByZeroError (not an exception type of this namespace). Money::of() rejects a code whose trimmed/upper length is not 3 with \InvalidArgumentException — it does NOT check the code is a currency this installation knows (see Currency::codeRules()). fromDatabase() throws \InvalidArgumentException on a PHP float by design, and returns zero for null/''.

### Currency decimal precision, including the three-decimal Gulf currencies, resolved per Odoo account.

**Where** — backend/app/Domain/Money/CurrencyPrecision.php; backing table `currencies` (columns odoo_connection_id nullable, code, decimal_places, rounding, position, is_active, symbol, name, name_ar) created in backend/database/migrations/2026_01_01_000300_create_company_currency_tables.php and re-keyed by backend/database/migrations/2026_12_25_090000_a_currencys_precision_belongs_to_the_account_that_published_it.php; fallbacks in backend/config/premier.php.

**Entry point**

```
CurrencyPrecision::for(string $currency, Company|OdooConnection|int|null $scope = null): int. CurrencyPrecision::flush(): void.
```

**V4 usage** — Call this (never a literal 2) wherever V4 rounds or renders a legal/tax amount, and pass the Company or OdooConnection whose figure is being printed so a dinar prints three decimals. Call flush() after any migration or sync that touches `currencies`.

> **Caveat.** Resolution order is: the row for the named account, then the unattributed row (odoo_connection_id IS NULL, bucketed as key 0), then the LARGEST decimal_places any row publishes, then config('premier.currency_decimals')[CODE], then config('premier.default_currency_decimals', 2). Config defaults are KWD/BHD/OMR/JOD/TND/LYD = 3 and JPY/KRW/VND/CLP/ISK = 0. The map is cached 30 minutes under cache key 'currency_precision_map' AND memoised in a static, so a long-running worker can serve a stale precision until flush(). The signature is non-nullable `string $currency` under declare(strict_types=1) — passing null is a TypeError (see the Figures caveat). `currencies.rounding` (Odoo's rounding step, decimal(20,10)) is mirrored by CurrencyMapper and cast on the model but is read by NO arithmetic anywhere — rounding is driven by decimal_places alone.

### Accumulating amounts in several currencies into one reporting currency while remembering exactly what could not be converted, so a KPI is reported unavailable rather than quietly short.

**Where** — backend/app/Domain/Money/MoneySum.php

**Entry point**

```
new MoneySum(string $reportingCurrency, CurrencyConverter $converter); add(string $amount, string $currency, DateTimeInterface $onDate, ?int $companyId = null): self; addMoney(Money $money, DateTimeInterface $onDate, ?int $companyId = null): self; isComplete(): bool; total(): Money; rawTotal(): BigDecimal; contributions(): int; failures(): list<array{amount,currency,date,reason}>; failureSummary(): ?string; withoutCurrency(): int; zeroesWithoutCurrency(): int; oldestRateAgeDays(): ?int.
```

**V4 usage** — Any V4 roll-up that spans companies or currencies (group-level estimated tax liability, penalty exposure, legal cost forecast) uses MoneySum and reports Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary()) when isComplete() is false. Do not write a loop that adds Money directly.

> **Caveat.** add() silently returns on a blank/whitespace amount (treated as SQL NULL, contributes nothing and is counted nowhere). A non-[A-Z]{3} currency on a NON-zero amount is counted in withoutCurrency() and becomes a failure; on a ZERO amount it is counted in zeroesWithoutCurrency() and does not spoil the figure. Only MissingExchangeRateException is caught — a MixedCurrencyException or InvalidArgumentException from inside will escape. There is NO connectionId parameter: add() calls convertRaw(..., $companyId) with no connection, so on a multi-account installation a row with a null companyId falls back to reading every account's shared rate series.

### The FX rate policy and the only authority on which rate governs a given day, with hard refusal instead of a 1.0 fallback.

**Where** — backend/app/Domain/Money/CurrencyConverter.php; reads `currency_rates` via backend/app/Models/CurrencyRate.php; container binding in backend/app/Providers/OdooServiceProvider.php (scoped).

**Entry point**

```
CurrencyConverter::make(): self (reads config('premier.fx_rate_tolerance_days', 31)); new CurrencyConverter(int $toleranceDays = 31). convert(Money $money, string $toCurrency, DateTimeInterface $onDate, ?int $companyId = null, ?string $baseCurrency = null, ?int $connectionId = null): Money. convertRaw(string $amount, string $fromCurrency, string $toCurrency, DateTimeInterface $onDate, ?int $companyId = null, ?int $connectionId = null): Money. canConvert(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?int $connectionId = null): bool. rateOn(string $currency, string $base, DateTimeInterface $onDate, ?int $companyId = null, ?int $connectionId = null): ?BigDecimal. rateAgeOn(same args): ?int. conversionAgeDays(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?string $baseCurrency = null, ?int $connectionId = null): ?int.
```

**V4 usage** — Every V4 conversion — a liability modelled in a jurisdiction's tax currency shown in the owner's reporting currency, a cross-border comparison, a cash-flow planning input — goes through convert()/convertRaw(). Use canConvert() to pre-flight a whole workpaper so a missing rate becomes a clean 'unavailable' instead of an exception mid-report. Use rateOn() if V4 ever needs to state which rate was used in a calculation trace.

> **Caveat.** Rate semantics are Odoo's: a row is 'units of currency_code per one unit of base_currency_code'. convert() goes from -> base -> to, dividing by rate(from,base) at scale Money::SCALE+6 (=12) HalfUp then multiplying by rate(to,base), then Money::of(toScale(6, HalfUp)). Base currency = explicit $baseCurrency, else the company's own `companies.currency_code` (cached 30 min under "company_base_currency:{id}"), else the TARGET currency. Identity conversion returns the amount untouched; a zero amount returns Money::zero($toCurrency) with no lookup. Lookup order in lookup(): (1) company row direct, (2) company row inverted, (3) shared row direct, (4) shared row inverted — direct always beats reciprocal at the same level. The reciprocal is computed here at 12 dp HalfUp; the stored `currency_rates.inverse_rate` column is deliberately NOT read. A rate that is zero or negative is refused in both directions. The governing step is the latest rate_date <= the date AND >= date - toleranceDays (31 days default) — found by binary search over the whole series, loaded once per (currency, base, company, connection) triple. Outside the window it throws MissingExchangeRateException; it NEVER substitutes 1.0. connectionFor() resolves: explicit $connectionId, else the company's odoo_connection_id, else the single OdooConnection when exactly one exists, else null (reads every account's shared series).…

### Exception vocabulary for money.

**Where** — backend/app/Domain/Money/MissingExchangeRateException.php and backend/app/Domain/Money/MixedCurrencyException.php (both extend RuntimeException, both final).

**Entry point**

```
new MissingExchangeRateException(string $from, string $to, string $onDate, ?int $companyId = null) with public readonly $from, $to, $onDate, $companyId and detail(): string. MixedCurrencyException has no added members.
```

**V4 usage** — Catch MissingExchangeRateException at the edge of a V4 calculation and map it to Unavailable::MISSING_EXCHANGE_RATE, exactly as MoneyAggregator::fold() does. Let MixedCurrencyException propagate — it is always a bug, never a user condition.

> **Caveat.** These two are the ONLY exception types in App\Domain\Money. Money also raises plain \InvalidArgumentException (bad currency code, float in fromDatabase, non-decimal string) and \DivisionByZeroError. detail() carries a @redaction-exempt marker; a new message built from anything other than validated codes and dates would not be exempt.

### Day-by-day transcript of the rate policy so a SQL join can convert without reimplementing the policy.

**Where** — backend/app/Domain/Money/RateCalendar.php; tables `currency_rate_days` and `currency_rate_calendar_state` from backend/database/migrations/2026_12_15_210000_convert_money_in_the_database.php, re-keyed by backend/database/migrations/2026_12_16_234500_namespace_the_rate_calendar_by_account.php.

**Entry point**

```
RateCalendar::make(): self; new RateCalendar(int $toleranceDays = 31); rebuild(): array{rows:int, from:?string, to:?string}; isFresh(): bool; covers(DateTimeInterface $from, DateTimeInterface $to): bool; state(): array{fresh:bool, from:?string, to:?string}. Constants: RateCalendar::TABLE = 'currency_rate_days', RateCalendar::STATE_TABLE = 'currency_rate_calendar_state', RateCalendar::NO_COMPANY = 0.
```

**V4 usage** — If a V4 workpaper aggregates converted money in SQL, join through this table (via DatabaseConversion::join) rather than writing a rate join. Gate on isFresh() and fall back to a PHP fold, exactly as MoneyAggregator::sumByKey() does.

> **Caveat.** Primary key is (connection_key, company_key, base_currency_code, currency_code, rate_date); `rate` is decimal(28,12) NULLABLE and a NULL row means 'the converter would refuse this day', which is different from an absent row ('nobody built this part'). company_key is COALESCE(company_id, 0). It is derived data: nothing may read it as a source of truth. rebuild() DELETEs the whole table and rebuilds wholesale; the span is min(rate_date)..max(rate_date)+toleranceDays. Freshness is a crude fingerprint — count(*), max(id), max(updated_at) of `currency_rates` plus a tolerance_days match — so any rate write forces a rebuild. covers() ignores both of its arguments and just returns isFresh(). It stores the rate in force on a day, NOT the day that rate was published, so the SQL path cannot answer rate age (which is why MoneyAggregator only reports oldest_rate_age_days on the PHP path).

### The shared SQL pieces that convert money in PostgreSQL: cell columns, the converted sum, the diagnostics that say when a cell must not be answered, and the rate join.

**Where** — backend/app/Domain/Money/DatabaseConversion.php; the SQL function premier_convert_money is defined in backend/database/migrations/2026_12_15_210000_convert_money_in_the_database.php and replaced twice — backend/database/migrations/2026_12_16_090000_convert_money_without_a_remainder.php and, currently live, backend/database/migrations/2026_12_25_094500_convert_money_without_a_division_postgres_chooses_the_scale_of.php.

**Entry point**

```
DatabaseConversion::make(): self; new DatabaseConversion(RateCalendar $calendar); available(): bool. Statics: cellColumns(string $currency, string $date, string $company, string $connection): list<string>; cellGroupings(string $currency, string $date, string $company, string $connection): list<string>; convertedSum(string $amount): string (takes one binding: the reporting currency); diagnostics(string $amount, string $suffix): list<string> (one binding); mustDefer(object $record, array $suffixes): bool; join(Illuminate\Database\Query\Builder $outer, string $reportingCurrency): Builder. Constants VALID_CODE = "~ '^[A-Z]{3}$'", CODE = 'c.agg_code', USABLE = 'c.agg_usable'. SQL: premier_convert_money(amount numeric, rate_from numeric, rate_to numeric) returns numeric, IMMUTABLE STRICT PARALLEL SAFE.
```

**V4 usage** — Reuse verbatim for any V4 analytic that folds posted tax facts across currencies; do not write a second rate join or a second conversion expression.

> **Caveat.** Shape is fixed two-level: level one groups by (answer grouping, currency, day, company, connection) and sums raw amounts; level two joins rf/rt and converts. diagnostics() produces rows_, cells_, dirty_, zeroes_, norate_ and currencies_ aliases, and mustDefer() returns true when dirty_ or norate_ is non-zero — the whole question then goes back to PHP, not just the offending group. join() left-joins `companies as co` and coalesces the base to the reporting currency for a cell with no company. premier_convert_money is STRICT, so a NULL rate yields NULL (read as 'no rate'). The 2026_12_15_210000 docblock's claim that the function has no FROM clause so PostgreSQL can inline it NO LONGER describes the live function — the 2026_12_25_094500 version uses a CTE (`with q as (...) select ... from q`). Code wins: the current definition is the CTE form.

### KPI-level money folding: one figure or one figure per key, converted in the database where possible and in PHP otherwise, with identical payloads.

**Where** — backend/app/Domain/Analytics/Kpi/MoneyAggregator.php

**Entry point**

```
sum(EloquentBuilder|QueryBuilder $query, string $amountExpression, string $currencyColumn, string $dateColumn, string $reportingCurrency, ?string $companyColumn = 'company_id'): Metric. sumByKey(EloquentBuilder|QueryBuilder $query, string $keyExpression, string $amountExpression, string $currencyColumn, string $dateColumn, string $reportingCurrency, string $companyColumn = 'company_id', string $connectionColumn = 'odoo_connection_id'): array<int|string, Metric>. needsConversion(EloquentBuilder|QueryBuilder $query, string $currencyColumn, string $reportingCurrency): bool. fold(iterable $rows, string $reportingCurrency, bool $withRateAge = false): Metric. sumMoney(array $items, string $reportingCurrency): Metric.
```

**V4 usage** — Any V4 figure that is a sum over posted facts (tax collected in a period for a filing workpaper, base amounts by jurisdiction) goes through sum()/sumByKey(). sumMoney() is the entry point for a list of already-built Money values with their own dates — which is the shape a modelled-liability schedule will have.

> **Caveat.** $amountExpression, $dateColumn, $keyExpression are raw SQL and must be written in code, never from request input. Pass an Eloquent builder, not ->getQuery(): the class calls toBase() precisely so PresentInOdooScope survives. sum() memoises on md5(sql|bindings|reportingCurrency) and flushes when DataVersion::current() changes. Only sum() reports meta['oldest_rate_age_days']; the keyed folds deliberately stay silent so both engines agree. A blank or missing currency code does NOT count as 'already in the reporting currency' in needsConversion().

### BI-engine money folding over a fact source, same two-level shape, used by the analytics query engine.

**Where** — backend/app/Domain/Intelligence/SqlMoneyFold.php (scoped binding in OdooServiceProvider).

**Entry point**

```
SqlMoneyFold::make(): self; available(): bool; rows(Builder $base, string $source, array $dimensionSelects, int $dimensionCount, array $groupExpressions, array $money, string $reportingCurrency, bool $hasBucket, int $maxGroups): ?array; SqlMoneyFold::mustDefer(object $record, array $money): bool.
```

**V4 usage** — If V4 adds a legal/tax metric to the existing MetricRegistry over FactSource::TAX_LINES, this path converts it for free. Nothing new is needed.

> **Caveat.** Returns null when the answer would exceed $maxGroups — the caller must handle that. The expression of each MetricDefinition is interpolated raw into the select.

### The figure envelope: available / estimated / unavailable, with a reason vocabulary and a money payload that is a decimal STRING plus currency plus decimals.

**Where** — backend/app/Domain/Analytics/Support/Metric.php and backend/app/Domain/Analytics/Support/Unavailable.php

**Entry point**

```
Metric::ok(Money|BigDecimal|int $value, array $meta = []): self; Metric::estimated(Money|BigDecimal|int $value, string $basis, array $meta = [], ?string $basisAr = null): self; Metric::unavailable(string $reason, ?string $detail = null, array $meta = [], ?string $detailAr = null): self; isAvailable(): bool; isEstimated(): bool; money(): ?Money; decimal(): ?string; withMeta(array $meta): self; jsonSerialize(). Unavailable::MISSING_EXCHANGE_RATE = 'missing_exchange_rate' and 20 more reason constants.
```

**V4 usage** — Every V4 legal/tax figure returns a Metric. Metric::estimated() with a basis sentence is the existing, correct way to mark a MODELLED statutory amount as distinct from a recorded one; Metric::unavailable() with a reason is how 'unknown' is expressed. V4 must not emit zero for an unknown liability.

> **Caveat.** jsonSerialize() emits value as a string for Money and BigDecimal and adds currency + decimals for Money only. A new reason constant must be added to Unavailable and is checked by tests/Architecture/UnavailableReasonCoverageTest.php. There is no range/interval/band type — 'estimates and ranges' that MASTER_V4 §4 asks for have no representation here (see gaps). withMeta() must be called with named arguments past $meta.

### Reader-facing figure formatting at the currency's own precision, with bidirectional isolates for Arabic prose.

**Where** — backend/app/Domain/Support/Figures.php

**Entry point**

```
Figures::money(BigDecimal|string|null $amount, ?string $currency): ?string; Figures::percent(BigDecimal|string|null $value, int $scale = 1): ?string; Figures::group(string $value): string; Figures::inline(?string $figure): ?string; Figures::name(?string $noun): ?string.
```

**V4 usage** — Use for any legal/tax amount written into a sentence, a finding detail, an insight card or an export footer — in both languages.

> **Caveat.** BUG, confirmed by reading: Figures::money() calls CurrencyPrecision::for($currency) at line 41 BEFORE the `$currency === null` check at line 43. CurrencyPrecision::for() takes a non-nullable `string` and both files declare(strict_types=1), so a null currency is a TypeError, not a bare number. The null branch is reachable today — backend/app/Domain/Intelligence/Insights/Detectors/CashShortage.php:142 passes `$minimum->money()?->currency` and :171 passes an explicit null. V4 will hit this the moment it formats an amount whose currency is not yet known.

### Validating that a currency code names a currency this installation has actually synchronised.

**Where** — backend/app/Models/Currency.php

**Entry point**

```
Currency::codeRules(): list<mixed> (string, size:3, alpha, plus a closure membership check); Currency::codes(): list<string> (distinct, upper-cased, cached 1 minute under 'currency_codes').
```

**V4 usage** — Spread Currency::codeRules() into every V4 FormRequest that accepts a currency (a jurisdiction's tax currency, a legally required conversion basis, a planned-entity currency). Presence (required/sometimes/nullable) is the caller's business.

> **Caveat.** Membership folds case. The list is the mirror's own table, so a jurisdiction currency that no connected Odoo account has mirrored will be REJECTED — which matters for V4's 'jurisdictional tax currencies' requirement (see gaps). Cached for a minute, so a currency seeded in the same request is not yet valid.

### Mirrored exchange-rate facts.

**Where** — backend/app/Models/CurrencyRate.php; table `currency_rates` created in 2026_01_01_000300_create_company_currency_tables.php, keyed by 2026_12_13_180000_fix_currency_rate_upsert_key.php and 2026_12_16_230000_namespace_exchange_rates_by_account.php.

**Entry point**

```
Table `currency_rates`: id, odoo_connection_id, odoo_id (nullable), currency_code(3), company_id (nullable, FK companies), company_key (bigint GENERATED ALWAYS AS COALESCE(company_id,0) STORED), base_currency_code(3), rate_date (date), rate decimal(28,12), inverse_rate decimal(28,12), source(16, default 'odoo'), synced_at, timestamps. Unique: (odoo_connection_id, currency_code, company_key, rate_date) as `currency_rates_unique`. Indexes: (odoo_connection_id, currency_code, rate_date), (company_id, rate_date). Model casts rate_date=>date, rate=>decimal:12, inverse_rate=>decimal:12; relation company(): BelongsTo.
```

**V4 usage** — Read-only evidence for a calculation trace: 'this liability was converted at rate X of date D'. Get the rate through CurrencyConverter::rateOn(), not by querying this table.

> **Caveat.** base_currency_code is NOT part of the unique key, even though CurrencyConverter::series() filters on it — so two rows for the same (connection, currency, company, day) with different bases cannot coexist, and the converter's docblock claim of 'at most one row per currency per day per company' is about that key, not about the base. `inverse_rate` is written by the sync and deliberately never read. `source` is always 'odoo' today.

### The posted tax facts — the accounting record of what was actually charged, per tax per document.

**Where** — backend/app/Models/InvoiceTax.php; table `invoice_taxes` from backend/database/migrations/2026_12_14_100000_create_tax_tables.php; written by backend/app/Domain/Sync/Mappers/InvoiceTaxMapper.php.

**Entry point**

```
Table `invoice_taxes`: id, odoo_connection_id, odoo_id, invoice_id (FK invoices), move_odoo_id, company_id (FK companies), tax_id (nullable FK taxes), tax_odoo_id, tax_group_id (nullable FK tax_groups), tax_group_odoo_id, name (text), base_amount_company decimal(20,6), tax_amount_company decimal(20,6), tax_amount decimal(20,6), currency_code(3), company_currency_code(3, nullable), move_type(24), move_state(16), invoice_date (date, nullable), sign decimal(3,0) default 1, odoo_write_date, synced_at, removed_at (indexed), timestamps. Unique (odoo_connection_id, odoo_id); indexes (company_id, invoice_date), (tax_id, invoice_date), (tax_group_id, invoice_date), invoice_id. Model: InvoiceTax uses CompanyScoped + MirrorsOdoo; casts base_amount_company/tax_amount_company/tax_amount => 'string', sign => 'integer', invoice_date => 'date'; relations invoice(), tax(), group(), company().
```

**V4 usage** — This is the ONLY source of 'tax collected / charged / paid' for V4's reconciliation of source taxes against modelled statutory liability. Filter move_state='posted' and removed_at IS NULL, multiply by `sign`, and read base/tax in company currency. Never recompute tax by subtracting amount_untaxed from amount_total.

> **Caveat.** Amounts are already turned to one orientation — positive is tax charged on this document — with `sign` (+1 invoice, -1 credit note) carried separately, so an aggregate multiplies by sign and must not also inspect move_type for direction. `tax_amount_company` and `base_amount_company` are in the COMPANY's currency; `tax_amount` is in the document's currency; FactSource::currencyColumn(TAX_LINES) returns 'f.company_currency_code' for exactly that reason. A negative repartition factor (reverse charge) survives as a negative amount and is not flattened. tax_id is nullable — a tax charged whose `account.tax` record is not mirrored. The CompanyScoped global scope applies to Eloquent queries; TaxConsistency deliberately uses DB::table('invoice_taxes') and applies company_id by hand.

### Mirrored tax definitions (rates), tax groups and fiscal positions.

**Where** — backend/app/Models/Tax.php, backend/app/Models/TaxGroup.php, backend/app/Models/FiscalPosition.php; tables from 2026_12_14_100000_create_tax_tables.php; `taxes.amount` made nullable by backend/database/migrations/2026_12_15_090000_an_unread_tax_rate_is_not_a_zero_rate.php; mappers backend/app/Domain/Sync/Mappers/TaxMapper.php and TaxGroupMapper/FiscalPositionMapper.

**Entry point**

```
`taxes`: id, odoo_connection_id, odoo_id, company_id, name, invoice_label, type_tax_use(16: sale|purchase|none), amount_type(16: percent|fixed|group|division), tax_scope(16, nullable), amount decimal(16,4) NULLABLE, price_include (boolean, NULLABLE tri-state), price_include_override(16), include_base_amount (bool), tax_group_id, tax_group_odoo_id, country_code(2), sequence, active, classification(24, default 'unknown'), odoo_write_date, synced_at, removed_at, timestamps. Model Tax: CompanyScoped + MirrorsOdoo; casts amount=>'string'; relations company(), group(); scopeOnSales(Builder): Builder (type_tax_use='sale'); isContainer(): bool (classification === TaxClassification::GROUP). `tax_groups`: id, odoo_connection_id, odoo_id, company_id, name, country_code(2, nullable), sequence, odoo_write_date, synced_at, removed_at; relations company(), taxes(). `fiscal_positions`: id, odoo_connection_id, odoo_id, company_id, name, country_code(2), foreign_vat(64, nullable), auto_apply, vat_required, active, odoo_write_date, synced_at, removed_at. Also `invoices.fiscal_position_id` / `fiscal_position_odoo_id` and `invoice_items.tax_odoo_ids` (json, nullable).
```

**V4 usage** — `fiscal_positions.foreign_vat` is the only evidence in the mirror that a company is registered in a jurisdiction — V4's registration model must reconcile against it, as TaxConsistency already does. `taxes.country_code` / `tax_groups.country_code` are the only per-tax jurisdiction attribution available. `invoice_items.tax_odoo_ids` says which taxes applied to a line.

> **Caveat.** `taxes.amount` is NULLABLE and null means 'the instance never served a rate' — NOT 0%. Rows written before 2026_12_15_090000 may still hold a confident 0 (the migration deliberately did not clear them; the next sync corrects them). `price_include` is tri-state: null is 'not known', not 'excluded'. `invoice_items.tax_odoo_ids` null vs [] are different answers ('not served' vs 'Odoo applied no tax') and neither is a zero-rated supply. IMPORTANT for V4: taxes.country_code, tax_groups.country_code, taxes.tax_scope, taxes.price_include, taxes.include_base_amount and fiscal_positions.country_code/auto_apply/vat_required are mirrored but are read by NO dimension, metric, report or screen today (grepped across app/ excluding mappers) — they are available data, not working features.

### What a tax's own recorded attributes can prove — the coarse, defensible classification. Five values and nothing more.

**Where** — backend/app/Domain/Tax/TaxClassification.php; the value is stored on `taxes.classification` by TaxMapper.

**Entry point**

```
TaxClassification::forRecord(array $record): string; TaxClassification::label(string $classification): string; TaxClassification::labelAr(string $classification): string. Constants RATED='rated', ZERO_OR_EXEMPT='zero_or_exempt', FIXED='fixed', GROUP='group', UNKNOWN='unknown', ALL.
```

**V4 usage** — V4's applicability rules read this to know what Odoo recorded, and must not overwrite it. A zero_or_exempt tax is the one case where a statutory rule genuinely cannot be derived from the books and needs the owner's declaration.

> **Caveat.** Mapping is amount_type 'group'=>GROUP, 'fixed'=>FIXED, 'percent'|'division'=>byRate(amount), anything else or empty => UNKNOWN. byRate() uses round((float) $amount, 4) === 0.0 — a float, explicitly exempted in tests/Architecture/FinancialEngineTest.php as 'a tax rate off the wire'; a non-numeric amount gives UNKNOWN. ZERO_OR_EXEMPT deliberately does NOT distinguish zero-rated from exempt. There is no NO_TAX member: 'no tax at all' is the absence of a row, surfaced instead by the untaxed_sales report's tax_state column. The docblock notes a prior claim about a `TaxPresence` class that has never existed in this codebase.

### The owner's reporting-category vocabulary (the eleven return lines) and the validator that stops a category contradicting the books.

**Where** — backend/app/Domain/Tax/TaxCategory.php; stored in `tax_category_assignments` via backend/app/Models/TaxCategoryAssignment.php (migration backend/database/migrations/2026_12_14_110000_create_company_tax_settings.php).

**Entry point**

```
TaxCategory::valid(string $category): bool; TaxCategory::label(string): string; TaxCategory::labelAr(string): string; TaxCategory::candidatesFor(string $classification): list<string>. Constants STANDARD, REDUCED, ZERO_RATED, EXEMPT, OUT_OF_SCOPE, NO_TAX, RECOVERABLE, NON_RECOVERABLE, REVERSE_CHARGE, WITHHOLDING, UNKNOWN, ALL. Table `tax_category_assignments`: id, company_id, tax_id (UNIQUE), category(24), note, assigned_by_user_id, timestamps; index (company_id, category).
```

**V4 usage** — V4's statutory modules (VAT/GST, withholding, recoverable input tax) should key off this declaration rather than inventing their own taxonomy, and should extend TaxCategory::ALL if a new return line is genuinely needed — which also requires updating DimensionRegistry's valueLabels and StatusLabels.

> **Caveat.** The unique key is on tax_id ALONE, so one tax has exactly one category across the whole platform. candidatesFor() narrows a menu, it does not choose from it: RATED offers standard/reduced/recoverable/non_recoverable/reverse_charge/withholding/unknown; ZERO_OR_EXEMPT offers zero_rated/exempt/out_of_scope/reverse_charge/unknown; FIXED offers standard/reduced/withholding/unknown; GROUP offers only UNKNOWN (categorising a container would file the same tax twice). NO_TAX is in the vocabulary but is not a candidate for ANY classification — it is unreachable through the assignment endpoint.

### Narrowing the category menu to the return lines the owner says the company files under.

**Where** — backend/app/Domain/Tax/EnabledTaxCategories.php; column `company_tax_settings.enabled_categories` (json, nullable).

**Entry point**

```
EnabledTaxCategories::narrow(array $candidates, CompanyTaxSetting $settings): list<string>
```

**V4 usage** — Apply alongside TaxCategory::candidatesFor() wherever V4 offers a return line. The two answer different questions (what the books rule out vs what the owner does not file) and neither may widen the other.

> **Caveat.** An empty or absent list means ALL categories, not none — reading silence as 'files nothing' would strip every company at once. TaxCategory::UNKNOWN always survives the narrowing so a categorised tax can be returned to undecided.

### The owner's own statement about a company's tax registration — local only, never written to Odoo, and never allowed to erase a recorded amount.

**Where** — backend/app/Models/CompanyTaxSetting.php; table `company_tax_settings` from 2026_12_14_110000_create_company_tax_settings.php.

**Entry point**

```
CompanyTaxSetting::forCompany(int $companyId): self (returns an UNSAVED instance when none exists, with registration_state=UNKNOWN and reports_visible=true); registeredOn(string $date): bool; company(): BelongsTo. Constants REGISTERED='registered', NOT_REGISTERED='not_registered', UNKNOWN='unknown', STATES. Columns: id, company_id (UNIQUE FK), registration_state(16, default 'unknown'), registered_from (date), registered_until (date), registration_number(64), presentation(16, default 'excluding'), prices_include_tax (bool, nullable), show_tax_columns (bool, default true), reporting_currency(3, nullable), enabled_categories (json), reports_visible (bool, default true), note (text), updated_by_user_id, timestamps.
```

**V4 usage** — V4's per-jurisdiction tax registration model must extend from here and keep the same rule: a local setting never overwrites a posted Odoo fact. registeredOn() is the single existing definition of 'was this company registered on this date' — reuse it, do not re-derive from the two date columns.

> **Caveat.** `presentation`, `prices_include_tax`, `show_tax_columns` and `reporting_currency` are RETAINED DATA, NOT SETTINGS: cast on the model, but nothing reads them, nothing writes them, and TaxController no longer validates or echoes them (owner decision 2026-12-19). docs/v2/TAX.md has been corrected to agree. Do not reintroduce one without a reader — tests/Architecture/TaxSettingFieldsAreReadTest.php fails. The registration is ONE per company; there is no per-jurisdiction registration record. forCompany() may return an unsaved model, so check ->exists before relying on persistence (TaxController exposes it as settings.configured).

### Where the owner's statement about tax and Odoo's record disagree — seven named findings, bilingual, with evidence and the scanned range, changing no figure.

**Where** — backend/app/Domain/Tax/TaxConsistency.php; second reader at backend/app/Domain/Intelligence/Audit/Checks/TaxSettingsAgreement.php; third at RecordSource::taxSettingsReview().

**Entry point**

```
new TaxConsistency(CompanyContext $companies); findings(App\Domain\Analytics\Support\DateRange $range): list<array{code,severity,company_id,company,title,title_ar,detail,detail_ar,evidence}>. Codes: RECORDED_WHILE_NOT_REGISTERED, NONE_RECORDED_WHILE_REGISTERED, RECORDED_BEFORE_REGISTRATION, RECORDED_AFTER_REGISTRATION_LAPSED, REGISTRATION_NUMBER_UNKNOWN_TO_ODOO, UNMAPPED_TAXES, AMBIGUOUS_ZERO_RATE.
```

**V4 usage** — This is the pattern AND the engine for V4's compliance findings: add a new code and a new private check here rather than building a second consistency engine. TaxSettingsAgreement shows exactly how a second surface consumes it without duplicating the rule.

> **Caveat.** Severities are the literal strings 'high'/'medium'/'low' (labelled by StatusLabels::REVIEW_SEVERITY). Queries use DB::table('invoice_taxes') with where('company_id') and whereNull('removed_at') and move_state='posted' applied by hand, bypassing the CompanyScoped global scope. The before/after registration checks deliberately scan the WHOLE history, not the period, and each finding carries 'scanned'/'scanned_ar' saying so. The `after` boundary is strict (> registered_until); a line dated ON the last day is inside the registration, matching registeredOn(). REGISTRATION_NUMBER_UNKNOWN_TO_ODOO only fires when at least one fiscal position carries a foreign_vat. The lapsed check is gated on registration_state === REGISTERED. Evidence amount is a decimal STRING from coalesce(sum(tax_amount_company::numeric * sign), 0); 'examples' is capped at 20 names while 'count' is a separate full count(*).

### Whether the Reports Centre offers its tax section for the companies in scope.

**Where** — backend/app/Domain/Tax/TaxReportVisibility.php

**Entry point**

```
TaxReportVisibility::taxCategoryIsHidden(?CompanyContext $companies = null): bool. Constant CATEGORY = 'tax'.
```

**V4 usage** — If V4's Legal & Compliance Center gains per-company shelves, follow the 'every, not any' rule this class establishes, and reuse it for the tax shelf rather than adding a second visibility test.

> **Caveat.** It hides a SHELF, not a figure: a saved, scheduled or bookmarked tax report still returns the same numbers, and the tax settings screen and TaxConsistency are unaffected. Hidden only when EVERY company in scope has reports_visible false; an unconfigured company counts as visible; an empty scope is not hidden. Not company-scoped internally — the CompanyContext ids are the boundary and are applied explicitly.

### The recorded rate as a reader sees it, or one of three named absences — never a rate derived from the amounts.

**Where** — backend/app/Domain/Tax/TaxRate.php; rendered through StatusLabels::TAX_RATE in backend/app/Domain/Reporting/Definition/StatusLabels.php; consumed by RecordSource::taxDocuments().

**Entry point**

```
TaxRate::label(mixed $amountType, mixed $amount): string — returns a percentage string like '5%' or one of TaxRate::FIXED='fixed', TaxRate::GROUP='group', TaxRate::NOT_RECORDED='not_recorded' (TaxRate::ABSENT lists all three).
```

**V4 usage** — Any V4 screen or export that shows 'the rate that was charged' uses this. A modelled statutory rate is a different thing and must be labelled as such, never printed in this column.

> **Caveat.** It explicitly refuses to divide posted tax by posted base — Odoo rounds per line, a document can carry several taxes on one base, and a tax can be computed on a base that already includes another. 'division' counts as a rate (Odoo's percentage-tax-included). An amount_type this mirror has never seen returns NOT_RECORDED rather than being passed through, which loses the distinction between 'Odoo named a kind we cannot read' and 'there is no tax record here' — the class says so and says a fourth StatusLabels entry plus both client dictionaries would be needed to recover it. The percentage goes through BigDecimal::strippedOfTrailingZeros(), never number formatting.

### Tax metrics, dimensions, fact source and reports already wired into the BI engine.

**Where** — Metrics in backend/app/Domain/Intelligence/MetricRegistry.php (~lines 1640-1775); fact source in backend/app/Domain/Intelligence/FactSource.php; dimensions in backend/app/Domain/Intelligence/DimensionRegistry.php (~lines 700-790, 899); reports in backend/app/Domain/Reporting/Definition/ReportCatalogue.php (~lines 736-1010).

**Entry point**

```
FactSource::TAX_LINES = 'tax_lines' (FROM 'invoice_taxes as f inner join invoices as h on h.id = f.invoice_id'; currency column 'f.company_currency_code'; date 'f.invoice_date'; filters removed_at IS NULL on both, move_state='posted', invoice_date within range; syncSteps ['invoices','invoice_taxes']). Metrics: tax_collected, tax_paid, tax_net (difference minuend/subtrahend), taxable_base, taxable_base_collected, taxable_base_paid, tax_line_count; plus sales_tax, invoice_tax, revenue_incl_tax, invoiced_total_incl_tax, purchase_cost_incl_tax. Dimensions: tax, tax_group, tax_category, tax_classification, tax_direction, fiscal_position, counterparty. Reports: tax_summary, tax_over_time, tax_by_rate, tax_by_group, tax_by_category, tax_as_recorded, tax_by_customer, tax_by_supplier, tax_by_fiscal_position, zero_rated_sales, untaxed_sales, tax_documents, tax_reconciliation, tax_settings_review.
```

**V4 usage** — V4's 'Tax & filings' pages should surface these existing reports and metrics with deep links, exactly as MASTER_V4 §§ require, rather than new ones. New legal metrics should be added as MetricDefinitions over TAX_LINES with the same taxBasis/permission/drilldown shape.

> **Caveat.** All tax metrics read `f.tax_amount_company` / `f.base_amount_company` * `f.sign` in the COMPANY's currency; the reports' methodology text says a return is filed in the company's currency and the reader should read it there before filing. tax_net is computed by subtraction in PHP (expression: '') so the three columns reconcile. taxable_base is only meaningful once a report has fixed the direction — tests/Architecture/TaxBaseScopeTest.php enforces that. purchase_cost's tax family has no tax member and falls back to net under TAX_ONLY. ReportAvailability gates on 'tax_lines' (any posted InvoiceTax exists) and 'supplier_tax'. Permission on every tax metric and report is Permissions::FINANCE_VIEW_TAX ('finance.view_tax'), which implies finance.view.

### The tax presentation switch (net / gross / tax only / breakdown) as a choice between recorded columns, never a rate applied to a net amount.

**Where** — backend/app/Domain/Intelligence/TaxPresentation.php with MetricRegistry::taxFamily()/underTax(); surfaced by AnalyticsController, StatisticsController, ReportController, AnalyticsQueryRequest, ReportRunRequest, AbcRequest, ForecastRequest, StatisticsPanelRequest, SavedReport, DashboardLayout, ReportFile, AskedAbout.

**Entry point**

```
TaxPresentation::all(): list<string>; TaxPresentation::valid(string $mode): bool; TaxPresentation::labels(): array<string, array{en,ar}>. Constants EXCLUDING, INCLUDING, TAX_ONLY, BREAKDOWN. MetricRegistry::taxFamily(string $id): array{net,gross,tax}; MetricRegistry::underTax(string $id, string $presentation): list<string>.
```

**V4 usage** — Reuse for any V4 screen that offers a gross/net view of recorded figures. Do NOT extend it to express a statutory tax treatment (tax-inclusive vs tax-exclusive rule input) — that is a rule parameter, not a presentation mode.

> **Caveat.** Only metrics with respondsToTaxSwitch: true and a real family respond; a statutory measure such as net profit deliberately does not move. ReportFile prints the presentation's LABEL plus a disclosure when a report stays net; SavedReport throws InvalidAnalyticsQuery when a stored definition names a presentation a report does not honour.

### Existing diagnostics that explain a withheld money or tax figure.

**Where** — backend/app/Domain/Quality/Checks/MissingCurrencyRates.php, backend/app/Domain/Quality/Checks/InvalidCurrencyMappings.php, backend/app/Domain/Quality/Checks/UnavailableTaxData.php, backend/app/Domain/Intelligence/Audit/Checks/ExchangeRatesPresent.php, backend/app/Domain/Intelligence/Audit/Checks/InvoiceTaxAgreement.php.

**Entry point**

```
UnavailableTaxData: key()='unavailable_tax_data', dataset()='tax', affectedMetrics()=['tax_collected','invoice_tax','tax_net','revenue_incl_tax']; detects posted invoices with amount_tax != 0 and no mirrored tax lines, taxes charged that are not in `taxes`, and taxes classified 'unknown'. MissingCurrencyRates asks CurrencyConverter::canConvert() directly for leg 2 and groups documents by month for leg 1. InvoiceTaxAgreement compares invoices.amount_tax against sum(invoice_taxes.tax_amount * sign) per invoice.
```

**V4 usage** — V4's 'data completeness / coverage / unknowns' indicators should read these rather than re-counting. MissingCurrencyRates is the model for how to ask the converter instead of reimplementing the rate rule in SQL.

> **Caveat.** MissingCurrencyRates covers BOTH conversion legs (document -> company books, books -> reporting currency); a check that looks at one leg only reports 'healthy' while every finance figure is withheld — that was the actual defect its docblock records. UnavailableTaxData caps examples at 10.

### Odoo-agreement tolerance derived from currency precision.

**Where** — backend/app/Domain/Reconciliation/FinancialReconciler.php (tolerance(), ~lines 502-528).

**Entry point**

```
private tolerance(array $measure, ?string $currency): BigDecimal — one smallest unit of the currency for money (10^-decimals, clamped 0..6), 0.001 for a quantity; resolves decimals through CurrencyPrecision::for().
```

**V4 usage** — Any V4 check that compares two money figures for agreement should derive its tolerance the same way instead of hardcoding 0.01.

> **Caveat.** Private; reuse means following the formula, not calling the method. CurrencyPrecision's widest-wins rule makes this the TIGHTEST tolerance across accounts, which is deliberate.

### Rate calendar lifecycle: rebuilt after sync and on demand.

**Where** — backend/app/Domain/Sync/PostSyncPasses.php (rebuildRateCalendar(), line 184, registered as pass 'rate_calendar' at line 31) and backend/app/Console/Commands/RateCalendar.php.

**Entry point**

```
PostSyncPasses::rebuildRateCalendar(): int. Console: `php artisan premier:rate-calendar [--status]`.
```

**V4 usage** — Nothing V4 adds needs to trigger a rebuild unless it writes `currency_rates`. If V4 ever seeds rates, it must rebuild or the SQL fast path silently stays off (which is safe — PHP answers instead).

> **Caveat.** Nothing depends on the calendar being present; absent or stale means figures come from PHP, same numbers, slower. The command is a no-op when already fresh.

### Container bindings for the money services.

**Where** — backend/app/Providers/OdooServiceProvider.php (register(), lines ~30-45).

**Entry point**

```
$app->scoped(CurrencyConverter::class, fn () => CurrencyConverter::make()); $app->scoped(RateCalendar::class, ...); $app->scoped(DatabaseConversion::class, ...); $app->scoped(SqlMoneyFold::class, ...); $app->scoped(CompanyContext::class, ...).
```

**V4 usage** — Type-hint CurrencyConverter, DatabaseConversion or RateCalendar in a V4 service constructor and the container supplies the correctly configured instance. Never `new CurrencyConverter(...)` with a hand-picked tolerance.

> **Caveat.** All are `scoped`, not singleton, specifically so a long-running queue worker notices a rebuild and so a test's fake does not leak. MoneyAggregator is also bound scoped (its memo depends on it).

### Conventions a new V4 file in this area must follow

FILE SHAPE. Every PHP file opens with `declare(strict_types=1);`. Domain services are `final class`; value objects are `final readonly class`; constructor property promotion with `private readonly` dependencies. Factories are a static `make()` that reads config (CurrencyConverter::make(), RateCalendar::make(), DatabaseConversion::make()). Vocabulary classes are `final class` holding `public const` strings plus an `ALL` array plus `valid()`, `label()`, `labelAr()` (TaxCategory, TaxClassification, TaxPresentation, Unavailable).

DOCBLOCKS ARE LOAD-BEARING. Every class and most non-trivial methods carry a long docblock that states the RULE, then names the concrete defect that motivated it, often with a date, a measured number or a test class. Imitate this; a short docblock reads as a file nobody has thought about. Concrete example to imitate for a service: backend/app/Domain/Money/CurrencyConverter.php. For a findings engine: backend/app/Domain/Tax/TaxConsistency.php. For a mirror model: backend/app/Models/InvoiceTax.php. For an additive migration: backend/database/migrations/2026_12_14_100000_create_tax_tables.php.

BILINGUAL BY DEFAULT. Arabic is the product's default language, not a translation layer. Every reader-facing string exists in both: `label`/`labelAr`, `description`/`descriptionAr`, `methodology`/`methodologyAr`, `title`/`title_ar`, `detail`/`detail_ar`, `['en' => ..., 'ar' => ...]`. A finding, a metric, a report, an Unavailable reason and a StatusLabels entry are all incomplete with one language.

MONEY. No float ever — enforced by tests/Architecture/FinancialEngineTest.php over Domain/Money, Analytics, Intelligence, Reporting, Tax, Budgeting, Quality, Reconciliation and app/Http, with a named exemption list that fails if an entry goes stale. Money columns are cast `'string'` or `'decimal:6'`; rates `'decimal:12'`; amounts cross the API as decimal STRINGS. Aggregating a money column in raw SQL outside the declared engine fails the same test.

MIRROR MODELS. `use CompanyScoped, HasFactory, MirrorsOdoo;`, `protected $table`, `protected $guarded = ['id']`, a `protected function casts(): array` method (not a property), `BelongsTo`/`HasMany` relations. Tables carry odoo_connection_id + odoo_id with `unique(['odoo_connection_id','odoo_id'])`, plus odoo_write_date, synced_at, `timestampTz('removed_at')->nullable()->index()` and timestamps. LOCAL-only tables (company_tax_settings, tax_category_assignments) carry none of that and say 'LOCAL only; never written to Odoo' in the docblock.

MIGRATIONS. Filename is a sentence: `YYYY_MM_DD_HHMMSS_what_this_changes_in_words.php` (e.g. `an_unread_tax_rate_is_not_a_zero_rate.php`, `a_currencys_precision_belongs_to_the_account_that_published_it.php`). Anonymous `return new class extends Migration`. Additive only; widening a unique key is fine because it only narrows what collides, and a `down()` that would lose data throws RuntimeException instead. Reversible `up()`/`down()` for SQL functions via DB::unprepared with the previous body in down().

ABSENCE IS A VALUE. Null means 'not known' and is never collapsed to zero or to a default (taxes.amount nullable, taxes.price_include tri-state, currency_rate_days.rate nullable, invoice_items.tax_odoo_ids null vs []). A figure that cannot be built is Metric::unavailable(reason) with a sentence in both languages, never 0 and never a silently short total.

QUERIES. Pass Eloquent builders and let the engine call toBase(); never ->getQuery() (it drops PresentInOdooScope). Configuration/administration surfaces that need ->withoutCompanyScope() must re-check the grant by hand and be listed in tests/Architecture/HttpCompanyScopeTest.php.

…

### What a careless implementer would duplicate here

1. A SECOND MONEY TYPE OR A FLOAT. A legal module that holds a liability in a float, or defines its own LegalAmount/Decimal wrapper, duplicates App\Domain\Money\Money. Use Money::of() and BigDecimal; add the new directory to tests/Architecture/FinancialEngineTest.php::ENGINE so the float ban actually covers it (today it does not — the list names nine directories and none of them is legal).

2. A SECOND ANSWER TO 'WHICH RATE GOVERNS THIS DAY'. CurrencyConverter::rateOn() is deliberately public for exactly one reason: so RateCalendar can transcribe the policy instead of reimplementing it, and so the SQL fold and the PHP fold cannot disagree. A V4 workpaper that writes `select rate from currency_rates where rate_date <= :d order by rate_date desc limit 1` is a second rate policy with a shared name — and it will skip the company-before-shared preference, the direct-before-reciprocal order and the 31-day tolerance refusal. Call rateOn(), or join through DatabaseConversion::join().

3. A SECOND CONVERSION ARITHMETIC. premier_convert_money already exists, is exact to the digit against brick/math over the whole decimal(20,6) range, and was rewritten twice to stay that way. Do not add a second SQL function, and do not inline `amount / rate_from * rate_to` in a legal query — PostgreSQL chooses the scale of a numeric division, which is precisely the defect 2026_12_25_094500 fixed.

4. RE-DERIVING A TAX RATE FROM THE AMOUNTS. tax_amount / base_amount looks like a rate and is not one. TaxRate's whole docblock forbids it, and RecordSource::taxDocuments() shows the correct sort expression (`case when taxes.amount_type in ('percent','division') and taxes.amount is not null then taxes.amount end`). A V4 'effective rate' column computed as a quotient is a rate this application invented.

5. A SECOND DEFINITION OF 'REGISTERED'. CompanyTaxSetting::registeredOn(string $date): bool is the only one, and TaxConsistency's lapsed-registration check exists because an earlier version compared registered_until by hand and got the boundary wrong. A V4 applicability rule that reads registered_from/registered_until directly is a second definition. Call registeredOn().

6. A SECOND CONSISTENCY / FINDINGS ENGINE. TaxConsistency already answers 'where do the owner's statement and Odoo's record disagree', and Audit\Checks\TaxSettingsAgreement is the worked example of a second SURFACE reading it without a second ENGINE ('this check owns no arithmetic'). V4's compliance findings should add codes and private checks to TaxConsistency, or consume it, not re-query invoice_taxes with their own registration logic.

7. A SECOND TAX FACT TABLE, OR RECOMPUTED TAX. invoice_taxes IS the accounting record. Deriving tax as amount_total - amount_untaxed is usually right and occasionally wrong with no way to tell which — Odoo rounds per line or per document by company setting, a line can carry several taxes, and a tax can affect the base of the next. Do not create legal_tax_lines; read invoice_taxes with move_state='posted', removed_at IS NULL, and * sign.

8. OVERWRITING ODOO'S RECORD WITH A MODELLED ONE. `taxes.classification` says what Odoo recorded and `tax_category_assignments.category` says what the owner declared. A V4 rule that writes a statutory conclusion into either column destroys the distinction both exist to preserve, and MASTER_V4 §(architecture) states it directly: modelled statutory liability must never overwrite posted Odoo tax amounts. Store modelled output in the new module's own tables, keyed to the fact it was computed from.

9. A PARALLEL TAX REPORT CATALOGUE OR NAVIGATION. Fourteen tax reports already exist in ReportCatalogue with bilingual methodology text, availability gates and drilldowns, behind Permissions::FINANCE_VIEW_TAX. V4 must make the Legal & Compliance Center the canonical destination for them with compatibility redirects, not re-author them. Likewise the tax metrics and the six tax dimensions in DimensionRegistry.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**A statutory / modelled tax calculation of any kind**

- *Searched for, not found* — Greps across backend/app for `calculate.?tax`, `compute.?tax`, `tax.?due`, `statutory`, `vat_rate`, `applyRate`, `rateFor(` returned three hits, all of them PROSE in docblocks saying the opposite (TaxMapper.php:63, KpiDefinitions.php:249, TaxPresentation.php:15). Greps for `jurisdiction|nexus|rule_pack|rulepack|effective_date` returned only docblock prose plus TaxCategory::WITHHOLDING as a vocabulary constant. `ls database/migrations | grep -iE 'legal|jurisd|rule|complian|oblig'` matched only an inventory replenishment rule and a product-brand rule. There is no app/Domain/Legal, no rules engine, no thresholds table, no authority model.
- *Proposal* — ANSWER TO THE CRITICAL QUESTION: there is NO statutory or modelled tax calculation today. All tax in this codebase is a mirror of recorded Odoo facts (invoice_taxes, taxes, tax_groups, fiscal_positions) plus the owner's non-binding declaration (company_tax_settings, tax_category_assignments) plus reports and findings over the two. V4 adds the first calculation engine. It must be a NEW module (app/Domain/Legal/... or similar) that reads the existing facts and returns Metric::estimated() values clearly separated from Metric::ok() recorded facts — never writing to `invoice_taxes`, `taxes.amount` or `taxes.classification`, and never extending TaxRate or TaxClassification to express a modelled rate.

**Effective-dated rates, thresholds and rule versions**

- *Searched for, not found* — `taxes.amount` is a single current value with no history table (checked 2026_12_14_100000_create_tax_tables.php and 2026_12_15_090000; no `tax_rate_versions`, no valid_from/valid_to anywhere). Greps for `effective_from|effective_to|valid_from|valid_until|superseded` in app/ and database/migrations found nothing in the tax area. The only dated money series in the schema is `currency_rates`.
- *Proposal* — Model rule versions in the new legal module, and imitate `currency_rates` + `RateCalendar` as the precedent for a dated series: one table of dated steps, one class that owns 'which version governs this date', and a derived transcript if SQL ever needs to join it. Do not add valid_from columns to `taxes` — that table is a field-for-field Odoo mirror and the mapper rewrites every row on every sync.

**A jurisdiction / authority registry and per-jurisdiction tax registration**

- *Searched for, not found* — The only jurisdiction evidence in the schema is `taxes.country_code`, `tax_groups.country_code`, `fiscal_positions.country_code`, `fiscal_positions.foreign_vat` and `companies.country_code`; and grepping app/ for `taxes.country_code` / `tax_groups.country_code` returned no reader at all outside the mappers. `company_tax_settings.company_id` is UNIQUE, so registration is one row per company with one registration_number.
- *Proposal* — Build the jurisdiction registry in the new legal module and link it to the existing evidence rather than replacing it: a registration record should carry a nullable reference to the `fiscal_positions` row whose `foreign_vat` evidences it, so TaxConsistency's REGISTRATION_NUMBER_UNKNOWN_TO_ODOO check extends naturally instead of being duplicated. Give the unread country_code columns a reader (a 'jurisdiction' dimension over FactSource::TAX_LINES) rather than mirroring the same facts a second time.

**A jurisdictional tax currency and a legally required conversion basis distinct from the management reporting currency**

- *Searched for, not found* — Searched CurrencyConverter, MoneySum, MetricContext usage and config/premier.php: the only currency concepts are `companies.currency_code` (the company's books), the per-request reporting currency (default config('premier.default_reporting_currency','KWD')), and `company_tax_settings.reporting_currency`, which is RETAINED DATA read by nothing (confirmed by TaxSettingFieldsAreReadTest and by grep). Conversion always chooses the step dated on-or-before the transaction date; there is no 'month-end rate', 'authority-published rate' or 'period-average' basis anywhere.
- *Proposal* — Add the conversion basis as an explicit, named parameter of the new legal calculation service and pass the chosen base currency into the EXISTING CurrencyConverter::convert($money, $to, $date, $companyId, $baseCurrency, $connectionId) — the $baseCurrency argument already exists for exactly this. If an authority-published rate series is required, add it as a new `source` value in `currency_rates` (the column exists and is always 'odoo' today) rather than a second rate table, and extend CurrencyConverter::lookup()'s preference order in place.

**A money value that can express a range, a band or a potential penalty rather than a single figure**

- *Searched for, not found* — Read backend/app/Domain/Analytics/Support/Metric.php in full: the value is Money|BigDecimal|int|null and the three states are ok / estimated / unavailable. No interval, range, low/high or confidence type exists in app/Domain/Money or app/Domain/Analytics/Support (directory listings confirm: Money.php, MoneySum.php, CurrencyPrecision.php, CurrencyConverter.php, RateCalendar.php, DatabaseConversion.php and the two exceptions — nothing else).
- *Proposal* — Extend the existing envelope, not the money type: either carry low/high as additional Money values in Metric::$meta with a documented key, or add a sibling factory on Metric (e.g. a range state) and a matching Unavailable/basis sentence. Do not create a second money value object to hold two numbers.

**Penalty and interest arithmetic (day-count, compounding, capped amounts)**

- *Searched for, not found* — Greps for `penalty|interest|compound|day_count|per_annum` in app/ found nothing in the money or tax areas. Money offers plus/minus/multipliedBy/dividedBy and nothing time-weighted.
- *Proposal* — Put the arithmetic in the new legal module, built out of Money's four operations and BigDecimal, and add that directory to tests/Architecture/FinancialEngineTest.php::ENGINE so the float ban covers it. Do not add interest helpers to Money — it is the value type, not a calculator.

**A home for a legal/compliance module in the declared architecture**

- *Searched for, not found* — ARCHITECTURE.md §2 lists seventeen modules; `Tax` declares dependencies ['Access'] only and `Money` declares none. tests/Architecture/ModuleBoundaryTest.php::BOUNDARIES mirrors that table and fails in BOTH directions — an undeclared import and a stale declared dependency. tests/Architecture/FinancialEngineTest.php::ENGINE lists the nine directories allowed to aggregate money; there is no legal entry.
- *Proposal* — Before the first line of V4 code: add the new module's row to ARCHITECTURE.md §2 and ModuleBoundaryTest::BOUNDARIES, add its directory to FinancialEngineTest::ENGINE, and — if V4 makes Domain/Tax use Money (it does not today; TaxConsistency returns a decimal string) — widen the `Tax` row to ['Access','Money'] in both places, in that order (code first, then the row).

**Odoo's rounding step as an arithmetic input**

- *Searched for, not found* — `currencies.rounding` (decimal(20,10), default 0.01) is written by backend/app/Domain/Sync/Mappers/CurrencyMapper.php:58 and cast in backend/app/Models/Currency.php:101, and a grep for `rounding` across app/Domain (excluding RoundingMode and 'grounding') found no reader that uses it to round anything. All rounding goes through CurrencyPrecision::for() -> decimal_places.
- *Proposal* — If a jurisdiction requires rounding to a unit other than 10^-decimals, read `currencies.rounding` inside the new legal module and round through BigDecimal there, documenting that Money::rounded() remains the platform's presentation rounding. Do not change Money::rounded() — every figure on the platform depends on it.

**A connection-aware multi-currency accumulator**

- *Searched for, not found* — Read MoneySum::add() in full: the signature is add(string $amount, string $currency, DateTimeInterface $onDate, ?int $companyId = null) and it calls $this->converter->convertRaw($amount, $currency, $this->reportingCurrency, $onDate, $companyId) with no sixth argument. CurrencyConverter::convertRaw() and ::convert() both accept ?int $connectionId.
- *Proposal* — Add an optional ?int $connectionId to MoneySum::add()/addMoney() and pass it through — a strictly additive change that cannot alter any existing caller's result, since the parameter defaults to null and connectionFor() already falls back exactly as today. Needed if V4 aggregates group-level liability across companies with no company_id on the row.

**Formatting an amount whose currency is not yet known**

- *Searched for, not found* — Read backend/app/Domain/Support/Figures.php lines 34-44 and backend/app/Domain/Money/CurrencyPrecision.php line 46. Figures::money() accepts ?string $currency but calls CurrencyPrecision::for($currency) BEFORE its own null check; for() takes a non-nullable string and both files declare(strict_types=1).
- *Proposal* — Fix Figures::money() in place — move the precision lookup below the null check, or default to config('premier.default_currency_decimals') when $currency is null — and add a case to the money formatting tests. V4 will format unknown-currency estimates routinely; patching around it in the legal module would be the parallel system this inventory exists to prevent. Note CashShortage.php:142 and :171 already reach the null branch.

## Company scope, permissions, isolation (Premier Dash V4 — Legal & Compliance Center reuse inventory)

### The one resolved business scope for a request or job — a request-scoped singleton that is the intersection of what the caller asked for and what they are granted. This is THE security boundary; V4 must consume it, never re-derive it.

**Where** — backend/app/Domain/Access/CompanyContext.php (final class, 437 lines). Registered as a scoped singleton at backend/app/Providers/OdooServiceProvider.php:33 — `$this->app->scoped(CompanyContext::class, fn () => new CompanyContext);`. Inject it by constructor (see CompanyController) or `app(CompanyContext::class)`.

**Entry point**

```
Every public method, verified against the file:
- `resolve(?User $user, ?array $requestedIds = null): self` — null/[] requested means "all companies I may see"; otherwise `array_intersect(allowed, requested)`. Sets `combined = count($requested) > 1`.
- `ids(): array` (list<int>) — the resolved SELECTION
- `isEmpty(): bool`, `isSingle(): bool`, `first(): ?int`, `user(): ?User`
- `allows(int $companyId): bool` — selection membership (analysis)
- `grantedIds(): array` — every company the user may reach, ignoring the selection (configuration)
- `isGranted(int $companyId): bool`
- `grantedCompanies(): Illuminate\Support\Collection<int, Company>` — ordered by `sequence`, then `id`
- `companies(): Collection<int, Company>` — selection, eager-loads `connection:id,name`, ordered by `sequence`
- `connectionIds(): array` — the odoo_connection_ids of the SELECTED companies, memoised per request, `[]` when the selection is empty
- `allowsConnection(int $connectionId): bool`
- `administeredConnectionIds(): array` — owner ⇒ every `odoo_connections.id`; otherwise connections of the raw `user_company_access` rows with NO is_selected/is_active filter
- `administersConnection(int $connectionId): bool` — true when `isUnscoped()`
- `nameableCompanyIds(): array` — owner/unscoped ⇒ every company id; else raw `companyAccess()->pluck('company_id')`
- `isCombined(): bool` — `count(ids()) > 1`
- `combinedWasRequested(): bool` — whether the CALLER asked for several, not whether they were granted several
- `resolveDefaultFor(?User $user, ?ScopeSelection $selection = null): self` — the §7 single-company default for background readers; cannot throw
- `cacheFingerprint(): string` — sha256(company ids | connection ids | user id), 16 chars
- `runUnscoped(callable $callback): mixed`, `isUnscoped(): bool`
private `allowedIdsFor(?User $user): array` is where `is_selected` / `is_active` are applied.
```

**V4 usage** — Every V4 read of a legal/compliance record is bounded by `ids()`. Every V4 ADMINISTRATIVE screen whose subject *is* a company (a registration, a licence, a policy attached to company B while the reader is on company A's dashboard) asks `isGranted()` / `grantedIds()` / `grantedCompanies()`, not `allows()`. Any V4 cache key composes `cacheFingerprint()`. A V4 screen that lists Odoo accounts asks `administersConnection()`.

> **Caveat.** Three traps, all read off the code. (1) `allowedIdsFor()` filters the OWNER branch on `is_active AND is_selected` but the staff branch on `is_selected` ONLY — the asymmetry is deliberate and documented at CompanyContext.php:275-291; a staff member keeps an archived company. (2) `grantedIds()` re-queries on every call (no memoisation) while `connectionIds()` is memoised — do not call `grantedIds()` in a loop. (3) `runUnscoped()` has ZERO callers anywhere in the repo (`grep -rn runUnscoped . | grep -v vendor` returns only the definition), so `isUnscoped()` is always false in production and the unscoped branch of both global scopes is unreachable. Do not plan V4 around it. `resolveDefaultFor()` likewise has no application caller — only tests/Feature/Access/BackgroundScopeDefaultTest.php.

### Deciding WHICH companies a request that named none is about, and refusing a combination the reader may not ask for (V3 §7 and §8). Also the persistence of the reader's chosen company.

**Where** — backend/app/Domain/Access/ScopeSelection.php (final class, 207 lines)

**Entry point**

```
- `const PREFERENCE_KEY = 'scope.companies'`
- `const ALL = 'all'`
- `resolve(?User $user, ?array $requested, bool $wantsAll = false): ?array` — returns null to mean "every company this user may see"; `@throws CombinedScopeNotPermitted`
- `remember(User $user, array $companyIds): void` — upserts `user_preferences` row (`user_id`, `key='scope.companies'`, `value = ['company_ids' => [...]]`)
- `forget(User $user): void`
private: `remembered(User $user): array`, `allowedIdsFor(User $user): array` (owner and staff branches BOTH filter `is_active AND is_selected`), `mayCombine(User $user): bool` → `$user->hasPermission(Permissions::REPORTS_VIEW_COMBINED)`, `requireCombined(User $user): void`
```

**V4 usage** — V4 never calls `remember()` — `PUT /api/v1/companies/selection` is the only writer (see CompanySelectionController). V4 background jobs that mean "whatever this person is looking at" call `$companies->resolve($user, $selection->resolve($user, null))`, exactly as RunReportExport and the four notification detectors do.

> **Caveat.** Note the divergence from CompanyContext: `ScopeSelection::allowedIdsFor()` applies `is_active` to BOTH branches; `CompanyContext::allowedIdsFor()` applies it to the owner branch only. The two lists can therefore differ for a staff member holding an archived-but-selected company. `remembered()` falls back to `[$allowed[0]]` (ONE company) whenever the stored list is partly unauthorised or the combine permission has been revoked — never to the still-allowed subset.

### Making a model company-scoped: the global Eloquent scope that fails closed, and the two-predicate handling of rows Odoo shares between the companies of one database.

**Where** — Trait: backend/app/Models/Concerns/CompanyScoped.php. Scope: backend/app/Models/Scopes/CompanyScope.php (final class implements Illuminate\Database\Eloquent\Scope).

**Entry point**

```
On the model: `use App\Models\Concerns\CompanyScoped;` — `bootCompanyScoped()` calls `static::addGlobalScope(new CompanyScope)`.
Overridable: `public function companyColumnIsNullable(): bool` (defaults to false).
Escape hatch (local scope): `public function scopeWithoutCompanyScope(Builder $query): Builder` → used as `Model::query()->withoutCompanyScope()`.
SQL emitted by `CompanyScope::apply(Builder $builder, Model $model): void`, filtering on the column `{$model->getTable()}.company_id`:
- `isUnscoped()` ⇒ no predicate
- `ids() === []` ⇒ `whereRaw('1 = 0')`
- not nullable ⇒ `whereIn("{table}.company_id", $ids)`
- nullable ⇒ `(company_id IN (:ids) OR (company_id IS NULL AND {table}.odoo_connection_id IN (:connectionIds)))`
```

**V4 usage** — Any V4 table that belongs to exactly one company gets a non-nullable `company_id` FK and `use CompanyScoped;` on the model — then every V4 query, export, AI tool and notification is bounded with no per-query code. 28 models already do this (grep `use CompanyScoped`): AccountingAccount, AccountingEntry, AccountingEntryLine, AccountingReconciliation, Budget, BudgetPlan, ExpenseAccountCategory, FiscalPosition, InventoryBalance, InventoryLocation, InventoryLot, InventoryMovement, Invoice, InvoiceItem, InvoiceTax, Journal, Partner, Payment, Product, PurchaseOrder, PurchaseOrderItem, RevenueAccountCategory, SalesOrder, SalesOrderItem, Shipment, Tax, TaxGroup, Warehouse.

> **Caveat.** HARD TRAP: if a V4 model overrides `companyColumnIsNullable()` to true and its table has NO `odoo_connection_id` column, the generated SQL references a non-existent column and the query is a database error, not a closed door. The docblock at CompanyScope.php:56-60 claims the empty-connection branch protects against this, but `connectionIds()` is non-empty whenever `ids()` is non-empty (`companies.odoo_connection_id` is NOT NULL), so the fallback is unreachable. The five models that set it true — Partner, Product, InventoryLocation, InventoryLot, InventoryBalance — all carry `odoo_connection_id`. No test enforces the pairing. Second caveat: `CompanyScoped`'s docblock is itself load-bearing and is asserted by tests/Architecture/HttpCompanyScopeTest.php::the_traits_docblock_does_not_claim_the_http_layer_never_opts_out.

### Scoping a mirrored reference table that has NO company_id column at all — the Odoo account is the whole of its scope.

**Where** — Trait: backend/app/Models/Concerns/ConnectionScoped.php. Scope: backend/app/Models/Scopes/ConnectionScope.php. Sole user today: backend/app/Models/ProductCategory.php:22.

**Entry point**

```
`use App\Models\Concerns\ConnectionScoped;` → `bootConnectionScoped()` adds `new ConnectionScope`.
`scopeWithoutConnectionScope(Builder $query): Builder`.
`ConnectionScope::apply()` emits: `isUnscoped()` ⇒ nothing; `connectionIds() === []` ⇒ `whereRaw('1 = 0')`; else `whereIn("{table}.odoo_connection_id", $connectionIds)`.
```

**V4 usage** — If V4 mirrors anything Odoo keeps once per database (a chart of accounts node, a document type, a jurisdiction list), this is the trait — not a hand-written `whereIn`.

> **Caveat.** The trait docblock claims "the HTTP layer does not" opt out. Two application call sites do opt out, both in the Domain layer and both reached from HTTP requests: backend/app/Domain/Budgeting/BudgetScope.php:243 and backend/app/Domain/Budgeting/BudgetSubject.php:267. Both re-derive the connection from the company list explicitly, so they are safe — but nothing enforces that the next one will be (see gaps).

### Keeping rows Odoo no longer has out of every figure by default.

**Where** — backend/app/Models/Concerns/MirrorsOdoo.php + backend/app/Models/Scopes/PresentInOdooScope.php

**Entry point**

```
`use App\Models\Concerns\MirrorsOdoo;` adds `PresentInOdooScope` (`whereNull("{table}.removed_at")`). Local scopes: `scopeWithRemoved(Builder): Builder`, `scopeOnlyRemoved(Builder): Builder`.
```

**V4 usage** — Only if a V4 table mirrors an Odoo record. Purely local V4 tables (a policy, an approval, an owner's declaration) must NOT use it — the three columns `odoo_connection_id`, `odoo_id`, `synced_at` are the structural statement that a row is Odoo's, and CashFlowAssumption / ReorderDecision deliberately carry none of them.

> **Caveat.** tests/Architecture/SchemaIndexTest.php::every_removed_at_index_is_partial fails any plain btree on a new `removed_at` column — a partial `WHERE (removed_at IS NOT NULL)` index or no index at all.

### The complete permission catalogue, in code rather than the database, with the exact key format and the refinement rule.

**Where** — backend/app/Domain/Access/Permissions.php (final class, 421 lines). Verified counts off the file: 44 `public const` keys, 44 catalogue entries, 11 marked sensitive, 11 groups (dashboard, sales, finance, inventory, products, purchases, reports, targets, notifications, admin, ai), 6 refinements.

**Entry point**

```
Key format: `<group>.<verb_object>`, lowercase snake_case after the dot, e.g. `finance.view_bank_balances`, `reports.view_combined`, `inventory.decide_reorder`. Column is `permissions.key` varchar(64) unique.
- `Permissions::catalogue(): array<string, array{0:string group, 1:string name_en, 2:string name_ar, 3:bool sensitive, 4:string description_en, 5:string description_ar}>`
- `Permissions::all(): list<string>`
- `Permissions::sensitive(): list<string>`
- `Permissions::groups(): list<string>` — read off field 0 in catalogue order
- `Permissions::refinements(): array<string,string>` — narrowed key ⇒ parent key
- `Permissions::refines(string $key): ?string`
The six refinements: `ai.use_attachments`→`ai.use`, `ai.use_voice`→`ai.use`, `sales.view_subscriptions`→`sales.view`, `dashboard.view_forecasts`→`dashboard.view`, `finance.view_simulations`→`finance.view`, `finance.view_tax`→`finance.view`.
```

**V4 usage** — V4's keys go here as constants plus catalogue entries with BOTH English and Arabic name and description (the permission centre renders Arabic by default). If a V4 key narrows an existing one — e.g. a tax/compliance read inside `finance.view` — declare it in `refinements()` so `hasPermission()` enforces the parent in one place instead of V4 stacking two middlewares everywhere.

> **Caveat.** Declaring a constant is NOT a deployment. Production runs `php artisan migrate --force` and no seeder, so a new key reaches the `permissions` table only via an insert-only migration — see the next entry.

### Getting a newly declared permission into a live database, and syncing role grants.

**Where** — Migration: backend/database/migrations/2026_12_18_040000_bring_the_permission_catalogue_into_a_deployed_database.php. Seeder: backend/database/seeders/RolePermissionSeeder.php. Tables created by backend/database/migrations/2026_01_01_000100_create_access_tables.php.

**Entry point**

```
Migration pattern to copy: read `DB::table('permissions')->pluck('key')`, `max('sort_order')`, then INSERT ONLY the keys the table does not have, `sort_order` continuing at +10; `down()` does nothing deliberately (deleting a permission row cascades to `permission_role` and revokes grants).
Seeder pattern: `Permission::updateOrCreate(['key' => $key], [...])`, then per role `DB::table('permission_role')->where('role_id', ...)->delete()` and re-insert; a role whose grant list is `'*'` (owner) gets NO rows.
Tables: `roles(key varchar48 unique, name, name_ar, description, is_system, sort_order)`, `permissions(key varchar64 unique, group varchar48, name, name_ar, description, is_sensitive, sort_order)`, `permission_role(role_id, permission_id, unique)`, `permission_user(user_id, permission_id, granted bool, unique)`.
```

**V4 usage** — V4 ships one insert-only migration for its new keys, modelled on 2026_12_18_040000, AND updates RolePermissionSeeder implicitly (it reads the catalogue). tests/Feature/Access/PermissionCatalogueTest.php runs migrations with NO seeder and holds the migrated table to the catalogue in both directions — it will fail until V4's migration exists.

> **Caveat.** A key present in code and absent from the table is usable by the owner (`hasPermission()` short-circuits on `is_owner`) and grantable to nobody — a silent half-deployment that has already shipped once (`inventory.decide_reorder`).

### Asking whether a reader holds a permission, and the difference between the grant as stored and the grant as answered.

**Where** — backend/app/Models/User.php:93-182

**Entry point**

```
- `permissionKeys(): list<string>` — role grant then per-user overrides, UNFILTERED. Owner ⇒ `Permission::query()->pluck('key')->all()`. Wrapped in `once()`.
- `grantedPermissionKeys(): list<string>` — `permissionKeys()` with every refinement whose parent is absent filtered out. THIS is the set every gate must read.
- `hasPermission(string $key): bool` — `(bool) $this->is_owner || in_array($key, $this->grantedPermissionKeys(), true)`
- `hasAnyPermission(string ...$keys): bool`
- `canAccessCompany(int $companyId): bool` — owner ⇒ company exists and `is_active`; else a `user_company_access` row exists
Relations: `role()` BelongsTo Role; `companyAccess()` HasMany UserCompanyAccess; `companies()` BelongsToMany Company through `user_company_access`; `permissionOverrides()` BelongsToMany Permission through `permission_user` `->withPivot('granted')`.
```

**V4 usage** — Every V4 gate — route middleware, in-process service, report definition, AI tool, notification detector — calls `hasPermission()`. Only administration screens and cache keys may read `permissionKeys()`.

> **Caveat.** A gate that reads `permissionKeys()` steps around the refinement rule; that exact bug shipped in `ReportDefinition::permits()` and opened seven report definitions to a reader holding `finance.view_tax` without `finance.view`. `once()` memoises per request, so a mid-request grant change is not seen.

### Route-level permission gate, with the declaration-order rule that makes it actually apply.

**Where** — backend/app/Http/Middleware/EnsurePermission.php, aliased `permission` at backend/bootstrap/app.php:38

**Entry point**

```
`->middleware('permission:finance.view_tax')`, or `'permission:key_a|key_b'` when any ONE is enough (it `explode('|')`s and returns on the first `hasPermission()` hit). 401 when unauthenticated, 403 `'You do not have permission to view this.'` otherwise.
ORDER RULE: `Route::prefix('x')->middleware('permission:k')->group(fn () => ...)` — the middleware must be declared BEFORE `group()`. `Route::prefix('x')->group(...)->middleware('permission:k')` silently discards the gate. See the admin block at backend/routes/api.php:1018-1020 for the correct shape; tests/Feature/Access/RouteGroupPermissionTest.php knocks on eleven doors as a reader with no permissions.
```

**V4 usage** — V4 routes stack the module key and, where a figure is finer, the refinement key: `->middleware(['permission:<module>.view', 'permission:<module>.view_x'])`. Sensitive acts add the `reauth` alias.

> **Caveat.** A route gate is not the whole story — the endpoint must re-check per figure where the payload is assembled, which is what makes a forgotten middleware line non-fatal.

### Resolving the scope once per request, ahead of route model binding.

**Where** — backend/app/Http/Middleware/ResolveCompanyContext.php; wiring at backend/bootstrap/app.php:69-82

**Entry point**

```
`handle(Request $request, Closure $next): Response`. Reads `companies` from query string OR JSON body: `'all'` (case-insensitive, trimmed) ⇒ `$wantsAll = true`; otherwise an array or a comma-separated string parsed to positive ints. Then `$selected = $this->selection->resolve($user, $requested, $wantsAll);` and `$this->context->resolve($user, $selected);`. Stores NOTHING.
Registration (both are required): `$middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveCompanyContext::class)` AND `$middleware->api(append: [ApiContract, SetRequestLocale, EnsureAccountActive, ResolveCompanyContext, RequirePasswordChange])`. The authenticated group is `Route::middleware(['auth:sanctum', 'throttle:api'])` at routes/api.php:93.
```

**V4 usage** — V4 gets this for free on every `/api/v1/*` route. A V4 detail route `/legal/{record}` bound through a `CompanyScoped` model therefore 404s (not 403s) outside the scope, which is the documented answer.

> **Caveat.** The priority-list entry is load-bearing: appended to the group alone, the middleware ran AFTER `SubstituteBindings` and every detail endpoint 404'd for everyone but the owner. V4 must not re-order it.

### Refusing a combined-company request with a client-actionable code.

**Where** — backend/app/Domain/Access/CombinedScopeNotPermitted.php; mapped at backend/bootstrap/app.php:127

**Entry point**

```
`final class CombinedScopeNotPermitted extends Symfony\Component\HttpKernel\Exception\HttpException` — `new CombinedScopeNotPermitted` ⇒ 403 with message 'Combining companies into one figure requires the "View combined reports" permission.'. Rendered as `{"error": "combined_scope_forbidden", "message": ...}` with its own code so the dashboard falls back to one company instead of showing an error page.
```

**V4 usage** — V4 endpoints that publish a single total across companies catch nothing — the middleware throws before the controller. A V4 queued job must catch it, as RunReportExport does.

> **Caveat.** Thrown deliberately BEFORE `CompanyContext::resolve()`, so the refusal is about what was asked for rather than what survived the intersection.

### Carrying the scope, period, currency and reader into an in-process computation, with intersection-only narrowing.

**Where** — backend/app/Domain/Analytics/Kpi/MetricContext.php (final, private constructor)

**Entry point**

```
- `static from(CompanyContext $companies, DateRange $range, ?string $reportingCurrency = null, bool $includeTax = false): self`
- readonly props: `array $companyIds`, `DateRange $range`, `string $reportingCurrency`, `?User $user`, `bool $includeTax`
- `withRange(DateRange $range): self`, `withCompanies(array $companyIds): self` (INTERSECTION only — an id not already in scope is dropped), `withCurrency(string $currency): self`, `previousPeriod(): self`
- `hasCompanies(): bool`
- `can(string $permission): bool` → `$this->user?->hasPermission($permission) ?? false`
- `fingerprint(string ...$extra): string`
```

**V4 usage** — V4 services take a `MetricContext` rather than raw company ids, so a stored V4 definition can narrow but never widen. The `can()` method is how a V4 engine withholds one component of a composite answer by name.

> **Caveat.** `withCompanies([])` returns the CURRENT scope unchanged, not an empty one — passing an empty list is "no narrowing", not "no companies".

### Re-authorising stored content against the reader's CURRENT company, connection and permission state — V3 §42.

**Where** — backend/app/Domain/Ai/Chat/ReadScope.php (final readonly class). Row-side accessors at backend/app/Models/AiMessage.php:96-142.

**Entry point**

```
- `static for(User $reader, CompanyContext $companies): self`
- `permits(AiMessage $message): bool`
- `refusedFor(AiMessage $message): ?string` — returns `ReadScope::COMPANY` | `CONNECTION` | `PERMISSION` | null, checked widest-first
- `holds(string $permission): bool`
Row side: `AiMessage::companyIds(): list<int>`, `connectionIds(): ?list<int>` (null = predates the column, [] = touched no mirror), `requiredPermissions(): list<string>`, `stillReadableBy(array $allowed): bool`.
```

**V4 usage** — THE pattern for any V4 record that is written under one authorisation and read later — a saved compliance assessment, a generated filing, an approval record. Store `company_ids`, `connection_ids` and `required_permissions` on the row at write time and re-check all three on read. The withholding message is deliberately identical whatever the reason, because distinguishing "you lost the company" from "you lost the permission" is itself a disclosure.

> **Caveat.** `ReadScope::for()` is built from the resolved SELECTION, not the grant — a reader who switches to one company cannot read the other company's stored turns, by design.

### The audit trail, with redaction and a security-log mirror.

**Where** — backend/app/Domain/Access/AuditLogger.php; table `audit_logs` created at backend/database/migrations/2026_01_01_000900_create_ops_tables.php:157

**Entry point**

```
`__construct(private readonly ?Request $request = null)`
- `log(string $action, ?Model $subject = null, array $changes = [], array $context = [], ?User $actor = null, ?int $companyId = null): AuditLog`
- `logChange(string $action, Model $subject, array $before, ?User $actor = null): AuditLog`
Writes `user_id`, `actor_type` (user|scheduler|system), `actor_label` = `$actor?->signInLabel()`, `action`, `subject_type` = `$subject::class`, `subject_id`, `company_id`, `ip`, `user_agent` (512 chars), `changes` and `context` both through `App\Domain\Support\Redactor::array()`. Actions in the private `SECURITY_ACTIONS` list are also mirrored to `Log::channel('security')`.
Action naming: `<area>.<thing>_<pastverb>`, e.g. `admin.company_access_changed`, `admin.permissions_changed`, `odoo.key_installed`, `export.downloaded`.
```

**V4 usage** — Every V4 act that records a decision or changes who can see what calls `log()` with a `company_id`. If a V4 action is security-relevant (granting a compliance authority, exporting a filing), add the string to `SECURITY_ACTIONS` so it reaches the security channel — V4 must not build a second audit table.

> **Caveat.** `audit_logs.company_id` is nullable and `AuditLog` carries NO global scope, so reading the trail is gated by `admin.view_audit_log` rather than by company scope.

### Preventing privilege escalation when one person hands an authority to another.

**Where** — backend/app/Domain/Access/Escalation.php (final class, all static)

**Entry point**

```
- `static beyond(User $actor, array $wanted): ?string` — the first key in `$wanted` the actor does not hold (reads `grantedPermissionKeys()`), or null. Owner ⇒ null.
- `static beyondRole(User $actor, Role $role): ?string` — returns `'owner'` for the owner role.
- `static isOwnAuthority(User $actor, ?User $subject = null, ?Role $role = null): bool`
```

**V4 usage** — If V4 adds any screen that grants a compliance authority to another person, it calls these three before writing — they already read the filtered grant set.

### The §28 effective-permission preview with provenance, which must agree with the gates.

**Where** — backend/app/Domain/Access/EffectivePermissions.php (final class, 306 lines)

**Entry point**

```
`static for(User $user): list<array<string,mixed>>` — one row per catalogue permission with `from_role`, `override` (granted|revoked|absent), `effective` (read from `grantedPermissionKeys()`, NOT recomputed), `conflict`, `inert`. Constants `FROM_OWNER`, `FROM_ROLE`, `FROM_OVERRIDE`, `FROM_NOWHERE`.
```

**V4 usage** — V4's new keys appear here automatically because it iterates `Permissions::catalogue()`. V4 must not build a second preview.

> **Caveat.** `effective` is deliberately read from `grantedPermissionKeys()` rather than recomputed from the three stored inputs — a divergence between the two is a bug in this class.

### Gating a GROUPING or FILTER rather than a figure — the pattern for "this cut discloses more than the number does".

**Where** — backend/app/Domain/Access/DimensionPermissions.php (final class; private `const MAP` lists all 40 registry dimensions, private `const WITHHELD_FROM_REPORTS = ['counterparty']`)

**Entry point**

```
- `static map(): array<string, string|null>`
- `static for(string $dimension): ?string`
- `static gated(): list<string>`
- `static classified(string $dimension): bool`
- `static permitted(string $dimension, User $user): bool`
- `static withheldFromReports(string $dimension): bool`, `static withholdable(): list<string>`
```

**V4 usage** — If V4 exposes legal/compliance records through the Data Explorer or the Reports Centre, every new dimension MUST get a row in `MAP` — `null` means "deliberately open" and is a decision someone made. tests/Feature/.../DimensionPermissionTest asserts the registry and this map match in both directions, so an unclassified V4 dimension fails CI.

> **Caveat.** Two different questions: `permitted()` answers "may this reader ASK for this cut" (403 everywhere); `withheldFromReports()` answers "what becomes of a report that DECLARES it" — the default for a new gated dimension is absence from that list, i.e. refusal.

### System roles and their grant lists.

**Where** — backend/app/Domain/Access/Roles.php (final class)

**Entry point**

```
Constants `OWNER='owner'`, `MANAGER='manager'`, `ACCOUNTANT='accountant'`, `SALES_VIEWER='sales_viewer'`, `INVENTORY_VIEWER='inventory_viewer'`.
`static catalogue(): array<string, array{name, name_ar, description, sort: int, permissions: list<string>|'*'}>` — owner's list is the literal string `'*'`.
```

**V4 usage** — V4 decides, per new key, whether it NARROWS something a role already reached (⇒ grant it back to every role holding the parent, or the narrowing is a silent removal) or OPENS something new (⇒ grant it to nobody but the owner, as `finance.plan_cash` and `inventory.decide_reorder` do). A compliance *approval* authority is the second kind.

> **Caveat.** Owner holds everything by construction; the seeder writes zero `permission_role` rows for it.

### Representing a record's provenance — which company holds it and which Odoo account it came out of — without leaking the existence of accounts the reader holds nothing in.

**Where** — backend/app/Http/Resources/RecordSourceResource.php (final class, static) and backend/app/Http/Resources/CompanySummaryResource.php

**Entry point**

```
- `static forRecord(CompanyContext $context, ?int $companyId, ?int $connectionId): array<string,mixed>`
- `static forIdentity(CompanyContext $context, array $companyIds, ?int $connectionId = null): array`
- `static sellingCompanies(CompanyContext $context, array $companyIds): list<array>`
Constants `NOT_PERMITTED = 'not_permitted'`, `NOT_RESOLVED = 'not_resolved'`.
Payload shape: `['companies' => [...CompanySummaryResource...], 'connection' => ['id'=>int,'name'=>string]|null, 'connection_unavailable_reason' => 'not_permitted'|'not_resolved'|null, 'connection_matches_company' => bool]`.
`CompanySummaryResource` emits `id, name (display_name_override ?: name), odoo_name, currency_code, accent_color, is_active, odoo_connection: {id, name}` and never `base_url`.
```

**V4 usage** — Every V4 record detail payload uses `forRecord()` so the screen can say which company and which Odoo account a compliance record belongs to. Do NOT invent a V4 source block.

> **Caveat.** The connection NAME is served only when the record's `odoo_connection_id` is inside the reader's grant — an Odoo account's name is itself information about the business. `connection_unavailable_reason` deliberately distinguishes "not named" from "no account". `Model::preventLazyLoading` is ON, so any V4 collection mapped through `CompanySummaryResource` must eager-load `connection:id,name`.

### The named, reasoned allowlist of HTTP-layer company-scope opt-outs — the mechanism V4 must register with if it ever drops the scope.

**Where** — backend/tests/Architecture/HttpCompanyScopeTest.php (private `const ALLOWED`, 7 entries)

**Entry point**

```
Add an entry keyed `relative/path.php::method` under `app/Http`, with `['kind' => 'rechecks'|'narrowed', 'why' => '...']`. `rechecks` means the method reaches a record by id and then asks `isGranted(` or `grantedCompanies(` IN THE SAME METHOD — the test greps the method body for those two strings. `narrowed` means the query is already bounded by `CompanyContext::ids()` or by a route-authorised connection, and the reason lives in the allowlist. The detector greps `app/Http` for `withoutCompanyScope` or `withoutGlobalScopes`; the test fails on BOTH an undeclared site and a stale entry.
```

**V4 usage** — A V4 configuration controller whose subject is a company it holds but is not currently selected (the `TaxController::assignCategory` shape) must drop the scope, re-check `isGranted()`, and add its line here.

> **Caveat.** The detector covers ONLY `app/Http` and only those two strings. A V4 Domain class calling `withoutGlobalScope(CompanyScope::class)` or `withoutConnectionScope()` is invisible to it — 50+ Domain sites already do (grep `withoutGlobalScope` under app/Domain).

### Requiring a fresh password confirmation before an act that changes who can see what.

**Where** — backend/app/Http/Middleware/EnsureRecentAuthentication.php (alias `reauth`, bootstrap/app.php:39), backend/app/Domain/Access/Reauthentication.php, backend/app/Domain/Access/CredentialCheck.php, backend/app/Http/Middleware/EnsureTwoFactorConfirmed.php (alias `two_factor`), backend/app/Domain/Access/TwoFactorPolicy.php

**Entry point**

```
Route usage: `Route::middleware('reauth')->group(...)` nested INSIDE the permission group — on the acts, not the lists. Refusal is 403 `{"error":"reauth_required","message":...,"window_minutes":N,"confirm_url":"/api/v1/auth/reauthenticate"}` (deliberately not 401).
`Reauthentication::windowMinutes(): int`, `required(): bool`, `tokenOf(?User): ?PersonalAccessToken`, `confirmedAt(?PersonalAccessToken): ?CarbonImmutable`, `confirmedUntil(...)`, `isFresh(?PersonalAccessToken): bool`, `stamp(PersonalAccessToken, ?CarbonImmutable = null): CarbonImmutable` — all static.
`CredentialCheck::verify(...)`, `assertNotLocked(User $user, string $purpose): void`.
`TwoFactorPolicy::KEY = 'security.two_factor_required_for_admin'`, `requiredForAdministration(): bool`, `setRequiredForAdministration(bool, ?int $userId = null): void`.
```

**V4 usage** — A V4 act that changes a compliance authority or exports a statutory filing goes behind `reauth`; the V4 LIST beside it does not.

> **Caveat.** `two_factor` only enforces where the installation has asked for one; it ships off.

### Scoping a purely LOCAL entity that has no Odoo connection — the working reference implementation.

**Where** — backend/app/Domain/Intelligence/CashFlow/PlanningAssumptionLog.php + backend/app/Models/CashFlowAssumption.php + migration backend/database/migrations/2026_12_18_030000_record_a_cash_plan_somebody_entered_themselves.php

**Entry point**

```
Every method takes the caller's `MetricContext` and refuses a company not in it:
- `record(MetricContext $context, int $companyId, string $direction, string $label, string $amount, string $currency, CarbonImmutable $expectedOn, User $by, ?string $note = null): ?PlanningAssumption` — opens with `if (! in_array($companyId, $context->companyIds, true)) { return null; }`
- `decide(MetricContext $context, int $id, string $status, User $by): ?PlanningAssumption` — `->whereIn('company_id', $context->companyIds)->whereKey($id)`
- `all(MetricContext $context, array $statuses = []): list<PlanningAssumption>`
- `one(int $id, MetricContext $context): ?PlanningAssumption`
Table: `company_id` FK cascade, no `odoo_connection_id`/`odoo_id`/`synced_at`, status string (not a Postgres enum, so a new value needs no non-transactional migration), immutable money with only `status` mutable, nullable `created_by`/`decided_by` `->nullOnDelete()`, index `['company_id','status','expected_on']`.
```

**V4 usage** — This is the closest existing shape to a V4 compliance record: local, company-owned, entered by a person, approved by a person, append-only, never written to Odoo. Copy the structure — including "a request body naming a company id is a request, not an authority".

> **Caveat.** `CashFlowAssumption` is a PLAIN Model with no `CompanyScoped` trait, so isolation depends entirely on every caller remembering `whereIn('company_id', $context->companyIds)`. `BudgetPlan`/`Budget` are the better precedent — equally local, equally connection-free, but `use CompanyScoped;` so the boundary is structural (see backend/app/Models/BudgetPlan.php:20-23, which argues exactly this). V4 should follow BudgetPlan, not CashFlowAssumption.

### Restoring the company scope inside a queued job or scheduled command, where the worker has none.

**Where** — backend/app/Jobs/RunReportExport.php:61-125 and backend/app/Console/Commands/DeliverScheduledReports.php:53

**Entry point**

```
`public function handle(ReportRunner $runner, CompanyContext $companies, ScopeSelection $selection): void` then:
```
$stored = /* the company ids the queueing request recorded on the row */;
try { $companies->resolve($export->user, $selection->resolve($export->user, $stored)); }
catch (CombinedScopeNotPermitted) { /* fail the job with a reason */ }
if ($companies->isEmpty()) { /* fail the job with a reason */ }
```
```

**V4 usage** — Any V4 background work — a scheduled compliance check, a filing generator, a renewal reminder — MUST do this. A worker's `CompanyContext` is fresh and empty (`$this->app->scoped(...)` + `forgetScopedInstances()` per job), so `ids()` is `[]`, `CompanyScope` applies `1 = 0`, and the output comes out entirely withheld with nothing saying why.

> **Caveat.** Resolve through BOTH steps rather than assigning the stored list, so a company revoked between queueing and running drops out and a revoked combine permission refuses outright. Covered by tests/Feature/Access/QueuedScopeTest.php and PushScopeTest.php.

### Deriving the background/default single-company scope, as the notification detectors do it.

**Where** — backend/app/Domain/Notifications/Detectors/BudgetDetector.php:92, DailySummaryDetector.php:78, TargetDetector.php:81, ExecutiveBriefDetector.php:109

**Entry point**

```
`app(CompanyContext::class)->resolve($user, app(ScopeSelection::class)->resolve($user, null))` — the same composition `CompanyContext::resolveDefaultFor()` wraps.
```

**V4 usage** — A V4 detector or digest that means "whatever this person is looking at" uses `resolveDefaultFor($user)` (the named version) rather than hand-rolling a fifth copy.

> **Caveat.** `resolve($user)` with no ids means "every company this user may see, combined" and consults `reports.view_combined` not at all — that was the defect `resolveDefaultFor()` was written for. V4 must never call `resolve($user)` bare in a background path.

### Registering a record kind in the global search, gated per group.

**Where** — backend/app/Domain/Business/GlobalSearch.php (definitions registry at :108-230, permission check at :59). Route: backend/routes/api.php:155-166, `throttle:search`, no permission middleware.

**Entry point**

```
Each definition is `['permission' => Permissions::X, 'route' => ..., 'recency' => ..., 'order' => ..., 'query' => callable(string): Builder, 'present' => callable(mixed): list<array>]`; the loop skips a group with `if (! $user->hasPermission($definition['permission'])) { continue; }` — a group the reader does not hold is NOT SEARCHED rather than searched and filtered.
```

**V4 usage** — V4 adds its searchable records as definitions here with their own permission key. tests/Architecture/SearchIndexCoverageTest.php holds the registry.

> **Caveat.** The `query` callables rely on the models' own `CompanyScoped` global scope for isolation — a V4 record kind that is not company-scoped would leak through search.

### AI tool authorisation context — server-built, never model-supplied.

**Where** — backend/app/Domain/Ai/Tools/ToolContext.php (final class)

**Entry point**

```
`__construct(public readonly User $user, public readonly CompanyContext $companies, public readonly string $locale = 'en', public readonly ?string $currency = null)`; `isArabic(): bool`; `companyIds(): array` → `$this->companies->ids()`.
```

**V4 usage** — If V4 exposes compliance facts to the assistant, the tool declares the V4 permission from `AiTool::permission()` and takes this context. `ToolRegistry` asks `hasPermission()` three times — `definitions()`, `ceiling()`, `invoke()` — so a V4 tool inherits re-authorisation per call for free.

> **Caveat.** Nothing the model says may reach this object — including a company id or user id it invents.

### The migration columns that carry scope, table by table (the authoritative inventory, read out of database/migrations).

**Where** — backend/database/migrations/ — 80 files

**Entry point**

```
Level 2 (Odoo account), `odoo_connection_id` FK cascade: odoo_capabilities, companies, currency_rates, partners, product_categories, products, sales_orders, sales_order_items, journals, accounting_accounts, invoices, invoice_items, payments, accounting_entries, accounting_entry_lines, accounting_reconciliations, warehouses, inventory_locations, inventory_lots, inventory_balances, shipments, inventory_movements, purchase_orders, purchase_order_items, sync_jobs, sync_checkpoints, sync_errors, product_company_costs, tax_groups, taxes, fiscal_positions, invoice_taxes, units_of_measure, sync_runs, sync_completeness_checks, odoo_host_approvals, subscription_plans, subscription_observations, subscription_observation_runs, reconciliation_runs, reconciliation_checks, dashboards.
Level 4 (company), NON-NULLABLE `company_id`: user_company_access, companies' dependants — sales_orders, sales_order_items, journals, accounting_accounts, invoices, invoice_items, payments, accounting_entries, accounting_entry_lines, accounting_reconciliations, warehouses, shipments, inventory_movements, purchase_orders, purchase_order_items, product_company_costs, tax_groups, taxes, fiscal_positions, invoice_taxes, company_tax_settings, tax_category_assignments, company_business_activities, expense_account_categories, revenue_account_categories, reorder_decisions, cash_flow_assumptions, budget_plans, budgets, subscription_observations, reconciliation_checks, ai_message_sources.
NULLABLE `company_id` (shared rows, or "every company" rules): currency_rates, partners, products, inventory_locations, inventory_lots, inventory_balances, inventory_thresholds, sales_targets, notification_rules, notifications, sync_jobs, sync_checkpoints, audit_logs, sync_completeness_checks, dashboards.
JSON `company_ids` (a row that spans a scope): ai_conversations, ai_messages (+ `connection_ids`, `required_permissions`, `classification`), ai_attachments, ai_conversations.title_company_ids, insight_decisions, ai_benchmark_runs.
Level 5 (record identity): `(odoo_connection_id, odoo_id)` composite unique on every mirror table.
…
```

**V4 usage** — A V4 table gets `$table->foreignId('company_id')->constrained()->cascadeOnDelete();` (non-nullable) plus `$table->index(['company_id', <the column V4 reads by>])`. It gets `odoo_connection_id` ONLY if it mirrors Odoo. A V4 row that legitimately spans a scope stores `company_ids` jsonb AND `connection_ids` jsonb AND `required_permissions`, as `ai_messages` does.

> **Caveat.** Deleting an `odoo_connections` row would cascade through `companies` and take the mirror, the owner's targets/thresholds/rules and per-company staff access with it. A `deleting` listener registered in OdooServiceProvider::boot() refuses while the connection still holds anything (see the OdooConnection docblock at backend/app/Models/OdooConnection.php:21-30). A V4 table hanging off `odoo_connection_id` with `cascadeOnDelete` extends that blast radius.

### The connection identity itself — what an "Odoo account" is as a row.

**Where** — backend/app/Models/OdooConnection.php; table at backend/database/migrations/2026_01_01_000200_create_odoo_tables.php:11

**Entry point**

```
Identity = `odoo_connections.id`. The namespace is THE CONNECTION, not the database name Odoo reports (`database_name` is nullable and empty on the owner's live connection). Columns: `name`, `base_url`, `database_name`, `provider` (mock|json2), `api_key_encrypted` (hidden), `api_key_last_four`, key lifecycle timestamps, `is_active`, `verified_at`, `version_info`/`server_capabilities` jsonb, transport tuning, circuit breaker, `health_state`, `created_by`.
Public API: `capabilities()`, `checkpoints()`, `companies()` HasMany, `creator()`; `static activeConnections(): Collection<int,self>`; `static active(): ?self`; `setApiKey(#[\SensitiveParameter] string $plain, ?CarbonImmutable $expiresAt = null): void`; `plainApiKey(): ?string`; `hasApiKey(): bool`; `isMock(): bool`; `isVerified(): bool`; `keyDaysRemaining(): ?int`; `keyIsExpired(): bool`. `protected $hidden = ['api_key_encrypted']`.
```

**V4 usage** — V4 names a connection by its integer id and renders it only through `RecordSourceResource`/`CompanySummaryResource`. A V4 admin route scoped to one connection does `abort_unless(app(CompanyContext::class)->administersConnection($connection->id), 404)` — the pattern at backend/app/Http/Controllers/Api/V1/Admin/SyncController.php:688.

> **Caveat.** `OdooConnection` and `Company` carry NO global scope of their own (stated explicitly at RecordSourceResource.php:178) — narrowing them is each caller's job. `OdooConnection::active()` returns the OLDEST connection and must not be used by anything that already knows which account it means.

### The one request that stores a company selection, and the request object behind it.

**Where** — backend/app/Http/Controllers/Api/V1/CompanySelectionController.php (single-action), backend/app/Http/Requests/CompanySelectionRequest.php, route at backend/routes/api.php:155

**Entry point**

```
`PUT /api/v1/companies/selection`, no permission middleware. `__invoke(CompanySelectionRequest $request): JsonResponse`. Body rule `['companies' => ['present','array'], 'companies.*' => ['integer','min:1']]` — `present` not `required`, because `[]` means "clear the selection"; `'all'` is rejected. `CompanySelectionRequest::companyIds(): list<int>` returns the ids as asked, before intersection. Three answers: a held list ⇒ `remember($user, $context->ids())`; `[]` ⇒ `forget($user)`; nothing held ⇒ 422 `{"error":"unknown_company"}`.
```

**V4 usage** — V4 reads the selection, never writes it. A V4 GET that names `companies` is answered for exactly those companies and changes nothing the reader meets next request (owner's decision of 2026-12-19, recorded in ResolveCompanyContext.php:69-95).

> **Caveat.** The controller stores `$this->context->ids()` — the RESOLVED scope — not the asked list, so a widened grant later will not restore a company the reader chose before the widening. `ScopeSelection::remember()`'s docblock says so explicitly.

### Conventions a new V4 file in this area must follow

FILE LAYOUT. Domain services live under backend/app/Domain/<Module>/ — one directory per bounded module, 17 today (Access, Ai, Analytics, Budgeting, Business, Dashboards, Intelligence, Money, Navigation, Notifications, Odoo, Quality, Reconciliation, Reporting, Support, Sync, Tax). Eloquent models are FLAT in app/Models/ (no subdirectories except Concerns/ and Scopes/). Controllers are app/Http/Controllers/Api/V1/<Thing>Controller.php, admin ones under .../Api/V1/Admin/. FormRequests are app/Http/Requests/<Thing>Request.php. API resources are app/Http/Resources/ (only three exist — CompanySummaryResource, RecordSourceResource, UserResource; most controllers hand-build arrays). Jobs are app/Jobs/. Tests mirror the concern, not the class: tests/Feature/Access/ for scope and permission behaviour, tests/Architecture/ for structural guards.

A NEW V4 DOMAIN MODULE MUST ADD A ROW to ARCHITECTURE.md §2's module table at ARCHITECTURE.md:74-92, with its "Owns" and its measured "May depend on" (read with `grep -rhoP '^use App\\Domain\\\K[A-Za-z]+' app/Domain/<module>/`). tests/Architecture/ModuleBoundaryTest.php fails in BOTH directions — an undeclared import AND a declared dependency the module no longer has. `Access` depends on nothing; `Tax` depends on `Access` alone, which is the row a compliance module should most resemble.

PHP STYLE, uniform across every file read: `<?php` then a blank line then `declare(strict_types=1);` then `namespace`; imports sorted; `final class` for services and value objects, plain `class` for Eloquent models; `private readonly` constructor promotion; `protected $guarded = ['id'];` on models (a few use `$fillable`); casts via `protected function casts(): array`, never the `$casts` property; `list<int>` / `array<string, mixed>` phpdoc on every array; named arguments at call sites (`actor: $actor`, `context: [...]`, `before: ..., prepend: ...`).

DOCBLOCKS ARE THE HOUSE STYLE AND ARE LOAD-BEARING. Every class in this area opens with a prose docblock that says what the class decides, what it deliberately does NOT decide, and what went wrong before it existed — often naming the defect, the date of the owner's decision and the test that pins it. Two of them are asserted by tests (HttpCompanyScopeTest reads CompanyScoped.php's docblock; the trait's own text points at the test for the opt-out set). V4 is expected to write at this register. Where a doc and the code disagree, the convention is to say so in the docblock rather than quietly fix the prose.

CONCRETE FILES TO IMITATE, in order of usefulness:
- For a V4 scope/authorisation service: backend/app/Domain/Access/ScopeSelection.php — numbered rules in the docblock, one public entry point, private helpers, a typed exception for the refusal.
- For a V4 local company-owned entity + its service: backend/app/Models/BudgetPlan.php (model with `use CompanyScoped;` and the explicit argument for why the trait and not a remembered `whereIn`) plus backend/app/Domain/Intelligence/CashFlow/PlanningAssumptionLog.php (context-in, null-out refusal, immutable money, status-only transitions).
- For a V4 migration: backend/database/migrations/2026_12_18_030000_record_a_cash_plan_somebody_entered_themselves.php — sentence-case snake_case filename naming the BEHAVIOUR not the table ("record_a_cash_plan_somebody_entered_themselves"), a long docblock arguing each column, a comment above almost every column, `declare(strict_types=1)`, anonymous `return new class extends Migration`.
- For a V4 controller: backend/app/Http/Controllers/Api/V1/CompanyController.php (constructor-inject CompanyContext, return `['data' => ..., 'meta' => ['scope' => $this->context->ids()]]`).
- For a V4 architecture guard: backend/tests/Architecture/HttpCompanyScopeTest.php.

…

### What a careless implementer would duplicate here

Every item below is a thing a careless V4 implementer would build, with the existing thing to use instead. V4 is additive: it extends these in place.

1. A `ComplianceContext` / `LegalScope` / `DocumentScope` class. There is exactly ONE scope object and it is a scoped singleton: `App\Domain\Access\CompanyContext`, bound at app/Providers/OdooServiceProvider.php:33. Its docblock states "This is the ONLY place a scope is decided." A second scope object means two things that can disagree about which companies a request is about, and the cache fingerprints, the AI history re-authorisation and the queued-job restore all key off the first one. Inject `CompanyContext`; if V4 needs an accessor it does not have, add a method to it.

2. Hand-written `whereIn('company_id', $ids)` in V4 models. Use `use App\Models\Concerns\CompanyScoped;`. BudgetPlan.php:20-23 argues the point directly: "isolation that depends on every future query remembering to filter is isolation that will eventually be forgotten." CashFlowAssumption is the counter-example in the tree — a plain Model whose isolation rests entirely on every caller in PlanningAssumptionLog remembering the predicate. Follow BudgetPlan, not CashFlowAssumption.

3. An eighth private `connectionsOf()` or a third `grantedConnectionIds()`. Seven already exist (PartnerIdentity:99, BudgetScope:332, SubscriptionMovement:943, SubscriptionSources:150, InsightPresenter:203, RecordSourceResource:243, DashboardBuilderController:500), plus an inline eighth at BudgetSubject:259. Add `connectionIdsOf(array $companyIds)` to `CompanyContext` and use it. The moment V4 writes its own, the figure is nine and nobody can change the derivation.

4. A `legal.view_combined` or any second combined-company permission. `Permissions::REPORTS_VIEW_COMBINED` ('reports.view_combined') is the one, consulted in exactly one place — `ScopeSelection::mayCombine()` — and refused with `CombinedScopeNotPermitted` (403, `combined_scope_forbidden`) which both clients already handle. A second key would let the two fall out of step and would give V4 a combined figure the dashboard refuses.

5. Seeding V4 permissions instead of migrating them. Production runs `php artisan migrate --force` and NO seeder. A key declared in `Permissions.php` and absent from the `permissions` table is usable by the owner (`hasPermission()` short-circuits on `is_owner`) and grantable to nobody — the silent half-deployment that already shipped once with `inventory.decide_reorder`. V4 ships an insert-only migration modelled on 2026_12_18_040000_bring_the_permission_catalogue_into_a_deployed_database.php, with a `down()` that does nothing.

6. Reading `User::permissionKeys()` in a V4 gate. It is the grant AS STORED and does not apply the refinement rule. `ReportDefinition::permits()` read it and opened seven report definitions to a reader holding `finance.view_tax` without `finance.view`. Every V4 gate calls `hasPermission()`; only admin screens and cache keys may read `permissionKeys()`.

7. Re-implementing the `is_selected` / `is_active` filter. It lives in `CompanyContext::allowedIdsFor()` and `ScopeSelection::allowedIdsFor()`, deliberately in those two places so that deselecting a company removes it from reports, exports, the assistant and the cache keys at once. A V4 screen that filters on `companies.is_selected` itself is the frontend-filter-as-boundary that V3 §58 forbids, one layer in. Note also that the two existing copies already differ on `is_active` for staff — do not add a third reading.

8. A V4 audit table or a V4 security log. Use `AuditLogger::log(...)` with a `company_id`, and add V4's security-relevant action strings to its private `SECURITY_ACTIONS` array so they reach `Log::channel('security')`. A parallel trail means the owner's question "has anybody touched the access I granted" has two half-answers.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**A public, single-source way to derive the Odoo connections of an ARBITRARY company list (not the ambient request scope) — which V4 needs for every stored legal/compliance row whose companies were recorded earlier.**

- *Searched for, not found* — `grep -rn "connectionsOf\|grantedConnectionIds" --include=*.php app/` finds SEVEN hand-rolled, structurally identical private implementations and no public one: `PartnerIdentity::connectionsOf()` (app/Domain/Analytics/Kpi/PartnerIdentity.php:99, memoised), `BudgetScope::connectionsOf()` (app/Domain/Budgeting/BudgetScope.php:332), `SubscriptionMovement::connectionsOf()` (:943), `SubscriptionSources::connectionsOf()` (:150), `InsightPresenter::connectionsOf()` (:203), `RecordSourceResource::grantedConnectionIds()` (:243), `DashboardBuilderController::grantedConnectionIds()` (:500). `CompanyContext` exposes only `connectionIds()` (the SELECTION's connections) and `administeredConnectionIds()` (the grant's, with no is_selected/is_active filter) — neither answers "the connections of these company ids". `BudgetSubject::ownCategory()` (:259) re-derives it a eighth time inline with `Company::query()->whereKey(...)->value('odoo_connection_id')`.
- *Proposal* — EXTEND `App\Domain\Access\CompanyContext` with `public function connectionIdsOf(array $companyIds): array` (memoised per company-set the way `PartnerIdentity` already does) and have `connectionIds()` delegate to it with `ids()`. V4 calls that one method. Do not add an eighth private copy, and do not create a `ConnectionResolver` service.

**An architecture guard over `withoutConnectionScope()` and over Domain-layer `withoutGlobalScope(CompanyScope::class)`, so a V4 class that drops a scope has to say why.**

- *Searched for, not found* — `tests/Architecture/HttpCompanyScopeTest.php::optOutSites()` greps only `app_path('Http')` and only for the strings `withoutCompanyScope` and `withoutGlobalScopes` — it never looks for `withoutConnectionScope`, never looks for the singular `withoutGlobalScope(`, and never looks under `app/Domain`. `grep -rn withoutConnectionScope tests/` returns only fixture uses in tests/Feature/Budgeting/BudgetProgressTest.php and tests/Feature/Access/CategoryCatalogueIsolationTest.php, never an assertion. `grep -n '#\[Test\]' tests/Architecture/LayeringTest.php` shows its three tests are about inner-layer imports and outbound Odoo calls only — none about scope opt-outs. Meanwhile `grep -rn withoutGlobalScope app/Domain/` finds 50+ unguarded sites.
- *Proposal* — EXTEND `HttpCompanyScopeTest` (rename its detector, keep the file and its ALLOWED list) to also scan `app/Domain` and to also match `withoutConnectionScope` and `withoutGlobalScope(`. Add V4's own opt-out sites to the same list. Do not write a second architecture test file.

**A guard that a model declaring `companyColumnIsNullable() === true` actually has an `odoo_connection_id` column.**

- *Searched for, not found* — `grep -rn companyColumnIsNullable tests/` returns nothing at all. The only overrides are in app/Models/{Partner,Product,InventoryLocation,InventoryLot,InventoryBalance}.php. CompanyScope.php:56-60 claims the empty-connection fallback covers the mismatch, but `connectionIds()` cannot be empty while `ids()` is non-empty (`companies.odoo_connection_id` is NOT NULL), so a mismatched model produces a SQL error on an undefined column, not a closed door.
- *Proposal* — Add one assertion to the EXISTING tests/Architecture/SchemaColumnUseTest.php or SchemaIndexTest.php: for every model whose `companyColumnIsNullable()` returns true, `Schema::hasColumn($table, 'odoo_connection_id')`. If V4 has a shared-row concept, this is the guard it needs first.

**A permission group, keys and role placement for legal and compliance.**

- *Searched for, not found* — `grep -c "'documents'\|'legal'\|'compliance'" app/Domain/Access/Permissions.php` returns 0. `Permissions::groups()` reads exactly eleven: dashboard, sales, finance, inventory, products, purchases, reports, targets, notifications, admin, ai. `grep -rin "legal\.\|compliance\.\|LEGAL_\|COMPLIANCE_" app/` finds only app/Http/Controllers/LegalController.php, which is the unauthenticated privacy-policy page rendering docs/legal/*.md for app-store reviewers — nothing to do with a compliance module.
- *Proposal* — ADD constants + catalogue entries to the existing `Permissions.php` under a new `legal` (or `compliance`) group, each with English AND Arabic name and description; decide per key whether it NARROWS an existing grant (⇒ declare it in `refinements()` and grant it back in `Roles.php` to every role holding the parent) or OPENS something new (⇒ grant it to no system role but the owner, the `finance.plan_cash` / `inventory.decide_reorder` precedent). Ship ONE insert-only migration modelled on 2026_12_18_040000. Do not add a V4 permission table, a V4 role table, or a `legal.*` key straight into the seeder.

**Somewhere to store a compliance DOCUMENT (a licence scan, a filed return, a signed policy) under company scope.**

- *Searched for, not found* — The full table census over database/migrations finds no `documents`, `files`, `attachments`, `contracts`, `licences` or `policies` table. The only file-bearing tables are `ai_attachments` (carries `company_ids` json, gated by `ai.use_attachments`, created 2026_12_14_150000) and `report_exports` (`file_path`, `download_token` unique, `expires_at`; user-scoped, no company column).
- *Proposal* — Model a V4 `legal_documents` table on `ai_attachments` for the scope columns and on `report_exports` for the download-token/expiry mechanics, with a non-nullable `company_id` + `CompanyScoped`. Reuse `ReportExport`'s token-and-expiry shape rather than inventing a second download path, and reuse `App\Domain\Support\Redactor` on anything written to the audit trail.

**A reusable "owned by a user, optionally shared" visibility helper for V4 records that belong to a person rather than to a company.**

- *Searched for, not found* — `grep -rn "function isVisibleTo" app/` finds three byte-identical implementations — app/Models/SavedAnalysis.php:56, app/Models/Dashboard.php:50, app/Models/WhatIfScenario.php:43 — each `return $this->user_id === $user->id || $this->shared;`. There is no trait, no concern and no base class holding it; app/Models/Concerns/ holds only CompanyScoped, ConnectionScoped and MirrorsOdoo.
- *Proposal* — If V4 needs it, EXTRACT the existing three into `app/Models/Concerns/UserOwned.php` (or similar) and have V4 use that, rather than writing a fourth copy. Three copies is the point at which a fourth is a system.

**A retention / expiry mechanism for records that must not be readable forever.**

- *Searched for, not found* — `grep -rn expires_at database/migrations/` finds the column on only three tables: `odoo_connections` (api_key_expires_at), `report_exports` and `personal_access_tokens`. No general retention column, job or command. The 2026_12_21_090000 migration's own docblock names "any later export, retention rule or privacy review" as the consumer of `ai_messages.classification` — the classification exists, the retention rule does not.
- *Proposal* — If V4 has statutory retention, copy `report_exports`' `expires_at` + status vocabulary and a scheduled command, and reuse `ai_messages.classification` (public|internal|confidential) as the classification vocabulary rather than inventing a second one. Do not build a V4 retention engine before V4 has a record that needs one.

**PostgreSQL row-level security as a second boundary.**

- *Searched for, not found* — Not implemented, and recorded as a considered decision rather than an omission at docs/v3/DATA_ISOLATION_ARCHITECTURE.md:114-123. No `ENABLE ROW LEVEL SECURITY`, `CREATE POLICY` or `SET LOCAL` appears in database/migrations (grepped).
- *Proposal* — V4 must not add RLS for its own tables alone. The application connects as one role and would have to `SET LOCAL` per request, which restates the boundary in the same code that already makes it. Follow the existing answer: global scopes plus the isolation suite.

## BI, metrics, dimensions, cash flow, what-if, budgets, data quality

### Metric registry — the single declaration of every figure the platform can produce (how many there are: `grep -cP "^\s+id: '" MetricRegistry.php`)

**Where** — backend/app/Domain/Intelligence/MetricRegistry.php (2296 lines), backend/app/Domain/Intelligence/MetricDefinition.php

**Entry point**

```
MetricRegistry::all(): array<string, MetricDefinition>; MetricRegistry::has(string $id): bool; MetricRegistry::get(string $id): MetricDefinition (throws InvalidArgumentException on unknown); MetricRegistry::ids(): list<string>; MetricRegistry::forSource(string $source): array<string, MetricDefinition>; MetricRegistry::permitted(User $user): array<string, MetricDefinition>; MetricRegistry::readableBy(User $user, array $ids): list<string>; MetricRegistry::version(): string (12-char sha256 prefix); MetricRegistry::taxFamily(string $id): array{net:string,gross:?string,tax:?string}; MetricRegistry::underTax(string $id, string $presentation): list<string>
```

**V4 usage** — Every legal/tax working-paper figure that is a *recorded fact* (tax collected, tax paid, ledger revenue, invoiced total, outstanding balance) is read by id from here, never recomputed. `readableBy()` is how a compliance report drops figures the reader may not see instead of 403-ing the whole package. `version()` must be part of any V4 cache key over these figures.

> **Caveat.** `all()` is memoised in a private static `$cache` with no flush method (unlike DrilldownRegistry::flush()). Metrics are declared inside `private static function build()` at line 387 — there is no registration hook, so V4 adds metrics by editing that array. `stateResolver` closures are explicitly NOT hashed into `version()` (stated in its docblock), so a change to one does not invalidate caches.

### MetricDefinition — the full per-metric contract

**Where** — backend/app/Domain/Intelligence/MetricDefinition.php

**Entry point**

```
new MetricDefinition(string $id, string $label, string $labelAr, string $description, string $descriptionAr, string $source, string $valueType, string $aggregation, string $permission, string $expression = '', array $companions = [], array $joins = [], ?array $ratio = null, ?array $difference = null, ?Closure $stateResolver = null, bool $nullableMeasure = false, ?array $dimensions = null, string $group = 'sales', bool $respondsToTaxSwitch = false, string $taxBasis = 'none', bool $sortable = true, bool $higherIsBetter = true, ?string $drilldown = null, ?string $unit = null); and ->isMoney(), ->isRatio(), ->isDerived(), ->componentIds(), ->dateBasis(), ->supportsDimension(string), ->supportedDimensions(), ->derivation(), ->jsonSerialize()
```

**V4 usage** — Template for any new V4 metric. `$drilldown` must name a DrilldownRegistry id; `$group` must be added to four i18n dictionaries (see conventions); `$ratio`/`$difference` give a derived figure its auto-built bilingual derivation sentence.

> **Caveat.** `$stateResolver` has signature `Closure(Metric, array<string,mixed>, MetricContext): Metric` — the third parameter is optional for back-compat (a resolver declaring two parameters never sees the context). `$expression` is documented as 'Written in this file only; never built from request input' — V4 must not interpolate anything from a request.

### Dimension registry — 37 declared ways of cutting the numbers, per fact source

**Where** — backend/app/Domain/Intelligence/DimensionRegistry.php (931 lines), backend/app/Domain/Intelligence/DimensionDefinition.php

**Entry point**

```
DimensionRegistry::all(): array<string, DimensionDefinition>; ::has(string $id): bool; ::get(string $id): DimensionDefinition; ::ids(): list<string>; ::forSource(string $source): list<string>. DimensionDefinition::__construct(string $id, string $label, string $labelAr, string $group, array $expressions, bool $multiSelect = true, ?array $unavailable = null, array $valueLabels = []); ->supports(string $source): bool; ->for(string $source): array{key:string,label:string,joins?:list<array{alias,sql,bindings?}>}
```

**V4 usage** — Reuse `company`, `connection`, `currency`, `tax`, `tax_group`, `tax_category`, `tax_classification`, `tax_direction`, `fiscal_position`, `country`, `city`, `account`, `expense_category`, `revenue_category`, `counterparty`, `supplier`, `customer` for tax working papers, related-party analysis and cross-border evidence. A dimension the mirror cannot support is registered with `$unavailable` and a bilingual reason rather than omitted — V4 should follow that pattern for jurisdiction fields the mirror lacks.

> **Caveat.** Group keys are `<connectionId>:<odooId>` composites for Odoo-id-bearing dimensions (partner, salesperson, team) because Odoo ids collide across connections — see the long comment at DimensionRegistry.php:~100-130. `fiscal_position` and `tax_direction` already exist; do not re-declare them in a V4 legal registry.

### Query engine — the one path from a named question to figures

**Where** — backend/app/Domain/Intelligence/QueryEngine.php (1532 lines)

**Entry point**

```
QueryEngine::__construct(MoneyAggregator $aggregator, SqlMoneyFold $sqlFold); QueryEngine::run(AnalyticsQuery $query, MetricContext $context): QueryResult
```

**V4 usage** — Every V4 figure over recorded facts goes through this. `BudgetProgress` already proves the pattern: build an AnalyticsQuery from a metric id plus a dimension filter and read the engine's answer, so the compliance screen's number is identical to the explorer's to the fils.

> **Caveat.** Container-resolved (no explicit binding in app/Providers — constructor injection of concretes). `run()` throws InvalidAnalyticsQuery if `$query->changeSort()` is set. Refuses with `Unavailable::RESULT_TOO_LARGE` past AnalyticsQuery::MAX_GROUPS (20000) and MAX_FOLD_ROWS (100000, overridable by `premier.analytics.max_fold_rows`).

### AnalyticsQuery — the validated question object (nothing executable crosses the wire)

**Where** — backend/app/Domain/Intelligence/AnalyticsQuery.php (609 lines), backend/app/Domain/Intelligence/InvalidAnalyticsQuery.php

**Entry point**

```
AnalyticsQuery::fromArray(array $input, User $user, DateRange $range): self — throws InvalidAnalyticsQuery (carries a field name and an HTTP status: 422 for malformed, 403 for not-yours). Properties: metrics, dimensions, grain, filters, taxPresentation, sortMetric, sortDirection, limit, offset, withTotals. Limits: MAX_DIMENSIONS=3, MAX_METRICS=12, MAX_LIMIT=500, MAX_GROUPS=20000, MAX_FOLD_ROWS=100000
```

**V4 usage** — V4 builds its queries through `fromArray()` so that metric permission, component permission, dimension permission (DimensionPermissions) and source support are all checked in one place. Do not construct a query any other way — the constructor is private.

> **Caveat.** Enforces both metric permission AND the permission of every component a ratio is derived from, AND `DimensionPermissions::permitted()` on every grouping and every filter key.

### MetricContext — how scope, period, currency and tax basis reach a metric

**Where** — backend/app/Domain/Analytics/Kpi/MetricContext.php

**Entry point**

```
MetricContext::from(CompanyContext $companies, DateRange $range, ?string $reportingCurrency = null, bool $includeTax = false): self. Readonly: $companyIds (list<int>), $range (DateRange), $reportingCurrency (string, upper), $user (?User), $includeTax (bool). Methods: withRange(DateRange), withCompanies(array $companyIds) [INTERSECTION ONLY], withCurrency(string), previousPeriod(), hasCompanies(), can(string $permission), fingerprint(string ...$extra)
```

**V4 usage** — The single carrier of authorization-resolved scope into every engine V4 reuses. `withCompanies()` can only narrow, so a stored legal report definition can reduce what it reads and never reach a company the reader was not granted. `fingerprint()` is the cache-key fragment — pass V4-specific discriminators as `$extra`.

> **Caveat.** Constructor is private; build it only via `::from()` or the `withX()` copies. It carries NO jurisdiction, NO as-of date and NO activity filter — see gaps. `AnalyticsRequest::metricContext()` (app/Http/Requests/AnalyticsRequest.php:84) is the HTTP-side builder V4 request classes should extend (WhatIfRequest does exactly this: `class WhatIfRequest extends AnalyticsRequest`).

### Fact sources — the 17 declared mirror shapes and their scoped base query

**Where** — backend/app/Domain/Intelligence/FactSource.php (838 lines)

**Entry point**

```
FactSource::query(string $source, MetricContext $context, array $joins = []): Illuminate\Database\Query\Builder (fact aliased `f`, already `whereIn('f.company_id', $context->companyIds)` and date-filtered); ::all(): list<string>; ::valid(string): bool; ::factAlias(): string; ::currencyColumn(string): string; ::dateExpression(string): string; ::timestampExpression(string): string; ::isSnapshot(string): bool; ::supportsHour(string): bool; ::dateBasis(string): string; ::syncSteps(string): array; ::describe(string): array{en,ar}. Constants: SALES_LINES, SALES_ORDERS, INVOICE_LINES, INVOICES, PAYMENTS, TAX_LINES, INVENTORY, SUBSCRIPTIONS, PURCHASE_LINES, PURCHASE_ORDERS, DELIVERIES, RECEIPTS, RETURNED_GOODS, OPERATING_EXPENSE_LINES, INCOME_LINES
```

**V4 usage** — `TAX_LINES`, `INVOICES`, `INVOICE_LINES`, `PAYMENTS`, `OPERATING_EXPENSE_LINES`, `INCOME_LINES` are the evidence sources for tax working papers and the continuous financial audit. Company scoping is applied here, so a V4 check reading a fact source inherits isolation.

> **Caveat.** `fromExpression()` and `query()` both `throw new \InvalidArgumentException("Unknown fact source '{$source}'.")` on anything unregistered — adding a V4 fact source means editing this file in both match statements plus `all()`, `currencyColumn()`, `dateExpression()`, `dateBasis()`, `syncSteps()` and `describe()`.

### Metric value object with honest states (ok / estimated / unavailable) and bilingual reasons

**Where** — backend/app/Domain/Analytics/Support/Metric.php, backend/app/Domain/Analytics/Support/Unavailable.php

**Entry point**

```
Metric::ok(Money|BigDecimal|int $value, array $meta = []): self; Metric::estimated(Money|BigDecimal|int $value, string $basis, array $meta = [], ?string $basisAr = null): self; Metric::unavailable(string $reason, ?string $detail = null, array $meta = [], ?string $detailAr = null): self; ->isAvailable(), ->isEstimated(), ->money(), ->decimal(), ->withMeta(array) [USE NAMED ARGS PAST $meta], ->jsonSerialize(). Reason constants in Unavailable: MISSING_EXCHANGE_RATE, DATA_NOT_AVAILABLE, NO_COST_BASIS, NO_ORDERS, NO_ACTIVITY, NEW_ACTIVITY, VALUATION_NOT_AVAILABLE, ACCOUNTS_NOT_CLASSIFIED, NO_COMPANY_IN_SCOPE, NOT_PERMITTED, NEVER_SYNCED, BEFORE_COVERAGE, NO_TARGET_SET, RESULT_TOO_LARGE, INSUFFICIENT_HISTORY, DIMENSION_NOT_AVAILABLE, NO_SUBSCRIPTION_SOURCE, MEASURED_IN_POINTS, UNITS_DO_NOT_CONVERT, RECURRING_AMOUNT_NOT_RECORDED
```

**V4 usage** — This is the type V4 must use for every legal/tax figure. §4's 'No coverage means unknown, not 100% compliance' and §11's confidence requirement are already structurally answered: `unavailable` with a reason code, never a zero. V4 adds its reason codes here, not in a parallel enum.

> **Caveat.** Adding a reason constant makes `tests/Architecture/UnavailableReasonCoverageTest` fail until a sentence exists in both web dictionaries (resources/js/i18n/en.js, ar.js), both handset tables (mobile/lib/l10n/strings.dart) AND `Unavailable::describe()` in both languages.

### Drilldown registry — the one vocabulary mapping a figure to the record list behind it (12 targets)

**Where** — backend/app/Domain/Navigation/DrilldownRegistry.php, backend/app/Domain/Navigation/DrilldownTarget.php

**Entry point**

```
DrilldownRegistry::all(): array<string, DrilldownTarget>; ::valid(string $id): bool; ::get(string $id): DrilldownTarget; ::flush(): void (tests only). DrilldownTarget::__construct(string $id, string $label, string $labelAr, string $route, ?string $detailRoute, string $permission, array $filters = [], bool $ranged = true, array $fixed = []); ->toArray(). Registered ids: orders, subscriptions, invoices, payments, customers, suppliers, products, purchase-orders, deliveries, returns, stock, ledger-lines
```

**V4 usage** — `ledger-lines`, `invoices`, `payments`, `orders` are the evidence links V4 §4 asks for ('Link every indicator to … the relevant transaction'). A V4 figure declares `drilldown: 'ledger-lines'` and the client navigates with the target's route + filters.

> **Caveat.** Targets deliberately carry NO company/connection scope (stated in the class docblock) — isolation comes from CompanyScoped models and controller re-checks. Status filters are deliberately absent because `state`/`payment_state` take lists, not scalars. `tests/Architecture/DrilldownRegistryTest::no_target_is_registered_that_nothing_opens()` means a V4 target must be named by a metric or a ReportDefinition the same commit, and `the_architecture_document_names_every_registered_target()` requires docs/v3/DRILLDOWN_ARCHITECTURE.md to state the new count in words and list the ids.

### Cash flow forecast engine — opening cash, scheduled in/out, closing balance, four claim strata

**Where** — backend/app/Domain/Intelligence/CashFlow/CashFlowEngine.php (563 lines) plus Horizon, Stratum, Scenario, CashFlowStatement, BalanceChain, OpenItemSchedule, CommitmentSchedule, RecurringCostReader, PlannedCashSchedule, PlanningAssumption, PlanningAssumptionLog, Cadence

**Entry point**

```
CashFlowEngine::__construct(FinanceMetrics $finance, OpenItemSchedule $openItems, CommitmentSchedule $commitments, PaymentBehaviour $behaviour, RecurringCostReader $recurring, PlannedCashSchedule $planned); CashFlowEngine::statement(MetricContext $context, Horizon $horizon, string $basis = Stratum::EXPECTED, string $scenario = Scenario::BASE): CashFlowStatement. Input contract: Horizon::of(CarbonImmutable $from, int $days, string $grain): self — grain ∈ {Grain::DAY, WEEK, MONTH}, days clamped to [1, 365], PRESETS = [30,60,90], suggestGrain(int $days), tooManyBuckets() (ceiling 120), bucketLimit(), buckets(): list<string>, bucketSql(string), windowSql(string), asOfLiteral(). basis ∈ CashFlowEngine::BASES = [Stratum::CONFIRMED, Stratum::EXPECTED]; scenario ∈ Scenario::ALL = [optimistic, base, conservative].
```

**V4 usage** — V4 §20's tax/legal liability timing and §4's 'legal cost forecast' ride this engine. The four strata (Stratum::ACTUAL / CONFIRMED / EXPECTED / ASSUMED, with `::definitions()`, `::labels()`, `::rank()`, `::weakest()`) are already exactly V4 §4's 'Separate confirmed amounts, estimates, ranges and potential penalties' — reuse them rather than inventing a confidence enum. A modelled statutory liability is `ASSUMED`; a filed-and-due tax amount is `CONFIRMED`.

> **Caveat.** `final class` with six concrete constructor dependencies and a fixed six-source assembly inside `statement()` — there is no schedule-contributor interface, so V4 extends it by adding a dependency and a chain in place (see duplication_risks). Permissions are checked component-by-component inside the engine (FINANCE_VIEW_RECEIVABLES, FINANCE_VIEW_PAYABLES, PURCHASES_VIEW, FINANCE_VIEW_BANK_BALANCES); the route itself is only `finance.view`. Scenarios are measured quartiles of `PaymentBehaviour::delayByCompany()`, not multipliers — outflows never move between scenarios.

### Locally-entered, approved cash plans (the 'somebody typed it and somebody approved it' primitive)

**Where** — backend/app/Domain/Intelligence/CashFlow/PlanningAssumptionLog.php, PlanningAssumption.php; table `cash_flow_assumptions` (migration database/migrations/2026_12_18_030000_record_a_cash_plan_somebody_entered_themselves.php); model App\Models\CashFlowAssumption

**Entry point**

```
PlanningAssumptionLog::record(MetricContext $context, int $companyId, string $direction, string $label, string $amount, string $currency, CarbonImmutable $expectedOn, User $by, ?string $note = null): ?PlanningAssumption; ::decide(MetricContext $context, int $id, string $status, User $by): ?PlanningAssumption; ::all(MetricContext $context, array $statuses = []): list<PlanningAssumption>; ::one(int $id, MetricContext $context): ?PlanningAssumption. Table columns: company_id, direction(8), label(120), amount decimal(20,6), currency(3), expected_on date, note, status(16) default 'proposed', created_by, decided_by, decided_at, timestamps; index (company_id, status, expected_on).
```

**V4 usage** — This is the existing propose→approve→withdraw workflow primitive for a money figure with a date. V4's 'estimated compliance cost' and 'planned penalty provision' should be modelled on it (or extend it) rather than a new approval table. Note the deliberate rule: an approved figure is immutable — you withdraw and re-enter, so the approval stays attached to the figure the approver saw.

> **Caveat.** Scoped by `in_array($companyId, $context->companyIds, true)` on write and `whereIn('company_id', $context->companyIds)` on read. Transitions: proposed→{approved,rejected,withdrawn}; approved→withdrawn only. `record()` and `decide()` return null (not an exception) on any refusal.

### What-if / scenario simulation engine (deterministic exact-decimal arithmetic over the finance baseline)

**Where** — backend/app/Domain/Intelligence/WhatIf/SimulationEngine.php (588 lines), Lever.php, Assumption.php, ScenarioDefinition.php, ScenarioLibrary.php, ScenarioComparison.php

**Entry point**

```
SimulationEngine::__construct(FinanceMetrics $finance); SimulationEngine::run(MetricContext $context, array $assumptions): array{baseline, scenario, impact, cash_flow_impact, break_even, sensitivity, assumptions, warnings}; SimulationEngine::baseline(MetricContext $context): array<string, Metric> (revenue, cost_of_sales, gross_profit, gross_margin_percent, operating_expenses, net_profit). Assumption::of(string $lever, string|int $changePercent): self; ->factor(): BigDecimal; ->at(BigDecimal|string): self; ->isZero(). Lever::modelled(string $lever): bool; Lever::catalogue(): array<string, array{group,touches,en,ar,modelled,reason,reason_ar}>; Lever::MODELLED = [selling_price, discount, sales_volume, purchase_cost, operating_expenses]; Lever::ALL = those 5 plus exchange_rate, tax, inventory_purchasing, subscription_price, subscription_growth, subscription_churn, customer_payment_delay, supplier_payment_delay; Lever::LIMIT = 500 (per cent, either way); SimulationEngine::REQUIRES_VOLUME = [selling_price, discount]; SimulationEngine::BASIS / ::BASIS_AR are the bilingual 'this is a simulation' sentence.
```

**V4 usage** — V4 §20's legal/tax simulator extends this. Crucially, every simulated figure is `Metric::estimated()` carrying `BASIS` — which is already V4 §20's 'Never treat a simulation as an actual filing, liability or ledger change'. The baseline is read from FinanceMetrics, never recomputed, so a legal scenario cannot disagree with the finance screen.

> **Caveat.** `final class`, single constructor dependency. Levers are a closed const list — `tax` is explicitly DECLARED AND NOT MODELLED with the reason 'tax is not a line in the profit chain; §21 reports tax separately'. Any V4 lever must be added to `Lever::ALL`, `Lever::MODELLED` and `Lever::catalogue()` together, and the `catalogue()` docblock warns that two lists of the same fact is the defect to avoid. `Lever::catalogue()` derives `modelled` from `MODELLED` rather than restating it.

### Saved scenario library — a question stored without its answer

**Where** — backend/app/Domain/Intelligence/WhatIf/ScenarioLibrary.php, ScenarioDefinition.php, ScenarioComparison.php; table `what_if_scenarios` (migration 2026_12_18_050000_save_a_supposition_without_saving_its_answer.php); model App\Models\WhatIfScenario (DEFINITION_VERSION = 1, ->isVisibleTo(User), ->isOwnedBy(User))

**Entry point**

```
ScenarioLibrary::save(User $author, string $name, ?string $description, bool $shared, ScenarioDefinition $definition): WhatIfScenario; ::all(User $reader): Collection; ::find(int $id, User $reader): ?WhatIfScenario; ::findMany(array $ids, User $reader): array<int, WhatIfScenario>; ::update(WhatIfScenario $scenario, User $author, array $changes): ?WhatIfScenario; ::forget(WhatIfScenario $scenario, User $author): bool; ::markRun(WhatIfScenario $scenario): void; ::present(WhatIfScenario $scenario, User $reader): array; COMPARISON_LIMIT = 5. ScenarioDefinition::of(array $assumptions, array $range, ?string $currency = null): self; ::fromRow(array $definition): self (revalidates and returns `$problems` with bilingual codes); ::DEFAULT_PRESET = 'last_month'. ScenarioComparison::compare(array $scenarios, MetricContext $context, User $reader, array $asked = []): array. Table columns: user_id, name, description(500), definition jsonb, definition_version smallint default 1, shared bool, last_run_at, timestamps; unique(user_id, name).
```

**V4 usage** — The pattern V4 §20 must follow for 'approved planning scenarios': a stored row holds a supposition and no figure, so sharing shares the question and never the money, and a replay resolves companies and permissions against whoever runs it. `definition_version` + `fromRow()`'s revalidation (a lever that stopped being modelled makes the scenario UNRUNNABLE WITH A NAMED REASON rather than silently dropping the assumption) is the exact mechanism V4's versioned legal rule packs need.

> **Caveat.** Name is a slot: `updateOrCreate(['user_id','name'])` overwrites. Only the author may update/delete/share. `shared` is a boolean, not a company- or role-scoped grant.

### Budgets — plan versus actual, with the actual read through QueryEngine

**Where** — backend/app/Domain/Budgeting/ (BudgetMeasure.php, BudgetScope.php, BudgetSubject.php, BudgetProgress.php 817 lines, BudgetPlanner.php); tables `budgets` and `budget_plans` (migration 2026_12_18_060000_let_the_owner_plan_what_each_company_should_earn_and_spend.php)

**Entry point**

```
BudgetProgress::__construct(QueryEngine $engine, CurrencyConverter $converter); BudgetProgress::measure(array $budgets, MetricContext $context, User $user): array{groups: list<array<string,mixed>>, warnings: list<array<string,string>>} — MAX_BUDGETS = 240, MIN_ELAPSED_DAYS_FOR_RUN_RATE = 28. BudgetMeasure::all(): list<string> (derived: money && Aggregation::ADDITIVE); ::has(string), ::definition(string): MetricDefinition, ::direction(string): 'earn'|'spend', ::permission(string): string, ::readableBy(User): list<string>, ::isReadableBy(User, string): bool. BudgetScope::ALL = [company, expense_category, revenue_category, brand, product_category, business_activity]; ::supported(), ::dimension(string): ?string, ::isWholeCompany(string): bool, ::catalogue(): array, ::members(string $scope, array $companyIds): list<array{key,label,label_ar}>. BudgetSubject::of(int $companyId, string $measure, string $scope, string $memberKey): self; ->problems(), ->isValid(), ->memberLabel(), ->filters(): array<string, list<string>>, ->extraPermission(): ?string. BudgetPlanner::generate(BudgetPlan $plan): array{created:int, updated:int, kept:list<array<string,mixed>>}; ::boundsFor(string $date, string $periodType): array{0: CarbonImmutable, 1: CarbonImmutable} (month|quarter|year).
```

**V4 usage** — V4 §4's 'legal cost forecast' and estimated compliance cost per entity are budgets. Reuse BudgetPlanner's rule-to-rows generation (and its 'a hand-edited month is kept and reported' semantics) and BudgetProgress's seven answers. Crucially, the actual is read via QueryEngine with the measure's metric id and the scope's dimension filter — copy that, do not write a sum.

> **Caveat.** `BudgetMeasure::all()` is DERIVED from MetricRegistry (money + additive) — a V4 compliance-cost budget needs a money+additive metric in MetricRegistry first; there is deliberately no second list. `BudgetScope::UNSUPPORTED` is an empty const array kept as a mechanism. Year-end figure is a straight-line run rate published as `Metric::estimated` with RUN_RATE_BASIS, withheld below 28 elapsed days. `Budget`/`BudgetPlan` are CompanyScoped. `budget_plans` unique key: (company_id, measure, scope, member_key, fiscal_year).

### Business profiles (V3 §15) — what kind of business a company is, as a relevance filter that can only narrow

**Where** — backend/app/Domain/Business/Profiles/ (BusinessProfile.php, BusinessActivity.php, ActivityRegistry.php, ActivityDetector.php); table `company_business_activities` + companies.profile_confirmed_at / profile_confirmed_by (migration 2026_12_17_160000_let_each_company_say_what_kind_of_business_it_is.php)

**Entry point**

```
BusinessProfile::forCompanies(array $companyIds): self; ::for(Company $company): self; ::set(Company $company, array $activities, ?User $by): list<string>; ->isConfigured(), ->isConfirmed(), ->isMixed(), ->enabled(): Collection<int,BusinessActivity>, ->metricGroups(), ->sections(), ->dimensionIds(), ->forecastMetricIds(), ->agentPriority(), ->terminology(string $locale = 'en'), ->disputedTerms(), ->metricIds(array $ids): list<string>, ->filtersAnything(array $ids): bool, ->describe(): array. ActivityRegistry::all(), ::keys(), ::has(string), ::get(string): ?BusinessActivity, ::preset(string), ::presets(); keys: trading, retail, wholesale, ecommerce, services, saas, software, projects; MIXED_PRESET = 'mixed'; MIXED_ENABLES = [trading, services, projects]. BusinessActivity::__construct(string $key, string $label, string $labelAr, string $description, string $descriptionAr, array $metricGroups, array $sections, array $dimensions, array $forecastMetrics, array $agents, array $terminology = [], array $terminologyAr = []).
```

**V4 usage** — V4 §15's industry compliance profiles extend THIS, not a new table. `BusinessActivity` already carries `$sections` (navigation), `$dimensions`, `$metricGroups` and bilingual `$terminology` — a V4 industry profile adds legal sections/obligation families to the same declaration. `profile_confirmed_at` is already §15's 'require user confirmation'. ActivityDetector reads the mirror and WRITES NOTHING — follow that.

> **Caveat.** Three hard rules in the docblocks: an activity can only narrow a list the caller already holds; relevance is NOT permission (a reader asking for an off-profile figure is answered and told it was off-profile); an unconfigured profile returns everything untouched. `tests/Architecture/ActivityRegistryTest` guards the registry.

### Data Quality Center — 24 declared conditions, four states, no score

**Where** — backend/app/Domain/Quality/ (QualityCheck.php, MirrorCheck.php, Finding.php, QualityRegistry.php, QualityCenter.php, QualityScope.php, QualityCache.php, Checks/*.php)

**Entry point**

```
interface QualityCheck { key(): string; dataset(): string; permission(): ?string; affectedMetrics(): list<string>; run(QualityScope $scope): list<Finding>; }. abstract class MirrorCheck implements QualityCheck — subclass declares remediation(): array{en,ar}, label(): string, labelAr(): string, optionally retryAction(): ?string, and builds findings with protected confirmed(string $severity, array $title, array $detail, array $evidence = [], ?int $connectionId = null, ?string $connection = null, ?int $companyId = null, ?string $company = null, ?string $lastVerifiedAt = null): Finding / warning(same) / unknown(array $detail, array $evidence = [], ?int $connectionId = null, ?string $connection = null, ?int $companyId = null, ?string $company = null): Finding / clean(?array $detail = null, array $evidence = [], ?string $lastVerifiedAt = null): Finding, plus protected mirrorWrittenAt(array $connectionIds): ?string. QualityRegistry::all(): array<string, class-string<QualityCheck>>; ::checks(): list<QualityCheck>; ::conditions(): list<string>; ::keys(): list<string>; ::find(string $key): ?QualityCheck. QualityCenter::make(): self; ->report(QualityScope $scope, ?array $only = null): array{scope, counts, severities, confirmed, warnings, unknowns, healthy, methodology}; ->sweep(QualityScope $scope, ?array $only = null): same (uncached); constructor __construct(?array $checks = null, ?QualityCache $cache = null). QualityScope::of(User $user, array $companyIds, ?int $connectionId = null): self; ->isEmpty(), ->connectionIds(), ->companyName(?int), ->connectionName(?int), ->connectionOf(int): ?int, ->describe(): array, ->table(string $table, string $alias = 't'): Illuminate\Database\Query\Builder (already whereIn company_id).
```

**V4 usage** — V4 §11's continuous financial audit and §4's 'data completeness / coverage' read this. `Finding::$affectedMetrics` already links a defect to the figures it breaks — that is V4 §4's indicator-to-evidence link. `QualityScope::table()` is how a V4 check reads the mirror without being able to widen its own scope. `QualityCenter::__construct(?array $checks, ?QualityCache $cache)` accepts an explicit check list, which is the one injection point in the module.

> **Caveat.** QualityCenter is reached by FOUR callers all via the static `::make()`: app/Http/Controllers/Api/V1/Admin/DataQualityController.php:48, app/Domain/Ai/Tools/Definitions/DataQualityTool.php:121, app/Domain/Reporting/Definition/EngineRows.php:310, app/Domain/Intelligence/Insights/Detectors/DataQualityIssues.php:87. Every check runs in its own try/catch; a throw becomes an `unknown` finding. `QualityCenter` publishes `'score' => null` plus `why_no_score` (QualityCenter.php:244-248) — see gaps, because V4 §4 DOES require a published score. The `QualityCheck` interface docblock says 'twenty-three monitored conditions' while QualityRegistry and docs/v3/DATA_QUALITY_CENTER.md both say twenty-four and the registry holds 24 — the code (24) wins; the interface docblock is stale.

### Finding — the nine fields V3 §30 requires of every quality finding, cache-safe

**Where** — backend/app/Domain/Quality/Finding.php

**Entry point**

```
new Finding(string $check, string $state, string $severity, array $title, array $detail, string $dataset, array $evidence = [], array $affectedMetrics = [], array $remediation = ['en'=>'','ar'=>''], bool $retryAvailable = false, ?string $retryAction = null, ?int $connectionId = null, ?string $connection = null, ?int $companyId = null, ?string $company = null, ?string $lastVerifiedAt = null); ->toCacheArray(), ::fromCacheArray(array), ->withMetrics(array), ->rank(), ->jsonSerialize(). States: CONFIRMED, WARNING, UNKNOWN, HEALTHY (STATES). Severities: CRITICAL, HIGH, MEDIUM, LOW, NONE (SEVERITIES).
```

**V4 usage** — The exact shape V4 §21's risk register and §11's audit findings need: description, severity, source, evidence, affected metrics, remediation, retry, last verification date. Reuse the four-state vocabulary — V4 §4's 'No coverage means unknown, not 100% compliance' IS the UNKNOWN state.

> **Caveat.** Severity is set by the check from what the condition does to the FIGURES and is explicitly never scaled by row count. Objects must not be cached directly: `config('cache.serializable_classes')` is false, so anything V4 caches must go through plain arrays like `toCacheArray()`/`fromCacheArray()` (a Feature test reflects over the constructor and fails if a parameter is missing from either direction).

### Continuous financial audit — seven deterministic ledger checks (V4 §11's direct ancestor)

**Where** — backend/app/Domain/Intelligence/Audit/ (BooksAudit.php, LedgerCheck.php, CheckResult.php, AuditScope.php, Checks/EntriesBalance.php, ReconciliationConsistency.php, InvoiceTaxAgreement.php, TaxSettingsAgreement.php, ExchangeRatesPresent.php, PostingDates.php, UnpostedDocuments.php)

**Entry point**

```
interface LedgerCheck { key(): string; title(): array{en,ar}; method(): array{en,ar}; severity(): string; permission(): ?string; examine(AuditScope $scope): CheckResult; }. BooksAudit::__construct(EntriesBalance, ReconciliationConsistency, InvoiceTaxAgreement, TaxSettingsAgreement, ExchangeRatesPresent, PostingDates, UnpostedDocuments); ->checks(): list<LedgerCheck>; ->run(AuditScope $scope, User $reader): array{clean: bool, checks_run: int, findings: list, not_checked: list, withheld: list<string>, companies: list<int>, period: array}. AuditScope::__construct(array $companyIds, DateRange $range, int $evidenceLimit = 5); ->isEmpty(). CheckResult::clean(int $examined): self; ::found(int $examined, int $affected, array $evidence, bool $evidenceCapped = false, ?string $amount = null, ?string $currency = null, array $figures = []): self; ::notChecked(array $said): self; ->ran(); constants CLEAN, FOUND, NOT_CHECKED.
```

**V4 usage** — V4 §11 ('detect and investigate … unusual entries, duplicates, owner/partner transfers, tax collections/payments') extends this list of checks. `method()` returning the rule in one bilingual sentence IS §11's 'record … methodology'. `CheckResult::NOT_CHECKED` is §11's 'show incomplete historical coverage'. Only one caller today: app/Domain/Ai/Tools/Definitions/AuditTool.php — there is no HTTP route, so V4 can add one without touching an existing screen.

> **Caveat.** `BooksAudit::run()` calls `app(CompanyContext::class)->resolve($reader, $scope->companyIds)` before any check, to force the ambient scope to equal the audit's. Checks are injected positionally into a `final` class's constructor and stored in a private readonly array — adding one means editing the constructor. Nothing is cached, deliberately. An empty scope yields NOT_CHECKED for every check, never 'clean'.

### Forecast engine — deterministic, backtested projection of a measured series

**Where** — backend/app/Domain/Intelligence/Forecast/ForecastEngine.php, Series.php, Projection.php, ForecastMethod.php, Accuracy.php, Outlook.php, AnomalyDetector.php, Anomaly.php

**Entry point**

```
ForecastEngine::project(Series $history, string $grain, int $horizon, ?string $force = null, bool $nonNegative = false): Projection; constants FLOOR = 4, FOLDS = 4, MIN_FOLDS = 2
```

**V4 usage** — V4 §21's 'explainable forecasting' of penalty exposure. Every candidate method is backtested on the series itself and the losers are returned with their errors, so the choice is inspectable — which is what 'explainable' has to mean. Nothing is learned, fitted iteratively or random.

> **Caveat.** NOT used by CashFlowEngine, on purpose: CashFlowEngine's docblock states 'No revenue is projected … ForecastEngine is not called', because a projected sale plus an already-raised invoice is an invisible double count. V4 must keep that separation for liabilities.

### Insight detectors — one question asked of the data, with Unavailable as a first-class answer

**Where** — backend/app/Domain/Intelligence/Insights/ (Detector.php, InsightEngine.php, Insight.php, InsightCache.php, Unavailable.php, Detectors/*.php — 18 detectors incl. BudgetVariance, CashShortage, DataQualityIssues, StaleData)

**Entry point**

```
interface Detector { key(): string; permission(): ?string; detect(MetricContext $context, User $user): array|Unavailable; }. InsightEngine::__construct(iterable $detectors = [], ?InsightCache $cache = null); ->keys(): array; ->detect(MetricContext $context, User $user): array; ->sweep(MetricContext $context, User $user): array. Detectors are wired in app/Providers/NotificationServiceProvider.php.
```

**V4 usage** — V4 §25's deadline/change monitoring and §4's 'critical risks' surface. A V4 legal detector implements this interface and is registered in the provider, reusing dismissal/snooze storage and the cache.

> **Caveat.** `Intelligence\Insights\Unavailable` is a separate class from `Analytics\Support\Unavailable` — do not confuse them. An empty insight list reads as 'nothing is wrong', so a detector that cannot run must return Unavailable, never [].

### Dashboard builder and widget catalogue (V4 Control Tower's shared rendering)

**Where** — backend/app/Domain/Dashboards/ (DashboardRenderer.php, DashboardLayout.php, WidgetKind.php, DashboardTemplates.php, InvalidWidget.php); migration 2026_12_23_090000_let_the_owner_build_their_own_dashboards.php

**Entry point**

```
DashboardRenderer::__construct(QueryEngine $engine, ComparisonEngine $comparisons); ->render(Dashboard $dashboard, User $user, array $companyIds, DateRange $pageRange, MetricContext $context): list<array<string,mixed>>; constants OK, NOT_PERMITTED, NO_COMPANY, FAILED, PANEL. DashboardLayout::validate(array $widgets): array; VERSION=1, MAX_WIDGETS=24, MAX_WIDTH=4, MAX_HEIGHT=3. WidgetKind::catalogue(), ::all(), ::has(string), ::get(string): ?array, ::isQuery(string): bool, ::permissionFor(string): ?string; kinds include kpi, line_chart, bar_chart, area_chart, donut_chart, ranking, data_table, scorecard, financial_summary, subscription_metrics, forecast, cash_flow_forecast, abc_analysis, smart_reorder, data_quality, insights, expense_analysis, target_achievement. DashboardTemplates::catalogue(), ::all(); presets executive, sales, finance, inventory, subscriptions, blank.
```

**V4 usage** — V4 §4's Control Tower is a dashboard over legal widgets. Add V4 widget kinds to `WidgetKind::catalogue()` (shape `query` reuses QueryEngine; shape `panel` renders a named panel) rather than building a second widget system. `render()` narrows the dashboard's companies against the reader's scope and never widens.

> **Caveat.** `DashboardRenderer::scope()` narrows only. A widget whose permission the reader lacks renders as NOT_PERMITTED, not omitted.

### Statistics panels and comparison engine (declared BI views over the same engine)

**Where** — backend/app/Domain/Intelligence/StatisticsRegistry.php, StatisticsPanel.php, AnalysisDefinition.php, ComparisonEngine.php, ComparisonMode.php, Delta.php, HistoricalCoverage.php, Grain.php

**Entry point**

```
StatisticsRegistry::sections(): array; ::all(): array<string, StatisticsPanel>; ::has(string); ::get(string): StatisticsPanel; ::permitted(User $user): array. StatisticsPanel::__construct(string $id, string $section, string $label, string $labelAr, string $description, string $descriptionAr, array $metrics, array $dimensions = [], ?string $grain = null, string $visualisation = 'table', ?string $sort = null, int $limit = 50); ->definition(DateRange $range, string $tax = TaxPresentation::EXCLUDING): AnalysisDefinition; ->comparable(), ->autoGrain(), ->comparisonNote(). AnalysisDefinition::fromArray(array $input): self; ::fromStored(SavedAnalysis $saved): self; ->resolve(User $user, MetricContext $context, array $overrides = [], int $offset = 0): array; ->dateRange(): DateRange; ->with(array $overrides): self; VISUALISATIONS = ['table','bar','line','area','donut','comparison']. ComparisonEngine::__construct(QueryEngine $engine); ->run(AnalyticsQuery $query, MetricContext $context, string $mode, ?string $start = null, ?string $end = null): array; ComparisonMode: PREVIOUS, LAST_YEAR, LAST_MONTH, LAST_QUARTER, CUSTOM, NONE. HistoricalCoverage::for(MetricContext $context): array; ::fullRange(MetricContext $context, ?array $coverage = null): DateRange; ::importedFrom(array $sources, MetricContext $context): ?CarbonImmutable. Grain: HOUR, DAY, WEEK, MONTH, QUARTER, YEAR; ::valid(), ::suggest(DateRange), ::forDays(int), ::buckets(), ::truncSql(string,string), ::bucketStart(string,CarbonImmutable), ::bucketEnd(string,string), ::labels(), ::nouns(), ::noun(string,string).
```

**V4 usage** — A V4 'tax working paper' or 'compliance readiness' view is a declared StatisticsPanel (metric ids + dimensions + grain), not a hand-written query. `HistoricalCoverage` answers V4 §11's 'Support historical audit from formation where facts … are available; show incomplete historical coverage' — it already reports where the imported history begins and the engine refuses with `Unavailable::BEFORE_COVERAGE` before it.

> **Caveat.** `Grain::truncSql()` honours the business week start (Saturday) — `date_trunc('week')` alone is wrong here and Horizon::bucketSql() documents a bug that was caused by exactly that mismatch.

### Finance metrics — the six ledger figures the simulator and cash flow both read

**Where** — backend/app/Domain/Analytics/Kpi/FinanceMetrics.php

**Entry point**

```
FinanceMetrics::netInvoicedSales(MetricContext): Metric; creditNotes(MetricContext): Metric; ledgerRevenue(MetricContext): Metric; costOfSales(MetricContext): Metric; grossProfit(MetricContext): Metric; grossMarginPercent(MetricContext): Metric; operatingExpenses(MetricContext): Metric; netProfit(MetricContext): Metric; collections(MetricContext): Metric; receivablesAsOf(MetricContext, ?CarbonImmutable $asOf = null): Metric; payablesAsOf(MetricContext, ?CarbonImmutable $asOf = null): Metric; cashPosition(MetricContext, ?CarbonImmutable $asOf = null): Metric; receivablesAgeing(MetricContext, ?CarbonImmutable $asOf = null): array
```

**V4 usage** — V4's financial evidence for closing/readiness and the simulator baseline. `cashPosition()` and `receivablesAsOf()`/`payablesAsOf()` already take an as-of date — these are the only as-of-aware entry points in the area.

> **Caveat.** `class FinanceMetrics` is NOT final (unlike most of the area), and neither is `class KpiService`. That is not an invitation to subclass: SimulationEngine's docblock says an owner who sees a baseline disagreeing with the dashboard 'will not trust either again'.

### Provenance and freshness — 'when did the data behind this figure last arrive'

**Where** — backend/app/Domain/Analytics/Support/ProvenanceLine.php, Freshness.php, backend/app/Domain/Analytics/KpiCacheVersion.php

**Entry point**

```
ProvenanceLine::__construct(CompanyContext $companies, ProviderFactory $providers); ->dataAsOf(?array $companyIds = null): ?CarbonImmutable (the OLDEST successful sync among the accounts behind these companies). KpiCacheVersion::current(): int; ::bump(): void
```

**V4 usage** — Mandatory on every V4 evidence package and filing draft: the 'as of' line. Reuse this one class — its docblock records that seven hand-maintained copies of the rule existed in controllers and export meta and ALL SEVEN got both halves wrong (wrong scope, wrong direction). `KpiCacheVersion::bump()` must be called after any V4 setting change that a figure is computed from.

> **Caveat.** Returns null where no account in scope has ever synced; the provenance block omits the line rather than inventing a date. Lives in Analytics\Support (the shared kernel) because resolving an account's reader is an Odoo concern Reporting is not allowed to reach.

### Company scope and dimension-level authorization

**Where** — backend/app/Domain/Access/CompanyContext.php, ScopeSelection.php, Permissions.php, DimensionPermissions.php, EffectivePermissions.php

**Entry point**

```
CompanyContext::resolve(?User $user, ?array $requestedIds = null): self; ->ids(): list<int>; ->connectionIds(): list<int>; ->allowsConnection(int): bool; ->administeredConnectionIds(): list<int>; ->resolveDefaultFor(?User, ?ScopeSelection): self; ->isCombined(), ->isSingle(), ->first(), ->user(), ->allows(int), ->grantedIds(), ->isGranted(int), ->grantedCompanies(), ->companies(), ->cacheFingerprint(): string, ->runUnscoped(callable), ->isUnscoped(). DimensionPermissions::permitted(string $dimension, User $user): bool
```

**V4 usage** — V4's single source of company/connection scope, as V4 §2 mandates. `DimensionPermissions::MAP` must gain a row for every V4 dimension — `DimensionPermissionTest` asserts the registry and the map hold the same dimensions, so a V4 grouping cannot be born ungated.

> **Caveat.** `null` in DimensionPermissions::MAP means 'deliberately open' and is a decision somebody made, not an absence. Filters are checked as well as groupings, because `filters: {customer:[900]}` reconstructs the book by halving.

### Conventions a new V4 file in this area must follow

FILE SHAPE. Every file: `<?php`, blank line, `declare(strict_types=1);`, blank line, `namespace App\Domain\<Module>[\<Sub>];`, alphabetised `use` block, then a long docblock that states WHY the class exists, what it deliberately does NOT do, and (where applicable) the defect its design prevents — often citing the spec section (`V3 §35`, `owner §20`) and naming the test that holds it. Classes are `final` by default. Value objects are `final ... implements JsonSerializable` with `public readonly` promoted constructor properties and `private function __construct` + named static factories (`::of()`, `::from()`, `::forCompanies()`). Registries are `final` with `private static ?array $cache = null`, a `public static function all()` doing `self::$cache ??= self::build()`, plus `has()/get()/ids()`, and `get()` throwing `\InvalidArgumentException("Unknown X '{$id}'.")`. CONCRETE EXEMPLARS TO IMITATE: for a registry + definition pair — backend/app/Domain/Intelligence/MetricRegistry.php with MetricDefinition.php; for a pluggable check — backend/app/Domain/Quality/Checks/MissingProductCosts.php (read this one first: it is the cleanest full example of key/dataset/affectedMetrics/label/labelAr/remediation/retryAction/run, with `$scope->table()` for isolation, a `clean()` branch, bilingual evidence and capped examples); for a bilingual catalogue const — backend/app/Domain/Intelligence/WhatIf/Lever.php; for a claim-strength vocabulary — backend/app/Domain/Intelligence/CashFlow/Stratum.php. BILINGUAL EVERYWHERE. Arabic is the product's default language, not a translation layer. Every label, description, detail, remediation, reason and warning that reaches a person is declared twice (`$label`/`$labelAr`, `['en' => ..., 'ar' => ...]`, `message`/`message_ar`). A null Arabic falls back to English deliberately, never to silence. MONEY AND NUMBERS. Exact decimal only — `Brick\Math\BigDecimal` and `App\Domain\Money\Money`; `tests/Architecture/FinancialEngineTest` fails on any `float` type-hint or `(float)` cast under the engine directories and on any raw SQL aggregate over a money column outside them. Money may only be aggregated inside Domain/{Money,Analytics,Intelligence,Reporting,Tax,Budgeting,Quality,Reconciliation}. Rounding happens once, at presentation. HONESTY RULES, enforced structurally. An unknown is never a zero: return `Metric::unavailable(Unavailable::SOME_REASON, $detail, $meta, $detailAr)` or `Finding::UNKNOWN` or `CheckResult::notChecked()`. A failed check is never healthy. An empty list that reads as reassurance must be an `Unavailable` instead. A derived figure is recomputed from its components at every level including totals, never summed. SQL IS WRITTEN IN THE DECLARATION FILE, NEVER FROM REQUEST INPUT — the client names metrics/dimensions/grains and the codebase writes the SQL from those names alone. SCOPE. Take `MetricContext` (or `QualityScope`/`AuditScope`) as a parameter; never resolve scope inside a domain class. Narrowing only — `MetricContext::withCompanies()` intersects. CACHING. Cache plain arrays, never objects (`config('cache.serializable_classes')` is false); provide `toCacheArray()`/`fromCacheArray()`; include `MetricRegistry::version()`, `KpiCacheVersion::current()`, the scope, the range, the currency and the reader's permissions in the key. TESTS AND GENERATED DOCS ARE PART OF THE CHANGE. A new metric needs: a group word in all four dictionaries (backend/resources/js/i18n/en.js, ar.js, mobile/lib/l10n/strings.dart — both languages in that one file) or `MetricVocabularyCoverageTest` fails; a registered `drilldown` or an auto-derived derivation or `DerivationCoverageTest` fails; `php artisan premier:metrics-doc` regenerated (docs/v2/METRIC_REGISTRY.md is generated and CI runs `--check`) and `php artisan premier:metrics-fixture` for tools/screens/fixtures/analytics-metrics.json (`ScreenFixtureDriftTest`). A new dimension n
…

### What a careless implementer would duplicate here

1. A SECOND METRIC/DIMENSION REGISTRY. The likely mistake: `app/Domain/Legal/LegalMetricRegistry.php` with its own definitions for tax liability, penalty exposure, compliance cost. Use `App\Domain\Intelligence\MetricRegistry::build()` (MetricRegistry.php:387) and add `MetricDefinition`s there, plus any new `FactSource` constants. The registry's own docblock states the reason: 'the owner must never be able to ask one question in two places and get two answers.' A parallel registry also silently breaks `MetricRegistry::version()` cache keying, `BudgetMeasure::all()` (which is derived from the registry), `BusinessProfile::metricIds()`, `Finding::$affectedMetrics` resolution and `DataQualityCoverageTest::every_metric_a_finding_or_a_measure_names_is_one_the_dictionary_holds()`.

2. A SECOND SUM OF MONEY. The likely mistake: a LegalController or a compliance service writing `DB::table('invoice_taxes')->sum('tax_amount')` to get 'tax collected'. `tax_collected`, `tax_paid`, `tax_net`, `taxable_base`, `taxable_base_collected`, `taxable_base_paid` and `tax_line_count` are already registry metrics over `FactSource::TAX_LINES`. Call `QueryEngine::run()` with those ids. `FinancialEngineTest::money_is_only_aggregated_inside_the_engine()` will fail the raw aggregate, and `tax_amount`/`tax_amount_company` are both on its MONEY_COLUMNS list.

3. A PARALLEL CASH FORECAST FOR TAX LIABILITIES. The likely mistake: a `TaxLiabilityForecast` that projects statutory amounts onto dates. That reintroduces exactly the double count `CashFlowEngine`'s docblock was written to prevent (a projected amount plus the already-recorded obligation, on different dates, each looking reasonable). Extend `CashFlowEngine::statement()` with a seventh schedule and a named argument on `CashFlowStatement::walk()`, and carry the claim strength in the EXISTING `Stratum` constants. Also: do not call `ForecastEngine` from a liability schedule — CashFlowEngine deliberately does not.

4. A SECOND SCENARIO/SIMULATION ENGINE. The likely mistake: `LegalSimulator` with its own baseline. `SimulationEngine::baseline()` reads the six figures from `FinanceMetrics` precisely so the simulator cannot disagree with the finance screen. Extend `Lever` + `SimulationEngine::scenario()`; keep `SimulationEngine::BASIS`/`BASIS_AR` on every simulated figure (that sentence is V4 §20's 'never treat a simulation as an actual filing' already written). Reuse `ScenarioLibrary` + `ScenarioDefinition` + the `what_if_scenarios` table for saved legal scenarios rather than a `legal_scenarios` table — `ScenarioDefinition::fromRow()`'s replay revalidation is exactly the versioned-rule-pack behaviour V4 §20 asks for.

5. A LEGAL-ONLY APPROVAL WORKFLOW. V4 §2 names this explicitly ('never build a legal-only competing workflow engine'). There are already two differently-shaped decision logs — `PlanningAssumptionLog` over `cash_flow_assumptions` and `Intelligence\Reorder\DecisionLog`. Adding a third is how the primitive never gets built. Build one shared approval primitive and move at least one existing log onto it.

6. A SECOND QUALITY/AUDIT CHECK INTERFACE. There are already three check-shaped contracts: `Quality\QualityCheck` (mirror conditions), `Intelligence\Audit\LedgerCheck` (deterministic ledger arithmetic) and `Intelligence\Insights\Detector` (insight questions). A fourth `LegalCheck` interface duplicating 'key + severity + evidence + remediation + could-not-run' would be the clearest avoidable duplication in this inventory. Pick the one whose semantics match: evidence/coverage diagnostics → `QualityCheck` + `MirrorCheck` + `Finding`; ledger arithmetic for §11's continuous audit → `LedgerCheck` + `CheckResult` (extend `BooksAudit`'s constructor); monitored conditions that surface as cards → `Detector`.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**Jurisdiction / country / sub-jurisdiction as first-class scope on every figure (V4 §3: 'Include country, sub-jurisdiction and relevant activity filters'; §14 cross-border)**

- *Searched for, not found* — Read backend/app/Domain/Analytics/Kpi/MetricContext.php in full — the only readonly properties are $companyIds, $range, $reportingCurrency, $user, $includeTax, and the only copy helpers are withRange/withCompanies/withCurrency/previousPeriod. `grep -rn "jurisdiction|country_code|sub_jurisdiction" --include='*.php' app/Domain/` returns only Sync mappers writing `country_code` onto partner/company/tax-group rows and prose in Tax/Permissions docblocks — no scope object, no dimension, no filter. `DimensionRegistry` has `country` and `city` but both are CUSTOMER country/city read off the partner row (DimensionRegistry.php:435, :444), not the reporting entity's jurisdiction.
- *Proposal* — Extend `MetricContext` in place with an optional jurisdiction/sub-jurisdiction narrowing and a matching `withJurisdiction()` copy helper, mirroring `withCompanies()`'s intersection-only rule, and add an `entity_country` (or `jurisdiction`) DimensionDefinition to the existing DimensionRegistry with `$unavailable` set for fact sources whose mirror rows cannot reach it. Add the matching row to `DimensionPermissions::MAP`. Do NOT add a second context object — every engine in this area takes MetricContext positionally.

**An as-of / point-in-time basis on the shared context, so a historical audit reads the facts and the law as they stood at a date (V4 §11 'the law in force at each date'; §12 'changing a source snapshot must invalidate affected readiness approvals')**

- *Searched for, not found* — `grep -n "asOf|as_of" app/Domain/Analytics/Kpi/MetricContext.php` returns nothing. The only as-of-aware entry points in the whole area are `FinanceMetrics::cashPosition(MetricContext, ?CarbonImmutable $asOf)`, `receivablesAsOf()`, `payablesAsOf()`, `receivablesAgeing()` and `Horizon::$from` — each takes the date as a separate argument, not from the context. `QueryEngine::run()`, `SimulationEngine::run()`, `BudgetProgress::measure()`, `QualityCenter::report()` and `BooksAudit::run()` all take only a context/scope with a DateRange.
- *Proposal* — Add an optional as-of instant to `MetricContext` (default: now) and thread it through the four FinanceMetrics methods that already accept one, so V4 passes it once instead of at each call site. Keep `DateRange` as the reporting period — the as-of is a second axis, not a replacement.

**Versioned calculation artifacts and baseline source snapshots (V4 §2 'versioned calculation artifacts'; §20 'Version all assumptions, baseline source snapshots and legal rule packs'; §13 'reproducible evidence packages including calculation traces, historical rule versions and underlying record references')**

- *Searched for, not found* — `grep -rn "calculation_artifact|CalculationTrace|calculationTrace|snapshot_id|baseline_snapshot" --include='*.php' app/` returns nothing. `ScenarioLibrary::present()`'s docblock states explicitly: 'No figure from a run is in here. A saved row holds a supposition and the answer is computed for whoever asks.' `MetricRegistry::version()` exists but is a per-release code fingerprint, constant within a release and explicitly excluding `stateResolver` closures. `App\Domain\Support\DataVersion` has only `current(): int` and `advance(): void`. No migration under database/migrations (80 files, listed in full) creates a snapshot, artifact or trace table.
- *Proposal* — Add a shared, additive artifact store keyed by (metric ids, MetricContext fingerprint, MetricRegistry::version(), rule-pack version, as-of) that stores the computed payload plus provenance, and have V4's filing drafts and readiness approvals reference an artifact id. Build it as a general capability the Reporting export lifecycle can also use, not a legal-only table. Reuse the precedent already in the tree: `WhatIfScenario::DEFINITION_VERSION` + `ScenarioDefinition::fromRow()`'s revalidate-and-report-problems mechanism is the right shape for 'a stored definition replayed under a changed vocabulary'.

**A published compliance score with weights, denominator, coverage and exclusions (V4 §4: 'Publish scoring weights, denominators, coverage, exclusions and unknowns')**

- *Searched for, not found* — `grep -rn "score" --include='*.php' app/Domain/Quality/` shows QualityCenter.php:244 publishes `'score' => null` with `'why_no_score'` beside it, and QualityRegistry.php:49 records the deliberate decision to carry no weight. `tests/Architecture/DataQualityCoverageTest::the_four_states_stay_four_and_none_of_them_is_a_score()` enforces the absence. No weighting field exists on `QualityCheck`, `MirrorCheck` or `Finding`.
- *Proposal* — Do not add a score to QualityCenter — V3 §30 forbids one and a test enforces that. Build the V4 compliance score in the legal module over the legal rules engine's own findings, and reuse `Finding`'s state/severity vocabulary plus `QualityCenter::howThisWasMeasured()`'s methodology-block shape so the published denominator, coverage and unknown counts read identically on both pages. V4 §4's 'a critical confirmed violation must remain visible regardless of score' is already `Finding::CONFIRMED` + `Finding::CRITICAL` + `rank()`.

**A non-Odoo fact source, so legal entities and obligations can be grouped and measured by the same engine (V4 §2: 'extend for non-Odoo legal companies without fake source IDs')**

- *Searched for, not found* — `FactSource::all()` is a closed list of 17 constants, every one of them a mirror table; `FactSource::fromExpression()` and `::query()` each end with `default => throw new \InvalidArgumentException("Unknown fact source '{$source}'.")`. `grep -rn "localFact|non_odoo|LOCAL_" app/Domain/Intelligence/FactSource.php` returns nothing. `FactSource::query()` hard-codes `whereIn('f.company_id', ...)` and `FactSource::syncSteps()` assumes every source is filled by a sync step.
- *Proposal* — Add the legal fact sources to the existing `FactSource` (and its seven match statements) rather than writing a second source enum, and make `syncSteps()` return `[]` for a locally-authored source. Any legal metric then declares `source: FactSource::LEGAL_OBLIGATIONS` and gets company scoping, dimension support and the whole QueryEngine for free. Note the FinancialEngineTest constraint: `app/Domain/Intelligence` is already on the list of directories allowed to aggregate money, so this placement needs no new exception.

**An extension point on the cash-flow statement for a new kind of scheduled obligation (V4 §20 'Extend V3 … cash flow engines'; tax/legal liabilities and estimated compliance costs)**

- *Searched for, not found* — `grep -rn "interface|abstract class" --include='*.php' app/Domain/Intelligence/CashFlow/` returns NOTHING — every class in the directory is `final` with no interface. `CashFlowEngine::statement()` assembles exactly six named schedules into `CashFlowStatement::walk(horizon, basis, scenario, opening, inflows, outflows, assumed, plannedIn, plannedOut, hasAssumptions, strata, warnings, ...)` with named parameters; there is no contributor list, no iterable of schedules, no event.
- *Proposal* — Extend `CashFlowEngine` in place: add the legal-liability schedule as a seventh constructor dependency and a named argument on `CashFlowStatement::walk()`, carrying `Stratum::CONFIRMED` for a filed, dated liability and `Stratum::ASSUMED` for a modelled one. If more than one new contributor is needed, introduce a `CashSchedule` interface in `Domain/Intelligence/CashFlow` and refactor the six existing schedules onto it — one shared primitive, not a legal-only parallel engine.

**A tax / legal-structure lever in the simulator (V4 §20 names relocation, import, cross-border SaaS, hiring, dividends, legal/tax structure, threshold crossing)**

- *Searched for, not found* — `Lever::MODELLED` holds exactly five ids. `Lever::TAX` exists in `Lever::ALL` and is explicitly declared-and-not-modelled with the reason 'Needs tax to be a line in the profit chain, which it is not: §21 reports tax separately' (Lever.php:~57). `SimulationEngine::scenario()` computes only revenue′/cost′/gross′/margin′/opex′/net′ — there is no tax or liability term in the arithmetic. `grep -rn "interface|abstract class" app/Domain/Intelligence/WhatIf/` returns nothing; every class is final.
- *Proposal* — Extend `Lever` in place: move `tax` into `MODELLED` only once a tax term genuinely enters the profit chain, and add the new V4 levers to `Lever::ALL` + `Lever::catalogue()` with honest `modelled: false` reasons where the data is not there — the catalogue already derives `modelled` from `MODELLED` so the two cannot disagree. Add the corresponding arithmetic to `SimulationEngine::scenario()` and extend `REQUIRES_VOLUME` if a new lever implies a volume supposition. Keep the stated refusal discipline: a lever accepted and silently ignored is called out in Lever.php's docblock as the worst of the three possible behaviours.

**Quality checks for legal evidence coverage and filing readiness (V4 §2: Data Quality Center → 'Missing evidence, source coverage, reconciliation and legal readiness diagnostics')**

- *Searched for, not found* — `QualityRegistry::all()` is a hardcoded 24-entry array keyed by V3 §30's own condition names. `tests/Architecture/DataQualityCoverageTest::no_check_is_registered_that_the_specification_does_not_name()` (line 130) asserts every registered condition appears in that test's verbatim `CONDITIONS` list, and `every_condition_the_specification_names_has_a_check()` (line 110) additionally asserts `assertSame(self::CONDITIONS, $registered)` — identical ORDER as well as membership. So adding a 25th check fails two architecture tests. `grep -rn "register|addCheck|extend" app/Domain/Quality/` finds no registration hook.
- *Proposal* — Two options, both additive, and the choice belongs to the owner: either extend `QualityRegistry::all()` with a V4 section and widen `DataQualityCoverageTest::CONDITIONS` to carry a V3 block and a V4 block (keeping the two readable side by side, which is the test's stated purpose), or compose the legal checks through the injection point that already exists — `new QualityCenter($legalChecks, app(QualityCache::class))` — reusing `QualityCheck`, `MirrorCheck`, `Finding` and `QualityScope` unchanged while leaving the V3 registry and its coverage test untouched. Do not write a second check interface either way.

**Drilldown targets for legal records (V4 §4: 'Link every indicator to the jurisdiction, obligation, evidence, relevant transaction and rule version')**

- *Searched for, not found* — `grep -n "id: '" app/Domain/Navigation/DrilldownRegistry.php` lists exactly 12 targets, all V3 record lists (orders, subscriptions, invoices, payments, customers, suppliers, products, purchase-orders, deliveries, returns, stock, ledger-lines). No target names an obligation, entity, filing, risk or document.
- *Proposal* — Add V4 targets to the existing `DrilldownRegistry` (it is the declared single vocabulary; `DrilldownRegistryTest::the_two_registries_draw_from_one_vocabulary()` enforces that), and in the same commit (a) have a V4 metric or ReportDefinition name each one, because `no_target_is_registered_that_nothing_opens()` fails otherwise, (b) update docs/v3/DRILLDOWN_ARCHITECTURE.md's count-in-words and id list, and (c) extend the number-word list in that test past sixteen if needed. Note `DrilldownRegistry::$targets` has a `flush()` method, so a V4 target list can be swapped in tests.

**A new `app/Domain/Legal` module must be declared before it compiles green**

- *Searched for, not found* — `tests/Architecture/ModuleBoundaryTest::the_map_and_the_tree_hold_the_same_modules()` asserts `assertSame($this->modulesOnDisk(), array_keys(self::BOUNDARIES))` — a new directory under app/Domain with no row in the map fails immediately, with the message 'Add the new module here and to the table in ARCHITECTURE.md §2'. `a_module_imports_nothing_the_boundary_map_does_not_name()` then fails on every undeclared import, and the map is measured-not-aspirational so an over-stated row fails too.
- *Proposal* — Add the row(s) to `ModuleBoundaryTest::BOUNDARIES` and the table at ARCHITECTURE.md:74-92 in the same commit, listing exactly what the code imports (read with `grep -rhoP '^use App\\Domain\\\K[A-Za-z]+' app/Domain/Legal/`). Also add `Domain/Legal` to `FinancialEngineTest::ENGINE` only if the legal module genuinely aggregates money — its docblock says 'A sixth would need an argument, which is the point of the list'; prefer reading money through Intelligence/Analytics instead.

**An approval/review workflow primitive beyond the single-figure cash-plan log (V4 §12 reviewer assignment, accountant review, final approval; §2 'Workflow/approval capability (if absent or incomplete, implement shared reusable primitives)')**

- *Searched for, not found* — Searched the whole area and the migration list: the only propose→decide state machine is `PlanningAssumptionLog` over `cash_flow_assumptions` (status proposed/approved/rejected/withdrawn, decided_by, decided_at) — it is hardcoded to one company, one amount, one currency, one expected date and one direction, with no assignee, no stages and no reopen. `App\Domain\Intelligence\Reorder\DecisionLog` is a second, differently-shaped decision log. No generic approval, task or assignment table exists in database/migrations (all 80 filenames reviewed).
- *Proposal* — Build one shared approval primitive (subject type + subject id, stage, assignee, decision, decided_by/at, reopen invalidation) in a shared location, and migrate `PlanningAssumptionLog` and `Reorder\DecisionLog` onto it over time. V4 §2 explicitly forbids a legal-only workflow engine, and the two existing logs are the evidence that the primitive is genuinely absent rather than merely unused.

## Odoo adapters, sync, canonical mirror, read-only enforcement

### The ONLY surface any code may use to read Odoo. Read-only by construction: there is no write method on the interface, and ReadOnlyGuaranteeTest::the_provider_interface_offers_no_write_method asserts that create/write/unlink/call/execute/execute_kw/rpc never appear on it.

**Where** — backend/app/Domain/Odoo/Contracts/OdooProvider.php (interface). Implementations: backend/app/Domain/Odoo/Providers/Json2OdooProvider.php (real, 'json2'), backend/app/Domain/Odoo/Providers/MockOdooProvider.php (demo fixtures, 'mock').

**Entry point**

```
OdooProvider::searchRead(string $model, array $domain, array $fields, int $offset = 0, int $limit = 200, array $options = []): App\Domain\Odoo\DTO\OdooPage; ::searchCount(string $model, array $domain, array $options = []): int; ::read(string $model, array $ids, array $fields, array $options = []): array; ::readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array; ::fieldsGet(string $model, array $attributes = ['string','type','required','store','relation']): array; ::modelIsAvailable(string $model): bool; ::checkAccessRights(string $model, 'read'|'write'|'create'|'unlink' $operation): ?bool; ::version(): array; ::testConnection(): array; ::name(): string; ::isDemo(): bool
```

**V4 usage** — Every V4 read of Odoo (legal evidence, compliance attestations, document metadata) goes through this interface. $options supports exactly three keys: company_ids (list<int> of Odoo company ids), order (string), context (array). Do NOT add a method to this interface without also updating the registry/allowlist and ReadOnlyGuaranteeTest.

> **Caveat.** readGroup() passes $fields through UNNARROWED by capability (Json2OdooProvider::readGroup does not call narrowFields), unlike searchRead/read — a field Odoo 19 removed in a readGroup aggregate is a 500. FinancialReconciler lives with this; V4 aggregates must pre-narrow with CapabilityDiscovery::fieldsFor().

### Build a provider/client/breaker bound to ONE named Odoo account. This is the seam that fixed the cross-account data-corruption defect documented in docs/v3/MULTI_ODOO_ARCHITECTURE.md §2.

**Where** — backend/app/Domain/Odoo/ProviderFactory.php; wired in backend/app/Providers/OdooServiceProvider.php

**Entry point**

```
app(ProviderFactory::class)->for(OdooConnection $connection): OdooProvider; ->clientFor(OdooConnection $connection): OdooClient; ->breakerFor(OdooConnection $connection): CircuitBreaker
```

**V4 usage** — Any V4 job, command or service that reads Odoo must take an OdooConnection (or its id) and call ProviderFactory::for(). Copy the pattern in backend/app/Jobs/SyncOdooStep.php:96 and backend/app/Jobs/RefreshOdooCapabilities.php:74.

> **Caveat.** NEVER resolve `app(OdooProvider::class)` or `OdooConnection::active()` in V4 code that knows which account it means. `OdooConnection::active()` (app/Models/OdooConnection.php) returns the OLDEST active connection by id — with two accounts connected it silently answers about a different business. The container binding exists only for ambient callers (console defaults, the data-source badge).

### JSON-2 transport: POST {base}/json/2/{model}/{method} with Bearer key. Owns the three read-only layers, the SSRF guard, per-connection host approval, timeouts, exponential back-off with full jitter, error classification, circuit breaker and credential-redacted logging.

**Where** — backend/app/Domain/Odoo/OdooClient.php

**Entry point**

```
OdooClient::call(string $model, string $method, array $payload = []): mixed; ->apiCallCount(): int; ->resetApiCallCount(): void; OdooClient::summarise(array $diagnosis): string
```

**V4 usage** — V4 should not call this directly — go through OdooProvider. Reach for it only if V4 adds a new provider implementation (e.g. a JSON-RPC adapter for Odoo <19), in which case construct it via ProviderFactory::clientFor().

> **Caveat.** call() runs MethodAllowlist::assertAllowed → ModelRegistry::assertRegistered → MethodAllowlist::assertBodyIsClean BEFORE opening a socket (OdooClient.php:76-86). All three are enforced in the transport precisely so no caller can route around them. allow_redirects is false so a redirect cannot leave the allowlisted host.

### Read-only enforcement, layer 1 and layer 3: an explicit method allowlist (14 entries) and a recursive request-body scan for nested mutating calls smuggled into domain/context keys.

**Where** — backend/app/Domain/Odoo/MethodAllowlist.php

**Entry point**

```
MethodAllowlist::assertAllowed(string $model, string $method): void (throws App\Domain\Odoo\Exceptions\ForbiddenOdooMethod); ::isAllowed(string $method): bool; ::assertBodyIsClean(string $model, string $method, array $payload): void; constants ::READ_ONLY (14 methods), ::KNOWN_MUTATING (40 methods)
```

**V4 usage** — If V4 needs a method not on READ_ONLY (e.g. `get_views` is already there), adding it is a reviewable change that must also update the exact-list assertion in ReadOnlyGuaranteeTest::every_permitted_method_is_one_that_only_reads. Do not add pattern matching or a config override — the class deliberately has neither.

> **Caveat.** READ_ONLY is exactly: search, search_read, search_count, read, read_group, fields_get, name_search, web_search_read, web_read_group, search_fetch, has_access, check_access_rights, get_views, has_group. `check_access` is deliberately ABSENT (it is @api.private on Odoo 18/19, so its refusal was indistinguishable from a real 'no'). docs/v3/ODOO_COMPATIBILITY_MATRIX.md §4 still lists `check_access` and docs/ODOO_INTEGRATION.md §3 still says '13 of them' — both are wrong; the code and the test are right. The body scan inspects KEYS only (method, func, call, action, callback, procedure, *_method, *_call, *_action), never values, so ['state','=','cancel'] is not a false positive.

### Read-only enforcement, layer 2: only explicitly registered Odoo models are reachable at all. Also the single declaration of which fields each model is read with, split required/optional, plus tier, company_field, company_dependent, per_company_context and module.

**Where** — backend/app/Domain/Odoo/ModelRegistry.php (581 lines, 33 models)

**Entry point**

```
ModelRegistry::assertRegistered(string $model): void (throws OdooMappingException); ::isKnown(string $model): bool; ::get(string $model): ?array; ::all(): array; ::allFields(string $model): array; ::fieldsToRequest(string $model, array $availableFields): array; ::modelsForTier(string $tier): array; ::syncOrder(): array
```

**V4 usage** — Any new Odoo model V4 wants to read (or merely PROBE for) must get an entry here first — the transport refuses anything else. Note the existing precedent for probe-only models: tier 'probe' (ir.module.module) and tier 'discovery' (sale.subscription, sale.subscription.template, contract.contract, contract.line) are registered so they can be asked about, with required fields kept to id+name so a field rename cannot make the answer 'no'.

> **Caveat.** 33 registered models by tier: probe=1 (ir.module.module); core=8 (res.company, res.currency, res.currency.rate, account.account, account.journal, account.tax.group, account.tax, account.fiscal.position); master=6 (res.partner, uom.uom, sale.subscription.plan, product.category, product.product, product.template); transaction=8 (sale.order, sale.order.line, account.move, account.move.line, account.payment, account.partial.reconcile, purchase.order, purchase.order.line); inventory=6 (stock.warehouse, stock.location, stock.quant, stock.lot, stock.picking, stock.move); discovery=4. `account.account` carries per_company_context=true (code is computed from allowed_company_ids[0]); product.product and product.template carry company_dependent=['standard_price'].

### Capability detection: ask the connected Odoo what it actually exposes (fields_get + a search_count on an impossible id to prove readability), store it, and build every request from it. Also detects source-schema SHAPE CHANGES between probes.

**Where** — backend/app/Domain/Odoo/CapabilityDiscovery.php; model backend/app/Models/OdooCapability.php; table `odoo_capabilities` created in backend/database/migrations/2026_01_01_000200_create_odoo_tables.php, extended by 2026_12_19_090000_notice_when_an_odoo_model_changes_shape.php

**Entry point**

```
new CapabilityDiscovery(OdooProvider $provider, OdooConnection $connection); ->ensure(string $model): OdooCapability; ->discover(string $model): OdooCapability; ->isStale(OdooCapability $c): bool; CapabilityDiscovery::fieldsFor(string $model, OdooCapability $c): array; ::assertQueryable(string $model, OdooCapability $c, array $domain, string $order): void; ::invalidate(OdooConnection $c): int. On the model: OdooCapability::hasField(string $field): bool; ->presentFields(array $candidates): array
```

**V4 usage** — Every V4 sync step must begin with ->ensure($model) and build its field list with ::fieldsFor() and validate its domain/order with ::assertQueryable() — exactly as SyncRunner::run() (line ~167) and ::paginate() do. This is how a V4 feature degrades gracefully on a database that lacks a module instead of fabricating a value.

> **Caveat.** Table `odoo_capabilities` is unique on (odoo_connection_id, model). Columns: available, readable, fields jsonb (name => {type,string,required,store,relation}), missing_fields jsonb, notes, probed_at, fields_signature, shape_change jsonb, shape_changed_at. TTL is config('odoo.capability_ttl_hours', 24). Discovery NEVER falls back to the static registry list — if it fails the step fails (CapabilityDiscovery docblock, and Odoo19SyncCompatibilityTest::a_failed_discovery_requests_nothing_rather_than_the_static_field_list). fields_signature digests field NAMES only, deliberately not definitions.

### The canonical mirror identity: every mirrored row is identified by the PAIR (odoo_connection_id, odoo_id). This is the exact column pair that disambiguates source ids between multiple Odoo accounts.

**Where** — UNIQUE(['odoo_connection_id','odoo_id']) declared 28 times across backend/database/migrations/2026_01_01_000300_create_company_currency_tables.php:36, 2026_01_01_000400_create_partner_product_tables.php:49,70,129, 2026_01_01_000500_create_sales_tables.php:51,93, 2026_01_01_000600_create_accounting_tables.php:25,46,97,139,178,202,257,287, 2026_01_01_000700_create_inventory_tables.php:24,47,66,98,124,156, 2026_01_01_000800_create_purchase_tables.php:47,83, 2026_12_14_100000_create_tax_tables.php:56,121,145,185, 2026_12_16_140000_create_units_of_measure.php:68, 2026_12_18_090000_mirror_odoo_subscriptions.php:67

**Entry point**

```
App\Domain\Sync\Mappers\BaseMapper::uniqueBy(): array returns ['odoo_connection_id', 'odoo_id']; BaseMapper::envelope(array $record, OdooConnection $connection): array returns odoo_connection_id, odoo_id, odoo_write_date, synced_at, created_at, updated_at
```

**V4 usage** — Every V4 mirror table MUST carry odoo_connection_id (foreignId, constrained, cascadeOnDelete), unsignedBigInteger odoo_id, and UNIQUE(['odoo_connection_id','odoo_id']); every V4 mapper extends BaseMapper and spreads ...$this->envelope($record, $connection) as the first element of its returned row.

> **Caveat.** Three mappers deliberately deviate and V4 should know why before copying: CurrencyMapper::uniqueBy() = ['odoo_connection_id','code']; CurrencyRateMapper::uniqueBy() = ['odoo_connection_id','currency_code','company_key','rate_date'] (company_key is a Postgres STORED generated column COALESCE(company_id,0) — see 2026_12_13_180000_fix_currency_rate_upsert_key.php and 2026_12_16_230000_namespace_exchange_rates_by_account.php, because two NULLs are not equal in SQL and the key held for no row). Tests/Architecture/MapperScopeTest.php forbids any DB::table lookup in app/Domain/Sync that filters on odoo_id without also constraining odoo_connection_id.

### The mapper contract: pure Odoo-record-to-local-row translation, with batched reference preloading. 31 concrete mappers exist.

**Where** — backend/app/Domain/Sync/Mappers/Mapper.php (interface), BaseMapper.php (abstract), and 31 concrete mappers in the same directory

**Entry point**

```
Mapper::model(): string; ::table(): string; ::uniqueBy(): array; ::preload(array $records, ReferenceResolver $resolver): void; ::map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array (null skips the record). Protected helpers on BaseMapper: envelope(), idsOf(array $records, string $field): array
```

**V4 usage** — A V4 mapper is a `final class XMapper extends BaseMapper`, declaring model()/table(), overriding preload() to warm the ReferenceResolver, and returning [...$this->envelope(...), ...columns] from map(). Imitate backend/app/Domain/Sync/Mappers/PartnerMapper.php (simple master) or InvoiceLineMapper.php (child row with a static domain()).

> **Caveat.** map() must THROW only for a record it genuinely cannot write (that becomes a sync_errors row, holds the checkpoint and makes the step `partial`); return null for a record it deliberately declines (counted as skipped only). SyncRunner::writePage() distinguishes the two. tests/Architecture/MapperFieldContractTest.php asserts every $record['x'] a mapper reads is a field ModelRegistry requests (except __company_id, __connection_id, __context_company_id).

### The step registry: which mapper runs, in which order, over which extra domain. 30 steps over 27 distinct models (account.move read twice, account.move.line three times, over disjoint domains).

**Where** — backend/app/Domain/Sync/MapperRegistry.php

**Entry point**

```
MapperRegistry::steps(): array of {key, model, mapper, domain, tier}; ::step(string $key): ?array; ::keys(): array; ::keysForTier(string $tier): array
```

**V4 usage** — A V4 sync step is one entry added here, placed after the steps whose rows it references (the array order IS the chain order). If the V4 mapper declares a static domain(), reference it here — SyncDomainTest::a_mapper_that_declares_a_domain_is_asked_with_it fails if you restate the domain inline instead.

> **Caveat.** Current 30 step keys: companies, currencies, currency_rates, accounts, journals, tax_groups, taxes, fiscal_positions, partners, units_of_measure, product_categories, products, subscription_plans, warehouses, locations, lots, sales_orders, sales_order_lines, purchase_orders, purchase_order_lines, invoices, accounting_entries, ledger_lines, invoice_items, invoice_taxes, payments, reconciliations, shipments, stock_moves, quants. Adding a step also requires: a sync_checkpoints row (auto-created), a Horizon-visible lane (SyncLane), a ConnectionRetention::SCOPED_TABLES entry, a DataSource::MIRROR_TABLES entry, and a tests/Fixtures/odoo19/fields_get.json entry.

### The sync engine: paged read, keyset resume, overlapping window, idempotent upsert, checkpoint advance, mapper-failure recording, per-company-dependent second pass, and deletion marking.

**Where** — backend/app/Domain/Sync/SyncRunner.php (1186 lines)

**Entry point**

```
new SyncRunner(OdooConnection $connection, OdooProvider $provider); ->run(string $stepKey, string $mode = 'incremental', ?int $pageLimit = null, ?int $syncRunId = null): SyncJob; ->stats(): array. Modes: 'initial' | 'incremental' | 'backfill' | 'reconcile'.
```

**V4 usage** — V4 must call this, never re-implement paging. Everything V4 needs per step is already here once the step is in MapperRegistry. The job row it returns carries records_read/written/skipped/inserted/updated/removed/restored, pages_processed, api_calls, window_start/end, truncated, skipped_sample and stage.

> **Caveat.** Keyset resume only applies when the capability set carries write_date ($order === 'write_date asc, id asc', SyncRunner.php:244 and :340). A model without write_date is still walked by LIMIT/OFFSET and has only the overlapping window as mitigation. The cursor is (boundary second + consumed ids), not (write_date,id) — see ::after(), ::resumeOffset(), ::cursorOf(); past config('odoo.resume_id_limit', 5000) ids in one second it degrades to a positional resume. The checkpoint advances to the run's START time, not to now. tests/Architecture/IntegrationDocTest.php pins these two source lines verbatim — a V4 refactor of them breaks that test by design.

### Incremental cursor / checkpoint model, including per-step cadence, staleness and the 'full import' provenance latch.

**Where** — backend/app/Models/SyncCheckpoint.php; table `sync_checkpoints` in database/migrations/2026_01_01_000900_create_ops_tables.php:116, re-keyed in 2026_12_13_200000_fix_sync_checkpoint_key.php, extended in 2026_12_16_200000_odoo_19_sync_compatibility.php and 2026_12_16_210000_sync_data_completeness.php

**Entry point**

```
SyncCheckpoint::intervalSeconds(): int; ->isStale(): bool; ->isDue(): bool; ->ageSeconds(): ?int; ->connection(): BelongsTo; ->company(): BelongsTo. Reset helpers: App\Domain\Sync\SyncCursors::reset(OdooConnection $c): int and ::resetStep(OdooConnection $c, string $stepKey): int
```

**V4 usage** — V4 needs no new cursor table. If a V4 migration adds a column to an existing mirror table, call SyncCursors::resetStep($connection, $stepKey) so the step re-reads its model whole and backfills the column — incremental sync reads by write_date and will otherwise never touch untouched history.

> **Caveat.** UNIQUE is (odoo_connection_id, step_key, company_key) where company_key is `bigint GENERATED ALWAYS AS (COALESCE(company_id, 0)) STORED`, NOT (odoo_connection_id, step_key, company_id). `cursor_odoo_id` was dropped by 2026_12_13_150000_drop_dead_sync_cursor_column.php and is not wanted back. Interval precedence: per-checkpoint interval_seconds override > config('odoo.intervals')[model] > connection.min_sync_interval_seconds floor.

### Queued execution: one step per job, one cycle as an ordered Bus::chain, per-account queue lanes, per-account concurrency slots, and a dropped-chain-link watchdog.

**Where** — backend/app/Jobs/SyncOdooStep.php, RunOdooSyncCycle.php, RunPostSyncPasses.php, RefreshOdooCapabilities.php, VerifySyncCompleteness.php, ReconcileOdooFinancials.php; backend/app/Domain/Sync/SyncLane.php; ConnectionConcurrency.php; schedule in backend/routes/console.php

**Entry point**

```
SyncOdooStep::dispatch(int $connectionId, string $stepKey, string $mode = 'incremental', ?int $syncRunId = null); RunOdooSyncCycle::dispatch(int $connectionId, ?array $stepKeys = null, string $mode = 'incremental', bool $onlyDue = true, bool $failedOnly = false, ?int $syncRunId = null); RunOdooSyncCycle::dispatchForEveryActiveConnection(string $mode, bool $onlyDue): array; SyncLane::for(OdooConnection): string; ::forId(int $connectionId): string; ::assign(OdooConnection): string; ConnectionConcurrency::acquire(OdooConnection $c, ?int $ttlSeconds = null): ?Lock; ::slots(OdooConnection): int
```

**V4 usage** — A V4 job that reads Odoo must: call $this->onQueue(SyncLane::forId($connectionId)) in its constructor, set tries = 1, implement ShouldBeUnique with uniqueId() carrying the connection id and uniqueFor() matching its timeout, and take a ConnectionConcurrency slot (skipping — not failing — when none is free). Copy SyncOdooStep verbatim.

> **Caveat.** SyncLane::LANES is ['sync','sync-2','sync-3','sync-4'] and tests/Architecture/SyncLaneTest.php asserts every lane appears in config('horizon.defaults.supervisor-sync.queue') — a V4 lane that no supervisor reads is a job that never runs and never fails. tests/Architecture/QueueNameTest.php, QueueTimeoutTest.php and UniqueJobExpiryTest.php also constrain new jobs. Scheduler: incremental fan-out everyMinute, reconcile dailyAt 03:17 Asia/Kuwait, odoo:discover --all weeklyOn(1,'02:05').

### Odoo-id to local-primary-key resolution, batched and connection-scoped. The only sanctioned way for a mapper to follow a reference.

**Where** — backend/app/Domain/Sync/Support/ReferenceResolver.php

**Entry point**

```
new ReferenceResolver(int $connectionId); ->preload(string $table, array $odooIds): void; ->resolve(string $table, ?int $odooId): ?int; ->resolveMany(string $table, array $odooIds): array; ->connectionId(): int; ->forget(string $table): void; ->flush(): void
```

**V4 usage** — V4 mappers call ->preload() in preload() and ->resolve() in map(). Where a V4 mapper needs several columns of the parent row (not just its id), it must build its own statement scoped with ->connectionId() — that is exactly what MapperScopeTest permits and checks for.

> **Caveat.** An unresolvable reference returns null, never 0 and never a guess; the row is written with a null FK and the denormalised *_odoo_id kept so the link repairs on the next pass (PostSyncPasses::relinkReferences()). The in-memory cache lives for the life of one SyncRunner pass.

### Safe coercion of Odoo's wire format (unset = boolean false for any type; many2one = [id, label] or false; naive UTC datetime strings; numbers as int/float/string).

**Where** — backend/app/Domain/Sync/Support/OdooValue.php; country mapping in backend/app/Domain/Sync/Support/CountryCodes.php

**Entry point**

```
OdooValue::id(mixed): ?int; ::label(mixed): ?string; ::string(mixed, ?string $default = null): ?string; ::bool(mixed, bool $default = false): bool; ::int(mixed, ?int $default = null): ?int; ::decimal(mixed, string $default = '0'): string; ::nullableDecimal(mixed): ?string; ::dateTime(mixed): ?CarbonImmutable; ::date(mixed): ?string; ::currencyCode(mixed, ?string $default = null): ?string; ::countryCode(mixed): ?string
```

**V4 usage** — Every V4 mapper reads record values through these, never by touching $record['x'] directly. Money is a decimal STRING (Brick\Math downstream), never a float — tests/Architecture/FinancialEngineTest.php enforces that across five layers.

> **Caveat.** OdooValue::bool($v, true) is how an absent optional field stays at the mapper's own default rather than becoming false — the pattern that migration 2026_12_14_210000_an_unknown_transfer_status_is_not_a_false_one.php and 2026_12_15_090000_an_unread_tax_rate_is_not_a_zero_rate.php exist to protect. V4 must keep 'unknown' distinct from 'false'/'zero'.

### Deletion detection. Incremental sync cannot see a deletion, so a full `reconcile` pass marks removed_at on rows Odoo no longer returns and clears it on rows that come back. Nothing is deleted locally.

**Where** — SyncRunner::openSeenTable()/recordSeen()/markRemoved() in backend/app/Domain/Sync/SyncRunner.php:400-517; backend/app/Models/Concerns/MirrorsOdoo.php; backend/app/Models/Scopes/PresentInOdooScope.php; migrations 2026_12_13_220000_mark_records_removed_from_odoo.php and 2026_12_28_100000_the_removed_at_index_only_has_to_find_the_removed.php

**Entry point**

```
Trait: use App\Models\Concerns\MirrorsOdoo; gives Model::withRemoved(): Builder and ::onlyRemoved(): Builder and installs PresentInOdooScope as a global scope
```

**V4 usage** — A V4 mirror table that needs deletion detection gets a nullable timestampTz removed_at with a PARTIAL index `(removed_at) WHERE removed_at IS NOT NULL`, and its model uses MirrorsOdoo. SyncRunner then handles it with no change: markRemoved() is driven by Schema::hasColumn($mapper->table(), 'removed_at').

> **Caveat.** Marking only happens when mode === 'reconcile' AND $pageLimit === null AND the table has removed_at (SyncRunner.php:255). A pass that returned zero ids marks nothing and logs sync.reconcile_returned_nothing instead. tests/Architecture/SchemaIndexTest.php::every_removed_at_index_is_partial will fail a plain btree. 22 tables carry removed_at today; 9 mirror tables do NOT (see gaps).

### Structural source-to-mirror verification: for every step, Odoo's search_count over the step's own domain and company scope versus the mirror's distinct rows, plus id-by-id comparison under 50,000 records.

**Where** — backend/app/Domain/Sync/CompletenessVerifier.php; model backend/app/Models/SyncCompletenessCheck.php; table `sync_completeness_checks` in database/migrations/2026_12_16_210000_sync_data_completeness.php:67

**Entry point**

```
new CompletenessVerifier(OdooProvider $provider, OdooConnection $connection); ->verify(?array $stepKeys = null, bool $compareIds = true, bool $perCompany = true): array{batch_id: string, rows: list<SyncCompletenessCheck>}; CompletenessVerifier::classify(int $missing, int $unexpected, bool $fullImport, bool $failing, bool $running): string; constants ::STATES, ::ID_LIMIT = 50000
```

**V4 usage** — A V4 step added to MapperRegistry is verified automatically — no new verifier. V4 reads its results from `sync_completeness_checks` (never by calling Odoo from a screen). Statuses: complete, incomplete, incremental_only, diverged, in_progress, failed, access_restricted, unavailable, unverifiable.

> **Caveat.** A table with no odoo_id/odoo_connection_id column is written as `unverifiable` with a note, not skipped — so a V4 table keyed by a natural key will show up as unverifiable rather than silently absent. A count that could not be obtained is never written as zero.

### Financial reconciliation: for each of eight measures, one read_group aggregate from Odoo versus one sum() from the mirror, inside one company, one currency and one period. Bounded (20 units per pass) and resumable.

**Where** — backend/app/Domain/Reconciliation/FinancialReconciler.php (646 lines), FinancialMeasure.php (295 lines), DiscrepancyReport.php, ComparisonNote.php; models backend/app/Models/ReconciliationRun.php and ReconciliationCheck.php; tables in database/migrations/2026_12_19_120000_record_what_odoo_and_the_mirror_each_make_the_money_add_up_to.php

**Entry point**

```
FinancialReconciler::plan(OdooConnection $connection, ?array $measures = null, ?string $from = null, ?string $to = null, ?int $requestedBy = null): ReconciliationRun (static, no provider needed); new FinancialReconciler(OdooProvider $provider, OdooConnection $connection); ->pass(ReconciliationRun $run, int $budget = self::BUDGET): array{done:int, remaining:int, complete:bool}; FinancialMeasure::all(): array; ::get(string $key): ?array; ::keys(): array; ::models(): array
```

**V4 usage** — If a V4 legal/compliance figure must be reconciled against Odoo, add a measure to FinancialMeasure::all() — the declaration carries both sides of the question (model, sum_field, source_domain, source_date_field, group_by_currency, kind, unit, local_table, local_column, local_date_column, metrics) so the two can never drift apart. Do NOT write a second reconciler.

> **Caveat.** Statuses are agrees, differs, source_unavailable, access_restricted, unverifiable, not_attempted — there is no 'reconciled: true' and no score, by design (§31 forbids changing either side to make the comparison pass). reconciliation_checks is unique on (batch_id, measure, company_id, currency_code, period_start). TAXES uses an SQL EXPRESSION as local_column ('amount_total_signed - t.amount_untaxed_signed'), so V4 must not assume local_column is a bare column name. MAX_MONTHS = 36.

### Data Quality Center: 26 declarative checks over the mirror and the sync bookkeeping, each returning findings with evidence, remediation (en+ar) and a retry answer. None of them calls Odoo.

**Where** — backend/app/Domain/Quality/QualityRegistry.php, QualityCheck.php, MirrorCheck.php, Finding.php, QualityCenter.php, QualityScope.php, QualityCache.php and 26 classes in app/Domain/Quality/Checks/

**Entry point**

```
QualityRegistry::all(): array<string, class-string<QualityCheck>>; interface QualityCheck::key(): string, ::dataset(): string, ::permission(): ?string, ::affectedMetrics(): array, ::run(QualityScope $scope): array<Finding>; abstract MirrorCheck provides confirmed()/warning()/unknown()/clean()
```

**V4 usage** — A V4 compliance condition is a new `final class X extends MirrorCheck` plus one line in QualityRegistry::all(). It must read the mirror and the platform's own bookkeeping, never Odoo (opening the page must stay free of cost to the owner's server).

> **Caveat.** A check MUST return a HEALTHY finding when it looked and found nothing and an UNKNOWN finding when it could not look — never an empty list, which is how 'do not convert a failed check into a healthy result' gets broken by accident. tests/Architecture/DataQualityCoverageTest.php asserts every §30 condition has a check and no quality score/percentage is published.

### Connection retention and purge: the complete inventory of every table keyed by odoo_connection_id, in cascade-safe delete order, with a model `deleting` guard.

**Where** — backend/app/Domain/Odoo/ConnectionRetention.php; guard registered in app/Providers/OdooServiceProvider.php::boot(); test tests/Feature/Odoo/ConnectionRetentionTest.php

**Entry point**

```
ConnectionRetention::inventory(OdooConnection $c): array; ::holdsData(OdooConnection $c): bool; ::purge(OdooConnection $c): array; ::assertSafeToDelete(OdooConnection $c): void; constants ::SCOPED_TABLES, ::CONNECTION_RECORD_TABLES, ::CONNECTION_FILTER_TABLES, ::LOCAL_CONFIGURATION_TABLES
```

**V4 usage** — MANDATORY for any V4 table carrying odoo_connection_id: add it to the correct constant, in an order that places it BEFORE any table whose cascade would take it (the file documents two existing instances of exactly that: subscription_observations before sales_orders, reconciliation_checks before companies).

> **Caveat.** ConnectionRetentionTest::the_table_list_covers_every_table_keyed_by_a_connection compares these constants against the live schema — a V4 table omitted from all four lists is a red test, by design. 39 foreign keys reference odoo_connections.id and all cascade; `companies` has 33 more cascading keys of its own.

### Post-sync passes: work that can only be done once a whole model has landed. Idempotent, cheap, run after each cycle.

**Where** — backend/app/Domain/Sync/PostSyncPasses.php (489 lines); job app/Jobs/RunPostSyncPasses.php

**Entry point**

```
new PostSyncPasses(OdooConnection $connection); ->runAll(): array. Individual passes: recomputeLocationTree(), assignBrands(), refreshDenormalisedDates(), rebuildRateCalendar(), normaliseUnitTree(), nameUnitReferences(), relinkReferences(), observeSubscriptions(); plus static seedBrandsFromSkuPrefixes(OdooConnection): int
```

**V4 usage** — Any V4 derivation that needs a whole model present (a cross-document link, a denormalised date, a derived classification) belongs as a new public method here plus one line in runAll() — not as a new job and not inside a mapper.

> **Caveat.** relinkReferences() is what repairs the null FKs a mapper left behind, so a V4 mapper is allowed to write null FKs and rely on this. refreshDenormalisedDates() is the existing place for carried-down dates.

### Append-only OBSERVATION of state Odoo keeps no history of, with a separate runs table so 'nothing changed' and 'nobody looked' are different answers, and a published coverage boundary.

**Where** — backend/app/Domain/Sync/SubscriptionObserver.php; tables `subscription_observations` and `subscription_observation_runs` plus odoo_connections.subscription_history_from in database/migrations/2026_12_18_110000_observe_what_each_subscription_is_worth_over_time.php

**Entry point**

```
new SubscriptionObserver(OdooConnection $connection); ->observe(): array{observed: bool, observed_on: ?string, subscriptions: int, written: int, reason: ?string} — invoked via PostSyncPasses::observeSubscriptions()
```

**V4 usage** — THIS IS THE PATTERN V4 LEGAL EVIDENCE SHOULD EXTEND. Odoo keeps no history of most states, so a V4 'what did this document look like on date X' capability must be an observation (unique on (subject_id, observed_on), nothing backfilled, a runs table recording every day the observer ran even when it saw nothing, and a *_history_from coverage boundary on odoo_connections) rather than a fabricated reconstruction.

> **Caveat.** The migration's own docblock records that `mail.tracking.value` — Odoo's field-change log, the obvious source for real history — is deliberately NOT in the read allowlist and would not carry it reliably. V4 must not assume Odoo can be asked for change history.

### Which account's figures are on screen: demo, live, or a mixture after a provider switch that left demo rows behind.

**Where** — backend/app/Domain/Sync/DataSource.php

**Entry point**

```
DataSource::describe(): array{provider, state:'demo'|'live'|'mixed'|'unknown', is_demo, live_since, connections}; ::isDemo(): bool; ::liveSince(OdooConnection $c): ?CarbonImmutable; ::residue(OdooConnection $c, ?CarbonImmutable $liveSince = null, ?array $tables = null): array<string,int>; ::forget(OdooConnection $c): void; constant ::MIRROR_TABLES (31 tables)
```

**V4 usage** — A V4 mirror table must be added to DataSource::MIRROR_TABLES or its demo residue is invisible to the badge and to the residue report. Any V4 screen stating a figure must carry the state this returns.

> **Caveat.** Residue detection depends on the table stamping synced_at — BaseMapper::envelope() does this, so a V4 mapper gets it for free, but a V4 table written by anything other than a mapper must stamp it itself.

### Per-account scoping as a security boundary for mirrored data, and the removed-from-Odoo scope.

**Where** — backend/app/Models/Concerns/CompanyScoped.php, ConnectionScoped.php, MirrorsOdoo.php; app/Models/Scopes/CompanyScope.php, ConnectionScope.php, PresentInOdooScope.php; context in app/Domain/Access/CompanyContext.php

**Entry point**

```
use App\Models\Concerns\CompanyScoped; (needs a company_id column) or use ConnectionScoped; (for tables with no company at all). Escape hatches: Model::withoutCompanyScope(), ::withoutConnectionScope(), ::withRemoved() — sync engine only.
```

**V4 usage** — Every V4 mirror model must use CompanyScoped when it has company_id, ConnectionScoped when it does not, and MirrorsOdoo when it has removed_at. Both scopes FAIL CLOSED (whereRaw('1 = 0')) for a caller with no resolved scope.

> **Caveat.** Currently 30 models use CompanyScoped, 24 use MirrorsOdoo, and exactly ONE (ProductCategory) uses ConnectionScoped. tests/Architecture/HttpCompanyScopeTest.php holds the HTTP layer to the scope.

### Network destination control: an SSRF guard with request-time DNS re-resolution, plus a SEPARATE per-connection host approval record.

**Where** — backend/app/Domain/Odoo/Support/HostGuard.php (357 lines), app/Domain/Odoo/HostApprovals.php, app/Models/OdooHostApproval.php; table in database/migrations/2026_12_17_140000_record_which_host_each_odoo_account_was_approved_for.php

**Entry point**

```
HostGuard::fromConfig(): self; ->assertSafe(string $url): void (throws UnsafeOdooHostException); HostApprovals::assertApproved(OdooConnection $c, string $url): void; ::isApproved(); ::covering(); ::approve(); ::revoke(); ::describe(); ::hostOf(string $url): string
```

**V4 usage** — V4 needs nothing new here — OdooClient::call() already runs both per request. Do not cache either answer: both are deliberately re-checked per request so a repointed DNS record or a revoked approval takes effect on the next call, not the next save.

> **Caveat.** config('odoo.allowed_hosts') defaults to EMPTY and refuses every host, deliberately. tests/Architecture/NoLiveOdooHostTest.php forbids any runtime file naming a real tenant and forbids a default endpoint or allowlist.

### Demo/fixture provider that answers real Odoo domain semantics (including dotted paths) so demo mode drives the same pipeline as live, plus the Odoo 19 field-map fixture.

**Where** — backend/app/Domain/Odoo/Providers/MockOdooProvider.php, app/Domain/Odoo/Support/FixtureStore.php, app/Domain/Odoo/Support/DomainEvaluator.php, app/Domain/Odoo/Fixtures/DemoDatasetGenerator.php (1983 lines); fixture tests/Fixtures/odoo19/fields_get.json (28 models); generator command app/Console/Commands/GenerateDemoDataset.php

**Entry point**

```
MockOdooProvider implements the full OdooProvider contract against FixtureStore::records(string $model); a model absent from the fixtures answers fields_get with a 404-shaped OdooPermissionException, exactly as JSON-2 does for an uninstalled module
```

**V4 usage** — A V4 model must be added to BOTH the demo fixtures (DemoDatasetGenerator) and tests/Fixtures/odoo19/fields_get.json, or every V4 test runs against a model the mock reports as not installed.

> **Caveat.** tests/Architecture/SyncDomainTest.php::every_dotted_domain_path_is_one_the_mock_can_resolve fails if a V4 step's domain uses a dotted path (e.g. location_id.usage) the DomainEvaluator has no mapping for — the mock holds a many2one as [id,label] only, so an unmapped dotted path silently matches nothing.

### Credential and message redaction applied to everything persisted or logged, enforced by a source scan.

**Where** — backend/app/Domain/Support/Redactor.php; enforced by tests/Feature/Odoo/ReadOnlyGuaranteeTest.php::no_exception_message_is_kept_without_passing_through_the_redactor

**Entry point**

```
Redactor::string(string $message): string; Redactor::array(array $payload): array
```

**V4 usage** — Every V4 site that stores or logs $e->getMessage() must wrap it in Redactor::string() (or mark the line @redaction-exempt with a reason in the comment immediately above). The test walks all of app/ and reads the whole statement, not the line, so a formatter-split call still passes.

> **Caveat.** Only `Redactor::` and `safeToShow(` count as having handled it; anything weaker needs an in-place @redaction-exempt marker.

### Operator verification that the Odoo-side integration user genuinely cannot write — the advisory FOURTH check, explicitly not a layer.

**Where** — backend/app/Console/Commands/OdooVerifyReadonly.php; Json2OdooProvider::checkAccessRights() and ::couldNotBeAsked(); test tests/Feature/Odoo/ReadOnlyVerificationCommandTest.php and tests/Feature/Odoo/AccessCheckFallbackTest.php

**Entry point**

```
php artisan odoo:verify-readonly {--connection=} {--all} {--mark}
```

**V4 usage** — V4 should cite this command (not the three layers) as the answer to 'is the API key itself read-only?' in any compliance narrative, and should keep the distinction the code makes: the three layers mean nothing ever asks Odoo to write; only this command would catch a write-capable key.

> **Caveat.** Returns null for 'could not be asked' (missing method, @api.private refusal, company-scope refusal, transport failure) and a boolean only where Odoo actually answered. It is NOT scheduled — grep of routes/console.php shows no odoo:verify-readonly entry — so nobody is obliged to run it.

### Operational entry points V4 can reuse instead of writing new ones.

**Where** — backend/app/Console/Commands/ (OdooSync, OdooDiscover, OdooVerifyCompleteness, OdooVerifyReadonly, OdooTestConnection, OdooInstallKey, OdooSyncStatus, OdooDataSource, OdooKeyReminders); HTTP in app/Http/Controllers/Api/V1/Admin/SyncController.php, OdooConnectionController.php, ReconciliationController.php, DataQualityController.php; routes in backend/routes/api.php:1075-1168

**Entry point**

```
php artisan odoo:sync {--connection=} {--all} {--step=*} {--mode=incremental|initial|backfill|reconcile} {--pages=} {--skip-post} {--reset-mirror}; odoo:discover {--connection=} {--all} {--json}; odoo:verify-completeness {--connection=} {--all} {--step=*} {--no-ids} {--no-companies} {--json}. HTTP: GET/POST admin/sync/{status,errors,errors/resolve,run,discover,verify,completeness,cadence}, admin/reconciliation/{run,,export}, admin/data-quality, admin/odoo/{connection}/*
```

**V4 usage** — A V4 step is reachable through all of these with no new command or endpoint, via --step=<newkey>. New admin endpoints must follow the existing permission split: admin.view_sync_health to READ, admin.run_sync (+ throttle:sync) to SPEND the owner's Odoo capacity, admin.manage_odoo + two_factor (+ reauth for destructive) to change the connection.

> **Caveat.** tests/Architecture/LayeringTest.php::the_http_layer_does_not_call_odoo_directly allows exactly three HTTP files to import App\Domain\Odoo: OdooConnectionController.php, SyncController.php and Http/Middleware/OdooRequestGuard.php — and that third file DOES NOT EXIST (app/Http/Middleware/ contains no OdooRequestGuard.php), so the allowlist entry is stale. A V4 controller that needs the Odoo layer must be added to that list deliberately.

### Conventions a new V4 file in this area must follow

**Layout.** Odoo transport and knowledge live in `backend/app/Domain/Odoo/` (Contracts/, DTO/, Exceptions/, Fixtures/, Providers/, Support/). Mirror-filling lives in `backend/app/Domain/Sync/` (Mappers/, Support/). Comparison lives in `backend/app/Domain/Reconciliation/`. Checks live in `backend/app/Domain/Quality/Checks/`. Eloquent models are flat in `backend/app/Models/` with scoping traits in `Concerns/` and global scopes in `Scopes/`. Queued work is flat in `backend/app/Jobs/`. Commands are flat in `backend/app/Console/Commands/` with shared option handling in `Concerns/TargetsOdooConnections.php`.

**Module boundaries are measured, not aspirational.** `tests/Architecture/ModuleBoundaryTest.php::BOUNDARIES` declares each module's dependencies and FAILS IN BOTH DIRECTIONS — an undeclared import is red, and a declared dependency the module no longer has is also red. Current rows that matter: `Odoo => ['Business']`, `Sync => ['Business','Money','Odoo','Tax']`, `Reconciliation => ['Money','Odoo','Sync']`, `Quality => ['Analytics','Business','Money','Odoo','Reconciliation','Tax']`. A new V4 module needs its own row, and the row must match the imports exactly. `tests/Architecture/LayeringTest.php` adds three hard rules: `Domain/Business`, `Domain/Access` and `Models` may not import `App\Domain\Odoo\*` or `App\Domain\Sync\*`; only `Domain/Odoo/` may open an outbound request that looks like Odoo (both `Http::` facade and injected `Http\Client\Factory` idioms are detected); and only three HTTP files may import the Odoo layer.

**File style.** `<?php`, blank line, `declare(strict_types=1);`, blank line, `namespace`, imports, then a class-level docblock. Classes are `final` unless deliberately extended (`BaseMapper`, `MirrorCheck` are abstract). Constructor property promotion with `private readonly`. Typed everything, including array shapes in `@param`/`@return` phpdoc. Money is a decimal string via `Brick\Math`, never a float.

**Comment culture — this is the most load-bearing convention in the repository.** Every non-obvious decision carries a docblock or inline comment that names the DEFECT it prevents, often with the reproduction, the migration filename, or the test method that pins it. See `OdooClient::call()` lines 76-86 (three numbered layers, each naming the test that proves the line is in the transport and not just the rule), `ProviderFactory`'s docblock (the exact corrupted row `conn=2 odoo_id=1 name='Company read from Test'`), `SyncRunner`'s three numbered guarantees, and `MethodAllowlist`'s note on why `check_access` is absent. A V4 class that silently does the right thing without saying which wrong thing it replaces will read as out of place here.

**Migration naming.** Migrations are named as sentences describing the decision, not the mechanism: `2026_12_13_220000_mark_records_removed_from_odoo.php`, `2026_12_16_230000_namespace_exchange_rates_by_account.php`, `2026_12_28_090000_four_image_columns_no_writer_was_ever_built_for.php`. Each carries a long docblock explaining why. Schema conventions: `jsonb` (not `json`) for new payloads, `timestampTz` for new timestamps, `foreignId(...)->constrained()->cascadeOnDelete()` for odoo_connection_id, explicit `$table->index([...])` for every query path, and a working `down()`.

**Test naming.** Test methods are full sentences: `the_client_itself_refuses_a_mutating_method_and_sends_nothing`, `a_model_the_registry_does_not_name_is_refused_by_the_transport`, `every_record_key_a_mapper_reads_is_requested_from_odoo`. Use `#[Test]` attributes, not `test` prefixes.

…

### What a careless implementer would duplicate here

**1. Writing a second Odoo client.** The highest-cost mistake available. `OdooClient` is the only place that holds the decrypted API key, the three read-only layers, the SSRF guard, the per-connection host approval, the circuit breaker, the retry policy and the redacted log line. A V4 "LegalOdooClient" or a direct `Http::post($connection->base_url.'/json/2/...')` would have none of them — and `tests/Architecture/LayeringTest.php::only_the_odoo_layer_makes_an_outbound_odoo_request` detects both the `Http::` facade and an injected `Illuminate\Http\Client\Factory` whenever the file also mentions `base_url`, `json/2/`, `OdooConnection` or `X-Odoo-Database`. Use `ProviderFactory::for($connection)`.

**2. Adding a method to the provider contract instead of using `searchRead`/`readGroup`.** Fetching attachment bytes is the one case in V4 where a genuinely new provider method may be needed. Everything else — document metadata, tax configuration, journal history, aggregates — is `searchRead`/`searchCount`/`readGroup` with a domain. A new method on `OdooProvider` must be mirrored in `Json2OdooProvider`, `MockOdooProvider`, `tests/Support/RecordingProvider.php`, `tests/Support/TableOdooProvider.php` and `tests/Feature/Sync/Support/Odoo19KeysetProvider.php`, and must not be a generic `call()`/`execute()` — `ReadOnlyGuaranteeTest::the_provider_interface_offers_no_write_method` forbids exactly those names, because "a generic call method is how a read-only integration becomes a writable one by accident".

**3. Writing a V4 sync loop.** `SyncRunner::run()` is 1186 lines of paging, keyset resume, overlapping window, idempotent upsert, failure accounting and checkpoint arithmetic, with three separate defects it exists to prevent documented in its own docblock. A V4 "EvidenceSyncService" that pages Odoo itself will re-introduce the offset-paging record loss the keyset resume fixed, and `tests/Architecture/IntegrationDocTest.php` will not notice because it only pins `SyncRunner`. One `MapperRegistry::steps()` entry gets V4 the entire engine. Use `SyncRunner`; if a step needs behaviour the runner lacks, extend the runner.

**4. Keying a V4 table on `odoo_id` alone, or on `(odoo_id, company_id)`.** Two Odoo installations number from 1 independently, so `account.move` 500 exists on both accounts as different documents. A lookup on `odoo_id` alone does not fail — it answers, with whichever account's row Postgres returns first. `tests/Architecture/MapperScopeTest.php` catches this inside `app/Domain/Sync`, but NOT in a new `app/Domain/Legal` directory, so V4 must add its trees to `MapperScopeTest::TREES` when it creates them. The pair is `(odoo_connection_id, odoo_id)` and nothing else. Where NULL participates in the key, follow `company_key bigint GENERATED ALWAYS AS (COALESCE(company_id, 0)) STORED` — two NULLs are not equal in SQL, and that is exactly how `sync_checkpoints_unique` and `currency_rates_unique` each held for zero rows until they were fixed.

**5. A second capability/field-map mechanism.** `odoo_capabilities` already stores the whole `fields_get` answer per (connection, model), with a staleness TTL, a field-name signature and a stored shape-change diff. A V4 "supported features" table, a config array of model names, or a hardcoded field list will diverge the first time Odoo is upgraded. Use `CapabilityDiscovery::ensure()` / `::fieldsFor()` / `::assertQueryable()`. Note the existing dead precedent as a warning: `config('odoo.models.optional')` lists nine models (`account.bank.statement.line`, `stock.move.line`, `stock.valuation.layer`, `pos.order`, `pos.order.line`, `crm.lead`, `crm.team`, `hr.expense`, `res.users`) that `ModelRegistry` does not register and nothing reads — a capability list that governs nothing.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**Mirrored document attachments / binary evidence (the actual invoice PDF, signed contract, uploaded proof) — the primary artefact a Legal & Compliance Center would cite.**

- *Searched for, not found* — grep -rn 'ir\.attachment' over backend/app, backend/database, backend/tests and docs/ → zero hits. No 'attachments' table in any migration carrying odoo_connection_id. DataSource::MIRROR_TABLES (31 tables) has no attachment table. Migration backend/database/migrations/2026_12_28_090000_four_image_columns_no_writer_was_ever_built_for.php DROPPED the only four binary-ish columns (companies.logo_path, product_brands.logo_path, products.image_path, products.image_checksum) and removed `logo` from res.company's optional field list, with the docblock stating explicitly: 'Mirroring images is a feature, not a column: it needs a mapper, a disk, a retention story, a size ceiling... If V4 wants it, it belongs to that work.' Json2OdooProvider::context() sets bin_size = true precisely so image fields return sizes, not base64.
- *Proposal* — Add `ir.attachment` to ModelRegistry (tier 'transaction' or a new 'evidence' tier, company_field 'company_id'), with required ['id','name','res_model','res_id'] and optional ['mimetype','file_size','checksum','create_date','write_date','type','url']. Add ONE step to MapperRegistry writing a new `document_attachments` mirror table keyed UNIQUE(odoo_connection_id, odoo_id). Mirror METADATA only in the first increment — the bytes need the disk/retention/ceiling story the dropped-columns migration names, and `products.image_checksum` is the cautionary precedent for shipping a column that promises an integrity mechanism that does not exist. Extend ConnectionRetention::SCOPED_TABLES and DataSource::MIRROR_TABLES in the same change. Do NOT build a parallel document service: fetching bytes belongs behind OdooProvider, and there is no read method on it for a binary stream today, so that is the one genuinely new provider method V4 may need.

**Odoo-side change history / chatter — who changed what, when, in Odoo (mail.message, mail.tracking.value, mail.activity, mail.followers).**

- *Searched for, not found* — grep -rn 'mail\.message|mail\.activity|mail\.thread|mail\.followers' over backend/app and backend/database → zero hits. `message_post` and `activity_schedule` appear ONLY in MethodAllowlist::KNOWN_MUTATING (as refused methods). Migration backend/database/migrations/2026_12_18_110000_observe_what_each_subscription_is_worth_over_time.php states in its docblock that 'mail.tracking.value is not in the read allowlist and would not carry it reliably anyway'.
- *Proposal* — Do NOT register mail.tracking.value on the strength of that note alone — the note is a recorded engineering decision, and overturning it needs evidence against a real database. Instead extend the OBSERVATION pattern that migration established: a V4 `compliance_observations` + `compliance_observation_runs` pair, unique on (subject, observed_on), nothing backfilled, plus a `*_history_from` coverage boundary column on odoo_connections, written from PostSyncPasses::runAll(). That gives defensible 'what this platform saw, on the days it looked' evidence without claiming a history Odoo will not reliably give.

**A mirror of Odoo users, so 'which Odoo user posted this entry / confirmed this order' is answerable.**

- *Searched for, not found* — grep -rn 'res\.users' over backend/app and backend/database → the only hits are config/odoo.php's `models.optional` list (line ~158) and no registry entry. ModelRegistry::all() has no res.users key. grep for `config('odoo.models` shows only OdooDiscover.php:62 reading `odoo.models.required` — the `optional` array (which also names account.bank.statement.line, stock.move.line, stock.valuation.layer, pos.order, pos.order.line, crm.lead, crm.team, hr.expense, res.users) is read by NOTHING and governs nothing. Mirror tables keep the raw id only: invoices.salesperson_odoo_id, sales_orders.user_id-derived columns.
- *Proposal* — Register `res.users` in ModelRegistry at tier 'master' with required ['id','name'] and optional ['login','active','company_id','partner_id','write_date'], add a UserAccount mapper writing `odoo_users` keyed UNIQUE(odoo_connection_id, odoo_id), and point the existing *_odoo_id columns at it through ReferenceResolver in a PostSyncPasses::relinkReferences() extension. Also delete or reconcile the dead `odoo.models.optional` array in config/odoo.php in the same change — leaving a config list that names nine unreachable models is the same defect the four image columns were.

**Per-row lineage: which sync job/run wrote this mirror row, so an evidence citation can point at the read that produced it.**

- *Searched for, not found* — grep -rn 'sync_job_id|sync_run_id' over backend/database/migrations → only sync_errors.sync_job_id (2026_01_01_000900_create_ops_tables.php:142) and sync_jobs.sync_run_id (2026_12_16_210000:57). No mirror table carries either. BaseMapper::envelope() writes odoo_connection_id, odoo_id, odoo_write_date, synced_at, created_at, updated_at — and nothing identifying the run.
- *Proposal* — Do not add sync_job_id to 28 tables (it would be written on every upsert of every row and tests/Architecture/SchemaColumnUseTest.php would then need a reader for it). Instead reconstruct lineage from what already exists: `synced_at` on the row plus sync_jobs.window_start/window_end/started_at/finished_at for the same (odoo_connection_id, step_key). If V4 needs a hard citation, extend BaseMapper::envelope() ONCE to carry a nullable `synced_by_job_id` and have SyncRunner pass $this->job->id into it — one change in one place, rather than per-mapper.

**Tamper-evidence on the audit trail and on mirror rows (hash chain, signed attestation, append-only enforcement).**

- *Searched for, not found* — grep -rln 'hash_chain|previous_hash|tamper|immutable|checksum|sha256' over backend/app and backend/database returned no hit in app/Domain/Sync, app/Domain/Odoo (except CapabilityDiscovery's field-NAME signature, which is a drift detector, not integrity), app/Domain/Access/AuditLogger.php or any audit migration. audit_logs (2026_01_01_000900_create_ops_tables.php:157) has columns user_id, actor_type, actor_label, action, subject_type, subject_id, company_id, ip, user_agent, changes jsonb, context jsonb, created_at — no hash, no sequence number, no signature. Nothing enforces append-only; it is convention.
- *Proposal* — Extend `audit_logs` in place with a nullable `entry_hash` and `previous_hash` written by App\Domain\Access\AuditLogger::log() (the single writer), chained per (company_id) or globally, plus a verification command alongside odoo:verify-readonly. Do NOT create a second `compliance_audit_log` table: AuditLogger is already the single writer, already passes everything through Redactor, and already mirrors SECURITY_ACTIONS to the security channel — a parallel trail would split the evidence in two and only one of them would be redacted.

**Record-level retention / legal hold (keep this evidence for N years; do not purge it).**

- *Searched for, not found* — grep -rln 'Legal|Compliance' over backend/app/Domain and backend/app/Models → zero hits; there is no app/Domain/Legal or app/Domain/Compliance. The only retention class is backend/app/Domain/Odoo/ConnectionRetention.php, which is about deleting a CONNECTION (keep-the-data vs purge-the-data), not about per-record retention periods or holds. No `legal_hold`, `retention_until` or `retained_at` column exists in any migration.
- *Proposal* — Add retention as a new module `app/Domain/Legal` with its own row in ModuleBoundaryTest::BOUNDARIES (declared dependencies at most ['Access','Money','Odoo','Quality','Reconciliation','Sync'] — and measured, not aspirational, or the test fails on a stale row). It must EXTEND ConnectionRetention rather than duplicate it: ConnectionRetention::assertSafeToDelete() and ::purge() are the one choke point a purge passes through, so a legal hold belongs as a check inside assertSafeToDelete(), not as a second guard elsewhere.

**Deletion detection on nine mirror tables that cannot record an absence — including journals and the chart of accounts, which a compliance narrative would cite.**

- *Searched for, not found* — grep -rn 'removed_at' over backend/database/migrations shows the column added to 22 tables only: 16 by 2026_12_13_220000_mark_records_removed_from_odoo.php, 4 by 2026_12_14_100000_create_tax_tables.php (tax_groups, taxes, fiscal_positions, invoice_taxes), 1 by 2026_12_16_140000_create_units_of_measure.php, 1 by 2026_12_18_090000_mirror_odoo_subscriptions.php. Cross-referenced against DataSource::MIRROR_TABLES (31), these NINE have no removed_at: companies, currencies, currency_rates, accounting_accounts, journals, product_categories, product_company_costs, warehouses, inventory_locations. SyncRunner::paginate() gates deletion marking on Schema::hasColumn($mapper->table(), 'removed_at') (line ~255), so a reconcile pass over those nine marks nothing.
- *Proposal* — If V4 evidence cites a journal, an account or a warehouse, add removed_at (nullable timestampTz) plus the PARTIAL index `(removed_at) WHERE removed_at IS NOT NULL` that tests/Architecture/SchemaIndexTest.php requires, and add MirrorsOdoo to the matching model. No code change to SyncRunner is needed — it is already schema-driven. Decide deliberately per table rather than adding all nine: 2026_12_13_220000's own criterion was 'mirror tables whose rows feed a figure somebody reads'.

**product.template is registered and in syncOrder() but is NOT mirrored — the docs claim it is.**

- *Searched for, not found* — ModelRegistry::all() has a 'product.template' entry (line 164, tier master, company_dependent ['standard_price']) and ModelRegistry::syncOrder() (line 572) names it, but `for f in app/Domain/Sync/Mappers/*Mapper.php` shows no ProductTemplateMapper, MapperRegistry::steps() has no product.template step, and no `product_templates` table exists in any migration. SyncRunner::syncCompanyDependentFields() explicitly says product.template 'declares its dependent field so the registry stays truthful, and is skipped here'. docs/ODOO_INTEGRATION.md §4 nonetheless heads its table 'The 28 mirrored models' and its arithmetic ('30 sync steps for 28 models') only works if product.template has a step — it does not; 30 steps cover 27 distinct models.
- *Proposal* — Do not add a product.template step to make the document true. Either correct docs/ODOO_INTEGRATION.md §4 to '27 mirrored models, 30 steps, plus product.template registered for its company-dependent declaration', or add the model to the registry's probe/discovery-style documentation. If V4 genuinely needs template-level data, extend ProductMapper to resolve product_tmpl_id (already an optional field on product.product) rather than opening a second product table.

**Verified reconciliation of what the platform has actually been run against — only Odoo 19.0 over JSON-2, never Community, never a real contract.contract install.**

- *Searched for, not found* — ServerIdentity::VERIFIED is exactly ['json2' => ['19.0']] (backend/app/Domain/Odoo/ServerIdentity.php). docs/v3/ODOO_COMPATIBILITY_MATRIX.md §7 states plainly that 17.0/18.0 are unverified, Community has not been run against, and contract.contract has not been run against a real installation. docs/ODOO_INTEGRATION.md §1 states 'Live authentication has not been attempted.'
- *Proposal* — V4 must not add a series to ServerIdentity::VERIFIED without a test in this repository that exercises it — the constant's own comment says adding one otherwise is the claim §10 forbids. Any V4 compliance attestation must carry ServerIdentity::of($connection)->support() ('verified'|'unverified'|'unknown'|'demo') and ->describe() (en+ar) alongside the figure, the way the connection screen already does.

**No scheduled proof that the Odoo key is still read-only, and no scheduled completeness/financial reconciliation of the structural half.**

- *Searched for, not found* — grep -rn 'verify-readonly|verify-completeness' over backend/routes/console.php → no match. The scheduler holds only: the incremental fan-out (everyMinute), the reconcile fan-out (dailyAt 03:17), odoo:discover --all (weeklyOn Monday 02:05), premier:rate-calendar (hourly), odoo:key-reminders (dailyAt 08:00) and notifications:evaluate. VerifySyncCompleteness and ReconcileOdooFinancials exist as jobs but are dispatched only from the admin endpoints.
- *Proposal* — Add scheduled entries for `odoo:verify-readonly --all --mark` and a periodic VerifySyncCompleteness/ReconcileOdooFinancials dispatch in routes/console.php, following the existing `$fanOut` closure's per-connection try/catch so one account's failure does not stop the others. This is one file and no new class — the jobs and the commands already exist.

## Vue web shell: routing, nav, company selector, i18n, theming, design system

### Route table + the single global permission guard (the only `beforeEach` in the app, enforced by a test)

**Where** — backend/resources/js/router.js (59 `path:` records, all flat, all lazy `() => import('./pages/X.vue')`); test at backend/resources/js/router.test.mjs

**Entry point**

```
`export const routes` (array), `export function requirementsOf(meta): string[]`, `export async function permissionGuard(to: {name, fullPath, meta}): Promise<true|object>`, `export const router`. A route declares `meta: { permission: 'x.view' | ['admin.view','admin.manage_users'], guest?: true, layout?: 'bare' }`. The private helper `admin(permission)` returns `['admin.view', permission]`.
```

**V4 usage** — Add every Legal & Compliance route to this same `routes` array with `meta.permission`. The guard runs `requirementsOf(to.meta).every(k => auth.can(k))` — so a legal route needing two keys declares both as a list, exactly as `/admin/*` does. V4 §3's "direct route must revalidate permissions; saved URLs do not grant access" is already satisfied by `permissionGuard` plus server-side `EnsurePermission`; do not add a second guard.

> **Caveat.** `router.test.mjs` asserts (a) every gated route refuses a reader holding none of its keys, (b) the owner (`is_owner`, empty permissions array) reaches every gated route, (c) **every declared key is parsed out of `app/Domain/Access/Permissions.php` by regex `public const [A-Z0-9_]+ = '([a-z_]+\.[a-z_]+)';`** — so a `legal.*` route key fails CI until the constant exists server-side, and the key must match `[a-z_]+\.[a-z_]+` (no second dot, no digits). (d) It asserts exactly one `router.beforeEach(permissionGuard)` in router.js — adding a second hook fails the suite.

### Sidebar navigation definition — the exact data structure that produces every sidebar entry

**Where** — backend/resources/js/components/SideNav.vue, the `groups` computed (lines ~27–106)

**Entry point**

```
`const groups = computed(() => [{ key: 'groupAnalytics'|'groupPlanning'|'groupRecords'|'groupTools'|'admin', items: [{ to: '/path', label: t('nav.x'), icon: '<UiIcon name>', permission: 'x.view'|null, exact?: true }] }])`, then `visibleGroups` filters items by `auth.can(item.permission)` and drops empty groups.
```

**V4 usage** — V4 §3 requires exactly ONE main entry. Add a single item — e.g. `{ to: '/legal', label: t('nav.legal'), icon: 'legal', permission: 'legal.view' }` — to one existing group (or one new group with an `i18n` `nav.<groupKey>` entry). Do not add thirteen legal links. Group legend text is rendered as `t('nav.' + group.key)`, so a new group key needs a `nav.<key>` string in both dictionaries.

> **Caveat.** The structure is a hardcoded array inside the component, not a registry — there is no manifest file and no sub-item/nesting support. `terminology.load()` is called from this component (the nav is where the business-terminology profile is first fetched). Group legends come from `nav.<group.key>`; the admin group's key is literally `'admin'` → `nav.admin`. There is no nesting, no collapse, and no badge slot.

### Persistent company/connection selector — the store, persistence, and the one request that stores a choice

**Where** — backend/resources/js/stores/filters.js (STORAGE_KEY = 'premier.filters', sessionStorage)

**Entry point**

```
`useFilterStore()`. State: `range, start, end, companies: number[], currency, taxBasis, tax`. Getters: `query` (→ `{range, tax_basis, start?, end?, companies?, currency?}`), `analyticsQuery` (→ `query` + `tax`), `isCustom`. Actions: `setRange(range)`, `setCustomRange(start,end)`, `setCompanies(ids)` (local only), `chooseCompanies(ids)` (local + `PUT /companies/selection`), `toggleCompany(id)`, `setCurrency(code)`, `setTaxBasis('including_tax'|'excluding_tax')`, `setTax(presentation)`, `confineToGranted(companies)`, `reset()`, `persist()`. Module exports: `RANGE_PRESETS` (19 presets), `TAX_PRESENTATIONS` (`['excluding','including','tax_only','breakdown']`), `companyGroups(companies)`, `activeConnectionName(companies, selectedIds)`.
```

**V4 usage** — This IS the persistent company/connection selector V4 §3 asks for. Legal pages read `filters.companies` for scope and `filters.query` for requests. The grouping by Odoo connection is already done: `companyGroups(auth.companies)` returns `[{id, name, companies[]}]` keyed on `odoo_connection.id`. V4 must extend this store in place for jurisdiction/as-of, never create a second scope store.

> **Caveat.** Empty `companies: []` means "every company I may see" on the client, but empty `meta.companies` on a server answer means "nothing was asked" — two different conventions, deliberately served by two different functions (`scopeSummary` vs `scopeNaming`); see the gap list. Persistence is `sessionStorage` (per tab, per browser session), not the account. The URL is read once at store construction (`fromUrl()` reads `?range=`/`?start=`/`?end=` only — never `companies`) and is never rewritten as the range moves. `chooseCompanies` swallows the PUT failure (`.catch(() => null)`) by design.

### The company switcher UI, reachable from every page header

**Where** — backend/resources/js/components/ScopePill.vue and backend/resources/js/components/DateFilterSheet.vue; mounted by backend/resources/js/components/PageHeader.vue

**Entry point**

```
`<ScopePill :on-dark="false" />` — takes no events; it owns its own `<DateFilterSheet :open section="companies" @close>`. `<DateFilterSheet :open="bool" :section="'range'|'companies'" @close />` — only event is `close`; it writes to the store itself via `filters.chooseCompanies/setRange/setCustomRange/setCurrency/setTaxBasis` in its `apply()`. `<PageHeader :title :subtitle :show-range @open-filters>` with an `#actions` slot.
```

**V4 usage** — Every V4 legal page renders `<PageHeader :title="…" />` and inherits the scope pill for free. Pass `:show-range="true"` and own a `DateFilterSheet` only on pages that genuinely have a period.

> **Caveat.** **`ScopePill` renders nothing when `route.path` starts with `/admin`** (`const shown = computed(() => auth.companies.length > 1 && !String(route?.path ?? '').startsWith('/admin'))`). If V4 puts legal configuration under `/admin/legal/*` the persistent selector silently disappears there. It also renders nothing for a reader granted one company. `DateFilterSheet`'s "Select all" per connection is gated on `auth.can('reports.view_combined')` via `mayTakeWhole(group)`; combining >1 company is that permission server-side.

### Per-row/per-record company identity chip, with owner-chosen accent colour made legible in both themes

**Where** — backend/resources/js/components/CompanyChip.vue and backend/resources/js/composables/companyChips.js

**Entry point**

```
`<CompanyChip :company-id="row.company_id" | :company="obj" size="sm|md" :labelled="false" />`. Composable: `useCompanyChips() → { companies, showCompanyChips, scope }`; pure helpers `companyChipsVisible(granted, selected): boolean`, `scopeSummary(granted, selected): {kind:'all'|'one'|'several', id, count}`, `companyAccent(company): '#rrggbb'`, `companyChipColours(accent): {accent, inkLight, inkDark}`, `companyChipStyle(company): {'--company-ink-light','--company-ink-dark'}`, constants `CHIP_SURFACES`, `CHIP_TINT = 0.14`, `FALLBACK_ACCENTS`.
```

**V4 usage** — Legal record lists (obligations, filings, cases, documents) that span companies add a company column exactly as `pages/InvoicesPage.vue` line 72 does: `...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.company') }] : [])` plus a `#cell-company` slot rendering `<CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />`.

> **Caveat.** The chip renders **nothing at all** for a company id outside `auth.companies` (no honest name/colour) — so a pill whose only content is the chip can end up empty; `ScopePill` guards this with `namedOne`. `companyChips.test.mjs` reads `CHIP_TINT` out of CompanyChip.vue's CSS and fails if the 14% share drifts. The component reads `company.display_name ?? company.name`, but **no server payload carries `display_name`** (`CompanySummaryResource` emits `name` already resolved from `display_name_override`, plus `odoo_name`) — the first branch is dead; V4 should read `name`.

### API client: auth header, locale header, error shape, re-auth retry, abort signals, array query expansion

**Where** — backend/resources/js/api/client.js; tests at backend/resources/js/api/client.test.mjs

**Entry point**

```
`api.get(path, {params, signal})`, `api.post(path, body, {params, signal})`, `api.put(path, body, opts)`, `api.patch(path, body, opts)`, `api.delete(path, {body, params})`, `api.raw(path, {params})` (returns the `Response`). `class ApiError { status, error, errors, payload, get isUnauthenticated() /*401*/, get isForbidden() /*403*/, get isValidation() /*422*/, get needsReauth() /*403 + error==='reauth_required'*/, fieldError(field) }`. Also `queryString(params)`, `getToken()`, `setToken(token, expiresAt)`, `tokenExpiresAt()`, `setRequestLocale(locale)`, `setUnauthenticatedHandler(fn)`, `setReauthHandler(async fn)`.
```

**V4 usage** — Every V4 request goes through `api.*`. Scope travels as request params (`companies[]` via `queryString`'s array expansion), NOT as a header. Pass an `AbortSignal` on every read so `useResource` can cancel it.

> **Caveat.** There are **no scope headers** — only `Accept`, `X-Requested-With`, `Authorization: Bearer`, `X-Locale` (set by i18n via `setRequestLocale`) and `Content-Type` (omitted for `FormData`). Base URL is `window.__PREMIER__?.apiBase ?? '/api/v1'`. Token lives in `sessionStorage` under `premier.token` (deliberately not localStorage). A network failure becomes `new ApiError(0, {error:'network'})`. `reauth_required` is retried exactly once after `onReauthRequired(error)` resolves truthy; a 401 clears the token and calls `onUnauthenticated`.

### Single list of every API path the browser touches

**Where** — backend/resources/js/api/endpoints.js (496 lines, grouped exports)

**Entry point**

```
Named groups: `auth, analytics, intelligence, insights, reports, savedReports, reportSchedules, savedAnalyses, records, search, exportsApi, notifications, targets, conversations, ai, dashboards, admin, tax, subscriptions, abc, cashFlow, reorder, whatIf, budgets, decisions, quality, reconciliation, classification, benchmarks`. Shape is `name: (params, signal) => api.get('/path', { params, signal })` for reads and `name: (payload) => api.post(...)` for writes. Scope-selection writer: `analytics.chooseCompanies(companies) => api.put('/companies/selection', { companies })`.
```

**V4 usage** — Add one `export const legal = { … }` group here (and sub-groups if needed) rather than calling `api.get` from pages. Keep the `(params, signal)` read signature so `useResource` can cancel.

> **Caveat.** `exportsApi.downloadUrl(token)` is the one place a raw URL is composed from `window.__PREMIER__.apiBase`; actual bytes go through `exportsApi.download(token)` → `api.raw` so the bearer token travels.

### Five-state async resource with automatic stale-request cancellation

**Where** — backend/resources/js/composables/useResource.js; test at useResource.test.mjs

**Entry point**

```
`useResource(loader, { immediate = false })` where `loader(signal, ...args)`; returns `{ data (shallowRef), state (ref: 'idle'|'loading'|'ready'|'error'|'forbidden'|'offline'), error, load(...args), isLoading, isReady, blocked }`. `blocked` is true for `error|forbidden|offline`.
```

**V4 usage** — This is how V4 satisfies §3's "Cancel or segregate stale requests after scope switches": each `load()` calls `controller?.abort()` on the previous `AbortController` and ignores any response whose `signal.aborted` is true. Pair it with `watch(() => filters.query, () => load(), { deep: true })` and pass `state` straight into `<StateBlock>` / `<DataTable :state>`.

> **Caveat.** Cancellation is per-`useResource`-instance only; a page with eight panels needs eight instances (see `pages/SubscriptionsPage.vue`, which holds several and calls a `reload()` that fires them all). A 403 maps to `forbidden`, `ApiError.status === 0` to `offline`; everything else is `error`. There is no retry/backoff and no caching.

### List page/sort/filter state kept in the URL so a filtered view can be shared

**Where** — backend/resources/js/composables/useListQuery.js + pure half at backend/resources/js/lib/listState.js

**Entry point**

```
`useListQuery({ defaults = {}, onChange = null }) → { query (reactive), params(extra = {}), setPage(page), setPerPage(n), setSort({sort, direction}), setFilter(key, value) }`. Base defaults are `{ page: 1, per_page: 25, sort: null, direction: null }`. `adoptQuery(source, shape)` adopts **every** key in the route query, coercing to Number where the declared default is a number.
```

**V4 usage** — Every V4 legal record list uses this, plus `<TablePager :meta @page @per-page>`. `onChange: () => load()` wires query changes to the resource.

> **Caveat.** `push()` uses `router.replace({ query: next })` and drops any value equal to the declared default — so it REPLACES the whole query string. A V4 page that also wants `?jurisdiction=` or `?as_of=` in the URL must declare it in `defaults` or it will be stripped on the next page change.

### i18n: two dictionaries, dotted keys, {placeholder} interpolation, CLDR plurals, RTL document direction, X-Locale header, per-device locale choice

**Where** — backend/resources/js/i18n/index.js, backend/resources/js/i18n/en.js (3113 lines, 65 top-level sections), backend/resources/js/i18n/ar.js (3292 lines); test at i18n/i18n.test.mjs

**Entry point**

```
In a component: `const { t, tn, locale, direction, setLocale } = useI18n()`. `t(key, values = {}, fallback = null)`, `tn(key, count, values = {})` (dictionary entry is an object keyed by CLDR category: `one`/`other` for English, plus `zero`/`two`/`few`/`many` for Arabic; `{n}` is injected). Module-level: `LOCALES = [{key:'ar',label:'العربية',dir:'rtl'},{key:'en',label:'English',dir:'ltr'}]`, `setLocale(locale, chosen = false)`, `applyDocumentLocale()`, `locale` and `direction` computeds, `i18nPlugin` (installs `$t`/`$tn`/`$locale`).
```

**V4 usage** — Adding a string = add the same dotted key to BOTH `en.js` and `ar.js` default-exported objects. Arabic is the default locale. RTL is handled entirely by `applyDocumentLocale()` setting `document.documentElement.dir` + `lang`, plus logical CSS properties — there is no per-component RTL branching to write.

> **Caveat.** `i18n.test.mjs` enforces four things a V4 string must satisfy: (1) every English key has an Arabic one and vice-versa (Arabic-only `.zero/.two/.few/.many` leaves excepted); (2) no phrase is blank; (3) **every literal `t('a.b')` in any `.vue`/`.js` under `resources/js` must resolve in at least one dictionary** (regex `\bt\(\s*'([A-Za-z]\w*(?:\.\w+)+)'`) — a runtime-built key (`t(`legal.status.${x}`)`) escapes the scan, so the dictionary must carry those families whole and they need an explicit enumeration test like the `metric.reason.*` one; (4) server reason codes are enumerated by hand. Locale choice is `localStorage['premier.locale']` and deliberately wins over `user.preferences.locale`. Note: `forgetChosenLocale()` is exported and called nowhere, and `useUiStore().setLocale()` is a dead action — both switches call `useI18n().setLocale`.

### Theme tokens: light/dark/system, every colour measured for contrast, chart chrome mirrored into JS

**Where** — backend/resources/css/app.css (591 lines: `:root` light, `:root[data-theme='dark']`, motion tokens, type roles, bidi classes); theme switch in backend/resources/js/stores/ui.js; chart copies in backend/resources/js/lib/chartPalette.js and backend/resources/js/lib/motion.js

**Entry point**

```
`useUiStore()` → state `theme` ('light'|'dark'|'system', persisted at `localStorage['premier.theme']`), `navOpen`, `toasts`, `online`, `askSubject`; getters `locale`, `resolvedTheme`; actions `applyTheme()` (writes `document.documentElement[data-theme]`), `setTheme(t)`, `toggleNav(open = null)`, `openAsk({kind,id,label})`, `closeAsk()`, `toast(message, tone = 'info', ttl = 5000)`, `dismissToast(id)`, `watchConnectivity()` (online/offline + `prefers-color-scheme` listener).
```

**V4 usage** — V4 writes `var(--token)` only — never a literal colour. Surfaces: `--bg --surface --surface-raised --surface-sunken`. Ink ladder: `--text --text-muted --text-subtle`. Borders: `--border --border-strong --border-control` (3:1 control boundary). Status pairs: `--positive/-text/-tint`, `--warning/…`, `--danger/…`, `--info/…`, `--neutral/-text/-tint`. Brand: `--brand-50…900`, `--brand-ink` (ink) vs `--brand-600`/`--brand-fill` (fill), `--text-on-brand`, `--ink-on-fill`. Hero set: `--hero`, `--text-on-brand-muted/-subtle`, `--surface-on-brand(-hover/-active)`, `--border-on-brand`, `--positive-on-brand`, `--danger-on-brand`. Elevation `--e1 --e2 --e3 --edge-shade`, scrims `--scrim --scrim-soft --panel-shade`, radii `--radius-sm/md/lg/xl/2xl`, motion `--motion-quick/base/settle/reveal` + `--enter/--exit`, heatmap `--heat-1..4`, chart chrome `--chart-*`.

> **Caveat.** Three tests police this: `lib/tokens.test.mjs` fails on any `var(--name)` in any source that app.css does not define (DEFINED_ELSEWHERE is empty by policy); `lib/designSystemDoc.test.mjs` parses every `| \`--token\` | … |` row of docs/DESIGN_SYSTEM.md §2 against app.css; `lib/chartPalette.test.mjs` parses the stylesheet and fails if the `--chart-*` CSS values and their JS copies drift. Canvas cannot read custom properties, so a new chart colour must be added in BOTH app.css and chartPalette.js.

### The six-state block: loading skeleton, empty, error+retry, forbidden (explains the permission), offline

**Where** — backend/resources/js/components/StateBlock.vue

**Entry point**

```
`<StateBlock :state="'loading'|'empty'|'error'|'forbidden'|'offline'|'idle'" :title="null" :body="null" :retryable="true" :rows="3" @retry />`. Copy defaults to `t('states.' + state + 'Title')` / `…Body`.
```

**V4 usage** — Every legal panel and list renders this for anything that is not content. It is also what makes `/forbidden` explain a missing permission rather than 404.

> **Caveat.** **The docblock claims six states "including stale" but there is no `stale` branch and no `states.staleTitle`/`staleBody` key** — stale/failing/never-synced/demo live in `FreshnessBanners.vue` instead (keys `freshness.stale`, `freshness.staleBody`, `freshness.failing`, `freshness.demo`). There is also no `unknown` state, which V4 needs (Unknown ≠ compliant). The retry button is only rendered for `error`/`offline`.

### The one table: server-side sort, declared columns, named cell slots, phone card layout, totals row, state passthrough

**Where** — backend/resources/js/components/DataTable.vue (+ dataTableState.test.mjs); pager at backend/resources/js/components/TablePager.vue

**Entry point**

```
`<DataTable :columns :rows :row-key="'id'" :sort :direction :loading :state :empty-text :row-to="row => route" :totals :totals-label @sort="({sort,direction}) => …" @retry />`. Column: `{ key, label, sortable, align: 'start'|'center'|'end', width, mono, numeric, sentence, nowrap, prose, primary, defaultDirection }`. Cells override via `<template #cell-<key>="{ row, value }">`; totals cells reuse the same slot with `isTotal: true`. Pager: `<TablePager :meta="{page, per_page, total, last_page}" :per-page-options="[25,50,100]" @page @per-page />`.
```

**V4 usage** — Every V4 legal list. Pass `:state="state"` from `useResource` (not the deprecated `:error` boolean) so a 403 renders the forbidden block and an offline renders offline.

> **Caveat.** `numeric: true` applies `.num` which forces `direction: ltr` — correct for a bare figure, WRONG for a sentence containing one; such a column must declare `sentence: true` to get `.figures` instead. On a phone each row becomes a card whose heading is the `primary` column, defaulting to the first column that is neither `mono` nor `numeric` — declare `primary: true` explicitly when a company chip column would otherwise be picked up. The `error: Boolean` prop is deprecated.

### Page scaffolding: body container, header with title/subtitle/pills/actions, dark hero + overlapping sheet

**Where** — backend/resources/js/components/PageBody.vue, PageHeader.vue, HeroPanel.vue, SheetSurface.vue

**Entry point**

```
`<PageBody>` (max-width 1320px, column, 16px gaps, responsive padding). `<PageHeader :title :subtitle :show-range @open-filters>` + `#actions` slot. `<HeroPanel>` (the `--hero` gradient, `--text-on-brand`). `<SheetSurface>` (radius-2xl top corners, −24px pull-up over the hero).
```

**V4 usage** — The Global Legal Control Tower should be `<PageBody><HeroPanel>…</HeroPanel><SheetSurface>…` exactly as `pages/DashboardPage.vue` does; every internal legal page is `<PageBody><PageHeader …/>…`.

> **Caveat.** `PageHeader` mounts `<ScopePill />` unconditionally (subject to ScopePill's own guards) and `<DateRangePill v-if="showRange">`. `h1`/`p` carry `dir="auto"` so Latin names inside Arabic pages keep their punctuation.

### Form and surface primitives

**Where** — backend/resources/js/components/: UiCard.vue, UiButton.vue, UiModal.vue, UiField.vue, UiInput.vue, UiSelect.vue, UiSwitch.vue, SegmentedTabs.vue, StatusChip.vue, AlertBanner.vue, ProgressBar.vue

**Entry point**

```
`<UiCard :title :subtitle :padded="true" :raised="false">`; `<UiButton :variant="'primary'|'secondary'|'ghost'|'danger'" :size="'sm'|'md'" :type :disabled :loading :block>`; `<UiModal :open :title :size="'sm'|'md'|'lg'" @close>` with `#footer` slot (teleported to body, `role="dialog" aria-modal="true"`, Escape closes, body scroll locked); `<UiField :label :hint :error :for-id :required>`; `<UiInput v-model :type :placeholder :id :autocomplete :disabled :invalid :inputmode :numeric>`; `<UiSelect v-model :options="[{value,label}]" :placeholder>`; `<UiSwitch v-model :label :disabled>`; `<SegmentedTabs v-model :options :on-dark :aria-label>`; `<StatusChip :tone="'positive'|'warning'|'danger'|'info'|'neutral'|'brand'" :label :dot>`; `<AlertBanner :tone="'info'|'success'|'warning'|'danger'" :title :body :icon>`; `<ProgressBar :percent :tone :label :height>`.
```

**V4 usage** — Compliance status badges use `<StatusChip>` (it always prints the word, so colour is never the only channel — required for the Compliant/Pending/At Risk/Non-Compliant/Unknown/Not Applicable/Under Review set). In-page module tabs inside the legal center use `<SegmentedTabs>`. Approval dialogs use `<UiModal>`.

> **Caveat.** `UiModal` focuses the panel one `nextTick` after opening but has **no focus trap and no focus restore on close** — `DateFilterSheet.revealCompanies()` works around the focus move with `requestAnimationFrame`. `ProgressBar` never mirrors in RTL by design. `StatusChip` tones are a closed list in its CSS.

### Figure rendering with honesty rules: currency always printed, unavailable prints its reason not a zero, change badges carry arrow+sign+words

**Where** — backend/resources/js/components/MoneyText.vue, ChangeBadge.vue, MetricTile.vue, MetricGrid.vue, BarList.vue, Sparkline.vue, TargetCard.vue; libs backend/resources/js/lib/money.js, lib/metric.js, lib/format.js

**Entry point**

```
`<MoneyText :metric | :value :currency :decimals :compact :signed :show-currency>`; `<ChangeBadge :percent :points :direction :favourable :inverted :on-dark :show-label>`; `<MetricTile :label :metric :percent :points :direction :favourable :kind="'money'|'count'|'percent'|'quantity'" :icon :accent :inverted :compact :note :to>`; `<MetricGrid :columns="4">`. Libs: `isAvailable(metric)`, `isEstimate(metric)`, `metricValue(metric)`, `metricDecimals(metric, fallback)`, `unavailableText(metric, t, locale)`, `changeChannel(delta)`, `changeTone(percentMetric, {inverted, direction, favourable})`; `formatDecimal(decimal, {decimals, locale, compact, signed})`, `formatPercent`, `formatPoints`, `decimalsOf(amount, fallback=2)`, `moneyDecimals(...candidates)`, `roundDecimalString`, `directionGlyph`, `decimalSign`; `formatDate/formatBucket/formatDateTime/formatTime/formatNumber/formatAge/formatList/sumDecimalStrings/progressWidth/toApiDate`.
```

**V4 usage** — Tax liability, penalty exposure and compliance scores all render through these. `unavailableText` + the `metric.reason.*` dictionary family is the existing mechanism for "unknown, not zero" — V4's new reason codes must be added to `App\Domain\Analytics\Support\Unavailable` AND to both dictionaries AND to the enumeration in i18n.test.mjs.

> **Caveat.** `favourable` is declared **without a type** on purpose — Vue would cast an absent `Boolean` prop to `false`, which here means "bad news" rather than "not stated". Money decimals are per-currency (KWD/BHD/OMR = 3); never pass a bare `value` without `decimals` or `decimalsOf` guesses from the figure's scale. The currency code always FOLLOWS the amount in both languages.

### Charts: one palette, colour never the only channel, accessible data table, no spline, no count-up

**Where** — backend/resources/js/components/TrendChart.vue, AnalysisChart.vue, AnalysisView.vue, WaterfallChart.vue, ForecastChart.vue, CalendarHeatmap.vue, RankingPanel.vue, StatisticsPanelCard.vue; backend/resources/js/lib/chartPalette.js, lib/motion.js, lib/series.js, lib/waterfall.js, lib/analysis.js

**Entry point**

```
`seriesColour(position, dark, remainder = false)`, `seriesDash(position)`, `seriesMarker(position)`, `seriesArea(position, dark, top=0.28, bottom=0.02)`, `seriesWash(position, dark, alpha)`, `chrome(dark)`, constants `SERIES` (8 hues × light/dark), `REMAINDER`, `DASHES`, `MARKERS`, `CHROME_TOKENS`; `chartMotion(firstPaint)`, `MOTION`, `motionAllowed()`; `shapeSeries(rows, options)`, `MAX_SERIES = 8`, `OTHER`. Components: `<TrendChart :points="[{bucket,value,count}]" :currency :decimals :height :label :grain :partial-from>`; `<AnalysisView :result :meta :view="'table'|'bar'|'line'|'area'|'donut'" :sort :direction :loading :error :conditions :chart-height @sort @retry>`.
```

**V4 usage** — `AnalysisView` is the canonical renderer for anything the analytics/BI engine answers — the Statistics Centre, the Data Explorer, the Reports Centre and dashboard widgets all mount it. If V4's legal rule engine returns the same `{rows, totals, metrics, total_groups}` envelope plus `meta`, every legal analytical screen is one `<AnalysisView>` and needs no new chart code.

> **Caveat.** ECharts is imported module-by-module and `AnalysisChart` is a `defineAsyncComponent` so a table view never loads it — keep that. The red/green pair is pinned to `--positive-text`/`--danger-text` (`--chart-gain`/`--chart-loss`), so V4 must not invent a second "good/bad" green. `AnalysisView` deliberately has NO `drill` event (it was removed because four screens rendered the affordance and bound nothing); the working drilldown lives in `RankingPanel.vue` (`backTo(index)`, `trail__step`).

### Global scoped search over records, permission-aware, with an explicit "not searched" line

**Where** — backend/resources/js/components/SearchBox.vue (mounted in TopBar); server definitions at backend/app/Domain/Business/GlobalSearch.php

**Entry point**

```
`<SearchBox />` (no props). It calls `search.all({ q, … }, signal)` and renders `response.data.groups` as `[{type, route, results[]}]` plus `meta.skipped` as `[{type, reason}]`. Group labels come from `t('search.groups.' + type)` (optionally renamed by terminology).
```

**V4 usage** — V4 §3's "scoped search" extends `GlobalSearch::definitions()` with new `type => {permission, route, recency, order, query, present}` entries; the Vue side then needs only new `search.groups.<type>` strings in both dictionaries. Do not build a second search box.

> **Caveat.** Existing group types are `order, invoice, customer, supplier, purchase_order, product` only. The box deliberately shows no amounts and requires ≥2 characters.

### Toasts, offline/session banners, step-up re-authentication dialog, contextual AI side panel — all mounted once in the shell

**Where** — backend/resources/js/App.vue; components ToastHost.vue, AlertBanner.vue, ReauthDialog.vue, AskPanel.vue, AskButton.vue; backend/resources/js/lib/askAbout.js, lib/aiCapabilities.js

**Entry point**

```
`useUiStore().toast(message, tone, ttl)`. `ReauthDialog` registers `setReauthHandler(error => Promise<boolean>)` in its own setup. `<AskButton :kind :id :label :on-dark>` → `ui.openAsk({kind,id,label})` → the shell's `<AskPanel>`. `askContext(subject, filters)` builds the `context` for `POST /ai/conversations/ask`; `canAskAbout(capabilities, kind)`, `intentsFor(capabilities, kind)`, `intentLabel(...)`; `loadCapabilities()` / `capabilities` ref.
```

**V4 usage** — The AI Legal Workspace reuses `AskPanel`/`AnswerTurn` rather than a second renderer; a legal record gets `<AskButton kind="obligation" :id>` once the server names that kind in `/ai/capabilities`. The existing step-up-auth contract (`403` + `error: 'reauth_required'`, one automatic retry) is the only approval primitive the client has today — V4's payload-hash-bound approvals must be built on top of it, not beside it.

> **Caveat.** `App.vue` renders `<ReauthDialog v-if="auth.isAuthenticated">`, so the handler is only installed while signed in. `lib/aiCapabilities.js` caches per `${user.id}:${locale}` but is NOT registered with `registerReaderScopedReset` (it self-invalidates on reader change instead).

### Per-reader state reset on sign-out, covering stores Pinia has not been told about and caches outside Pinia

**Where** — backend/resources/js/stores/readerScoped.js, installed in backend/resources/js/app.js before `app.use(pinia)`

**Entry point**

```
`readerScopedPlugin({store, options})` (Pinia plugin), `registerReaderScopedReset(fn): () => void`, `resetReaderScopedStores()`, `forgetReaderScopedStores()` (tests). A store opts out with `readerScoped: false` in its options (only `stores/auth.js` does). A store with its own `reset()` action gets that instead of `$reset()`.
```

**V4 usage** — A V4 legal store is covered automatically by existing. Any module-global cache V4 adds (a jurisdiction registry, a rule-pack cache) MUST call `registerReaderScopedReset(forgetX)` — see `api/metricsCatalogue.js:74` and `composables/useMetricDictionary.js:151` for the pattern.

> **Caveat.** Sign-out is an SPA `router.push('/login')` with no reload, so nothing else resets Pinia between readers. Default is reader-scoped; the safe direction is deliberate.

### Business-terminology renaming of default labels, scoped to the companies in view

**Where** — backend/resources/js/stores/terminology.js; fetched via backend/resources/js/api/metricsCatalogue.js

**Entry point**

```
`useTerminologyStore()` → `load()`, `term(key, fallback)`, state `{profile, status, scope}`, getter `hasTerms`; pure `resolveTerm(profile, key, fallback, localeCode)`; `TERM_KEYS = ['order','orders','customer','product','products','qty_undelivered']`.
```

**V4 usage** — Legal screens that name an order/customer/product use `terminology.term('orders', t('nav.orders'))`, as SideNav and InvoicesPage do. The store already follows the company switcher (`followScope()` watches `scopeKey(filters.companies)` with `flush: 'sync'`), so V4 gets scope-correct wording free.

> **Caveat.** `term()` can only REPLACE a default, never blank it. A disputed term keeps the default. `pages/terminologyCoverage.test.mjs` derives the term call sites from the page sources and compares them to a frozen table — adding a dictionary entry that reads "Customer"/"العميل" fails that test until the table and docs/v3/BUSINESS_PROFILES.md §8 are updated.

### Metric explanations from the server's own registry (never written in the client)

**Where** — backend/resources/js/composables/useMetricDictionary.js, components/MetricHint.vue, components/MetricNotes.vue

**Entry point**

```
`useMetricDictionary(locale) → { entry(key, source) , … }`, `loadMetricDictionary()`, `resetMetricDictionary()`. `<MetricHint :metric="'gross_margin'" :variant="'line'|'inline'" :source="'registry'|'kpis'" />`; `<MetricNotes :metrics="['a','b']" :summary :source />`.
```

**V4 usage** — V4 §4's "publish scoring weights, denominators, coverage, exclusions" should be a registry entry the server publishes and `MetricNotes` renders, not prose written into a Vue template.

> **Caveat.** A metric the catalogue does not carry renders nothing at all (deliberately — an empty "how is this measured?" is worse than no offer). The cache is module-global and reset via `registerReaderScopedReset`.

### Bidirectional-text correctness for figures (the single hardest i18n rule in this repo)

**Where** — backend/resources/js/components/figureText.js; CSS classes `.num`, `.figures`, `.datetime`, `.mono` in backend/resources/css/app.css; rule stated in docs/DESIGN_SYSTEM.md §6

**Entry point**

```
`figure(amount, code)` (composes an isolated run), `isolate(figure)`, `isolateFigures(text)` (repairs prose that arrived bare), constants `LRI = '\u2066'`, `PDI = '\u2069'`.
```

**V4 usage** — Any legal figure in a canvas (chart axis/tooltip) or inside a translated sentence goes through `figure()`/`isolate()`; prose arriving from the server (an AI analysis, an estimate basis) goes through `isolateFigures()` under RTL only. For DOM text, prefer the CSS classes: `.num` for a bare figure, `.figures` for a sentence containing one, `.datetime` for a formatted date.

> **Caveat.** `.num` forces `direction: ltr` — applying it to a sentence reorders the words ("صفحة 2 من 7" became "7 من 2 صفحة"). Use `<bdi>` + `unicode-bidi: isolate` for names (see CompanyChip `.company__name`), `dir="auto"` for user/record text (see PageHeader).

### Export download that carries the bearer token and revokes the blob

**Where** — backend/resources/js/lib/download.js

**Entry point**

```
`tokenOf(url)`, `filenameFrom(disposition, fallback)`, `await saveResponse(response, fallbackName)` where `response` comes from `api.raw(...)`.
```

**V4 usage** — Audit/evidence packages and filing drafts download through `api.raw` + `saveResponse`, never an `<a href>` to the API.

> **Caveat.** The object URL is revoked immediately after the synthetic click, on purpose.

### Auth store: identity, permissions, companies grant, session countdown, selection confinement

**Where** — backend/resources/js/stores/auth.js; backend/resources/js/lib/session.js

**Entry point**

```
`useAuthStore()` → getters `isAuthenticated, isOwner, permissions, mustChangePassword, twoFactorEnabled, companies, reportingCurrency, can(permission), canAny(list), sessionRemainingMs`; actions `bootstrap(), refresh(), signIn({email,password,deviceName}), submitTwoFactor({code,recoveryCode}), acceptToken(payload), confineSelection(), watchSession(everyMs = 30000), signOut(), forceSignOut(reason = null)`. Session helpers: `remainingMs(endsAt, now)`, `isEnding(remaining, warningMs)`, `minutesLeft(remaining)`, `SESSION_WARNING_MS`.
```

**V4 usage** — `auth.can('legal.…')` is the only client-side permission check V4 should write (it short-circuits true for `is_owner`, matching `User::permissionKeys()`). `auth.companies` is the grant — the single client-side list holding company id, name, currency, accent and Odoo connection.

> **Caveat.** `can()` is explicitly a courtesy, not a boundary. `confineToGranted` runs one request after `restore()`, so a stored selection naming an ungranted company exists briefly. `auth` is the only store with `readerScoped: false`.

### Boot payload and CSP-safe bootstrap order

**Where** — backend/resources/js/boot.js, app.js, backend/resources/views/app.blade.php

**Entry point**

```
`window.__PREMIER__ = { appName, locale, timezone, demoMode, apiBase }`, also exported as `boot`. Read from `<div id="app" data-boot="{json}">`.
```

**V4 usage** — Anything V4 needs at first paint (a legal feature flag, a default jurisdiction) belongs in this payload, added to the controller that builds `$boot` and to `FALLBACK` in boot.js.

> **Caveat.** `boot.js` is imported first in app.js on purpose: several modules read `apiBase`/`locale` at module top level. The payload rides a data attribute, not an inline `<script>`, because the CSP admits first-party scripts only. Mount order in app.js is fixed: `pinia.use(readerScopedPlugin)` → `app.use(pinia)` → `app.use(i18nPlugin)` → `ui.applyTheme()` + `applyDocumentLocale()` → `auth.bootstrap().finally(() => { app.use(router); app.mount('#app') })`.

### Freshness / demo / staleness honesty banners

**Where** — backend/resources/js/components/FreshnessBanners.vue, FreshnessLine.vue; backend/resources/js/lib/freshness.js

**Entry point**

```
`<FreshnessBanners :freshness="meta.freshness" :demo-mode="auth.demoMode" />`, `<FreshnessLine :freshness :on-dark />`. Lib: `isDemo, isFailing, isStale, isNeverSynced, failingModels, staleModels, neverSyncedModels, neverSyncedCount, staleBannerApplies`.
```

**V4 usage** — V4's "no coverage means unknown, not 100% compliance" has a direct precedent here: never-synced is a different sentence from stale, and both are shown rather than hidden. Reuse these for source-outage/staleness banners on the Control Tower.

> **Caveat.** Demo badge is permanent and never dismissible by design. All four banners can appear together.

### Screenshot/console verification harness with API fixtures (the only thing that renders components)

**Where** — tools/screens/ — shoot.mjs, check.mjs, screens.json (57 entries), fixtures/, README.md

**Entry point**

```
`node ../tools/screens/shoot.mjs '["name","/path",{"locale":"en","theme":"dark","viewport":{...},"fixtures":{"**/api/v1/x":"y.json"}}]'` run against `php artisan serve` with `npm run build`.
```

**V4 usage** — Each new V4 screen gets an entry in screens.json plus fixtures, and must be shot in ar/en × light/dark as the premier-ui-excellence skill requires.

> **Caveat.** Not wired into CI; it asserts nothing except that the console reported no error. There is no component mounting in the node suite at all — `pages/pagesLoad.test.mjs` only proves each page module imports cleanly.

### Conventions a new V4 file in this area must follow

FILE LAYOUT (all under backend/resources/js): `app.js` (bootstrap, fixed order), `boot.js` (window.__PREMIER__), `App.vue` (shell), `router.js` (flat route table + the one guard), `pages/*.Page.vue` (one file per route, PascalCase ending in `Page.vue`; admin pages in `pages/admin/`), `components/*.vue` (flat; a module's own components go in `components/<module>/` — see `components/odoo/`, `components/inventory/`, `components/customer/`), `stores/*.js` (Pinia options API, lowercase filenames), `api/client.js` + `api/endpoints.js`, `composables/use*.js`, `i18n/{index,en,ar}.js`, `lib/*.js` (pure, DOM-free logic). V4 should add `pages/legal/*.vue`, `components/legal/*.vue`, `stores/legal*.js`, `lib/legal*.js` and one `legal` group in `api/endpoints.js`.

STYLE: `<script setup>` always. Props via `defineProps({ name: { type: X, default: … } })` with a comment per non-obvious prop; events via `defineEmits([...])` and a declared event must have a consumer (AnalysisView.vue's removed `drill` and DateFilterSheet's removed `applied` are documented cautionary tales). `<style scoped>` in every component. CSS uses logical properties only (`inset-inline-start`, `border-inline-end`, `padding-inline`, `margin-block-end`) — never left/right — because Arabic is the default locale. Colours are `var(--token)` only; literals fail `lib/tokens.test.mjs`. Type is the `.t-display/.t-h1/.t-h2/.t-h3/.t-body/.t-body-sm/.t-label/.t-metric/.t-overline` classes, not ad-hoc font sizes. Figures take `.num` (bare figure), `.figures` (sentence containing a figure), `.datetime` (formatted date), `.mono` (identifier). Names and record text take `<bdi>` or `dir="auto"`.

COMMENTS: this codebase's distinctive convention is a long "why" docblock at the top of every file and above every non-obvious decision, naming the concrete defect that caused the rule ("this read … which printed the opposite of the truth", "twenty-eight of them shipped that way"). A V4 file that just says what the code does will read as foreign. Pure logic is extracted into `lib/` or an exported pure function specifically so it is testable without a DOM, and the docblock says so.

TESTS: `node --test "resources/js/**/*.test.mjs"` (`npm test`). Tests sit beside the code as `*.test.mjs`, stub the globals the module reads at import time (`window.__PREMIER__`, `sessionStorage`, `localStorage`, `document`), and there is NO component mounting anywhere — several suites read `.vue` files as text and assert over their source (uiIcon, terminologyCoverage, recordSource, companyChips, designSystemDoc, tokens, layout, rawMarkup). A new V4 page is automatically covered by `pages/pagesLoad.test.mjs` (it regex-scrapes `path:`/`import('./pages/…')` out of router.js) and by `router.test.mjs` (which parses `Permissions.php` for the key spelling). `v-html`/`innerHTML` are forbidden except via the reviewed allow-list in `lib/rawMarkup.test.mjs`.

EXAMPLE FILES TO IMITATE: for a legal record LIST — backend/resources/js/pages/InvoicesPage.vue (PageBody + PageHeader + UiCard filters + useListQuery + useResource + useCompanyChips conditional company column + DataTable with `#cell-*` slots + TablePager). For a legal DETAIL view — backend/resources/js/pages/CustomerDetailPage.vue (route param, `watch(() => filters.query, () => load(), { deep: true })`, `sourceFacts` + `.facts` dl, AskButton). For an ANALYTICS/Control-Tower screen — backend/resources/js/pages/DashboardPage.vue (HeroPanel + SheetSurface + MetricGrid + scopeNaming + FreshnessBanners + async TrendChart) and backend/resources/js/pages/SalesPage.vue. For a MULTI-MODULE centre with in-page sub-navigation — backend/resources/js/pages/ReportsPage.vue (the `.rail` pattern plus `router.replace({ query })` deep links).

### What a careless implementer would duplicate here

1. A SECOND SCOPE STORE. The highest risk. `stores/filters.js` already holds period + companies + currency + tax, persists to `sessionStorage['premier.filters']`, confines itself to the grant (`confineToGranted`), is reset per reader by `readerScoped.js`, is watched by `stores/terminology.js`, and is the sole writer of the stored selection via `chooseCompanies` → `PUT /companies/selection`. A `useLegalScopeStore` holding "company + jurisdiction + as-of" would duplicate every one of those behaviours and immediately disagree with `ScopePill`, `DateRangePill`, `DateFilterSheet`, `useCompanyChips` and the terminology store. Extend `stores/filters.js` state/`query`/`persist`/`restore` in place.

2. A SECOND COMPANY SELECTOR UI. `ScopePill.vue` + `DateFilterSheet.vue` already do grouping by Odoo connection (`companyGroups`), the `reports.view_combined` gate on multi-select (`mayTakeWhole`), scroll-and-focus into the companies section (`section="companies"`), and "All companies" vs "n companies" naming. A legal-only company dropdown would re-derive all of it. Note the one real trap: `ScopePill` hides itself on any path starting with `/admin` — put legal settings at `/legal/settings`, not `/admin/legal`, or the persistent selector that V4 §3 mandates disappears.

3. TWO ANSWERS TO "WHAT DOES THIS SCOPE COVER". There are deliberately TWO functions, and picking the wrong one prints the opposite of the truth: `lib/scope.js scopeNaming(meta.companies, granted)` reads a SERVER answer where empty means "nothing was asked" (kinds `none|all|one|some`), while `composables/companyChips.js scopeSummary(granted, selected)` reads the SWITCHER where empty means "every company I may see" (kinds `all|one|several`). Both files carry a docblock explaining why sharing one function would ship the bug. Do not write a third, and do not "unify" them.

4. A SECOND PERMISSION GATE. `router.test.mjs` asserts exactly one `router.beforeEach(permissionGuard)`. Legal routes declare `meta.permission` and nothing else; a per-page `if (!auth.can(...)) router.push('/forbidden')` would be a second, drifting gate. Equally, do not add a client-side permission list — `auth.can()` short-circuits for `is_owner` exactly as `User::permissionKeys()` does, and the permission catalogue lives in one place (`app/Domain/Access/Permissions.php`, which router.test.mjs parses).

5. A SECOND ANALYSIS RENDERER. `components/AnalysisView.vue` already renders the engine's `{rows, totals, metrics, total_groups}` + `meta` envelope as a table or five chart types, prints an unavailable figure's reason instead of a zero, flags recounted totals and estimate bases, and states the conditions footer (period, currency, tax, sources). Four screens mount it. If the legal rule engine emits the same envelope, V4 needs no new chart or table code. Writing `LegalAnalysisView.vue` would duplicate `lib/analysis.js`, `lib/series.js` and the whole unavailable-reason vocabulary.

6. A SECOND TABLE / STATE BLOCK. `DataTable.vue` is "the one table in the app" and already funnels `forbidden`/`offline`/`error` into `StateBlock` with the right retry affordance; `StateBlock.vue` is where the forbidden copy lives. A legal-only table would re-learn the `.num` vs `.sentence` bidi distinction and the phone card `primary` column rule — both of which were bugs before they were rules.

7. A SECOND CHART PALETTE. `lib/chartPalette.js` is already a duplicated-by-necessity copy of the `--chart-*` tokens (canvas cannot read custom properties), policed by `chartPalette.test.mjs`. Adding legal-specific series colours in a third place (a component's local array) breaks the "one product, one ramp" guarantee and the gain/loss green that `--chart-gain`/`--chart-loss` pin to `--positive-text`/`--danger-text`.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**A unified legal workspace with internal pages/tabs/routes under one main entry (V4 §3, §M3, §M9)**

- *Searched for, not found* — Grepped `children:` and `redirect` in backend/resources/js/router.js — zero matches. All 59 route records are flat siblings with no parent/layout route and no nested `<router-view>`. The only nested `<router-view>` in the tree is the single one in App.vue. The nearest existing precedent for "one destination, many internal modules" is not routing at all: `pages/ReportsPage.vue` draws an in-page `<nav class="rail">` and keeps the choice in `route.query.report` via `router.replace({ name: 'reports', query: {...} })`.
- *Proposal* — Extend the existing `routes` array in router.js with ONE parent record `{ path: '/legal', name: 'legal', component: () => import('./pages/legal/LegalCenterPage.vue'), meta: { permission: 'legal.view' }, children: [...] }`, and give each child its own `meta.permission`. `permissionGuard` already reads `to.meta` of the matched record, but verify child-route meta merging (vue-router does NOT merge parent meta into `to.meta` for the guard's `requirementsOf(to.meta)` call — only `to.matched[].meta`); either repeat the section key in each child's list the way `admin()` does, or widen `requirementsOf` to read `to.matched`. Do not add a second `beforeEach` — router.test.mjs asserts there is exactly one.

**Compatibility redirects so existing tax deep links keep working once the center becomes canonical (V4 §3: "migrate navigation/deep links with compatibility redirects rather than removing existing tax functionality")**

- *Searched for, not found* — Grepped `redirect` in router.js — zero matches. `/admin/tax` → `pages/admin/TaxPage.vue` is a plain route with `meta.permission: admin('admin.manage_settings')`, and nothing redirects anywhere.
- *Proposal* — Add `{ path: '/admin/tax', redirect: { name: 'legal.tax' } }`-style records to the same `routes` array (or keep `/admin/tax` and have it link into the center). Add an assertion to router.test.mjs that a redirect record declares no `meta.permission` (a redirect cannot be gated meaningfully — the target's guard decides).

**Jurisdiction / sub-jurisdiction / activity filters and an as-of date in the persistent scope (V4 §3, §9, §11)**

- *Searched for, not found* — Grepped `jurisdiction` across backend/resources/js — zero matches. Grepped `country` — only `customers.city ?? customers.country` table cells, `company.country_code` on admin/CompaniesPage.vue, and a `country` ranking dimension in SalesPage/RankingPanel. Grepped `as_of|asOf` — only `freshness.data_as_of` (a sync timestamp) and `plan.horizon.as_of` on CashFlowPage. `stores/filters.js` state is exactly `{range, start, end, companies, currency, taxBasis, tax}`; its `query` getter emits exactly `{range, tax_basis, start?, end?, companies?, currency?}`.
- *Proposal* — Extend `stores/filters.js` in place: add `jurisdiction`/`activity`/`asOf` to `state()`, to `persist()`, to the `restore()` validation (unrecognised values must fall back, as `range`/`tax` already do), and to the `query` getter; add setters beside `setRange`. Extend `DateFilterSheet.vue` with new sections and reuse its `section` prop (`'range'|'companies'` today) to add `'jurisdiction'`. Do NOT create a `legalFilters` store — `stores/filters.test.mjs` and `stores/companySelection.test.mjs` already hold this store's contract, and a second store would mean two scope sources for one screen.

**Record-list pages that react to a company switch**

- *Searched for, not found* — Grepped `useFilterStore|watch(|filters\.` in pages/InvoicesPage.vue, OrdersPage.vue, PaymentsPage.vue, DeliveriesPage.vue, ProductsPage.vue, StockPage.vue, PurchaseOrdersPage.vue — ZERO matches in all seven. `grep -rln useFilterStore` confirms they are absent from the 40-file consumer list. App.vue keys `<router-view>` on `current.path`, so a query-only change does not remount the page, and `ScopePill` IS rendered on these pages (PageHeader mounts it, and they are not under `/admin`). So a reader switches company on /invoices and the list does not refetch; only `ResolveCompanyContext`'s remembered selection makes the NEXT navigation correct.
- *Proposal* — Every V4 legal list must add the pattern the 19 analytics pages already use: `watch(() => filters.query, () => load(), { deep: true })` (see pages/SalesPage.vue:98, FinancePage.vue:119, CustomersPage.vue:148). Better: extend `composables/useListQuery.js` to optionally fold `filters.query` into `params()` and into its `onChange` watch, so the reaction is one import rather than a line every page can forget. Fixing the seven existing pages is out of V4's scope but worth a tracker entry.

**A shared facts / definition-list component for record detail views**

- *Searched for, not found* — `grep -rln 'class="facts"'` returns 9 page files (CustomerDetailPage, DeliveryDetailPage, InvoiceDetailPage, OrderDetailPage, PaymentDetailPage, ProductDetailPage, PurchaseOrderDetailPage, SettingsPage, SupplierDetailPage) and `grep -rc '^\.facts {'` shows each declares its own identical `<dl class="facts">` CSS block. There is no `components/FactsList.vue`, no `RecordSource.vue`, and no `recordSource` component — only the i18n family `recordSource.{company,companies,connection,sellingCompanies,…}` that each page assembles by hand into a local `rows`/`sourceFacts` array.
- *Proposal* — Add ONE `components/FactList.vue` taking `rows: [{key, label, value, slot?}]`, and have V4's obligation/rule/evidence/case detail views use it. Do not add a tenth copy of `.facts`. (Extracting the existing nine is optional cleanup, but V4 must not add to the pile.)

**Breadcrumb / return-navigation context across drilldowns (V4 §3: "Preserve company, jurisdiction, date/as-of and return navigation context across all internal pages and detail links"; §32: "drilldowns from group to country to company to obligation to rule, evidence, record and source")**

- *Searched for, not found* — Grepped `breadcrumb` across resources/js — zero matches. Grepped `backTo` — only `components/RankingPanel.vue:266` with its own in-component `trail__step` buttons, which is a drill trail inside one panel, not cross-route. There is no `meta.parent`, no `document.title` (grepped — zero), and no `router.afterEach`.
- *Proposal* — Carry return context in the query string the way `pages/ExplorerPage.vue` does with `?panel=` and ReportsPage does with `?report=`, and add one small `components/Breadcrumbs.vue` fed by the parent route's `children` plus `route.query.back`. The scope half (company, period) already survives because `stores/filters.js` is global; only the trail is missing.

**A generic approval/workflow UI primitive for payload-hash-bound approvals (V4 §1, §M1 "approval primitives", §28)**

- *Searched for, not found* — `grep -rn 'approval|Approval' resources/js` returns zero hits. Server-side the only matches are `app/Models/OdooHostApproval.php` + `app/Domain/Odoo/HostApprovals.php` (an outbound-host allowlist, not a business approval) and the decision models `ReorderDecision`/`CashFlowAssumption`. `grep -rn 'workflow'` in resources/js returns only a comment in pages/pagesLoad.test.mjs. The only step-up mechanism the client has is `components/ReauthDialog.vue` + the `403 / error: 'reauth_required'` contract in api/client.js (one automatic retry).
- *Proposal* — Build the shared approval primitive once, server-side, and give it ONE client surface — a `components/ApprovalDialog.vue` layered on `UiModal` that shows the immutable payload hash and goes through the existing `reauth_required` step-up rather than inventing a second password prompt. V4 §2 forbids a legal-only competing workflow engine; the client side of that rule is one dialog component and one endpoints group, used by every legal module.

**An unread/pending count surface in the shell for unified notifications, tasks and approvals (V4 §3, §25)**

- *Searched for, not found* — Grepped `unread|badge` in components/SideNav.vue and components/TopBar.vue — zero matches. `grep -rn unread` across resources/js matches only AnswerTurn/AssistantPage file-readability classes. SideNav's notifications entry is a plain `router-link` with no counter, and TopBar has no bell. `api/endpoints.js` `notifications.index(params)` returns a list with no advertised unread count on the client side.
- *Proposal* — Add an optional `badge` field to the `groups[].items[]` shape in SideNav.vue's `groups` computed and render it in the existing `.nav__item`, fed by one small store. Do not add a second navigation component or a floating counter.

**A `stale` and an `unknown` state in the shared state block (V4 §4: "No coverage means unknown, not 100% compliance"; DESIGN_SYSTEM.md §7 lists six states including stale)**

- *Searched for, not found* — `grep -n stale components/StateBlock.vue` matches only the docblock sentence "loading, empty, error, forbidden, offline and stale"; the template has branches for `loading`, `forbidden`, `error`, `offline` and a generic else. `grep -n 'states' i18n/en.js` shows `states.{loading,idleTitle,idleBody,errorTitle,errorBody,forbiddenTitle,forbiddenBody,emptyTitle,offlineTitle,offlineBody,notFound}` — there is no `states.staleTitle/staleBody`, no `states.emptyBody` (StateBlock passes `fallback ''`), and no `states.unknownTitle/unknownBody`. Stale copy lives under `freshness.stale`/`freshness.staleBody` and is rendered by FreshnessBanners.vue, not StateBlock.
- *Proposal* — Add an `unknown` branch and `states.unknownTitle`/`states.unknownBody` to StateBlock.vue + both dictionaries, and fix the docblock to stop claiming `stale` (or add that branch too). This is the component V4's "Unknown is not compliant" rule needs; adding a legal-only empty-state component instead would put the honesty rule in two places.

**i18n scale: a 13-module center's strings in one flat dictionary pair**

- *Searched for, not found* — `wc -l` on backend/resources/js/i18n/en.js = 3113 and ar.js = 3292, each a single `export default {}` with 65 top-level sections and no namespacing, no per-module files and no lazy loading (i18n/index.js's own docblock states "no lazy locale loading, no message compiler, no ICU syntax"). Both dictionaries ship in the main bundle.
- *Proposal* — Keep ONE dictionary pair (splitting them would break the parity/scan tests in i18n/i18n.test.mjs, which import `en`/`ar` directly) but give V4 a single top-level `legal: { … }` section with per-module sub-objects, mirrored exactly in ar.js. Any runtime-built key family (`legal.status.${code}`, `legal.reason.${code}`) must get an explicit enumeration test modelled on the existing `metric.reason.*` test in i18n.test.mjs, because the literal-key scan cannot see it.

**Focus management strong enough for approval and evidence dialogs**

- *Searched for, not found* — Read components/UiModal.vue in full: it adds a `keydown` Escape listener, sets `document.body.style.overflow`, and `panel.value?.focus()` after `nextTick`. There is no focus trap (no Tab interception, no sentinel elements) and no focus restore to the trigger on close. DateFilterSheet.vue:`revealCompanies()` documents having to use `requestAnimationFrame` to work around the panel focus move.
- *Proposal* — Add a focus trap and focus restore to `UiModal.vue` once, rather than to V4's dialogs. DESIGN_SYSTEM.md §8 already commits to "visible focus ring … never removed", so this is finishing an existing promise rather than a new rule.

**Per-route document title and router error handling**

- *Searched for, not found* — Grepped `document.title` across resources/js — zero matches; the title is static in resources/views/app.blade.php (`config('premier.app_name')`). Grepped `afterEach|beforeResolve|onError` in router.js and App.vue — zero matches, so a failed lazy chunk import silently leaves the old page up.
- *Proposal* — If V4 wants per-page titles, add one `router.afterEach` in router.js driven by a `meta.titleKey` and `t()`. Add `router.onError` to toast a chunk-load failure via `useUiStore().toast`. Both are shell-level, one place.

**A legal/compliance icon family**

- *Searched for, not found* — Read the `PATHS` registry in components/UiIcon.vue: 67 declared names (`dashboard … chevron`), with no `legal`, `gavel`, `shield`, `document`, `calendar`, `jurisdiction`, `rule`, `evidence`, `case` or `approval` mark. `components/uiIcon.test.mjs` asserts the registry has no duplicate keys and that every name any template asks for is declared; `UiIcon` renders nothing (and logs in DEV) for an undeclared name.
- *Proposal* — Add the handful of marks V4 needs to `PATHS` in UiIcon.vue, on the same 24×24 grid and 1.6 stroke, with a comment per mark explaining how it differs from the neighbouring ones (the existing convention). Do not pull in an icon package — UiIcon's docblock states the reason, and tokens.test.mjs/uiIcon.test.mjs both assume this registry.

## Approvals, workflow, notifications, scheduler, queues, audit

### Notification evaluation pass: runs detectors, holds a PER-TYPE watermark in app_settings, survives one detector throwing, suppresses business alerts while the first Odoo sync runs

**Where** — backend/app/Domain/Notifications/NotificationEngine.php (final class, lines 37-231); watermark key constant `notifications.last_evaluation_started_at` line 39; PLATFORM_HEALTH_TYPES line 49; registered in backend/app/Providers/NotificationServiceProvider.php:48-65

**Entry point**

```
NotificationEngine::run(?array $onlyTypes = null, bool $dryRun = false): array — returns ['since'=>[type=>iso], 'started_at', 'waiting_for_initial_sync', 'detectors'=>[class=>['type','candidates','truncated?','error?']], 'outcomes', 'dry_run']
```

**V4 usage** — V4 legal/compliance alerts become new Detector implementations appended to the SAME constructor variadic in NotificationServiceProvider.php:48-65. Do not instantiate a second engine. The per-type watermark means a legal detector added to the morning pass does not steal the ten-minute pass's window.

> **Caveat.** The class is `final` with a variadic `Detector ...$detectors` constructor — the only extension point is the provider binding. A detector that throws is logged as `notifications.detector_failed` and its watermark is NOT advanced, so V4 detectors must be idempotent across a repeated window. `$this->rules->preload()` is called once per run, so a rule row written mid-run is not seen.

### Recipient resolution + authorisation + threshold + daily cap + quiet hours + database-enforced dedupe + push hand-off. This is the single funnel every alert must pass through.

**Where** — backend/app/Domain/Notifications/NotificationDispatcher.php (lines 30-337). Permission gate `recipientsFor()` line 112; `deliver()` line 153; `thresholdVerdict()` line 257; `isCapped()` line 312

**Entry point**

```
NotificationDispatcher::dispatch(Candidate $candidate, DetectionWindow $window): void and NotificationDispatcher::outcomes(): array<string,int>
```

**V4 usage** — Every V4 alert (deadline approaching, obligation overdue, licence renewal, regulatory change, pending approval reminder) must be yielded as a Candidate and handed to this method. It already enforces `NotificationTypes::permissionFor($type)` and `User::canAccessCompany($companyId)`, which is V4's company-isolation requirement for free.

> **Caveat.** Outcome counters are per-instance and the binding is `bind` not `singleton` (NotificationServiceProvider.php:41) — a V4 command that injects the dispatcher accumulates its own counters, as OdooKeyReminders does. `allUsers()` loads EVERY active user once with role/overrides/companyAccess eager-loaded; a legal detector yielding per-company candidates across many users is O(users x candidates). Quiet hours suppress only the push and the in-app row still says `push_result = 'quiet_hours'` — there is no later re-send.

### Recipient-independent event value object carrying the numeric fields a per-user rule threshold filters on, plus first-run and age-exemption flags

**Where** — backend/app/Domain/Notifications/Candidate.php (final readonly class, constructor lines 32-54; isDigest() line 65)

**Entry point**

```
new Candidate(type: string, companyId: ?int, dedupeKey: string, severity: string, title: string, titleAr: string, body: ?string, bodyAr: ?string, data: array, deepLink: ?string, amount: ?string, amountCurrency: ?string, amountDate: ?CarbonImmutable, quantity: ?string, quantityComparison: 'at_least'|'at_most', days: ?int, daysComparison: 'at_least'|'at_most', onlyForUserId: ?int, occurredAt: ?CarbonImmutable, ageExempt: bool, announceOnFirstRun: bool)
```

**V4 usage** — A legal deadline alert sets `days` with `daysComparison: 'at_most'` (count-down, like ExpiringStockDetector); an overdue obligation sets `days` with `'at_least'` (count-up, like OverdueInvoiceDetector). A penalty-exposure alert sets `amount`/`amountCurrency`/`amountDate` so the existing currency-aware threshold applies. Set `ageExempt: true` for a standing compliance position so it is never dropped as 'too old'.

> **Caveat.** `titleAr` is REQUIRED (not nullable) — every V4 candidate must carry Arabic. `severity` is a free string; the only values in use are info|success|warning|danger (notifications.severity column comment, ops migration line 56). `announceOnFirstRun` defaults to false, so a brand-new legal detector raises NOTHING on its first pass unless set true.

### The time slice an evaluation is responsible for, with a safe first-run floor and a business-timezone 'today'

**Where** — backend/app/Domain/Notifications/DetectionWindow.php (final readonly class, lines 19-52)

**Entry point**

```
new DetectionWindow(?CarbonImmutable $since, CarbonImmutable $now, bool $isFirstRun = false); DetectionWindow::firstRun(?CarbonImmutable $now = null): self; $window->appearedSince(): CarbonImmutable; $window->businessToday(): CarbonImmutable
```

**V4 usage** — V4 detectors take this as their only argument. `businessToday()` already applies `premier.business_timezone` (Asia/Kuwait) — use it for every legal date comparison instead of `CarbonImmutable::today()`.

> **Caveat.** `appearedSince()` falls back to `now - premier.notifications.max_event_age_hours` (48h) on a first run, so a legal obligation whose deadline was set three months ago is invisible to a windowed query on first run. Positions (deadlines, statuses) must be queried against `businessToday()`, not `appearedSince()`.

### Detector contract and the truncation-reporting contract + the shared read helpers every detector uses to read across the whole mirror without a request scope

**Where** — backend/app/Domain/Notifications/Detectors/Detector.php:17-26; ReportsTruncation.php:16-20; ReadsTheMirror.php (trait, lines 23-135)

**Entry point**

```
interface Detector { public function type(): string; public function detect(DetectionWindow $window): iterable; } · interface ReportsTruncation { public function truncated(): bool; } · trait ReadsTheMirror: protected atMost(Builder $query, int $limit): Collection; protected readLimit(): int; protected activeCompanyIds(): array; protected businessDate(mixed $value, ?string $timezone = null): CarbonImmutable; protected partyName(?string $name, string $fallback): string; protected trimQuantity(string $value): string
```

**V4 usage** — Each V4 legal detector implements Detector, uses `ReadsTheMirror`, and implements ReportsTruncation when it reads a bounded list. `activeCompanyIds()` is the correct company list for a background pass — it already excludes `is_active = false` and `is_selected = false` companies (V3 §9), which V4's 'companies the owner took out of Premier' rule needs.

> **Caveat.** `ReadsTheMirror` documents that detectors run with NO resolved company scope and must drop the global scope explicitly on each query — see backend/app/Domain/Notifications/Detectors/SecurityEventDetector.php:103 which queries AuditLog (not CompanyScoped) directly. `businessDate()` exists because `CarbonImmutable::parse($carbon, $tz)` silently ignores the timezone argument — use the helper, not Carbon, for any legal date.

### The single catalogue of alert types: name/name_ar, the permission a recipient must hold, whether it can be silenced, which thresholds it accepts, and the per-type push sentences

**Where** — backend/app/Domain/Notifications/NotificationTypes.php (14 constants lines 19-46; catalogue() lines 55-200)

**Entry point**

```
NotificationTypes::catalogue(): array<string, array{name,name_ar,permission,configurable,thresholds,description,push_body,push_body_ar}>; ::keys(): list<string>; ::configurable(): list<string>; ::permissionFor(string $type): ?string; ::pushTextFor(string $type, string $locale = 'ar'): array{title,body}
```

**V4 usage** — Every V4 alert type is added here as a new const + catalogue entry with its legal permission (e.g. a new `legal.view_obligations`) and `configurable: false` for anything that warns the platform's compliance state is unknown. The settings screen (NotificationRuleController::index) and the rule validator both read this list, so adding here is the whole wiring for the UI.

> **Caveat.** `notifications.type` and `notification_rules.type` are both `string(…, 48)` (ops migration lines 35 and 55) — a V4 type key must be ≤48 chars. A type absent from the catalogue still gets stored (DeliverScheduledReports writes `type = 'scheduled_report'`) but then: `pushTextFor()` falls back to a generic 'New alert', and `NotificationController::index` rejects `?type=` for it because it validates against `NotificationTypes::keys()` (NotificationController.php:31).

### Per-user/per-company/per-type rule rows with five-level precedence, amount/quantity/day thresholds, quiet hours, channel list and a daily cap; resolved once per run in memory

**Where** — backend/app/Domain/Notifications/RuleResolver.php:24-125; backend/app/Domain/Notifications/EffectiveRule.php:16-69; model backend/app/Models/NotificationRule.php; table `notification_rules` in backend/database/migrations/2026_01_01_000900_create_ops_tables.php:31-49 (unique on user_id+company_id+type)

**Entry point**

```
RuleResolver::preload(): void; RuleResolver::for(int $userId, ?int $companyId, string $type): EffectiveRule; EffectiveRule->wantsPush(): bool; EffectiveRule->isQuietAt(CarbonImmutable $localTime): bool
```

**V4 usage** — V4 needs no new rule table. A legal alert type added to the catalogue is immediately configurable per person per company, with quiet hours and a cap, through the existing `PUT /api/v1/notifications/rules` endpoint.

> **Caveat.** THREE discrepancies a V4 developer will trip on. (1) The channel whitelist is hardcoded in two places — RuleResolver.php:89,94,102 and NotificationRuleController.php:89,125 — both `['in_app','push']`; adding an email or WhatsApp channel means editing both. (2) `EffectiveRule::wantsInApp()` (line 38) is dead code, never called anywhere in app/ or tests/ — the in-app row is always written. (3) The default daily cap is inconsistent: the column default and RuleResolver fallback are 50 (migration line 44, RuleResolver.php:66,109) but NotificationRuleController.php:126 writes 20 when the client omits `max_per_day`, so saving any rule silently halves the cap docs/NOTIFICATIONS.md §4 promises.

### The notification record itself, its database-enforced dedupe, and the ONE read gate that re-authorises a stored row against the reader's CURRENT company grants

**Where** — backend/app/Models/Notification.php (scopeVisibleTo lines 63-70, scopeUnread line 43); table `notifications` with `unique(['user_id','dedupe_key'])` and indexes `(user_id, read_at, created_at)`, `(company_id, type)` at backend/database/migrations/2026_01_01_000900_create_ops_tables.php:51-72

**Entry point**

```
Notification::query()->visibleTo(User $user, array $allowedCompanyIds): Builder; Notification::query()->unread(): Builder; columns: user_id, company_id (nullable), type(48), severity(16), title, title_ar, body, body_ar, data(jsonb), deep_link, dedupe_key(191), read_at, push_sent_at, push_result(24)
```

**V4 usage** — Every V4 read of a legal notification goes through `visibleTo()` with `CompanyContext::grantedIds()`, exactly as NotificationController.php:40-47,72-75 and SendPushNotification.php:75-78 do. The unique index is the idempotency mechanism for repeated legal-calendar passes: key a deadline reminder `legal_obligation:{id}:due:{days}` and a re-run writes nothing.

> **Caveat.** A row with `company_id = null` is treated as platform-wide and is visible to anyone holding the type's permission (scopeVisibleTo lines 67-69) — a V4 legal alert MUST carry a company_id or it leaks across companies. There is no `odoo_connection_id` on notifications, so V4's 'strict connection isolation' can only be achieved via company_id. `destroy` is keyed on ownership alone, deliberately (NotificationController.php:119-126).

### Pluggable delivery channel abstraction (the model for adding email/WhatsApp) plus the queued per-notification delivery job with retry, dead-token revocation, re-authorisation at run time and a failed() hook

**Where** — backend/app/Domain/Notifications/Push/PushTransport.php:9-25, PushMessage.php:19-56, PushResult.php:14-48, FcmPushTransport.php, LogPushTransport.php, NullPushTransport.php; job backend/app/Jobs/SendPushNotification.php:29-208; binding NotificationServiceProvider.php:69-81

**Entry point**

```
interface PushTransport { send(DeviceToken $device, PushMessage $message): PushResult; isConfigured(): bool; name(): string; } · PushMessage::from(Notification $notification, string $locale = 'ar'): self · PushResult::sent()/notConfigured()/deadToken()/failed(string $detail, bool $retryable = false) · SendPushNotification::dispatch(int $notificationId)
```

**V4 usage** — V4's extra channels (V4 spec §25 asks for email and WhatsApp) should be modelled on this interface — a transport contract + a driver switch in a provider + a `*_result` column — not a bespoke sender. Note the deliberate rule PushMessage enforces: the push carries only the per-TYPE sentence and an id, never the row's title/body, because the figure must stay behind the lock screen. Legal alerts (penalty amounts, case names) must keep that rule.

> **Caveat.** Default driver is `null` (config/premier.php:192) — nothing is sent until a Firebase project exists, and docs/NOTIFICATIONS.md §5 states FcmPushTransport has never performed a real send. `SendPushNotification` re-resolves the company scope at run time (lines 75-86) and records `no_longer_permitted` rather than sending; copy that for any new channel. `public array $backoff = [30, 300]` with `$tries = 3` and `$timeout = 60`, queue `notifications`.

### Notification retention pruning, batched, with read/unread treated differently

**Where** — backend/app/Console/Commands/PruneNotifications.php:26-82 (UNREAD_FACTOR = 4, line 33)

**Entry point**

```
php artisan premier:prune-notifications [--dry-run]; config key premier.notifications.retention_days (default 90, 0 = keep everything)
```

**V4 usage** — V4 legal notifications are pruned by this command automatically — no new pruner. If V4 needs a longer retention for compliance evidence, extend this command with a per-type retention map rather than exempting rows elsewhere.

> **Caveat.** Deletes rows regardless of type, so a legal reminder is not durable evidence — the audit trail is (the command's own docblock says so, lines 19-21). V4 'Compliance Evidence Management' must write to audit_logs or its own table, never rely on a notification row surviving.

### The whole scheduler: eleven named entries plus three framework prunes, each with timezone, overlap guard and one-server lock

**Where** — backend/routes/console.php (entire file, 191 lines)

**Entry point**

```
Schedule::command('…')->everyTenMinutes()|hourly()|dailyAt('HH:MM')|weeklyOn(1,'02:05')->timezone(config('premier.business_timezone','Asia/Kuwait'))->name('…')->withoutOverlapping(N)->onOneServer()->description('…')
```

**V4 usage** — V4's legal calendar cadences (daily / weekly / monthly / quarterly / annual, V4 spec §25) are added here as new named entries. Every existing cadence and its company-scope mechanism: `odoo-sync-cycle` everyMinute (fan-out over EVERY active connection via RunOdooSyncCycle::dispatchForEveryActiveConnection, console.php:28-61); `odoo-nightly-reconcile` dailyAt 03:17; `odoo-rediscover` weeklyOn Monday 02:05; `rate-calendar` hourly; `odoo-key-reminders` dailyAt 08:00 (loops OdooConnection::where is_active); `notifications-evaluate` everyTenMinutes with seven explicit --type flags; `notifications-morning` dailyAt 07:10 with three --type flags; `notifications-executive-brief` dailyAt 07:25 withoutOverlapping(60); `deliver-scheduled-reports` hourly withoutOverlapping(30); `prune-exports` dailyAt 02:30; `prune-notifications` dailyAt 02:45; `horizon-snapshot` everyFiveMinutes;…

> **Caveat.** CRITICAL CONVENTION TRAP, confirmed as a live defect: a detector registered in NotificationServiceProvider is NOT run unless a console.php entry names its --type. `BudgetDetector` is registered (NotificationServiceProvider.php:59) and `budget_overspent` is in the catalogue (NotificationTypes.php:38,149) and documented in docs/NOTIFICATIONS.md §2, but no scheduler entry names it — the only --type flags present are the eleven listed above (verified by `grep -oE '\-\-type=[a-z_]+' routes/console.php`). So `budget_overspent` never fires in production. V4 must add a console.php --type for each new type, or register an entry with no --type at all. Scope is carried per entry by the command, never by the scheduler: there is no company argument on any entry.

### Per-slot exactly-once delivery for a user-defined recurring job — the ONLY 'run this standing instruction once per period' primitive in the codebase — with permission revalidation on every firing

**Where** — backend/app/Console/Commands/DeliverScheduledReports.php:45-293 (claim() lines 114-126 is the one conditional UPDATE; deliver() lines 131-234 revalidates); model backend/app/Models/ReportSchedule.php:20-104

**Entry point**

```
ReportSchedule->isDue(?CarbonImmutable $now = null): bool; ReportSchedule->slotFor(?CarbonImmutable $now = null): string (daily 'Y-m-d', weekly 'o-\WW', monthly 'Y-m'); the claim is `ReportSchedule::query()->whereKey($id)->where(fn($q)=>$q->whereNull('last_slot')->orWhere('last_slot','!=',$slot))->update([...]) === 1`
```

**V4 usage** — V4's legal calendar tasks and recurring obligations need exactly this shape: an hourly scheduler entry, a per-record `hour`/`weekday`/`day_of_month`, a `last_slot` claimed by one conditional UPDATE before any work, and the owner re-read from the database and re-checked against permission + company scope on every firing (lines 135-182). EXTEND ReportSchedule's columns/cadences or copy the claim idiom; do not invent a lock.

> **Caveat.** Cadences are only daily|weekly|monthly (ReportSchedule::CADENCES line 30) — no quarterly or annual, which V4 §25 requires. `LAST_SAFE_DAY = 28` caps day_of_month so every month has one. `isDue()` compares on the HOUR, not the minute, so a missed 07:00 still delivers at 08:00 — and the slot stays claimed on failure by design (command lines 89-98), so a failed legal task does not retry that period. This command also writes a Notification row DIRECTLY (notify(), lines 242-259) bypassing the dispatcher: no push is queued and `type = 'scheduled_report'` is not in the catalogue.

### Queue/job conventions, enforced by architecture tests rather than documented: unique-job locks that expire, queues a worker actually reads, reservation longer than any timeout, and failure hooks that write an outcome a human reads

**Where** — backend/app/Jobs/ (9 jobs); enforcement at backend/tests/Architecture/QueueNameTest.php, QueueTimeoutTest.php, UniqueJobExpiryTest.php; supervisors in backend/config/horizon.php:229-335; failed-job store config/queue.php:141-145 (`database-uuids`, table failed_jobs)

**Entry point**

```
class X implements ShouldQueue (+ ShouldBeUnique or ShouldBeUniqueUntilProcessing) { use Queueable; public int $tries; public int $timeout; public int|array $backoff; public function __construct(...){ $this->onQueue('<a queue a supervisor reads>'); } public function uniqueId(): string; public function uniqueFor(): int; public function handle(...): void; public function failed(?Throwable $e): void; }
```

**V4 usage** — A V4 job (filing-package build, regulatory-change fetch, evidence export) must: name one of the existing queues — `sync`,`sync-2`,`sync-3`,`sync-4`,`notifications`,`exports`,`default` — or add a Horizon supervisor in the SAME change; declare `uniqueFor()` ≥ `$timeout` if it is ShouldBeUnique; keep `$timeout` below `queue.connections.redis.retry_after` (2000s); and implement `failed()` to stamp a terminal state on its row, as RunReportExport.php:160-170 and SendPushNotification.php:186-200 do.

> **Caveat.** `ShouldBeUnique` without `uniqueFor()` takes a lock with NO TTL (UniqueJobExpiryTest docblock) and a killed worker blocks that key for ever. Current declarations for reference: RunReportExport tries 2 / backoff 10 / timeout from `premier.exports.budget_seconds + 120` / queue from `premier.exports.queue` / also `retryUntil()`; SendPushNotification tries 3 / backoff [30,300] / timeout 60 / queue 'notifications'; the five sync jobs tries 1 / timeouts 300-1800 / per-connection lane. There is NO dead-letter mechanism beyond `failed_jobs` and `queue:prune-failed --hours=336` (console.php:191) — nothing reads failed_jobs and raises an alert.

### Per-connection queue lanes, so one tenant's long chain cannot starve another, with the lane list checked against Horizon's merged provisioning plan

**Where** — backend/app/Domain/Sync/SyncLane.php:37-170 (LANES line 48); backend/tests/Architecture/SyncLaneTest.php

**Entry point**

```
SyncLane::forId(int $connectionId): string; SyncLane::for(OdooConnection $connection): string; SyncLane::assign(OdooConnection $connection): string; SyncLane::configured(): list<string>; SyncLane::isKnown(string $lane): bool; SyncLane::occupancy(): array; SyncLane::isShared(OdooConnection $connection): bool
```

**V4 usage** — If a V4 job is long-running and per-connection (a full regulatory re-read, an evidence package for one account), use `SyncLane::forId($connectionId)` rather than inventing a lane — and read SyncLaneTest first, because `for()` refuses a lane no supervisor reads.

> **Caveat.** Only four lanes exist; a fifth Odoo account shares one and that sharing is reported, not hidden.

### The audit write API: one method, redaction before write, actor/subject/company/ip/user-agent capture, and a mirror of security-relevant actions to the `security` log channel

**Where** — backend/app/Domain/Access/AuditLogger.php:21-137 (SECURITY_ACTIONS lines 24-62); redaction via backend/app/Domain/Support/Redactor.php; 102 call sites across app/

**Entry point**

```
AuditLogger::log(string $action, ?Model $subject = null, array $changes = [], array $context = [], ?User $actor = null, ?int $companyId = null): AuditLog · AuditLogger::logChange(string $action, Model $subject, array $before, ?User $actor = null): AuditLog
```

**V4 usage** — Every V4 legal act — rule version approved, filing marked ready, obligation closed, enforcement rule changed, approval granted or refused — calls `log()` with a dotted action (`legal.rule_approved`, `legal.filing_submitted`) and an explicit `companyId`. For an edit, use `logChange()` with `$subject->getAttributes()` captured before the mutation; it omits unchanged attributes. Resolve by constructor injection or `app(AuditLogger::class)` — there is no explicit container binding, it is auto-wired (its `?Request $request = null` parameter resolves the current request).

> **Caveat.** `companyId` is an EXPLICIT argument that defaults to null — V4 must pass it or the row is unattributable to a company, which breaks the per-company legal trail. `actor_type` is derived as user|scheduler|system from whether an actor was passed and `app()->runningInConsole()`, and `actor_label` is `User::signInLabel()`. Adding a V4 action to SECURITY_ACTIONS (line 24) is what puts it on the security log channel — that list is the only mechanism.

### Append-only audit storage, enforced at the model layer, not merely intended

**Where** — backend/app/Models/AuditLog.php:19-57 (booted() lines 29-38 throws LogicException on updating and deleting); table `audit_logs` at backend/database/migrations/2026_01_01_000900_create_ops_tables.php:157-174

**Entry point**

```
Columns: id, user_id (nullOnDelete), actor_type(24), actor_label, action(64), subject_type(96), subject_id(64), company_id (nullOnDelete), ip(45), user_agent(512), changes(jsonb), context(jsonb), created_at (useCurrent, $timestamps = false). Indexes: (user_id, created_at), (action, created_at), (subject_type, subject_id)
```

**V4 usage** — V4 reuses this table for its legal trail — the `(subject_type, subject_id)` index is exactly the read 'every audit entry about this obligation/filing/rule version', which V4's evidence view needs. Do not add a parallel `legal_audit_logs` table; the append-only guarantee and the redaction are already here and nothing else in the codebase has them.

> **Caveat.** `action` is capped at 64 chars. A V4 cleanup or cascade touching this model throws rather than deleting, so a company hard-delete must leave its audit rows behind (company_id is nullOnDelete, user_id likewise). `created_at` only — there is no updated_at.

### The audit read endpoint: filtering by action family, user, company and business-timezone date range, with the distinct action list for the UI

**Where** — backend/app/Http/Controllers/Api/V1/Admin/AuditLogController.php:20-83; route backend/routes/api.php:1235-1236 gated `permission:admin.view` then `permission:admin.view_audit_log`

**Entry point**

```
GET /api/v1/admin/audit-log?action=&user_id=&company_id=&from=&to=&per_page= — `action` ending in '.' matches the family by LIKE, otherwise exact (lines 38-40); dates converted with BusinessTime::dayStart()
```

**V4 usage** — V4's compliance-evidence view should extend this controller/endpoint (add a subject_type/subject_id filter) rather than build a second audit reader. Its `meta.actions` distinct list is how the client builds its filter.

> **Caveat.** IMPORTANT for V4's isolation requirement: this read is NOT company-scoped. `company_id` is an optional FILTER, never a constraint against the reader's granted companies — anyone holding `admin.view_audit_log` reads every company's and every connection's audit rows. `AuditLogger` itself exposes no read/query API at all, so every reader hits `AuditLog::query()` directly; there is no scoped accessor to reuse, and `AuditLog` does not use the CompanyScoped trait (verified: backend/app/Models/Concerns/CompanyScoped.php is not referenced from AuditLog.php).

### Re-authentication: proving, mid-session and per-token, that the holder is still the account owner, before an act that changes who can see what. This is the closest existing thing to 'authorised human confirmation of a privileged operation'.

**Where** — backend/app/Domain/Access/Reauthentication.php:26-101; middleware backend/app/Http/Middleware/EnsureRecentAuthentication.php:26-46 (alias `reauth`, backend/bootstrap/app.php:39); endpoint backend/app/Http/Controllers/Api/V1/Auth/ReauthenticationController.php:28-133; column `reauth_confirmed_at` on personal_access_tokens (backend/database/migrations/2026_12_14_090000_add_reauth_confirmed_at_to_personal_access_tokens.php)

**Entry point**

```
Reauthentication::required(): bool; ::windowMinutes(): int; ::tokenOf(?User $user): ?PersonalAccessToken; ::confirmedAt(?PersonalAccessToken): ?CarbonImmutable; ::confirmedUntil(?PersonalAccessToken): ?CarbonImmutable; ::isFresh(?PersonalAccessToken $token): bool; ::stamp(PersonalAccessToken $token, ?CarbonImmutable $at = null): CarbonImmutable — and in routes: `Route::middleware('reauth')->group(...)`
```

**V4 usage** — Every V4 route that approves, files, closes or enforces must sit inside `Route::middleware('reauth')->group(...)`, exactly as the user/role/Odoo-key routes do (routes/api.php:1034, 1054, 1081, 1102). The 403 body carries `error: 'reauth_required'`, `window_minutes` and `confirm_url` so the existing web client already knows how to raise the password prompt and retry.

> **Caveat.** This proves IDENTITY within `premier.admin_reauth_window_minutes` (default 15) and nothing more. It is bound to the TOKEN, not to a payload: there is no link between the confirmation and the specific operation it authorised, so any privileged request within the window rides the same confirmation. Setting the window to 0 disables it entirely while leaving the middleware on the routes. The controller also demands the second factor where the account has one (lines 63-65, 96-133).

### In-session password verification as a real authentication attempt: failure counter, lockout at premier.login.max_attempts, 423 with `account_locked`, and an audit row — in one place for every handler that asks for the password again

**Where** — backend/app/Domain/Access/CredentialCheck.php:35-123

**Entry point**

```
CredentialCheck::verify(User $user, string $candidate, string $purpose, string $field = 'current_password', string $message = 'That password is not correct.'): void — throws ValidationException (422) or HttpResponseException (423); CredentialCheck::assertNotLocked(User $user, string $purpose): void
```

**V4 usage** — If a V4 approval step asks for the password inline rather than going through `reauth`, it MUST go through this class with its own `$purpose` string (the existing purposes are `password_change`, `reauthentication`, `two_factor_disable`). Writing `Hash::check()` in a legal controller re-creates exactly the hole this class was built to close: 422 with no counter, no lockout and no audit row.

> **Caveat.** It writes `auth.password_check_failed` and `auth.locked_out` audit rows — both already in SECURITY_ACTIONS, so a V4 purpose automatically reaches the security channel and SecurityEventDetector's watch list for `auth.locked_out`.

### A proposed→decided lifecycle over a FROZEN payload, scoped to the caller's companies, with both the author and the decider named on the row. The nearest thing in the codebase to an approval primitive.

**Where** — backend/app/Domain/Intelligence/CashFlow/PlanningAssumptionLog.php:30-168; model backend/app/Models/CashFlowAssumption.php:22-76 (PROPOSED/APPROVED/REJECTED/WITHDRAWN lines 25-39); table at backend/database/migrations/2026_12_18_030000_record_a_cash_plan_somebody_entered_themselves.php:43-84; endpoint backend/app/Http/Controllers/Api/V1/CashFlowController.php:219-233 gated Permissions::FINANCE_PLAN_CASH

**Entry point**

```
PlanningAssumptionLog::record(MetricContext $context, int $companyId, string $direction, string $label, string $amount, string $currency, CarbonImmutable $expectedOn, User $by, ?string $note = null): ?PlanningAssumption · PlanningAssumptionLog::decide(MetricContext $context, int $id, string $status, User $by): ?PlanningAssumption · ::all(MetricContext, array $statuses = []): list · ::one(int $id, MetricContext): ?PlanningAssumption
```

**V4 usage** — This is the pattern V4's Approval Mode should generalise, and the design rules are already argued out in its docblocks: (1) only `status` is mutable, every other column is the figure the approver saw — to change it you withdraw and re-enter (PlanningAssumptionLog.php:22-28); (2) the legal transition set is explicit and one-way — proposed→approved/rejected/withdrawn, approved→withdrawn only, and nothing returns to proposed (lines 99-106); (3) the company check lives in the service, not the controller, because 'a request body naming a company id is a request, not an authority' (lines 18-21); (4) a refusal is a 404, never a 409, so the caller does not learn the row exists.

> **Caveat.** It is NOT generic: the payload is three hardcoded money columns (amount/currency/expected_on/direction/label) on ONE table, not an arbitrary serialised operation. It binds no operation — approving changes a status that the cash-flow engine then reads; nothing is executed. `decide()` lets the SAME user who recorded the row approve it: there is no four-eyes check. And it writes NO audit row — `grep -n 'audit' CashFlowController.php` returns nothing, so an approval that moves money in a statement leaves no entry in audit_logs.

### Append-only decision log bound to the figure the decider saw, with a stale-payload refusal that rejects a decision taken against a number that has since moved

**Where** — backend/app/Domain/Intelligence/Reorder/DecisionLog.php:29-168; model backend/app/Models/ReorderDecision.php:24-79 (APPROVED/REJECTED/ORDERED/CLEARED lines 29-47); table at backend/database/migrations/2026_12_18_010000_record_what_an_owner_decided_about_a_recommendation.php:47-87 (deliberately NO unique key on company+product); endpoint backend/app/Http/Controllers/Api/V1/ReorderController.php:131-205 with staleFigure() lines 375-398, gated Permissions::INVENTORY_DECIDE_REORDER

**Entry point**

```
DecisionLog::record(MetricContext $context, int $companyId, int $productId, string $status, User $by, ?string $note = null, ?string $reference = null, ?ReorderRecommendation $against = null): ?Decision · ::current(array $productIds, MetricContext $context): array<int,array<int,Decision>> · ::history(int $companyId, int $productId, MetricContext $context, int $limit = 50): list<Decision>
```

**V4 usage** — Two mechanisms V4's approval primitive must copy verbatim. (1) The payload is RECOMPUTED server-side at decision time, never taken from the client, 'because a quantity a caller supplies is a quantity a caller can invent' (ReorderController.php:120-130). (2) `staleFigure()` compares what the client says it saw against what the engine now says and returns 409 `figure_moved` with both numbers rather than filing the new one — 'a screen that files the 240 under their name because it refreshed between the render and the click has forged a decision'. A legal approval of a penalty amount or a filing figure needs exactly this. (3) 'Current' is the latest row by a SQL window function, read in rank order — see DecisionLog.php:97-128 for why taking it in PHP by overwriting a key is wrong.

> **Caveat.** Append-only by convention and read discipline, not enforced by the model (unlike AuditLog, which throws). No audit row is written for a reorder decision either. `record()` returns null — not an exception — for an out-of-scope company or an unknown status, so callers must check.

### Per-reader decision on a finding that is recomputed rather than stored, joined by a content fingerprint that includes the period

**Where** — backend/app/Domain/Intelligence/Insights/DecisionBook.php:23-151; model backend/app/Models/InsightDecision.php (DISMISSED/SAVED/FOLLOW_UP lines 23-30); table at backend/database/migrations/2026_12_18_080000_let_an_owner_dismiss_save_or_follow_up_an_insight.php:51-83 (unique user_id+fingerprint; indexes (user_id,state) and (user_id,follow_up_on)); endpoint backend/app/Http/Controllers/Api/V1/InsightController.php:247

**Entry point**

```
DecisionBook::forFindings(User $user, array $fingerprints): array<string,InsightDecision> · ::record(User $user, Insight $insight, array $period, string $state, ?string $note = null, ?string $followUpOn = null): InsightDecision · ::recordParts(User $user, string $kind, ?string $subject, array $companyIds, array $period, array $state…) · ::forget(User $user, InsightDecision $decision): bool · ::workspace(User $user, ?string $state = null): Collection
```

**V4 usage** — V4's 'acknowledge this regulatory change / mark this risk for follow-up' should reuse this shape: fingerprint = kind + subject + companies + period, so a finding recurring in a later period is a NEW finding with no decision against it. `follow_up_on` + the `(user_id, follow_up_on)` index is the only due-date list that already exists.

> **Caveat.** A decision is explicitly ONE READER'S, never the organisation's — 'one manager dismissing a finding must not hide it from another' (migration lines 27-34). That is the opposite of what a compliance obligation needs, which must be closed once for the company. The row stores NO figures by design. And `forFindings` is keyed on fingerprint only — it is not an approval and nothing is bound to it.

### Approve/revoke of a named resource that can only ever NARROW an existing permission, with a `grandfathered` state so introducing the record broke nothing, and an audit row on both verbs

**Where** — backend/app/Domain/Odoo/HostApprovals.php:34-130; model backend/app/Models/OdooHostApproval.php:28-81 (APPROVED, GRANDFATHERED, wasApprovedByAPerson() line 77); table at backend/database/migrations/2026_12_17_140000_record_which_host_each_odoo_account_was_approved_for.php:44-90; routes backend/routes/api.php:1109-1111 inside `reauth`

**Entry point**

```
HostApprovals::approve(OdooConnection $connection, string $host, ?User $approver, ?string $note = null): OdooHostApproval · ::assertApproved(OdooConnection $connection, string $url): void (throws UnsafeOdooHostException) · ::isApproved(OdooConnection, ?string $url = null): bool · ::covering(OdooConnection, ?string $url = null): ?OdooHostApproval
```

**V4 usage** — V4's Enforcement Mode should borrow two rules stated here: an approval is 'a second gate, never a bypass' — it is checked AFTER the hard guard and can only refuse something the guard would have allowed; and it is re-checked on EVERY request, not at save time, 'because a revocation that only took effect at the next save would not be a revocation' (HostApprovals.php:68-77). Audit actions `admin.odoo_host_approved` / `admin.odoo_host_revoked` already exist.

> **Caveat.** It approves a STRING (a hostname) against a connection — there is no payload and no pending state. It is a standing permission, not a per-operation approval, and `grandfathered` rows have a null approver by design, reported rather than hidden.

### Privilege-escalation guard: nobody grants an authority they do not hold, and nobody edits their own authority

**Where** — backend/app/Domain/Access/Escalation.php:23-77; used at backend/app/Http/Controllers/Api/V1/Admin/UserAdminController.php:261,362,370,480,607,615,690-716 and RoleAdminController.php:65,102,109

**Entry point**

```
Escalation::beyond(User $actor, array $wanted): ?string · ::beyondRole(User $actor, Role $role): ?string · ::isOwnAuthority(User $actor, ?User $subject = null, ?Role $role = null): bool
```

**V4 usage** — When V4 introduces legal/approval permissions (an 'authorised approver' grant), those keys go through the existing permission catalogue and this guard applies automatically — an office manager cannot tick themselves 'may approve filings'. No new mechanism needed.

> **Caveat.** This is PRIVILEGE escalation, not notification/reminder escalation. V4 spec §25's 'Reminder Escalation' is a different concept with nothing behind it (see gaps). `is_owner` short-circuits every check here as it does everywhere.

### Company scope in background and queued work: resolve as the owning user would, through the remembered selection, and refuse a combination whose permission was withdrawn

**Where** — backend/app/Domain/Access/CompanyContext.php (resolve line 59, ids line 311, grantedIds line 357, isGranted line 362, runUnscoped line 421, administeredConnectionIds line 143); backend/app/Domain/Access/ScopeSelection.php:56; worked examples at backend/app/Jobs/RunReportExport.php:104-129, backend/app/Console/Commands/DeliverScheduledReports.php:176-182, backend/app/Domain/Notifications/Detectors/DailySummaryDetector.php:78-85, backend/app/Jobs/SendPushNotification.php:75-78

**Entry point**

```
CompanyContext::resolve(?User $user, ?array $requestedIds = null): self; ->ids(): list<int>; ->grantedIds(): list<int>; ->isGranted(int $companyId): bool; ->runUnscoped(callable $callback): mixed · ScopeSelection::resolve(?User $user, ?array $requested, bool $wantsAll = false): ?array
```

**V4 usage** — Any V4 per-user background work (a legal digest, a scheduled filing reminder) must do BOTH steps — `$companies->resolve($user, $selection->resolve($user, null))` — not `resolve($user)` alone. `resolve($user)` with no ids returns EVERY company the person may see and never asks `mayCombine()`, which silently produces a combined figure for a reader who holds no `reports.view_combined`. This exact bug was fixed in DailySummaryDetector (its comment at lines 65-77) and in DeliverScheduledReports (lines 162-175); V4 will reintroduce it unless both steps are used.

> **Caveat.** A queue worker calls `forgetScopedInstances()` before reserving each job, so a job resolves a FRESH, empty CompanyContext — `ids()` returns [] and CompanyScope applies `1 = 0`. That is safe but wrong: the output comes back with every figure withheld and nothing says why (RunReportExport.php:86-103). Re-resolve explicitly in `handle()`. The engine resets the context after each pass (`$companies->resolve(null)` in NotificationEngine.php:123).

### Key/value settings store used for scheduler watermarks and operational state, cached and optionally encrypted

**Where** — backend/app/Models/AppSetting.php (get line 43, set line 71); table `app_settings` at backend/database/migrations/2026_01_01_000900_create_ops_tables.php:196-205 (`key` unique, string(96))

**Entry point**

```
AppSetting::get(string $key, mixed $default = null): mixed · AppSetting::set(string $key, mixed $value, string $group = 'general', bool $secret = false, ?int $userId = null): void
```

**V4 usage** — A V4 detector's watermark follows the engine's own convention automatically — `notifications.last_evaluation_started_at.<type>`, group `notifications` (NotificationEngine.php:39, 214). Use `group` to namespace V4 operational state (e.g. 'legal').

> **Caveat.** `key` is capped at 96 chars; the engine's watermark prefix is 41, so a type ≤48 chars always fits. `set()` forgets the cache key `app_setting:{key}` but there is no row-level locking — two schedulers writing the same key is last-write-wins (this is why the watermark advances to the run's START, not its end).

### Business-timezone date handling for everything scheduled or bucketed, and per-user timezone for quiet hours and daily caps

**Where** — backend/app/Domain/Analytics/Support/BusinessTime.php:23-140 (zone, weekStartsOn, weekShiftDays, local, localDate, todaySql, today, window, dayStart); backend/app/Models/User.php:298-301; defaults in config/premier.php (`business_timezone` Asia/Kuwait, `week_starts_on` saturday)

**Entry point**

```
BusinessTime::zone(): string; ::today(): CarbonImmutable; ::dayStart(CarbonImmutable|string|null $day): CarbonImmutable; ::window($from, $to): array; ::localDate(string $column): string (SQL); ::weekStartsOn(): int · User->effectiveTimezone(): string (own timezone, else premier.business_timezone)
```

**V4 usage** — V4 spec §25 requires 'the company's local time'. Two separate timezones already exist and V4 must not add a third: the BUSINESS timezone drives scheduling and date buckets (every `->timezone(...)` in routes/console.php reads it), and the USER timezone drives quiet hours and the daily cap boundary (NotificationDispatcher.php:177, 321). `BusinessTime::dayStart()` is how the audit endpoint turns a reader's calendar date into a UTC range (AuditLogController.php:45-46).

> **Caveat.** There is NO per-company timezone — `business_timezone` is one global config value, and `User.timezone` is the only override. V4's 'local time of each company' has nothing behind it today. `weekStartsOn` defaults to Saturday (Kuwait), which matters for any weekly legal cadence. `BusinessTime::zone()` validates the name before interpolating it into SQL.

### Raising an alert from application code outside a detector: build Candidates in a console command and hand them to the dispatcher

**Where** — backend/app/Console/Commands/OdooKeyReminders.php:33-120 (constructor-injects NotificationDispatcher line 39; raise() builds a Candidate and a DetectionWindow)

**Entry point**

```
class X extends Command { public function __construct(private readonly NotificationDispatcher $dispatcher){ parent::__construct(); } … $this->dispatcher->dispatch(new Candidate(...), new DetectionWindow(since: null, now: CarbonImmutable::now())); }
```

**V4 usage** — A V4 command that must raise an alert without being a windowed detector (a licence-renewal pass, a filing-deadline sweep) follows this exact shape. The docblock at lines 24-31 records why: writing Notification rows directly reaches the in-app list and nothing else — no push is queued, recipients are not resolved by permission, and the cap, quiet hours and dedupe do not apply.

> **Caveat.** This command bypasses the engine, so it keeps NO watermark and is scheduled separately (`odoo:key-reminders` dailyAt 08:00). Its two types are still declared in the catalogue, which is what makes recipients resolve by `admin.manage_odoo`.

### Conventions a new V4 file in this area must follow

NAMING AND LAYOUT. Domain logic lives in backend/app/Domain/<Area>/ with sub-namespaces per concern (Notifications/Detectors, Notifications/Push, Intelligence/Reorder, Access). Models are flat in app/Models/, Eloquent, `protected $guarded = ['id']` (not $fillable) in most, `protected function casts(): array` as a method not a property. Controllers under app/Http/Controllers/Api/V1/ (admin ones in Admin/), `final class`, constructor-injected services, returning `response()->json(['data' => …, 'meta' => …])`. Form requests in app/Http/Requests/ exposing typed accessors (`$request->metricContext()`, `$request->companyId()`) rather than raw arrays. Jobs in app/Jobs/, commands in app/Console/Commands/, scheduler entries only in routes/console.php. Every PHP file opens with `<?php` + blank line + `declare(strict_types=1);`. Classes are `final` unless designed for extension; value objects are `final readonly class` with named-argument constructors (Candidate, DetectionWindow, EffectiveRule, PushMessage, PushResult).

DOCBLOCKS ARE THE HOUSE STYLE AND ARE LOAD-BEARING. Every class carries a prose docblock that explains the decision and names the defect it prevents, often with the V3/V4 section number (`V3 §34`, `§58`, `SEC-03`) and the test that pins it. Inline comments explain WHY a line is the way it is, in full sentences. A V4 module written without this will read as foreign. Imitate backend/app/Domain/Notifications/NotificationEngine.php (lines 17-36 and 170-198) and backend/app/Domain/Intelligence/CashFlow/PlanningAssumptionLog.php (lines 14-29) — both state the rule, the alternative, and why the alternative is wrong.

THE FILE TO IMITATE for a new V4 notification type, end to end: backend/app/Domain/Notifications/Detectors/SecurityEventDetector.php. It is 155 lines, implements Detector + ReportsTruncation, uses the ReadsTheMirror trait, reads an existing table rather than the Odoo mirror, builds a stable `dedupeKey` from an append-only row id, yields Candidates with both languages, sets `occurredAt`, carries a `deepLink`, and deliberately quotes nothing from an untrusted `context` column into the notification body (its `describeActor()` docblock, lines 141-147).

MIGRATIONS. One file per change, named as a sentence: `2026_12_18_080000_let_an_owner_dismiss_save_or_follow_up_an_insight.php`, `2026_12_17_230000_let_a_threshold_rule_carry_a_replenishment_policy.php`. Anonymous `return new class extends Migration`, with a long docblock arguing the schema. Status columns are `string(…, 16)` with the allowed values asserted as class constants on the model — NEVER a Postgres enum, because adding a value needs a migration that cannot run in a transaction (stated in both reorder_decisions and cash_flow_assumptions migrations). Money is `decimal(20, 6)` plus a `string(3)` currency, never a float. Foreign keys to `users` for an authorship column are `nullable()->constrained('users')->nullOnDelete()` so removing a person does not erase their decision; `company_id` is `constrained()->cascadeOnDelete()` on the platform's own tables. Add the index the read actually makes, and say which read it is in a comment.

BILINGUALITY. Every user-facing string ships `en` and `ar` side by side as sibling fields (`title`/`title_ar`, `name`/`name_ar`, `message`/`message_ar`), not a translation file lookup, throughout the notification catalogue, the permission catalogue and controller error bodies.

…

### What a careless implementer would duplicate here

1. A SECOND ALERTING PATH. The likeliest and most damaging duplication. `DeliverScheduledReports::notify()` (backend/app/Console/Commands/DeliverScheduledReports.php:242-259) already shows how it goes wrong: it writes a Notification row with `Notification::query()->updateOrCreate()` directly, so `type = 'scheduled_report'` is not in `NotificationTypes::catalogue()`, no push is ever queued for it, recipients are not resolved by permission, and `GET /api/v1/notifications?type=scheduled_report` is rejected by the controller's own validation (NotificationController.php:31). `OdooKeyReminders`' docblock (lines 24-31) records that it used to do exactly this and what it cost: 'the one alert whose whole point is to arrive before a deadline was the one alert that only showed up if somebody happened to open the app.' V4 MUST route every legal alert through `NotificationDispatcher::dispatch(new Candidate(...), $window)` and declare every type in `NotificationTypes::catalogue()`. Do not call `Notification::create()` from V4 code.

2. A V4 SCHEDULER OR TASK RUNNER. All scheduling belongs in backend/routes/console.php. The temptation is a `legal_schedules` table with its own tick loop. The existing answer is: an hourly (or per-cadence) `Schedule::command(...)` entry with `->timezone(config('premier.business_timezone'))`, `->withoutOverlapping(N)`, `->onOneServer()`, `->name()` and `->description()`, plus the per-record claim idiom from `DeliverScheduledReports::claim()` (lines 114-126) — one conditional UPDATE on a `last_slot` column before any work. Extend `ReportSchedule`'s cadence set for quarterly/annual rather than writing a second cadence model. And remember the budget_overspent trap: a new type needs a `--type` flag on a console.php entry or it never runs.

3. A PARALLEL APPROVAL LIFECYCLE. There are already THREE partial ones — `cash_flow_assumptions` (proposed→approved/rejected/withdrawn), `reorder_decisions` (approved/rejected/ordered/cleared, append-only), `odoo_host_approvals` (approved/grandfathered + revoked_at) — and they share no code. A fourth, V4-specific one makes the situation worse and loses the two mechanisms that are correct: the frozen payload (`PlanningAssumptionLog`'s 'what cannot be changed' docblock, lines 22-28) and the stale-payload refusal (`ReorderController::staleFigure()`, lines 375-398). Build ONE shared primitive and migrate the existing two platform-local lifecycles onto it.

4. A V4 AUDIT TABLE. `audit_logs` already enforces append-only at the model layer (AuditLog.php:29-38 throws on updating and deleting), redacts secrets before the write via `Redactor::array()`, captures actor/subject/company/ip/user-agent, mirrors security-relevant actions to the `security` log channel, and is indexed on `(subject_type, subject_id)` — which IS the 'every entry about this obligation' read V4 needs. A `legal_audit_logs` table would have none of those properties on day one. Extend the action vocabulary with `legal.*` and always pass the `companyId` argument, which defaults to null and is the one thing callers forget.

5. A BESPOKE EMAIL/WHATSAPP SENDER. `PushTransport` + `PushResult` + `SendPushNotification` already define the channel contract, the outcome vocabulary (sent / no_transport / dead_token / failed+retryable), the retry policy, the dead-address revocation and — critically — the re-authorisation of the stored row against the recipient's CURRENT company grants at delivery time (SendPushNotification.php:47-86). A V4 mailer written fresh will skip that last step and deliver a legal figure to someone whose access was withdrawn between the write and the send. Generalise the interface in app/Domain/Notifications/, and fix the channel whitelist in the two places it is hardcoded (RuleResolver.php:89,94,102 and NotificationRuleController.php:89,125) rather than adding a third list.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**A reusable APPROVAL primitive: something that puts a proposed operation in a pending state, binds it to a serialised payload, requires an authorised person to approve or refuse it, and then executes or discards it. V4 spec §1001 ('Approval Mode — اشتراط موافقة الشخص المخول قبل تنفيذ عمليات محددة يديرها النظام'), the 'Pending Approvals' KPI tile (§349), 'Human Review & Approval' (§439) and 'Final Approval' (§595) all depend on it.**

- *Searched for, not found* — Searched exhaustively and it does not exist. `find app/ database/ -iname '*approv*' -o -iname '*workflow*' -o -iname '*pending*'` returns only app/Models/OdooHostApproval.php and app/Domain/Odoo/HostApprovals.php. `grep -rnE '^(final )?(abstract )?(readonly )?class .*(Approval|Workflow|Pending)' app/` returns only those same two. `grep -rniE 'pending|awaiting|requested_by|approved_by|approval' database/migrations/` finds only: odoo_host_approvals (a hostname string, no payload), ai_providers.approved_by/approved_at (a standing data-classification grant), sync_runs.requested_by and sync_completeness_checks.requested_by (who triggered a job, not who approved it), and jobs.pending_jobs (Laravel's batch table). `grep -rliE 'PendingOperation|StateMachine|assigned_to|assignee|acknowledged_at' app/ database/migrations/ config/ routes/` returns nothing at all. The four closest things, all opened and read: (1) `Reauthentication` + the `reauth` middleware proves identity for a 15-minute window bound to the TOKEN, with no link to any payload; (2) `CredentialCheck::verify()` re-checks a password with lockout and audit, again bound to nothing; (3) `PlanningAssumptionLog::decide()` is…
- *Proposal* — Generalise `PlanningAssumptionLog` + `ReorderController::staleFigure()` into one shared service in app/Domain/Access/ or a new app/Domain/Approvals/ — a single `approvals` table carrying (company_id, kind, subject_type, subject_id, payload jsonb, payload_digest, status proposed|approved|rejected|withdrawn, requested_by, requested_at, decided_by, decided_at, note) with the four rules the two existing implementations already argue for: the payload is immutable once proposed, transitions are one-way and explicit, the deciding service re-checks the company against MetricContext/CompanyContext itself, and a digest mismatch is refused with both values rather than filed. Then REFACTOR cash_flow_assumptions and reorder_decisions onto it rather than leaving three lifecycles. Gate the approve verb behind `Route::middleware('reauth')` and write an audit row on every transition — neither existing decision path writes one.

**Separation of duties / four-eyes: the approver must not be the requester, and some acts need two approvers**

- *Searched for, not found* — `grep -rnE "decided_by.*!==|created_by.*!==|approved_by.*!==|requested_by.*!==|\$by->id !== |cannot approve (their|his|her) own" app/` returns only two unrelated null-checks (OdooHostApproval.php:79, PlanningAssumption.php:55). `grep -rniE 'approve their own|own request|self-approv' app/` finds nothing on this subject. Read `PlanningAssumptionLog::decide()` (lines 80-115) and confirmed it compares the decider against nothing — the same user who called `record()` may call `decide()` with status `approved`. `Escalation::isOwnAuthority()` (Escalation.php:66-77) enforces the analogous rule for PERMISSIONS only, and is only called from UserAdminController and RoleAdminController.
- *Proposal* — Add the check to the shared approval service proposed above — one guard, modelled on `Escalation::isOwnAuthority()`'s shape (a static predicate the service calls, returning the offending identity), configurable per approval `kind` so low-risk kinds can allow self-approval. Do not scatter `if ($decision->requested_by === $user->id)` through V4 controllers.

**Reminder escalation, reassignment and follow-through to closure on an alert — V4 spec §925 ('دعم Reminder Escalation وإعادة الإسناد والمتابعة حتى إغلاق الالتزام')**

- *Searched for, not found* — `grep -rniE 'escalat' app/ routes/ config/ database/ --include=*.php` returns only app/Domain/Access/Escalation.php and its callers, which is PRIVILEGE escalation, plus two comments in EffectivePermissions.php — nothing about re-notifying an unacknowledged alert. `grep -rliE 'acknowledg|snooze|\bremind' app/ routes/ config/ database/` finds only: DecisionBook (a per-reader dismissal), SyncController::acknowledge (sets `sync_errors.resolved_at`, SyncController.php:643-650), OdooKeyReminders, and prose. The `notifications` table has `read_at` and nothing else — no acknowledged_at, no assigned_to, no escalated_at, no closed_at (migration lines 51-72, read in full). Quiet-hours pushes are explicitly NOT re-queued (NotificationDispatcher.php:235-242: 'It is not queued later either'). There is no assignee column anywhere: `grep -rliE 'assigned_to|assignee' app/ database/migrations/` returns nothing.
- *Proposal* — Extend the notifications table and the dispatcher rather than adding a parallel alerting system: add `acknowledged_at`/`acknowledged_by`/`assigned_to` plus an `escalation_level`, and add an escalation pass to `NotificationEngine` as a new Detector over unacknowledged legal notifications (the SecurityEventDetector pattern — a detector reading an existing table rather than the mirror). Keep the dedupe key stable across levels by suffixing it (`…:escalation:2`), so the existing `unique(user_id, dedupe_key)` index remains the idempotency guarantee.

**Notification channels beyond in-app and push — V4 spec §925 asks for in-system, email and WhatsApp 'حسب التكاملات المتاحة'**

- *Searched for, not found* — The channel whitelist is hardcoded to exactly `['in_app','push']` in four places, all opened: RuleResolver.php:89, 94, 102 and NotificationRuleController.php:89, 125. `grep -rn 'Mail::|Mailable|->send(' app/ | grep -i mail` returns NOTHING — this application has never sent an email; `config/mail.php:17` has `MAIL_MAILER` defaulting to `log`, and no Mailable class exists under app/. `grep -rniE 'whatsapp|twilio' app/ config/` returns nothing. The only delivery abstraction is `PushTransport` (3 drivers: Fcm, Log, Null), selected by `premier.notifications.push_driver` which defaults to `null`.
- *Proposal* — Generalise `PushTransport` into a channel registry in app/Domain/Notifications/ (same directory, not a new module): a `Channel` interface mirroring PushTransport's `send/isConfigured/name`, one implementation per transport, and a driver map in `NotificationServiceProvider::register()` beside the existing PushTransport binding. Add the new channel names to the ONE whitelist — move it out of RuleResolver and NotificationRuleController into a constant on `NotificationTypes` so there is a single list. Reuse `SendPushNotification`'s structure (re-authorise via `visibleTo()` at run time, record the outcome on the row, revoke dead addresses) rather than writing a new job shape.

**Per-company / per-country / per-operation-type configuration of Advisory vs Approval vs Enforcement mode — V4 spec §1001, required to be customisable by company, country, operation type, violation type, activity, severity and legal rule**

- *Searched for, not found* — No such configuration surface exists. `app_settings` is a flat global key/value table (migration lines 196-205) with no company_id column. `notification_rules` is per user+company+type but carries only enabled/channels/thresholds/quiet-hours/cap — there is no mode or action column (migration lines 31-49, read in full). `grep -rniE 'enforcement|advisory' app/ config/` finds nothing relevant. The nearest per-company configuration precedents I opened are `company_tax_settings` (migration 2026_12_14_110000) and the company profile/expense-category classifications — all narrow, single-purpose tables, none generic.
- *Proposal* — A new `legal_control_modes` table inside V4's own module, keyed by the dimensions the spec names, read through a single resolver built on `RuleResolver`'s precedence idiom (most-specific-first, rows preloaded once per pass, resolved in memory into a readonly `EffectiveMode` value object). Do not extend `notification_rules` — that table is a person's interruption preferences, and a legal enforcement mode is the organisation's policy; conflating them would let a user silence an enforcement rule by editing their own notification settings. Default MUST be Advisory and Enforcement must be off by default, as the spec requires.

**A holiday calendar and legally adjusted deadline dates — V4 spec §925 ('مراعاة التوقيت المحلي للشركة والعطل الرسمية والمواعيد المعدلة قانونياً')**

- *Searched for, not found* — `grep -rniE 'holiday' app/ config/ database/ --include=*.php` returns only prose caveats in forecasting (ForecastMethod.php:19, Projection.php:188, AnomalousPeriod.php:184, ForecastTool.php:189) saying the models know nothing of holidays — i.e. an explicit acknowledgement that no holiday data exists. `BusinessTime` (read in full, 140 lines) handles timezone and week-start only; there is no working-day or business-day arithmetic anywhere. `premier.business_timezone` is a single global value with no per-company override (`User.timezone` is the only override, via `User::effectiveTimezone()`).
- *Proposal* — Add a `legal_holidays` table (company_id or country, date, name, name_ar, source) in V4's module and extend `BusinessTime` in place with working-day helpers (`nextWorkingDay()`, `workingDaysUntil()`), since every existing date computation already routes through that class and its SQL helpers. A per-company timezone belongs on the `companies` table as a nullable override read by a new `BusinessTime::zoneFor(?int $companyId)`, falling back to the existing global — not a second timezone system.

**A scheduled detector actually running: registering a Detector in NotificationServiceProvider is not sufficient**

- *Searched for, not found* — This is a live defect, not a theoretical gap. `BudgetDetector` is constructed in NotificationServiceProvider.php:59 and `budget_overspent` is declared in NotificationTypes.php:38,149 and documented in docs/NOTIFICATIONS.md §2 as a shipped type — but `grep -oE '\-\-type=[a-z_]+' routes/console.php` yields exactly eleven types and `budget_overspent` is not among them, and `grep -rn 'budget_overspent' routes/` returns nothing. Every scheduler entry passes an explicit `--type` list, so the only way BudgetDetector ever runs is a hand-typed `notifications:evaluate` with no `--type` at all. The doc and the code disagree and the code wins: docs/NOTIFICATIONS.md claims budget_overspent is raised 'when a spending budget reaches the share its owner asked to be warned at'; in production it is never raised.
- *Proposal* — Fix the existing defect by adding `--type=budget_overspent` to the ten-minute or morning entry in routes/console.php, and add an architecture test in tests/Architecture/ (alongside QueueNameTest, which enforces the structurally identical 'a job on a queue no worker reads' rule) asserting that every type in `NotificationTypes::keys()` is either named by a scheduler entry's `--type` or raised by a named command — so a V4 legal type cannot be registered and silently never evaluated.

**An obligation/task record: something with a due date, an owner, a company, a status and a closure, that a legal calendar can drive and a person can be assigned**

- *Searched for, not found* — Nothing of the kind exists. `grep -rliE 'assigned_to|assignee|acknowledged_at' app/ database/migrations/` returns nothing. The only due-date-shaped column in the platform's own (non-mirror) tables is `insight_decisions.follow_up_on`, which is per-reader, carries no assignee and no closure, and whose index `(user_id, follow_up_on)` is a personal reminder list (migration lines 69-82, DecisionBook::workspace() lines 136-150). `obligation` appears only inside the cash-flow engine, meaning a payment commitment (CommitmentSchedule.php, OpenItemSchedule.php). `ReportSchedule` is the only recurring-instruction model and it holds a report definition, a cadence and a `last_slot`, with no assignee or status beyond `last_status`/`last_reason`.
- *Proposal* — A new `legal_obligations` table in V4's module, but deliberately built from the pieces that exist: company_id + the `CompanyScoped` trait for isolation; a `last_slot`-style claim column if it recurs, so the ReportSchedule idempotency idiom carries over; `assigned_to` nullable with nullOnDelete, following `reorder_decisions.decided_by`'s rule that removing a user must not erase the record; and closure recorded through `AuditLogger::log()` with an explicit `companyId`, not a mutable column alone.

**Quarterly and annual cadences for user-defined recurring work**

- *Searched for, not found* — `ReportSchedule::CADENCES` is exactly `[daily, weekly, monthly]` (ReportSchedule.php:24-30) and `slotFor()` only produces 'Y-m-d', 'o-\WW' and 'Y-m' (lines 94-103). V4 spec §25 requires daily, weekly, monthly, quarterly and annual monitoring. `Cadence` in app/Domain/Intelligence/CashFlow/Cadence.php does list QUARTERLY/HALF_YEARLY/YEARLY, but I read it in full: it is a cost-recurrence DETECTOR (day-interval bands, lines 46-53) for deciding whether a sequence of payments is a recurring charge — it is not a scheduling cadence and has no slot or due-date semantics.
- *Proposal* — Extend `ReportSchedule::CADENCES` and `slotFor()` in place with quarterly ('Y-\Qn') and annual ('Y') slots, and extend `isDue()` with the matching month tests — the hourly `deliver-scheduled-reports` entry and the claim mechanism then work unchanged. V4's legal calendar should use the same extended model rather than a second scheduler.

**Visibility of dead or failed background work: a V4 filing or evidence job that fails must be surfaced, not just stored**

- *Searched for, not found* — The only dead-letter machinery is Laravel's `failed_jobs` table (`QUEUE_FAILED_DRIVER=database-uuids`, config/queue.php:141-145) plus `Schedule::command('queue:prune-failed --hours=336')->daily()` (routes/console.php:191). Nothing reads failed_jobs: `grep -rn 'failed_jobs' app/` returns nothing, and no detector or health check inspects it (I read HealthCheck.php's signature and SchedulerHeartbeat.php in full — the heartbeat proves only that the per-minute loop is turning, via a mtime on storage/framework/scheduler-heartbeat). Only two of the nine jobs implement `failed()` at all — RunReportExport.php:160 and SendPushNotification.php:186 — and SendPushNotification's own docblock (lines 178-185) says so explicitly.
- *Proposal* — Add a `failed()` hook to every V4 job that stamps a terminal, human-readable state on its own row (the RunReportExport pattern: a conditional UPDATE guarded by the in-flight statuses, with a sentence the owner can read), and consider a new Detector over failed_jobs feeding the existing `sync_failing`-style non-silenceable platform alert — rather than a V4-specific monitoring surface. There is no need for a new queue: `exports` and `default` already have supervisors.

**Company-scoped audit reading and audit retention/export, for V4's 'Compliance Evidence Management' and per-company legal trail**

- *Searched for, not found* — `AuditLogController::index()` (read in full, 83 lines) applies no scope constraint — `company_id` is an optional filter at line 43 and nothing intersects it with the reader's granted companies; the only gate is `permission:admin.view` + `permission:admin.view_audit_log` (routes/api.php:1235-1236). `AuditLog` does not use the `CompanyScoped` trait (verified against app/Models/Concerns/CompanyScoped.php's reference list). `AuditLogger` exposes only `log()` and `logChange()` — there is no read/query method, so every reader builds `AuditLog::query()` by hand. There is no audit retention command (`premier:prune-exports` and `premier:prune-notifications` are the only pruners, and PruneNotifications.php:19-21 states the audit log is deliberately untouched) and no audit export path.
- *Proposal* — Add a scoped read method to `AuditLogger` (e.g. `AuditLogger::forSubject(string $type, string $id, CompanyContext $companies)` and `::forCompany(...)`) and make `AuditLogController` use it, narrowing `company_id` to `CompanyContext::grantedIds()` while keeping null-company platform rows visible to permission holders — mirroring exactly what `Notification::scopeVisibleTo()` already does for notifications. Add the site to tests/Architecture/HttpCompanyScopeTest.php's ALLOWED list with its kind and reason if it must stay unscoped. V4 evidence export should go through the existing export pipeline (`ReportExport` + `RunReportExport` + the single-use download token + `export.downloaded` audit action), not a new file writer.

## Flutter mobile: navigation, state, API, theming, l10n, parity

### HEADLINE: password re-confirmation / step-up reauthentication — IT EXISTS ON MOBILE, built in the last hours and still uncommitted. The whole 403 -> prompt -> retry loop is wired end to end.

**Where** — mobile/lib/ui/screens/reauth_sheet.dart (untracked, 329 lines); mobile/lib/core/api_client.dart:92-99 (typedef ReauthRequired), :295-307 (ApiClient._withReauth), :48 (ApiException.needsReauth), :499-501 (reauthWindowMinutes parsed from `window_minutes`); mobile/lib/state/app_state.dart AuthController.confirmIdentity + _showReauthSheet + _pendingReauth + navigatorKey; mobile/lib/data/repositories.dart:79-86 (AuthRepository.reauthenticate); mobile/lib/app.dart:97 (navigatorKey wired into MaterialApp); mobile/test/reauth_test.dart (479 lines, 19 tests)

**Entry point**

```
Future<bool> showReauthSheet({required BuildContext context, required Future<Map<String,dynamic>> Function({required String password, String? code, String? recoveryCode}) confirm, required bool twoFactorEnabled, int? windowMinutes});  Future<bool> AuthController.confirmIdentity(ApiException refusal, [AuthRepository? through]);  Future<Map<String,dynamic>> AuthRepository.reauthenticate({required String password, String? code, String? recoveryCode}) -> POST /auth/reauthenticate;  bool ApiException.needsReauth => status==403 && code=='reauth_required';  int? ApiException.reauthWindowMinutes
```

**V4 usage** — V4 writes NOTHING here. Any V4 mutation that the server gates with EnsureRecentAuthentication (rule activation, approval sign-off, filing submission, evidence purge, advisor/data-room grants, retention changes) is already covered: the repository method just calls _api.post/put/patch and the 403 becomes a sheet automatically. V4 screens only need the two lines of UX the user-admin screens already model — catch `on ApiException` and report `refusal.needsReauth` as 'not confirmed, nothing changed' rather than as a failure (see users_screen.dart:107-112 and user_form_screen.dart:181-187).

> **Caveat.** (1) Retried exactly ONCE; a second reauth_required is handed to the caller (api_client.dart:295-307) — deliberate, do not add a loop. (2) Concurrency is coalesced by AuthController._pendingReauth, so two simultaneous refusals share one sheet — do not add a second queue. (3) Returns false with no prompt when `navigatorKey.currentContext` is null (background refresh, test), so a headless V4 job sees the raw 403. (4) The sheet asks for a second factor only when `user.twoFactorEnabled` is true, read from the session, not from the refusal. (5) `confirmIdentity` gained an optional second parameter (`AuthRepository? through`) within the last hour so the confirmation goes to the exact ApiClient that was refused — call it with the arity you find on disk, it is still moving.

### Navigation shell: how a screen is registered and reached. There is NO router, NO named routes, NO deep-link package.

**Where** — mobile/lib/ui/screens/shell_screen.dart:198-534 (_openMore destination table), :543-594 (four bottom tabs); mobile/lib/app.dart:122-139 (homeFor stage switch)

**Entry point**

```
A destination is a 4-tuple appended to one of the four groups in `_ShellScreenState._openMore()`: `(IconData icon, String labelKey, String? permission, Widget Function() builder)` inside a `(String headingKey, List<tuple>)` group. Reaching it is `Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => builder()))`. Verified: `grep -rn "onGenerateRoute|routes:|pushNamed|go_router|initialRoute" lib/` returns zero hits.
```

**V4 usage** — MASTER_V4.md §3 demands exactly one main entry. That is ONE tuple added to the `nav.groupTools` group (or a new fifth group) pointing at a single `LegalCenterScreen`, gated on the legal permission. Every internal legal module is then a `Navigator.push` from inside that screen, never another tuple in this table. Mirror it in `settings_screen.dart`'s administration SectionCard only if the module is administrative.

> **Caveat.** The permission gate in `_openMore` is two-key for admin rows: `allowed()` at shell_screen.dart:455-463 adds `admin.view` automatically for any permission starting with `admin.`, because routes/api.php nests the prefix gate. If the legal permission key starts with `admin.` the reader will need `admin.view` too — pick the key deliberately. Rows are lazily built in a DraggableScrollableSheet, which is why navigation_test.dart scrolls to a row's neighbours before asserting absence (a naive findsNothing passes vacuously).

### State management: three plain ChangeNotifiers, no package (no Provider, no Riverpod, no BLoC). They are constructed once in _PremierAppState and passed down as constructor arguments.

**Where** — mobile/lib/state/app_state.dart (AuthController, FiltersController, SettingsController); mobile/lib/app.dart:30-32, :89-90 (ListenableBuilder over Listenable.merge)

**Entry point**

```
Every screen's constructor is `const XScreen({super.key, required this.auth, required this.filters})` with `final AuthController auth; final FiltersController filters;`. Rebuild on change with `ListenableBuilder(listenable: filters, builder: (context, _) => ...)` or `addListener` in initState + `removeListener` in dispose.
```

**V4 usage** — V4 screens take the same two (or three) constructor arguments. Do NOT introduce Riverpod/Provider for the legal module; a legal screen that needs its own ephemeral state uses a StatefulWidget plus AsyncView, exactly as DataQualityScreen does.

> **Caveat.** FiltersController is a singleton for the life of the app and is `reset()` on session end via `_auth.onSessionEnded = _filters.reset` (app.dart:43). Twenty-four widgets listen to it, so an extra notifyListeners() fans out widely — `apply()` exists precisely to move five fields with one notification.

### Company / connection scope — how scope is sent to the API, and the persistent selector V4 §3 asks for

**Where** — mobile/lib/state/app_state.dart FiltersController (fields companyIds, preset, currency, tax, taxBasis, available, canCombine); mobile/lib/ui/screens/filter_sheet.dart (ScopePill, FilterButton, showFilterSheet); mobile/lib/ui/widgets/company_chip.dart

**Entry point**

```
Map<String,dynamic> get FiltersController.query  // {'range', 'start'/'end', 'companies': [int], 'currency', 'tax_basis'}
Map<String,dynamic> get FiltersController.analyticsQuery  // same but 'tax' (4-valued presentation)
Map<String,dynamic> get FiltersController.recordQuery  // 'range','from','to','companies'
String get FiltersController.signature  // re-key a paged list on this
void FiltersController.apply({required String preset, DateTime? customStart, DateTime? customEnd, required Set<int> companies, required String tax, required String? currency})
List<CompanyAccount> get FiltersController.accounts; bool get spansAccounts; String? get activeAccountName
Future<void> showFilterSheet(BuildContext, FiltersController, {FilterSection section = FilterSection.period})
FilterButton({required FiltersController filters, bool configuration = false})  // put in AppBar.actions
ScopePill({required FiltersController filters, bool configuration, bool compact})
List<Widget> companyRowChip(FiltersController filters, int? companyId)
CompanyScope companyScope(List<Company> granted, Set<int> selected)
Future<Map<String,dynamic>> AnalyticsRepository.chooseCompanies(Set<int> companyIds)  // PUT /companies/selection — the ONLY writer of stored scope
```

**V4 usage** — Every legal read sends `widget.filters.companyIds.toList()` (QualityRepository.report shows the exact shape: `if (companies.isNotEmpty) 'companies': (companies.toList()..sort())`). Put `FilterButton(filters: widget.filters)` in the Legal Center's AppBar.actions and the scope control comes with it free. Re-key or `refresh()` on `filters.signature` change. For standalone/planned legal entities with no Odoo company id, extend `Company`/`CompanyAccount` in place — do NOT invent a parallel LegalScopeController.

> **Caveat.** An empty companyIds means 'every company I may see' and is sent as NOTHING, not as a list of all ids. `canCombine` is V3 §8's `reports.view_combined`, set by the shell from `user.can('reports.view_combined')`; an account heading is only a control when the reader holds it. FiltersController carries NO country, no sub-jurisdiction and no as-of date — see gaps.

### The one HTTP client, its error taxonomy, token attachment, locale and contract headers

**Where** — mobile/lib/core/api_client.dart (506 lines); mobile/lib/core/secure_store.dart; mobile/lib/core/env.dart

**Entry point**

```
Future<Map<String,dynamic>> ApiClient.get(String path, {Map<String,dynamic>? query})
.post/.put/.patch/.delete(String path, {Map<String,dynamic>? body})
Future<DownloadHandle> openDownload(String path)
Future<Map<String,dynamic>> upload(String path, {required String field, required String filePath, required String filename, Map<String,String> fields = const {}})
ApiException: .status .code .message .errors(Map<String,List<String>>) .fieldError(field) .isUnauthenticated .isForbidden .isValidation .needsReauth .isContractMismatch .appIsTooOld .isOffline .isUnreadable
Reached from a screen as `widget.auth.api`.
```

**V4 usage** — A `LegalRepository(this._api)` class in lib/data/repositories.dart, constructed as `LegalRepository(widget.auth.api)`. Nothing else. All of: bearer token, `X-Locale`, `X-Premier-Contract`, 401 sign-out, 426/409 contract refusal, the reauth retry, the 25s/3min timeouts and the malformed-JSON guard are already applied to every verb.

> **Caveat.** Lists are sent as repeated keys — `_flatten` turns `{'companies':[1,2]}` into `companies[]=1&companies[]=2`. Status 0 is this client's own code for 'never reached the server'. `Env.contract` is 1 and must be bumped with the backend. Base URL is compiled in but **no longer written in this repository**: `Env.apiBaseUrl` reads `String.fromEnvironment('PREMIER_API_BASE')`, defaulting to the reserved `https://app.example.com`, and a release build supplies the real host (`docs/RELEASE.md`). SetupScreen/setServer/AuthStage.needsServer still exist and are still unreachable, because `bootstrap()` attaches the compiled value before anything can ask — FLU/FLT-006 is unchanged and the privacy fix deliberately did not decide it. Token lives only in SecureStore (Keychain / EncryptedSharedPreferences), never SharedPreferences.

### Repository layer — the full existing inventory and the registration convention

**Where** — mobile/lib/data/repositories.dart (1558 lines): AuthRepository:36, AnalyticsRepository:131, IntelligenceRepository:188, AssistantRepository:399, RecordsRepository:583, DashboardsRepository:744, TargetsRepository:818, ExportsRepository:879, ReportsRepository:961, PlanningRepository:1071, SubscriptionsRepository:1151, NotificationsRepository:1203, BrandsRepository:1233, QualityRepository:1324, UserAdminRepository:1387, OdooAdminRepository:1538

**Entry point**

```
Two registration styles coexist. Session-wide ones are getters on AuthController (`AuthRepository get auth`, `AnalyticsRepository get analytics`, … `DashboardsRepository get dashboards`, `Downloads get downloads` — app_state.dart:139-156). The three admin ones are NOT getters and are constructed per use: `UserAdminRepository(widget.auth.api)`, `QualityRepository(widget.auth.api)`, `OdooAdminRepository(widget.auth.api)`.
```

**V4 usage** — Follow the admin style: `LegalRepository(widget.auth.api)` constructed in the screen (a `get _repository => LegalRepository(widget.auth.api)` one-liner is the house idiom, see users_screen.dart:75 and user_form_screen.dart:82). Add it to the SAME file, lib/data/repositories.dart, after OdooAdminRepository. Do not open a second data directory.

> **Caveat.** These are deliberately thin — no caching, no local derivation. The file's own docblock: 're-deriving any of that on the phone would be a second source of truth, and a second source of truth for money is a bug waiting for a board meeting.' V4's legal rule evaluation must therefore stay server-side.

### Seven-state async loading, staleness labelling and skeletons — used by 28 call sites

**Where** — mobile/lib/ui/widgets/states.dart (363 lines)

**Entry point**

```
enum LoadState { idle, loading, ready, empty, error, offline, forbidden }
AsyncView<T>({Key? key, required Future<T> Function() load, required Widget Function(BuildContext, T value, LoadState state) builder, Widget? skeleton, void Function(T value)? onLoaded})
class AsyncViewState<T> { Future<void> refresh(); T? get value; }
StateBlock({required LoadState state, Future<void> Function()? onRetry, String? title, String? body})
StaleNotice({required LoadState state, Future<void> Function()? onRetry})
PanelSkeleton({int rows = 4, bool panel = true, bool scrollable = true}); Skeleton({double height, double? width, double radius})
Loadable<T> { .isLoading .isReady .hasValue .isStale .loading() .ready(T) .failed(ApiException) }
```

**V4 usage** — Every legal panel is an `AsyncView<T>` held by `final _view = GlobalKey<AsyncViewState<T>>()`, refreshed with `_view.currentState?.refresh()`. This is EXACTLY what MASTER_V4.md §32 asks for ('loading/empty/error/unknown/blocked states, not mock-only dashboards') — forbidden maps to 'blocked' and gets no retry button, offline is kept distinct from error, and `LoadState.empty` + an explicit StateBlock title is how V4's 'unknown is not compliant, missing is not zero' is rendered. DataQualityScreen is the worked example of exactly this discipline (no quality percentage; unknown counted and named; no-checks drawn as 'nothing is known').

> **Caveat.** `refresh()` guards with an int `_generation`, so a stale answer is DROPPED but the in-flight HTTP request is not cancelled (see gaps re V4 §3 'cancel or segregate stale requests'). A failed refresh keeps the previous value and draws StaleNotice above it rather than emptying the screen. Pass a `skeleton:` — 17 of 19 screens once passed none and showed a spinner over a blank page (MOB-10).

### Localization: Arabic default + English, hand-written, with a parity test that fails CI on a missing key

**Where** — mobile/lib/l10n/strings.dart (4713 lines; `const Map<String,String> _en` then `const Map<String,String> _ar`); mobile/test/strings_parity_test.dart (237 lines); mobile/lib/app.dart:101-108 (Strings.delegate + Global*Localizations, supportedLocales ar/en)

**Entry point**

```
Strings.of(context) -> Strings; then call it: `strings('legal.title')`, `strings('legal.window', {'n': '15'})`, `strings.plural('legal.obligations', count)`, `strings.or(key, fallbackFromOdoo)`, `strings.isArabic`.  Adding a string = add the key to BOTH `_en` and `_ar` in strings.dart. There is no ARB file and no codegen.
```

**V4 usage** — Every V4 label is a key in both maps. Use `plural()` for any count — it groups the digits through Formats and adds the bidi isolate in Arabic; the parity test actively forbids `plural('k', n, {'n': '$n'})`. Use `or()` for values that come from the server/Odoo (an obligation status code) so an untranslated code prints as the code, not as `legal.status.whatever`.

> **Caveat.** A missing key falls back to English and then to the key itself, so a gap renders as machine-readable nonsense, not a crash — hence the parity test. Arabic has five plural shapes (`Zero`/`One`/`Two`/`Few` suffixes + base); English-only `One` keys without an Arabic twin are also caught. `strings_parity_test.dart` reads the source text of the two maps with a regex anchored at `^\s{2}'key':`, so keys must be two-space-indented single-quoted literals at line start.

### Theming: light/dark, semantic colours as a ThemeExtension, RTL

**Where** — mobile/lib/theme/app_theme.dart (279 lines)

**Entry point**

```
AppTheme.light() / AppTheme.dark() -> ThemeData (wired in app.dart:98-100 with `themeMode: _settings.themeMode`).
PremierColors.of(context) -> PremierColors { text, muted, subtle, positive, negative, warning, info, brand, chartTooltipBackground, chartTooltipText }.
Tone.brand = 0xFF4F46E5, Tone.brandDeep = 0xFF3730A3 (the only two theme-independent colours).
RTL is automatic: `locale: _settings.locale` (default `Locale('ar')`) + GlobalWidgetsLocalizations; widgets use EdgeInsetsDirectional / AlignmentDirectional.
```

**V4 usage** — Severity, risk and compliance tones map onto `colors.negative / warning / info / positive` — they already invert correctly between themes and were measured at >=4.5:1 on both surfaces. A confirmed violation is `negative`, an estimate or unknown is `warning`/`muted`, a basis note is `info`.

> **Caveat.** Do NOT add const Colors for semantic meaning: the docblock records that five of ten such combinations measured below 4.5:1 and that is why they moved into PremierColors. If V4 genuinely needs a new semantic colour, add a field to PremierColors (and to copyWith, lerp and _fallback) rather than a second ThemeExtension. `test/palette_parity_test.dart` guards the web/mobile palette agreement.

### Reusable widget inventory (the design-system primitives)

**Where** — mobile/lib/ui/widgets/primitives.dart:42-470

**Entry point**

```
ScreenTitle(String text)  // AppBar title that shrinks instead of eliding
SectionCard({required Widget child, String? title, String? subtitle, Widget? trailing, List<String> metrics = const [], EdgeInsets padding})
StatusChip(String label, {Color? tone})
FigureRow({required Widget start, required Widget end, double spacing = 12})  // Wrap, not Row — becomes two lines when it stops fitting
ProgressBar({required double percent, Color? tone, double height = 8})
MoneyText(...)  // one LTR isolated run: amount + percent + currency code
ChangeBadge(...)  // percentage + arrow + colour that agree
UprightIcon(IconData icon, {double? size, Color? color})  // pins direction for depictive glyphs
ProseText(String text, {TextStyle? style, TextAlign? textAlign})  // server-written prose with figures isolated
String isolated(String text); String breakable(String value); TextDirection directionOf(String text)
```

**V4 usage** — Legal cards are SectionCards; statuses and severities are StatusChips toned from PremierColors; a compliance score bar is ProgressBar; money evidence is MoneyText; AI/server-written legal prose is ProseText; a jurisdiction or statute name typed by the owner goes through `isolated()`; a long citation or URL through `breakable()`.

> **Caveat.** Never build a figure as neighbouring widgets in a Row — MoneyText's docblock records that '29.23 %' in English reads '% 29.23' in Arabic. `metrics:` on SectionCard puts an ⓘ in the heading wired to the server's metric dictionary (see MetricDictionaryScope).

### Further widget library: charts, rankings, metric explanations, motion, calendar

**Where** — mobile/lib/ui/widgets/ — analysis.dart (MetricFigure, AnalysisRanking), metrics.dart (MetricText, MetricTile), metric_hint.dart (MetricDictionaryScope, MetricHint, MetricHintGroup), ranking.dart (RankingPanel, with CSV/XLSX/PDF export + share), forecast.dart (ForecastChart on fl_chart), calendar.dart (TradingCalendar — a day-by-day heatmap), standing.dart (SegmentCard, PaymentCard), motion.dart (Motion.allowed, ChartReveal, ChartSweep, FigureFade, PanelReveal), figure_text.dart (isolateFigure, figureRun, isolateFiguresInProse)

**Entry point**

```
MetricDictionaryScope({required Future<DefinitionsAnswer> Function() load, required Widget child, Object? reader}) wraps a subtree; MetricHint({required String metricKey, double size}) and MetricHintGroup({required List<String> metrics}) then draw the ⓘ.  static bool Motion.allowed(BuildContext) respects the reader's reduce-motion setting.  TradingCalendar and ForecastChart are drop-in panels.
```

**V4 usage** — The Control Tower's indicators get `MetricHint` explanations (V4 §32 'localized explanations'). A compliance calendar/deadline heatmap should extend or imitate TradingCalendar rather than pulling in a calendar package — pubspec.yaml has no calendar dependency. Charts must be fl_chart (the only charting dependency, ^1.3.2) and must read chartTooltipBackground/chartTooltipText from PremierColors.

> **Caveat.** Every animation must be behind `Motion.allowed(context)`; the widgets in motion.dart already do this. RankingPanel persists its reader's question in SharedPreferences under a `premier.*` key — such keys are session-scoped and wiped on sign-out by `AuthController._clearSessionPreferences` unless listed in `handsetPreferenceKeys`.

### Permission model on the client

**Where** — mobile/lib/models/records.dart:661-756 (SessionUser); shell_screen.dart:455-463; settings_screen.dart:343-344; users_screen.dart:52-53

**Entry point**

```
bool SessionUser.can(String permission) => permissions.contains(permission) || permissions.contains('*');
Reached as `widget.auth.user?.can('legal.view') ?? false`.
House idiom for an admin page is a named top-level predicate: `bool canAdministerUsers(SessionUser? user) => user != null && user.can('admin.view') && user.can('admin.manage_users');`
```

**V4 usage** — Define `bool canOpenLegalCenter(SessionUser?)` next to the Legal Center screen, in the same shape. Gate the navigation tuple AND the screen itself (V4 §3: 'a direct route must revalidate permissions'), and let the server refuse anyway — the client gate exists so a reader is not offered a 403.

> **Caveat.** `permissions` is a flat Set<String> from `/auth/me`; there is no per-company permission on the client. `'*'` is a wildcard the owner holds. Permission-driven visibility must be ABSENCE, not a disabled control — that rule is asserted in test/navigation_test.dart:337 and :408.

### User administration on mobile — current state: BUILT, uncommitted, reachable from Settings only

**Where** — mobile/lib/ui/screens/users_screen.dart (untracked, UsersScreen + canAdministerUsers + _UserRow); mobile/lib/ui/screens/user_form_screen.dart (untracked, UserFormScreen + SetPasswordScreen); mobile/lib/models/user_admin.dart (untracked: AdminUser, AdminRole, AdminCompany, PermissionOverride, PasswordPolicy, UserAdminOptions, UserDirectory, draftUserProblems); mobile/lib/data/repositories.dart:1387-1536 (UserAdminRepository); mobile/lib/ui/screens/settings_screen.dart:154-186 (the administration SectionCard that reaches it)

**Entry point**

```
UserAdminRepository(ApiClient): Future<UserDirectory> directory({bool includeDeactivated = false, String? search}); Future<Map<String,dynamic>> effectivePermissions(int userId); Future<AdminUser> create({required String name, String? username, String? email, required String password, required int roleId, required List<int> companyIds, bool mustChangePassword = false, String? locale, String? timezone, String? reportingCurrency, List<PermissionOverride> permissionOverrides = const []}); Future<AdminUser> update(int userId, {String? name, String? username, String? email, bool clearEmail = false, int? roleId, bool? isActive, List<int>? companyIds, ..., List<PermissionOverride>? permissionOverrides}); Future<int> setPassword(int userId, {required String password, bool mustChangePassword = false}); Future<void> deactivate(int userId); Future<AdminUser> restore(int userId);
List<String> draftUserProblems({required String name, username, email, password, required int? roleId, required Set<int> companyIds, required PasswordPolicy policy, required bool requirePassword});
```

**V4 usage** — This is the reference implementation for every V4 write screen: client-side validation as a pure function over plain data (draftUserProblems) so a test can assert it without a widget tree; per-field 422 errors drawn under their field via `refusal.errors`; needsReauth reported as 'not confirmed' not as a failure. Advisor invites and data-room grants in V4 §27 should reuse UserAdminRepository/AdminRole/AdminCompany rather than a second directory — MASTER_V4.md §2 explicitly forbids a 'duplicate user directory'.

> **Caveat.** THREE REAL GAPS IN WHAT WAS JUST BUILT: (1) `shell_screen.dart` does NOT carry a Users row — the More sheet has no path to it; settings_screen.dart's own comment says so ('The navigation sheet in shell_screen.dart should carry it too; that file belongs to another cluster'). (2) The handset offers NO role editing, NO permission-override editing (the model carries PermissionOverride and the repository sends it, but no screen builds one) and NO company administration. (3) The screenshot fixture tools/screens/fixtures/admin-users.json predates the model: its rows have no `username`, `sign_in_identifier` or `implicit_companies`, so a screenshot run exercises the fallback paths only. All of lib/models/user_admin.dart, users_screen.dart, user_form_screen.dart, reauth_sheet.dart and test/reauth_test.dart are UNTRACKED and app.dart/api_client.dart/repositories.dart/strings.dart/app_state.dart/settings_screen.dart are MODIFIED — these files are being edited by another agent right now (app_state.dart and users_screen.dart both changed under me mid-read). Re-read before building on them.

### Payload tolerance helpers — the mandated way to read a response

**Where** — mobile/lib/models/json.dart

**Entry point**

```
Map<String,dynamic> mapOf(Object? raw)  // absent/null/PHP-[] -> {}
Map<String,dynamic>? mapOrNull(Object? raw)  // for a node whose absence is meaningful
List<dynamic> listOf(Object? raw)
int idOf(Object? raw)  // throws ApiException('malformed_response') rather than inventing 0
String identityOf(Object? raw)  // "<connectionId>:<odooId>"
```

**V4 usage** — Every V4 model factory uses these. `idOf` for a legal entity/obligation/rule id (never `?? 0` — a zero is a different record), `mapOf` for any nested object, `listOf` for collections.

> **Caveat.** PHP's json_encode cannot distinguish an empty object from an empty list, so `as Map?` casts throw on `[]`. One empty `keys` object once turned a whole dashboard red — that is why these exist.

### Pagination

**Where** — mobile/lib/models/records.dart:629-659

**Entry point**

```
class Page<T> { List<T> rows; int total; int page; int lastPage; Map<String,dynamic> meta; bool get hasMore; static Page<T> from<T>(Map<String,dynamic> body, T Function(Map<String,dynamic>) item); }
```

**V4 usage** — Legal obligation/case/document lists return `Page<T>`; re-key the list on `filters.signature` so a scope change restarts at page one instead of appending the new scope's rows under the old.

> **Caveat.** Reads `meta.total`, `meta.current_page`/`meta.page`, `meta.last_page`. A repository that ignores meta silently shows page one and tells the reader nothing is missing (the bug NotificationsRepository.page:1214-1222 documents).

### File download and export lifecycle

**Where** — mobile/lib/data/downloads.dart; lib/data/repositories.dart:879-960 (ExportsRepository); lib/ui/screens/exports_screen.dart

**Entry point**

```
Downloads(ApiClient, {DirectoryLookup? directory}): Future<File> fetch(String path, {required String filename, void Function(int written, int? total)? onProgress}); Future<void> clear();  reached as `widget.auth.downloads`.
ExportsRepository: Future<ExportCatalogue> catalogue(); Future<ExportRecord> run({required String report, required String format, String? range, String? from, String? to, String? currency}); Future<ExportRecord> cancel(int id).
```

**V4 usage** — Audit packages, filing drafts and compliance reports (V4 §13, §32) go through ExportsRepository.run + Downloads.fetch. Streaming, Content-Disposition filename sanitising, cache-directory placement (NOT documents — iOS backs that up to iCloud, FLU-08) and session-end teardown are all already correct.

> **Caveat.** Downloads are wiped on session end by `AuthController._endSession`. Filenames are sanitised by `Downloads._safe` because a Content-Disposition value is not a path. `openDownload` keeps a header-only 25s timeout deliberately (a year of invoices is legitimately long).

### AI assistant entry point and contextual 'ask about this' deep link

**Where** — mobile/lib/ui/screens/ask_sheet.dart; lib/ui/screens/assistant_screen.dart (AnswerTurn, ConversationScreen); lib/data/repositories.dart:399 (AssistantRepository); lib/models/ask_about.dart

**Entry point**

```
AskAboutButton({required AuthController auth, required FiltersController filters, required AskSubject subject, bool compact = false})  // compact for an AppBar
Future<void> showAskSheet(BuildContext, {required AuthController auth, required FiltersController filters, required AskSubject subject, required AskCapability capability})
Future<AskCapability> askCapability(AuthController auth); void forgetAskCapability();
```

**V4 usage** — The AI Legal Workspace (V4 §26) is the existing assistant with a legal `AskSubject`, reached by putting `AskAboutButton(..., subject: AskSubject.legal(...), compact: true)` in the Legal Center's AppBar. Answers are rendered by the existing `AnswerTurn` block vocabulary — ask_sheet.dart's docblock is explicit: 'There is one renderer for the block vocabulary and it is not this file.'

> **Caveat.** `askCapability` is cached against `'${user.id}:${auth.apiLocale}'` and must be invalidated on sign-out and on language change (forgetAskCapability). Nothing in the sheet is a permission check — the server re-authorises every question.

### Business terminology (profile-driven word substitution)

**Where** — mobile/lib/state/terminology.dart; hung off AuthController as `terminology`

**Entry point**

```
String TerminologyController.term(String key, String fallback, {required bool arabic});  Future<void> AuthController.loadTerminology({Set<int> companies = const {}});  const Set<String> kTermKeys = {order, orders, customer, product, products, qty_undelivered}
```

**V4 usage** — If a legal label names an order/product/customer, route it through `widget.auth.terminology.term('orders', strings('nav.orders'), arabic: strings.isArabic)` as shell_screen.dart:178-190 does. V4's industry profiles (§15) may want to add legal keys — extend kTermKeys and the server's registry together, never a second word table.

> **Caveat.** It is 'default, unless' — never returns an empty string. A key not in kTermKeys, or in `disputed`, returns the fallback. Re-fetched when the company scope moves.

### Notification alerts and the only existing deep-link resolver

**Where** — mobile/lib/ui/screens/notifications_screen.dart:82-104; lib/data/repositories.dart:1203-1226

**Entry point**

```
NotificationsRepository: Future<Page<Map<String,dynamic>>> page({int page = 1, bool unreadOnly = false}); Future<void> markRead({List<int>? ids}).  The server's `deep_link` field is matched against `RegExp(r'^/(orders|invoices|products)/(\d+)$')` and mapped to a `RecordDetailScreen.order/.invoice/.product` push.
```

**V4 usage** — V4 deadline/change alerts (§25) arrive through this same endpoint. To make a legal alert tappable, EXTEND that one regex and switch in `_opener` to cover the legal record kinds — this is the single place on the handset where a server deep link becomes a navigation.

> **Caveat.** Only links naming a record the handset has a screen for are honoured; a link to a section opens nothing and the row draws no tap target at all. There is no OS-level deep linking (no uni_links/app_links in pubspec.yaml), so a server link is only actionable from inside the alert list.

### Dates, money and the business timezone

**Where** — mobile/lib/core/formats.dart; lib/core/money.dart

**Entry point**

```
Formats(String locale): String date(String? iso); dateShort; dateTime; time; String? range(String? startIso, String? endIso); String count(num?); String decimal(Decimal?, {int places}); String money(Decimal?, {int decimals}); String bucket(String? iso, String? grain); String list(List<String>); String fileSize(int?); static (String,int) age(int seconds); static String apiDate(DateTime); static DateTime toBusiness(DateTime); static const businessZone = 'Asia/Kuwait'
```

**V4 usage** — Every legal date (deadline, effective-from, filing due) renders through `Formats(strings.isArabic ? 'ar' : 'en').date(iso)`. V4 §32 demands 'consistent legal date, timezone, currency, tax and confidence display' — this is that single source. A deadline window uses `range()`, which carries one isolate around both ends (measured: per-end isolates do not hold the order in an RTL paragraph).

> **Caveat.** All dates are rendered in Asia/Kuwait (UTC+3, no DST), not the handset's zone, so 'yesterday' on screen is the backend's yesterday. Digits are forced Latin by `_latinDigits` even in Arabic. Currency decimal places come from the server, not assumed.

### Biometric lock, session teardown and the handset/session preference split

**Where** — mobile/lib/state/app_state.dart (SettingsController, AuthController._endSession, _clearSessionPreferences, handsetPreferenceKeys); lib/ui/screens/lock_screen.dart; lib/ui/screens/settings_screen.dart

**Entry point**

```
static const AuthController.handsetPreferenceKeys = {'premier.theme','premier.locale','premier.biometric','premier.server_base'};  SettingsController: setThemeMode(ThemeMode), setLocale(Locale), setBiometricLock(bool), load()
```

**V4 usage** — Any V4 preference the reader sets (a default jurisdiction, a saved Control Tower view) is a `premier.*` SharedPreferences key and is wiped on sign-out automatically. If a V4 preference genuinely belongs to the handset rather than the reader, it must be added to handsetPreferenceKeys explicitly.

> **Caveat.** It is an ALLOW-list, not a deny-list, by deliberate decision — a ranking panel's saved question once outlived a sign-out by omission. Legal data cached on the device would also need clearing in `_endSession`, which currently clears terminology, downloads, session preferences and the token.

### Conventions a new V4 file in this area must follow

FILE LAYOUT. lib/{app.dart,main.dart}, lib/core/ (api_client, secure_store, env, formats, money, voice, waterfall), lib/data/ (repositories.dart — ALL 16 repositories in ONE file; downloads.dart), lib/models/ (one file per domain, plus json.dart helpers), lib/state/ (app_state.dart, terminology.dart), lib/theme/app_theme.dart, lib/l10n/strings.dart, lib/ui/screens/*.dart (flat, one or a few screens per file; `lib/ui/widgets/<domain>/` subfolders exist for customer/ and inventory/), lib/ui/widgets/*.dart. Tests are flat in mobile/test/<feature>_test.dart. V4 should put screens in lib/ui/screens/legal/ (the first screens subfolder) and models as lib/models/legal_*.dart, and APPEND its repository to lib/data/repositories.dart.

THE FILE TO IMITATE: mobile/lib/ui/screens/data_quality_screen.dart. It is the closest existing analogue to a V4 compliance screen and it gets every convention right — a findings list rather than the web's table, four states kept apart (confirmed/warning/unknown/healthy, with unknown never drawn as healthy), a refusal printed in words instead of an invented score, severity filtered client-side inside an answer already on the phone, company scope taken from FiltersController, the permission gate matching what the server gates the endpoint on, `AsyncView` + `GlobalKey<AsyncViewState<T>>` + `skeleton:`, and a last-refreshed line. For write screens, imitate mobile/lib/ui/screens/user_form_screen.dart (pure-function validation, per-field 422 errors, needsReauth reported as 'not confirmed').

LIBRARY DOCBLOCK. Every file opens with `/// ...` prose then a bare `library;`. The prose says WHY the file exists, what it deliberately does NOT do, and names the defect or owner note it answers — frequently with file:line references into the backend and the web client. This is load-bearing house style, not decoration; a V4 file without it will read as foreign. Inline comments explain decisions, not mechanics, and cite measurements (contrast ratios, point widths, glyph x-positions) where a visual choice was made.

NAMING. Screens `XScreen`, sheets `showXSheet()` returning a `Future`, repositories `XRepository(this._api)`, models with `factory X.from(Map<String,dynamic> raw)` + `static List<X> listFrom(Object? raw)`. Permission predicates are top-level named functions (`canAdministerUsers(SessionUser?)`). Parsers read server field names verbatim (`require_mixed_case`, `sign_in_identifier`, `implicit_companies`) — user_admin.dart:225-230 records that inventing a client spelling silently reads null and states a weaker rule than the one enforced.

SCREEN SHAPE. `const XScreen({super.key, required this.auth, required this.filters})`; `Scaffold(appBar: AppBar(title: ScreenTitle(strings('x.title')), actions: [FilterButton(filters: widget.filters), AskAboutButton(..., compact: true)]), body: SafeArea(child: AsyncView<T>(key: _view, skeleton: const PanelSkeleton(rows: 4), load: () => XRepository(widget.auth.api).thing(...), builder: (context, value, state) => ...)))`. Body content is a ListView of `SectionCard`s. Use `EdgeInsetsDirectional`/`AlignmentDirectional`, never `EdgeInsets.only(left:)`.

STRINGS. Add every key to BOTH `_en` and `_ar` in lib/l10n/strings.dart, two-space-indented single-quoted literals (test/strings_parity_test.dart parses the source with `^\s{2}'([^']+)':` and fails CI otherwise). Counts go through `strings.plural(key, n)` — never `{'n': '$n'}`, which the parity test forbids. Server/Odoo codes go through `strings.or(key, fallback)`.

PERMISSIONS. Gate the nav entry AND the screen. For an `admin.*` key remember shell_screen.dart:455-463 adds `admin.view` automatically. Absence, never a disabled control.

…

### What a careless implementer would duplicate here

1. BUILDING A SECOND REAUTH PROMPT — the single biggest risk, because the repository is littered with now-stale comments saying it does not exist. `lib/data/repositories.dart:1356-1360` and `lib/ui/screens/odoo_accounts_screen.dart:27` both still state that "this app has no re-authentication flow" as the reason they are read-only. That is FALSE as of today's uncommitted work. A V4 developer who reads those docblocks will build a second password sheet. Use `showReauthSheet` / `AuthController.confirmIdentity` / `ApiClient._withReauth`; a V4 mutation gated by `EnsureRecentAuthentication` needs ZERO new code, only `catch (ApiException refusal)` + `refusal.needsReauth ? 'not confirmed' : ...`. Equally: do NOT "fix" a reauth 403 by asking for the route's gate to be lifted — reauth_sheet.dart's docblock names that as the tempting wrong fix.

2. A PARALLEL SCOPE CONTROLLER. V4 §3 wants a persistent company selector plus jurisdiction and as-of. A `LegalFiltersController` would (a) not be reset on sign-out — `app.dart:43` wires only `_filters.reset` to `onSessionEnded`, so the next reader on a shared handset would inherit the previous one's legal scope; (b) not be re-keyed by `signature`; (c) drift from the 24 widgets listening to the real one. EXTEND `FiltersController` in place: add the fields, add them to `signature`, and add a `legalQuery` getter beside `query`/`analyticsQuery`/`recordQuery`. Add the controls as a new `FilterSection` in the existing `_FilterSheet`.

3. MANY LEGAL ENTRIES IN THE NAV TABLE. The spec's §3 is binding: exactly ONE tuple in `shell_screen.dart::_openMore`. The pull is strong because that table already has 31 flat rows and adding thirteen more is mechanically easy. Thirteen rows would also break the §3 acceptance check at M9 ("exactly one legal main entry").

4. A SECOND HTTP CLIENT OR ERROR TAXONOMY. Reaching for `dio` to get request cancellation, or writing a `LegalApiException`, would silently lose: the bearer token, `X-Locale`, `X-Premier-Contract` + the 426/409 refusal, the 401 sign-out hook, the reauth retry, the malformed-2xx guard, and `_guarded`'s terminal wrap. `api_client.dart:309-329` documents that a declared contract which holds on the happy path and not the unhappy one is not a contract. Every V4 call goes through `widget.auth.api`.

5. A SECOND LOADING/EMPTY/ERROR SYSTEM. V4 §32's "loading/empty/error/unknown/blocked" maps exactly onto the seven `LoadState` values; `forbidden` is "blocked" and already renders without a retry button. Hand-rolling `if (loading) spinner else if (error) text` loses `StaleNotice` (which is the mechanism that stops a screen asserting a previous scope's figures under a new scope's label) and the generation guard that prevents the wrong answer winning a race.

6. A SECOND DICTIONARY OR TRANSLATION LAYER. Do not add an ARB file, intl codegen, or a `legal_strings.dart`. `strings_parity_test.dart` only reads `_en` and `_ar` in `lib/l10n/strings.dart`; a second table would be invisible to it, so an Arabic reader would see bare keys and nothing would fail.

7. CLIENT-SIDE LEGAL CALCULATION. The hardest rule to keep and the one the repository is most emphatic about: `repositories.dart` opens with "a second source of truth for money is a bug waiting for a board meeting," and `FiltersController.window()` is documented as display-only precisely because resolving "this month" on a handset put a second definition of a calendar month on a device whose clock the business does not control (ARC-05). Every compliance score, penalty estimate, liability figure and deadline must arrive computed from the server. The phone formats; it does not decide.

8. A SECOND USER DIRECTORY FOR ADVISORS / DATA ROOM (V4 §27). `UserAdminRepository`, `AdminUser`, `AdminRole`, `AdminCompany` and `PermissionOverride` already exist (untracked, lib/models/user_admin.dart + repositories.dart:1387). MASTER_V4.md §2 names "duplicate user directory" as forbidden by name. Extend these.

…

### Gaps in this area

What V4 needs here that does not exist. A proposal is not a commitment: the milestone that
reaches it decides, and `REQUIREMENT_COMPLETION_MATRIX.md` records what was actually built.

**Any legal, regulatory, tax-compliance or governance capability on the handset at all**

- *Searched for, not found* — `grep -rniE "obligation|jurisdiction|penalty|statute|regulat|governance|LegalRepository|workflow" mobile/lib/ --include=*.dart` -> 0 hits each. `filing` -> 2 hits, both unrelated prose in record_detail_screens.dart. `approval` -> 3 hits, all unrelated (AI audit prose, Odoo host-approval). `legal` -> 5 hits, all unrelated ('legal break point', `/legal/privacy` URL in settings_screen.dart:370, 'legal header value'). No file under mobile/lib names a legal concept. docs/v3/FEATURE_PARITY_MATRIX.md has no legal/compliance row.
- *Proposal* — One new `LegalCenterScreen` (lib/ui/screens/legal/) plus one `LegalRepository` appended to the EXISTING lib/data/repositories.dart and models under lib/models/legal_*.dart. One tuple in shell_screen.dart's `_openMore` table. Nothing parallel.

**A nested workspace shell — one main entry holding many internal modules with their own sub-navigation (MASTER_V4.md §3, binding)**

- *Searched for, not found* — `grep -rn "TabBar|TabController|DefaultTabController|NestedScrollView|Tab(" mobile/lib/ --include=*.dart` -> 0 hits. `SegmentedButton` -> only 3 call sites (filter_sheet.dart, logistics_screens.dart, settings_screen.dart), none used as page navigation. Every one of the 46 screens builds its own Scaffold+AppBar and is reached by a bare `Navigator.push(MaterialPageRoute(...))`; the shell is an `IndexedStack` of four tabs with no bar of its own (filter_sheet.dart:36-40 states this explicitly as the reason FilterButton rides in each screen's AppBar).
- *Proposal* — Build the Legal Center as a single Scaffold whose body is a grouped `ListView` of `SectionCard`s (the shape the More sheet and ReportsScreen already use), pushing each internal module as its own screen. If sub-tabs are genuinely wanted, introduce the first `DefaultTabController` here and document it as the new convention — do not clone the shell's IndexedStack.

**Route-level permission revalidation on a direct/saved route (MASTER_V4.md §3: 'A direct route must revalidate permissions; saved URLs do not grant access')**

- *Searched for, not found* — `grep -rn "onGenerateRoute|routes:\s*{|pushNamed|initialRoute|go_router|RouteSettings(name" mobile/lib/` -> 0 hits. pubspec.yaml has no routing package. There are no URLs on mobile and no OS deep links (`grep -rn "uni_links|app_links|getInitialLink"` -> 0).
- *Proposal* — State the parity exception plainly: on mobile the requirement is vacuous because there are no addressable routes, and the gate is instead `canOpenLegalCenter(auth.user)` checked both in the nav table and at the top of the screen's build. The one mobile surface that resembles a saved URL is the notification `deep_link` resolver (notifications_screen.dart:82) — extend its regex/switch and let the pushed screen re-check the permission itself.

**Jurisdiction / country / sub-jurisdiction and an as-of date in the shared scope (MASTER_V4.md §3: 'Include country, sub-jurisdiction and relevant activity filters'; 'Preserve company, jurisdiction, date/as-of … context')**

- *Searched for, not found* — `grep -rniE "as_of|asOf" mobile/lib/` -> 0 hits. `country` -> 14 hits, every one a customer/supplier postal address field (records.dart:453/472/491, customers_screen.dart:639, suppliers_screen.dart:471) or a ranking dimension string (analytics_screens.dart:204, ranking.dart:62) — none a jurisdiction. `FiltersController` (app_state.dart) carries exactly five dimensions: preset/customStart/customEnd, companyIds, currency, taxBasis, tax. No sixth.
- *Proposal* — EXTEND FiltersController in place with `String? jurisdiction` / `DateTime? asOf` plus setters, a contribution to `signature`, and emission in a new `legalQuery` getter beside the existing `query`/`analyticsQuery`/`recordQuery`. Add the controls as a new section in the existing `_FilterSheet` (which already has a `FilterSection` enum to scroll to). A second `LegalFiltersController` would break the 24 widgets that listen to the one instance and would reset independently of it on sign-out.

**Shared workflow / approval primitives (MASTER_V4.md §2: 'Workflow/approval capability (if absent or incomplete, implement shared reusable primitives) … never build a legal-only competing workflow engine')**

- *Searched for, not found* — `grep -rniE "approval|approve|workflow|reviewer|sign.off" mobile/lib/ --include=*.dart` -> 3 hits, none a workflow (AI prose, Odoo host-approval prose, a repository docblock). No pending-approval list, no approve/reject control, no task model anywhere on mobile.
- *Proposal* — Build the mobile half as a generic, non-legal `ApprovalsRepository` + an `ApprovalCard` widget in lib/ui/widgets/, consumed by the Legal Center rather than owned by it, so the next module can use it. Server side owns the engine.

**An audit-log reader on mobile**

- *Searched for, not found* — `grep -rni "audit" mobile/lib/ --include=*.dart` -> 3 hits, all prose in docblocks; there is no AuditRepository and no screen. The screenshot fixture `tools/screens/fixtures/admin-audit-log.json` EXISTS, so the endpoint is known and recorded, but nothing in mobile/lib reads it. docs/v3/FEATURE_PARITY_MATRIX.md:138 lists Audit log as deliberately web-only ('Sensitive by its own permission's definition').
- *Proposal* — If V4 needs legal evidence provenance on the handset, add a read-only `AuditRepository` beside QualityRepository and a scoped view inside the Legal Center — the fixture is already there to screenshot against. Keep the web-only exception for the global audit log and document the narrow legal-scoped read as the exception's boundary.

**Cancellation or segregation of in-flight requests after a scope switch (MASTER_V4.md §3: 'Cancel or segregate stale requests after scope switches')**

- *Searched for, not found* — `grep -rn "CancelToken|abort|\.close()" mobile/lib/core/api_client.dart mobile/lib/ui/widgets/states.dart` -> one hit, `ApiClient.close()`, which closes the whole http.Client. `package:http` has no per-request cancellation and no alternative client (dio) is in pubspec.yaml. `AsyncViewState.refresh` (states.dart:108-126) segregates by DROPPING an answer whose `_generation` is stale; the socket keeps running.
- *Proposal* — Segregation (the generation guard) is already correct and sufficient for correctness — say so explicitly in the parity entry rather than adding a client. If true cancellation is required, that is a pubspec-level decision affecting all 16 repositories and must be raised as such, not solved inside the legal module.

**Document ingestion / viewing beyond the assistant's file tray (V4 §22, §27: contracts, evidence, OCR, data room)**

- *Searched for, not found* — pubspec.yaml dependencies are exhaustively: http, flutter_secure_storage, shared_preferences, intl, fl_chart, local_auth, material_ui, cupertino_ui, path_provider, share_plus, file_selector, record, flutter_tts, cupertino_icons. There is no PDF viewer, no image viewer, no OCR, no camera. The only upload path is `ApiClient.upload` (api_client.dart:220) used by lib/ui/screens/assistant_files.dart; the only picker is `file_selector`.
- *Proposal* — Reuse `ApiClient.upload` + `file_selector` for ingestion and `Downloads.fetch` + `share_plus` to hand a document to the OS viewer — that needs no new dependency. An in-app PDF/OCR viewer is a new pubspec dependency and should be raised as an explicit decision with the owner, not slipped in.

**A Users entry in the main navigation sheet**

- *Searched for, not found* — `grep -n "users_screen|UsersScreen|canAdministerUsers|nav.users" mobile/lib/ui/screens/shell_screen.dart` -> 0 hits (the only hits in lib/ are in settings_screen.dart:17,154,164,171). There is no `nav.users` key in lib/l10n/strings.dart. settings_screen.dart's own comment concedes it: 'The navigation sheet in shell_screen.dart should carry it too; that file belongs to another cluster and the exact entry is in F4's handoffs.'
- *Proposal* — Add one tuple `(Icons.group_outlined, 'nav.users', 'admin.manage_users', () => UsersScreen(auth: widget.auth))` to the `nav.groupTools` group, add `nav.users` to both `_en` and `_ar`, and extend test/navigation_test.dart's gate assertions. This is a V3 loose end, not V4 work — flag it so V4 does not inherit the blame or duplicate the row.

**An accurate parity matrix to extend**

- *Searched for, not found* — docs/v3/FEATURE_PARITY_MATRIX.md:30 says 'Administration destinations | 15 | 0 — see §4' and §4 lists Users and Odoo connections as web-only. The code disagrees: OdooAccountsScreen (read-only) and DataQualityScreen are in shell_screen.dart's `_openMore`, and UsersScreen + UserFormScreen + SetPasswordScreen now exist and are reachable from settings_screen.dart:171. The doc's own 'Last checked 2026-12-18' predates these. The matrix also has no reauth row at all, even though mobile now clears the window.
- *Proposal* — The code wins. Correct §4 and the §1 table as part of V4's required `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`, and record the now-false premise explicitly: both OdooAdminRepository's docblock (repositories.dart:1356-1360) and odoo_accounts_screen.dart:27 still say this app 'has no re-authentication flow' as the stated reason they are read-only. That reason is obsolete — reauth_sheet.dart exists — so those two docblocks are now the stalest claims in the Flutter tree and a V4 developer reading them would wrongly conclude a step-up prompt still has to be built.
