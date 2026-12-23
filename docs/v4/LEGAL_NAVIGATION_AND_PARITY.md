# The Legal & Compliance Center: where everything is, on the web and on the phone

The owner asked for one place for legal, tax and compliance work (§35), with every capability of the
first thirty-four sections inside it and none of them missing on the phone without a reason. This file
says where each section is, which page stands on which client, and what only one of them has.

`backend/resources/js/pages/legal/parityDocument.test.mjs` reads it together with the router, the
navigation and the phone's own list of pages. It fails when a page is added, moved or taken away and this
file does not say so. The rest of the application is in
[`docs/v3/FEATURE_PARITY_MATRIX.md`](../v3/FEATURE_PARITY_MATRIX.md).

## How somebody gets there

- **One entry.** The web's side menu and the phone's "More" sheet each hold one entry, "Legal & Compliance
  Center", in a group of its own directly under the overview. No legal page has a second entry anywhere.
- **What waits.** Beside that entry stands one number: the work given to the reader, the decisions they may
  take and the duties they were asked to step in on. It counts what they may open and nothing else. Where
  nothing waits there is no number.
- **Inside.** The pages stand in groups, the same groups in the same order on both clients
  (`backend/resources/js/lib/legalModules.js`, `mobile/lib/ui/screens/legal/legal_modules.dart`). A page the
  reader may not open is not offered, and a group with nothing left in it is not drawn.
- **Search.** A box in the center's own navigation finds its records on both clients, and says which parts it
  did not search and why. The search of the whole application finds them as well.
- **Which company.** The companies are chosen where they are chosen for every other page, and the country,
  the activity and the day are kept with them. Two companies are read together only when somebody chooses
  both and may read them combined.
- **Going back.** On the web a record names the list it belongs to and the page it was opened from. That is
  kept in the address, so it survives a reload. The phone goes back by its own back button and gesture and
  needs nothing of the kind.
- **An address gives no access.** Every address asks for its permission again each time, whoever saved it or
  sent it, and the server asks again for every answer.
- **Parts that are turned off.** Somebody who runs the center can turn a part off for everybody, for a
  country or for one company. Both clients then leave it out of the menu, and its records stay. A page that
  needs something from outside, such as an approved rule, says so at its foot on both clients.

## The owner's sections

"Entry" is the page's name in the center's own navigation. What only the web has is explained under its
name further down.

