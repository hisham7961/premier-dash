# How modules are joined

The server is one application made of modules, the folders of `backend/app/Domain`. A module may import
only those it is allowed to, so that the legal center can be read, tested and changed without the
ledgers, and the ledgers without it. Where one needs something of a module it may not import, it says
what it needs, and somebody outside answers. This page lists those places. What each shared service
does stands in [ARCHITECTURE_AND_REUSE.md](ARCHITECTURE_AND_REUSE.md).

---

## 1. Who may import whom

`ModuleBoundaryTest::BOUNDARIES` is the list, with the reason beside each line that needs one. It fails
at an import that is not allowed, at one that is allowed and no longer used, and at a module that is not on the
list. Three lines of it matter here:

- **Legal** imports `Access`, `Approvals` and `Money`. It knows no ledger, no report, no model and no Odoo.
- **Ai** may import `Legal`. The other way round never.
- **Consolidation** imports `Access`, `Approvals`, `Money` and `Reporting`, and neither `Legal` nor `Odoo`.

Two folders are for everybody and are on no line: `Support` and `Analytics\Support` (`Metric`,
`Unavailable`, `Money`, `DateRange`).

A class named in a comment with `@see` becomes an import when `pint` runs. A class of another module is
therefore named in backticks.

## 2. Where two modules may meet

| Place | For |
|---|---|
| A controller in `backend/app/Http/Controllers` or a helper in `backend/app/Http/Support` | One answer to a client out of two modules |
| A job or a command | Unattended work over two modules |
| The folders of `backend/app/Providers`: Legal, Consolidation, Audit, Intelligence and Access | A port, answered with another module |

A class in one of these joins and presents. It works out no figure, and holds no rule about the law.

## 3. The ports

An interface stands in the module that asks. The class that answers is bound in a service provider.
`DesignDocumentsTest` compares this table with the providers, so that a port without a line is named.

**The legal center asks, others answer**

| Asked by | Port | Answered by | What is asked |
|---|---|---|---|
| Taxes | `PostedTaxLines` | `TaxLinesOfTheBooks` | The tax Odoo posted |
| | `TradeLines` | `LinesOfTrade` | What was sold and bought, before tax |
| | `SupplierDocuments` | `DocumentsOfSuppliers` | Supplier documents and what each held back |
| | `SalesTaxedAbroad` | `CustomersWhoHeldTaxBack` | Sales on which a customer abroad held tax back |
| | `ProfitTaxOfBooks` | `RuleWorkings` | The profit of one set of books, with the tax on it |
| | `OutstandingTax` | `TaxBalances` | What is still owed on one tax for one period |
| Rules | `DealingsInTheBooks` | `BooksOfDealings` | Whom an entity dealt with |
| | `TradeInTheBooks` | `BooksOfTrade` | What an entity traded in |
| Closing | `LedgerReview` | `BooksLedgerReview` | What the checks of the ledger said |
| | `ClosingSnapshot` | `BooksSnapshot` | The figures somebody is asked to sign |
| Filings | `FilingFigures` | `BooksFilingFigures` | A figure a form names |
| | `TaxonomyValidator` | `NoTaxonomyValidator` | Whether a document is valid. As shipped nobody can say |
| Monitoring | `ReadsTheBooks` | `BooksForMonitoring` | Sales and findings of one company |
| | `ReadsSourceText` | `LegalTextReader` | The words of a published document |
| | `ExplainsChanges` | `ChangeExplainer` | A changed text in two sentences |
| Law and papers | `DraftsFromLaw` | `RuleDrafter` | Rules a model proposes out of a stored text |
| | `FindsOfficialPages` | `SourceFinder` | Where a law may be published |
| | `UsualSubjects` | `SubjectsOfActivities` | What is worth researching for a line of work |
| | `WordsAClause` | `ClauseWriter` | A clause worded by a model |
| | `KeepsDraftPapers` | `ContractPapers` | A draft on paper, in the archive |
| | `MailboxConnector` | `NoMailboxConnector` | Letters in a mailbox. As shipped none is read |
| Products and parties | `ProductTrade` | `TradeInProducts` | What is sold and in stock of a product |
| | `ProductsInDemand` | `DemandOfProducts` | How much a business depends on a product |
| | `ProductCaseNews` | `ProductCaseNotices` | Who is told of harm or a recall |
| | `SanctionsNews` | `SanctionsNotices` | What follows from a confirmed match |
| Work | `OpenChecks` | `ChecksOpenToAReader` | Which checks of the books somebody may read the findings of |
| Offices of the workforce | `OfficeDoors` | `DoorsOfOffices` | Which offices are open to somebody, for the entries of the audit trail that name one |
| Advisers, officer, guardrails | `OpensReports` | `AskableRecords` | Whether a whole report was assigned by its name |
| | `ReviewsTogether` | `ExecutiveReview` | The review of the executives |
| | `ReadsFindings` | `FindingReader` | What a guardrail knows. A port so that its outage can be rehearsed |
| The center itself | `TellsWhatIsThere` | `WhatIsThere` | Which outside services this installation has |