| § | Section | Entry | Address | Web | Phone | Only on the web |
|---|---|---|---|---|---|---|
| 1 | Vision and scope | Control tower | `/legal` | yes | yes | |
| 2 | Approved architectural decisions | | No page of its own: one entry, one choice of companies and one set of shared parts, each held by a test | no page | no page | |
| 3 | The legal officer and how far it may go | Legal officer, Approvals, Center settings | `/legal/officer`, `/legal/officer/runs/:run`, `/legal/approvals`, `/legal/approvals/outside`, `/legal/settings` | yes | yes | |
| 4 | Control tower | Control tower | `/legal` | yes | yes | |
| 5 | Adding a company, and its digital twin | Add a company, Entities | `/legal/onboarding`, `/legal/onboarding/:entity/:step?`, `/legal/entities`, `/legal/entities/:entity/:part?`, `/legal/entities/:entity/from-file/:holds?`, `/legal/entities/:entity/on/:day?` | yes | yes | |
| 6 | Country builder | Countries & places, Rules | `/legal/jurisdictions`, `/legal/jurisdictions/:place`, `/legal/rules`, `/legal/rules/packs/:pack`, `/legal/rules/packs/:pack/write` | yes | yes | writing the law |
| 7 | Legal intelligence engine | Rules, Official sources | `/legal/rules/versions/:version`, `/legal/sources`, `/legal/sources/:source` | yes | yes | writing the law |
| 8 | Watching the law for changes | Official sources, Monitoring | `/legal/sources`, `/legal/sources/changes/:change`, `/legal/monitoring` | yes | yes | |
| 9 | Finding what a company owes | What applies, Compliance status | `/legal/discovery`, `/legal/discovery/duties`, `/legal/status`, `/legal/status/:duty` | yes | yes | |
| 10 | Tax compliance | Tax position, Other taxes, Tax ledger, Tax registrations, Registration limits, Tax settings | `/legal/tax-position`, `/legal/tax-position/reconciliation`, `/legal/tax-position/workings`, `/legal/tax-position/workings/:working`, `/legal/tax-position/alternatives`, `/legal/other-taxes`, `/legal/other-taxes/withholding`, `/legal/tax-ledger`, `/legal/tax-ledger/:register`, `/legal/tax-registrations`, `/legal/tax-registrations/standing`, `/legal/tax-registrations/matters`, `/legal/thresholds`, `/legal/tax` | yes | yes | |
| 11 | Continuous audit | Financial audit | `/legal/audit`, `/legal/audit/checks/:check`, `/legal/audit/findings/:finding`, `/legal/audit/years/:year`, `/legal/audit/periods/:run` | yes | yes | |
| 12 | Tax readiness and closing | Financial closing | `/legal/closing`, `/legal/closing/people`, `/legal/closing/:period` | yes | yes | |
| 13 | Filing and regulatory reports | Government filings | `/legal/filings`, `/legal/filings/:filing`, `/legal/filings/reports`, `/legal/filings/reports/:report`, `/legal/filings/adjustments`, `/legal/filings/forms`, `/legal/filings/forms/:form`, `/legal/filings/layouts/:layout`, `/legal/filings/taxonomies`, `/legal/filings/taxonomies/:taxonomy`, `/legal/filings/connections` | yes | yes | setting up filing |
| 14 | Across borders and between companies | Cross-border | `/legal/cross-border`, `/legal/cross-border/documents/:id`, `/legal/cross-border/classes/:id`, `/legal/cross-border/classifications`, `/legal/cross-border/by-country`, `/legal/cross-border/by-country/records`, `/legal/cross-border/presence`, `/legal/cross-border/related-parties`, `/legal/cross-border/related-parties/:id`, `/legal/cross-border/agreements`, `/legal/cross-border/agreements/:id`, `/legal/cross-border/transfer-pricing`, `/legal/cross-border/transfer-pricing/:id`, `/legal/cross-border/entities`, `/legal/cross-border/treaties` | yes | yes | |
| 15 | Industries | Industries | `/legal/industries`, `/legal/industries/coverage` | yes | yes | |
| 16 | Products | Products & markets | `/legal/products`, `/legal/products/:id`, `/legal/products/files/:file`, `/legal/products/recalls`, `/legal/products/recalls/:recall`, `/legal/products/reports`, `/legal/products/reports/:report`, `/legal/products/parties` | yes | yes | |
| 17 | Digital and technology | Digital & technology | `/legal/technology`, `/legal/technology/:module`, `/legal/technology/:module/records/:record`, `/legal/technology/:module/requirements/:requirement` | yes | yes | |
| 18 | Governance and the life of a company | Governance, Entities | `/legal/governance`, `/legal/governance/:act`, `/legal/entities/:entity/:part?` | yes | yes | |
| 19 | Expansion | Expansion | `/legal/expansion`, `/legal/expansion/:study` | yes | yes | |
| 20 | Simulator | Simulator | `/legal/simulator`, `/legal/simulator/:scenario`, `/legal/simulator/compare/:scenarios` | yes | yes | |
| 21 | Risks and penalties | Risks, Cases | `/legal/risks`, `/legal/risks/:risk`, `/legal/cases`, `/legal/cases/:case` | yes | yes | |
| 22 | Documents | Documents | `/legal/documents`, `/legal/documents/:document`, `/legal/documents/contracts`, `/legal/documents/contracts/:text` | yes | yes | |
| 23 | Letters to and from authorities | Correspondence | `/legal/correspondence`, `/legal/correspondence/:letter` | yes | yes | |
| 24 | Further areas of compliance | Controls & registers | `/legal/controls`, `/legal/controls/:module`, `/legal/controls/:module/records/:record`, `/legal/controls/:module/requirements/:requirement` | yes | yes | uploading a sanctions list |
| 25 | Calendar and continuous monitoring | Calendar, My work, Monitoring | `/legal/calendar`, `/legal/inbox`, `/legal/inbox/everybody`, `/legal/monitoring` | yes | yes | writing the law |
| 26 | Status and evidence | Compliance status | `/legal/status`, `/legal/status/:duty` | yes | yes | |
| 27 | AI legal workspace and memory | Legal assistant | `/legal/workspace`, `/legal/workspace/history` | yes | yes | |
| 28 | Advisers and the data room | Advisers, Data rooms | `/legal/advisors`, `/legal/advisors/:advisor`, `/legal/advisors/engagements`, `/legal/advisors/:entity/engagements/:engagement`, `/legal/data-room`, `/legal/data-room/:room`, `/legal/documents/:document/redacted-copy`, `/legal/portal`, `/legal/portal/reviews`, `/legal/portal/reviews/:review`, `/legal/portal/requests`, `/legal/portal/notes`, `/legal/portal/papers`, `/legal/portal/reports`, `/legal/portal/log`. Whoever has a link and no account opens `/invitation` or `/room` | yes | yes | opening an invitation, reading a room |
| 29 | Guardrails | Guardrails | `/legal/guardrails`, `/legal/guardrails/decisions/:decision`, `/legal/guardrails/policies/:policy`, `/legal/guardrails/policies/:policy/write` | yes | yes | |
| 30 | The assistants working together | Legal assistant | `/legal/workspace/reviews`, `/legal/workspace/reviews/:review` | yes | yes | |
| 31 | Integration with the application | | No page of its own: alerts, tasks, search, dashboards, reports and records lead into the center | yes | yes | |
| 32 | Security and separation of companies | Entities | `/legal/entities/:entity/access` | yes | yes | |
| 33 | Reliability and watching over it | Monitoring | `/legal/monitoring`. What went wrong in the platform itself is under administration, at `/admin/errors`, on both clients | yes | yes | |
| 34 | How it is built and proven | | No page: `docs/v4/`, with `REQUIREMENT_COMPLETION_MATRIX.md` for the state of every requirement | no page | no page | |

## Every page

Web pages are in `backend/resources/js/pages/legal/`, the phone's in `mobile/lib/ui/screens/legal/`. The last
column is what the address asks for before it opens. What a reader may do on the page, and which names and
amounts they see there, the server decides for each.

### Overview

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal` | `ControlTowerPage.vue` | `control_tower_screen.dart` | `legal.view` |
| `/legal/status` | `StatusPage.vue` | `status_screen.dart` | `legal.view` |
| `/legal/status/:duty` | `DutyPage.vue` | `duty_screen.dart` | `legal.view` |
| `/legal/discovery` | `DiscoveryPage.vue` | `discovery_screen.dart` | `legal.view` |
| `/legal/discovery/duties` | `WhatAppliesPage.vue` | `what_applies_screen.dart` | `legal.view` |

### Companies & governance

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/entities` | `EntitiesPage.vue` | `companies_screen.dart`, `entities_screen.dart` | `legal.view` |
| `/legal/entities/:entity/:part?` | `EntityPage.vue` | `company_part_screen.dart`, `company_life_screen.dart` | `legal.view` |
| `/legal/entities/:entity/access` | `EntityAccessPage.vue` | `entity_access_screen.dart` | `legal.view` |
| `/legal/entities/:entity/from-file/:holds?` | `EntityFilePage.vue` | `entity_file_screen.dart` | `legal.view`, `legal.manage_documents` |
| `/legal/entities/:entity/on/:day?` | `EntityDayPage.vue` | `company_day_screen.dart` | `legal.view` |
| `/legal/onboarding` | `OnboardingPage.vue` | `onboarding_screen.dart` | `legal.view`, `legal.manage_entities` |
| `/legal/onboarding/:entity/:step?` | `OnboardingStepsPage.vue` | `onboarding_steps_screen.dart` | `legal.view`, `legal.manage_entities` |
| `/legal/governance` | `GovernancePage.vue` | `governance_screen.dart` | `legal.view` |
| `/legal/governance/:act` | `DecisionPage.vue` | `decision_screen.dart` | `legal.view` |