**Others ask, the legal center or a shared service answers**

| Asked by | Port | Answered by | What is asked |
|---|---|---|---|
| Reports | `RuleReports` | `RuleReportRows` | The rows of a report worked out by approved rules |
| | `LegalReports` | `LegalReportRows` | The rows of a report over legal records |
| Cash forecast | `TaxLiabilitySource` | `TaxDueInCash` | Taxes that fall due |
| | `LegalPaymentSource` | `LegalCostsInCash` | Legal costs that fall due |
| | `CashRestsOn` | `WhatCashRestsOn` | Whether anything behind a statement of cash changed, for the one that is kept |
| Data quality | `LegalReadiness` | `WhatRecordsLack` | What the legal records lack |
| | `TaxAgreement` | `TaxInThreePlaces` | Where books, rules and register disagree on a tax |
| Assistant | `TaxesOwed` | `TaxesOwedOnRecord` | Taxes owed, for a lookup |
| | `TaxOnProfit` | `ProfitTaxStated` | The tax on a profit, for a review |
| | `AdvisorPackOffer` | `AdvisorPacks` | A package for an adviser |
| Notices | `LegalNotices` | `CentreNotices` | What the center has to tell |
| | `PartsAtRest` | `CentrePartsAtRest` | Which parts are switched off, so that nothing is told of them |
| | `CentersThatAreOff` | `AnyOfTheCenters` | Which center is turned off for everybody, so that no notice of it is offered or kept in view. Each center joins by its tag |
| Connectivity | `SaysWhetherToRead` | `EnterpriseSwitch` | Whether anything of a company may be asked at a provider now, or why not |
| Checks of the books | `RelatedParties` | `RecordedRelatedParties` | Who is related |
| | `LinkedCompanies` | `ApprovedCompanyLinks` | Which companies belong to one entity |
| | `DeductionRules` | `ApprovedDeductionRules` | Which costs a rule lets off |
| | `ArchivedPapers` | `PapersGivenForFindings` | The papers given for a finding |
| | `ProductPapers` | `ProductFilesOnRecord` | Whether a product has its file |
| Control tower | `BooksMoved` | `BooksMovedSince` | Whether the books of a company were read again, for what is kept of it |
| | `BooksOfInvention` | `ReadsBooksOfInvention` | Books of a company of invention, read as an Odoo database is, for the trials of the workforce |
| | `DeclaredDividends` | `RecordedDividends` | Dividends the owners decided |
| Recovery of an account | `SecondPerson` | `RecoveryApproval` | The second person's yes, through the shared gate |
| | `RecoveryNews` | `RecoveryNotices` | Who is told that an account is being recovered |
| Consolidation | `CompanyRegisters` | `RegistersOfCompanies` | What the registers know of the companies of a group |
| | `PairsDocuments` | `PairedByTheRegister` | Which two documents are one dealing |

## 4. What everybody joins through without a port

| Thing | How something new joins |
|---|---|
| Approvals | An operation in `ApprovalOperation` and, where the act has rules of its own, a `DecisionRule` registered with `DecisionRules`. Never a second gate |
| Permissions | A line in `Permissions` |
| The trail | `AuditLogger::log()`, with a name for the act in both dictionaries |
| Notices | A type in `NotificationTypes`, sent through `NotificationDispatcher` |
| Files in | `Attachments` |
| Files out | `ReportRunner` and `ReportExport`, or `LegalDocumentDelivery` for a paper |
| The parts of the center | A line in `CapabilityRegister` with its addresses, its unattended work and its notices |
| A connection to an authority | A `FilingConnector` registered with `FilingConnectors`, or an `OutwardCarrier` with `OutwardCarriers`. None is shipped |
| The page of a record | A line in `RecordPage`, on the phone in `legal_records.dart` |

## 5. Adding a port

1. Put the interface into the module that asks, in the words of that module, and let it name the companies
   or the entity it is about. The one who answers never widens that.
2. Answer in `backend/app/Providers/…`, out of the engine that owns the figure. Do not work it out again.
3. An answer that is not there is a `Metric` with a reason, or null with a sentence. Never an empty list
   that reads as nothing.
4. Bind it, and add its line to section 3.

## 6. What holds this

In `backend/tests/Architecture`: `ModuleBoundaryTest`, `LayeringTest`, `SharedServicesAreNotCopiedTest`,
`LegalFiguresComeFromTheRegistryTest`, `LegalTaxMirrorBoundaryTest`, `LegalCodeNeverReachesOdooTest`,
`OneAssistantTest`, `OneAuditEngineTest`, `OneDocumentPipelineTest`, `FilesLeaveByOneDoorTest`,
`LegalControllersAreThinTest` and `DesignDocumentsTest`.