### Jurisdictions & rules

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/jurisdictions` | `JurisdictionsPage.vue` | `jurisdictions_screen.dart` | `legal.view` |
| `/legal/jurisdictions/:place` | `JurisdictionPage.vue` | `jurisdiction_screen.dart` | `legal.view` |
| `/legal/rules` | `RulesPage.vue` | `rules_screen.dart` | `legal.view` |
| `/legal/rules/packs/:pack` | `PackPage.vue` | `pack_screen.dart` | `legal.view` |
| `/legal/rules/packs/:pack/write` | `WriteRulePage.vue` | web only: writing the law | `legal.view`, `legal.manage_jurisdictions` |
| `/legal/rules/versions/:version` | `RuleVersionPage.vue` | `rule_version_screen.dart` | `legal.view` |
| `/legal/sources` | `SourcesPage.vue` | `sources_screen.dart` | `legal.view` |
| `/legal/sources/:source` | `SourcePage.vue` | `source_screen.dart` | `legal.view` |
| `/legal/sources/changes/:change` | `ChangePage.vue` | `change_screen.dart` | `legal.view` |

### Tax & filings

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/tax-position` | `TaxPositionPage.vue` | `tax_position_screen.dart` | `legal.view`, `tax.view_exposure` |
| `/legal/tax-position/reconciliation` | `TaxReconciliationPage.vue` | `tax_reconciliation_screen.dart` | `legal.view`, `tax.view_exposure` |
| `/legal/tax-position/workings` | `TaxWorkingsPage.vue` | `tax_workings_screen.dart` | `legal.view`, `finance.view_tax`, `legal.view_financial_exposure`, `tax.view_exposure` |
| `/legal/tax-position/workings/:working` | `TaxWorkingPage.vue` | `tax_working_screen.dart` | `legal.view`, `finance.view_tax`, `legal.view_financial_exposure`, `tax.view_exposure` |
| `/legal/tax-position/alternatives` | `TaxAlternativesPage.vue` | `tax_alternatives_screen.dart` | `legal.view`, `legal.view_financial_exposure`, `tax.view_exposure` |
| `/legal/other-taxes` | `OtherTaxesPage.vue` | `other_taxes_screen.dart` | `legal.view`, `tax.view_exposure` |
| `/legal/other-taxes/withholding` | `TaxWithholdingPage.vue` | `tax_withholding_screen.dart` | `legal.view`, `tax.view_exposure` |
| `/legal/tax-ledger` | `TaxLedgerPage.vue` | `tax_ledger_screen.dart` | `legal.view`, `legal.view_financial_exposure`, `tax.view_exposure` |
| `/legal/tax-ledger/:register` | `TaxLedgerRegisterPage.vue` | `tax_register_screen.dart` | `legal.view`, `legal.view_financial_exposure`, `tax.view_exposure` |
| `/legal/tax-registrations` | `TaxRegistrationsPage.vue` | `tax_registrations_screen.dart` | `legal.view`, `tax.view_registrations` |
| `/legal/tax-registrations/standing` | `TaxStandingPage.vue` | `tax_standing_screen.dart` | `legal.view`, `tax.view_registrations` |
| `/legal/tax-registrations/matters` | `TaxMattersPage.vue` | `tax_matters_screen.dart` | `legal.view`, `tax.view_registrations` |
| `/legal/thresholds` | `ThresholdsPage.vue` | `thresholds_screen.dart` | `legal.view` |
| `/legal/filings` | `FilingsPage.vue` | `filings_screen.dart` | `legal.view` |
| `/legal/filings/:filing` | `FilingPage.vue` | `filing_screen.dart` | `legal.view` |
| `/legal/filings/reports` | `FilingReportsPage.vue` | `filing_reports_screen.dart` | `legal.view`, `reports.view` |
| `/legal/filings/reports/:report` | `CustomReportPage.vue` | `custom_report_screen.dart` | `legal.view`, `reports.view` |
| `/legal/filings/adjustments` | `FilingAdjustmentsPage.vue` | `filing_adjustments_screen.dart` | `legal.view`, `legal.view_financial_exposure`, `tax.view_exposure` |
| `/legal/filings/forms` | `FilingFormsPage.vue` | web only: setting up filing | `legal.view` |
| `/legal/filings/forms/:form` | `FilingFormPage.vue` | web only: setting up filing | `legal.view` |
| `/legal/filings/layouts/:layout` | `FilingLayoutPage.vue` | web only: setting up filing | `legal.view` |
| `/legal/filings/taxonomies` | `FilingTaxonomiesPage.vue` | web only: setting up filing | `legal.view` |
| `/legal/filings/taxonomies/:taxonomy` | `FilingTaxonomyPage.vue` | web only: setting up filing | `legal.view` |
| `/legal/filings/connections` | `FilingConnectionsPage.vue` | web only: setting up filing | `legal.view` |
| `/legal/tax` | `TaxPage.vue` | `tax_settings_screen.dart` | `finance.view`, `finance.view_tax`, `tax.view_registrations` |

### Audit & closing

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/audit` | `AuditPage.vue` | `audit_screen.dart` | `legal.view` |
| `/legal/audit/checks/:check` | `AuditCheckPage.vue` | `audit_check_screen.dart` | `legal.view` |
| `/legal/audit/findings/:finding` | `AuditFindingPage.vue` | `audit_finding_screen.dart` | `legal.view` |
| `/legal/audit/years/:year` | `AuditYearPage.vue` | `audit_year_screen.dart` | `legal.view` |
| `/legal/audit/periods/:run` | `AuditComparisonPage.vue` | `audit_comparison_screen.dart` | `legal.view` |
| `/legal/closing` | `ClosingPage.vue` | `closing_screen.dart` | `legal.view` |
| `/legal/closing/people` | `ClosingPeoplePage.vue` | `closing_people_screen.dart` | `legal.view` |
| `/legal/closing/:period` | `ClosingPeriodPage.vue` | `closing_period_screen.dart` | `legal.view` |

### Industry & products

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/industries` | `IndustriesPage.vue` | `industries_screen.dart`, `activity_screen.dart` | `legal.view` |
| `/legal/industries/coverage` | `IndustryCoveragePage.vue` | `industry_coverage_screen.dart` | `legal.view` |
| `/legal/products` | `ProductsPage.vue` | `products_screen.dart` | `legal.view` |
| `/legal/products/:id` | `ProductMarketsPage.vue` | `product_markets_screen.dart` | `legal.view` |
| `/legal/products/files/:file` | `ProductFilePage.vue` | `product_file_screen.dart` | `legal.view` |
| `/legal/products/recalls` | `ProductRecallsPage.vue` | `product_cases_screen.dart` | `legal.view` |
| `/legal/products/recalls/:recall` | `ProductRecallPage.vue` | `product_cases_screen.dart` | `legal.view` |
| `/legal/products/reports` | `ProductReportsPage.vue` | `product_cases_screen.dart` | `legal.view` |
| `/legal/products/reports/:report` | `ProductReportPage.vue` | `product_cases_screen.dart` | `legal.view` |
| `/legal/products/parties` | `ProductPartiesPage.vue` | `product_makers_screen.dart` | `legal.view` |
| `/legal/technology` | `ComplianceWorkspacePage.vue` | `compliance_screen.dart` | `legal.view` |
| `/legal/technology/:module` | `ComplianceModulePage.vue` | `compliance_area_screen.dart` | `legal.view` |
| `/legal/technology/:module/records/:record` | `ComplianceRecordPage.vue` | `compliance_record_screen.dart` | `legal.view` |
| `/legal/technology/:module/requirements/:requirement` | `ComplianceRequirementPage.vue` | `compliance_requirement_screen.dart` | `legal.view` |

### Cross-border & expansion

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/cross-border` | `CrossingsPage.vue` | `cross_border_screen.dart` | `legal.view` |
| `/legal/cross-border/documents/:id` | `CrossingPage.vue` | `crossing_screen.dart` | `legal.view` |
| `/legal/cross-border/classes/:id` | `CrossingPage.vue` | `crossing_screen.dart` | `legal.view` |
| `/legal/cross-border/classifications` | `SupplyKindsPage.vue` | `supply_kinds_screen.dart` | `legal.view` |
| `/legal/cross-border/by-country` | `DealingsPage.vue` | `dealings_screen.dart` | `legal.view` |
| `/legal/cross-border/by-country/records` | `DealingRecordsPage.vue` | `dealings_screen.dart` | `legal.view` |
| `/legal/cross-border/presence` | `PresencePage.vue` | `presence_screen.dart` | `legal.view` |
| `/legal/cross-border/related-parties` | `RelatedPartiesPage.vue` | `related_parties_screen.dart` | `legal.view` |
| `/legal/cross-border/related-parties/:id` | `RelatedPartyPage.vue` | `related_party_screen.dart` | `legal.view` |
| `/legal/cross-border/agreements` | `AgreementsPage.vue` | `agreements_screen.dart` | `legal.view` |
| `/legal/cross-border/agreements/:id` | `AgreementPage.vue` | `agreement_screen.dart` | `legal.view` |
| `/legal/cross-border/transfer-pricing` | `PricingFilesPage.vue` | `pricing_files_screen.dart` | `legal.view` |
| `/legal/cross-border/transfer-pricing/:id` | `PricingFilePage.vue` | `pricing_file_screen.dart` | `legal.view` |
| `/legal/cross-border/entities` | `GroupComparisonPage.vue` | `entities_compared_screen.dart` | `legal.view` |
| `/legal/cross-border/treaties` | `TreatiesPage.vue` | `treaties_screen.dart`, `treaty_screen.dart` | `legal.view` |
| `/legal/expansion` | `ExpansionPage.vue` | `expansion_screen.dart` | `legal.view` |
| `/legal/expansion/:study` | `ExpansionStudyPage.vue` | `expansion_study_screen.dart`, `expansion_subject_screen.dart` | `legal.view` |
| `/legal/simulator` | `SimulatorPage.vue` | `simulator_screen.dart` | `legal.view` |
| `/legal/simulator/:scenario` | `ScenarioPage.vue` | `scenario_screen.dart` | `legal.view` |
| `/legal/simulator/compare/:scenarios` | `ScenarioComparePage.vue` | `scenario_compare_screen.dart` | `legal.view` |

### Risks & cases

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/risks` | `RisksPage.vue` | `risks_screen.dart` | `legal.view` |
| `/legal/risks/:risk` | `RiskPage.vue` | `risk_screen.dart` | `legal.view` |
| `/legal/cases` | `CasesPage.vue` | `cases_screen.dart` | `legal.view` |
| `/legal/cases/:case` | `CasePage.vue` | `case_screen.dart` | `legal.view` |
| `/legal/controls` | `ComplianceWorkspacePage.vue` | `compliance_screen.dart` | `legal.view` |
| `/legal/controls/:module` | `ComplianceModulePage.vue` | `compliance_area_screen.dart` | `legal.view` |
| `/legal/controls/:module/records/:record` | `ComplianceRecordPage.vue` | `compliance_record_screen.dart` | `legal.view` |
| `/legal/controls/:module/requirements/:requirement` | `ComplianceRequirementPage.vue` | `compliance_requirement_screen.dart` | `legal.view` |

### Documents & evidence

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/documents` | `DocumentsPage.vue` | `documents_screen.dart` | `legal.view` |
| `/legal/documents/:document` | `DocumentPage.vue` | `document_screen.dart` | `legal.view` |
| `/legal/correspondence` | `CorrespondencePage.vue` | `correspondence_screen.dart` | `legal.view` |
| `/legal/correspondence/:letter` | `LetterPage.vue` | `letter_screen.dart` | `legal.view` |
| `/legal/documents/contracts` | `ContractTextsPage.vue` | `contract_texts_screen.dart` | `legal.view` |
| `/legal/documents/contracts/:text` | `ContractTextPage.vue` | `contract_text_screen.dart` | `legal.view` |

### Calendar & approvals

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/calendar` | `CalendarPage.vue` | `calendar_screen.dart` | `legal.view` |
| `/legal/inbox` | `InboxPage.vue` | `inbox_screen.dart` | `legal.view` |
| `/legal/inbox/everybody` | `EverybodysWorkPage.vue` | `everybodys_work_screen.dart` | `legal.view` |
| `/legal/approvals` | `ApprovalsPage.vue` | `approvals_screen.dart` | `legal.view` |
| `/legal/approvals/outside` | `OutsidePage.vue` | `outside_screen.dart` | `legal.view` |
| `/legal/monitoring` | `MonitoringPage.vue` | `monitoring_screen.dart` | `legal.view` |

### Advisors & data room

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/documents/:document/redacted-copy` | `RedactedCopyPage.vue` | `redacted_copy_screen.dart` | `legal.view`, `legal.manage_documents` |
| `/legal/advisors` | `AdvisorsPage.vue` | `advisers_screen.dart` | `legal.view`, `legal.manage_advisors` |
| `/legal/advisors/:advisor` | `AdvisorPage.vue` | `adviser_screen.dart` | `legal.view`, `legal.manage_advisors` |
| `/legal/advisors/engagements` | `EngagementsPage.vue` | `advisers_screen.dart` | `legal.view`, `legal.manage_advisors` |
| `/legal/advisors/:entity/engagements/:engagement` | `EngagementPage.vue` | `engagement_screen.dart` | `legal.view`, `legal.manage_advisors` |
| `/legal/data-room` | `DataRoomsPage.vue` | `data_rooms_screen.dart` | `legal.view`, `legal.manage_advisors` |
| `/legal/data-room/:room` | `DataRoomPage.vue` | `data_room_screen.dart` | `legal.view`, `legal.manage_advisors` |
| `/legal/portal` | `PortalPage.vue` | `portal_screen.dart` |  |
| `/legal/portal/reviews` | `PortalReviewsPage.vue` | `portal_screen.dart` |  |
| `/legal/portal/reviews/:review` | `PortalReviewPage.vue` | `advice_screens.dart` |  |
| `/legal/portal/requests` | `PortalRequestsPage.vue` | `portal_screen.dart` |  |
| `/legal/portal/notes` | `PortalNotesPage.vue` | `portal_screen.dart` |  |
| `/legal/portal/papers` | `PortalPapersPage.vue` | `portal_screen.dart` |  |
| `/legal/portal/reports` | `PortalReportsPage.vue` | `portal_screen.dart` |  |
| `/legal/portal/log` | `PortalLogPage.vue` | `portal_screen.dart` |  |

### AI legal workspace

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/workspace` | `WorkspacePage.vue` | `workspace_screen.dart` | `legal.view` |
| `/legal/workspace/reviews` | `ReviewsPage.vue` | `executive_reviews_screen.dart` | `legal.view` |
| `/legal/workspace/reviews/:review` | `ReviewPage.vue` | `executive_review_screen.dart` | `legal.view` |
| `/legal/workspace/history` | `HistoryPage.vue` | `legal_history_screen.dart` | `legal.view` |
| `/legal/officer` | `OfficerPage.vue` | `officer_screen.dart` | `legal.view` |
| `/legal/officer/runs/:run` | `OfficerRunPage.vue` | `officer_run_screen.dart` | `legal.view` |

### Settings

| Address | On the web | On the phone | Asks for |
|---|---|---|---|
| `/legal/settings` | `SettingsPage.vue` | `center_settings_screen.dart` | `legal.view`, `legal.manage_settings` |
| `/legal/guardrails` | `GuardrailsPage.vue` | `guardrails_screen.dart` | `legal.view` |
| `/legal/guardrails/decisions/:decision` | `GuardrailDecisionPage.vue` | `guardrail_decision_screen.dart` | `legal.view` |
| `/legal/guardrails/policies/:policy` | `GuardrailPolicyPage.vue` | `guardrail_policy_screen.dart` | `legal.view` |
| `/legal/guardrails/policies/:policy/write` | `GuardrailPolicyForm.vue` | `guardrail_policy_form.dart` | `legal.view`, `legal.manage_settings` |

## Only on the web

The owner leaves room for the administration of sources and of credentials (§35). All but the last two are
that. The last two are for people who have a link and no account here.
The second column is the name under which the phone's own list gives the same reason (`legalWebOnly` in
`legal_modules.dart`).

| Name | In `legalWebOnly` | What stays there | Why | What the phone has |
|---|---|---|---|---|
| writing the law | | Adding a country, a place or an authority, a place's weekend and holidays, writing a rule, having it approved and published, taking a subject in from a file, settling whether two rules are one | A rule's conditions, the text it rests on and the cases it has to pass are weighed side by side, and a slip would be every company's. A year's holidays are copied from a notice, day by day | Every place, rule and text with its history, trying a rule on made-up facts, and what a new version changes for a company |
| setting up filing | | An authority's forms, file layouts and taxonomies, and the connections to it with their keys | They are sources and credentials | Every filing with its package, its answer and its reports |
| uploading a sanctions list | | The list itself | It is a source, and a file from its publisher | Comparing names with the lists, and settling what was found |
| opening an invitation | `invitation` | Choosing the password of an account nobody has signed in to yet | It is opened once, from a link somebody passed on. A browser asks nobody to install an app before they have an account | Inviting an adviser, the link to pass on, and taking it back |
| reading a room | `room` | Reading the documents of a room with a link and no account | Whoever reads it has no account here and never will have, and the app begins with signing in | Making a room, releasing it, its links, its log and its end |

Outside the center it is the same with the invoice lines of an account: reading them again, and marking as
gone those Odoo no longer returns, are administration of sources and stay on the web. The phone shows where
they stand. The list for the rest of the application is in
[FEATURE_PARITY_MATRIX.md](../v3/FEATURE_PARITY_MATRIX.md) §4.

## What was there before the center

Nothing was lost and nobody lost access. The lists were taken from the last commit before the center
(`6818316`) and are held by tests:

- the 59 pages of the web: each still opens for whoever could open it. The tax settings alone were moved,
  from `/admin/tax` to `/legal/tax`, with the permissions they had, and the old address leads there
  (`backend/resources/js/beforeTheCenter.test.mjs`);
- the 248 addresses of the server with the permissions they ask for, and the fourteen tax reports in the
  Reports Center (`backend/tests/Feature/Platform/BeforeTheCenterTest.php`);
- the four tabs and the 32 entries of the phone's menu (`mobile/test/before_the_center_test.dart`).

The same is held for the release before this one, `main` at `d61d8c7`. `tools/release/fixture.sh` reads the
lists out of that release itself, into `backend/tests/Fixtures/release_before.json`:

- the 398 addresses of the server with what stands before each, its permissions and roles, figures, reports,
  notices, commands and keys (`backend/tests/Architecture/ReleaseBeforeTest.php`);
- the 65 pages of the web, its menu and what the pages ask for (`backend/resources/js/releaseBefore.test.mjs`);
- the 33 rows of the phone's menu and what the app asks for (`mobile/test/release_before_test.dart`).

What is different on purpose is named in each of them with the reason. `tools/release/walk.sh` sets that
release up, asks it everything as people of every kind, brings it here and asks the same again.

## What each page says

Every page in the tables above is opened on both clients while the server is silent, refuses, has the part
turned off, cannot be reached and fails (`pageStates.test.mjs`, `mobile/test/legal_page_states_test.dart`).
Each draws that state, asks for nothing the server has not got, and says no name and no figure that nobody
sent. Whoever may open a page on the phone may on the web, and nobody else
(`mobile/test/legal_page_rights_test.dart`).

What a page says where nothing is on record, where nobody knows a figure and where something is needed from
outside is read over the real server, on the first day of an installation, by `tools/legal-pages/open.mjs`
and `mobile/test/legal_pages_first_day.dart`. Each prints one table: the page, what it asks and what it says.

## What has not been checked

The tests named here are written and have not been run yet. No page was tried on a real phone, and no build
for iOS was made: neither can be done where this was built.
