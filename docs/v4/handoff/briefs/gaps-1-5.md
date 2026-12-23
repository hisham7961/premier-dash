# What the owner's text asks for and the product lacks: 1-5

Found on 23 December 2026 by one reading of the text against the code of commit `8d131f7d` (140 things held against it). Reading only: nothing was run and no page was drawn. Look first whether a point still stands.

## 1. Section 3 (R3.1, R3.9, R1.7) (not built, medium, certain)
Owner: إعداد مسودات العقود والمراسلات

Missing: Nobody can have a contract drafted. The officer drafts answers to letters only, the assistant has no tool for a contract, and a contract is in the product only after somebody wrote it elsewhere and filed it to be signed. The officer's own list of what it may do says 'Draft letters and replies', so half of the sentence is missing on the server and on both clients.

Looked at: backend/app/Domain/Legal/Officer/Steps/Letters.php; backend/app/Domain/Legal/Documents/Correspondence/ReplyDrafts.php (the only drafting of a text to somebody); backend/app/Domain/Legal/Workspace/Acts/ActsWanted.php (reads contracts already on record); backend/app/Domain/Ai/Agents/AgentRegistry.php (the legal agent's tools); backend/lang/en/officer.php (draft_texts, sign_a_contract); search for every class with Draft in its name, for draft + contract and for 'مسودة عقد' in backend/app, backend/lang, backend/resources/js and mobile/lib: nothing; row R22.22, its own 'remains': 'Nothing in the platform drafts a contract'

Belongs in: backend/app/Domain/Legal/Officer/Steps and backend/app/Domain/Legal/Documents, then the documents pages of both clients

## 2. Section 1 and 5 (R1.9, R5.1, R5.7) (wrong, medium, certain)
Owner: Standalone legal entities and Planned Company records (without requiring Odoo). Keep the same access framework for all entities

Missing: Somebody who may open only a company that is not on Odoo (a US LLC, a planned company) sees it in the tower and in the registers, but the assistant refuses every question with 'No company is in scope for you, so there is nothing to ask about', a legal report is refused with 'You have not been granted access to any company', and a scheduled legal report is skipped with 'This account has no company access'. These doors count Odoo companies only, although the legal tools and reports behind them read legal entities.

Looked at: backend/app/Http/Controllers/Api/V1/AiChatController.php:187-195, :328 and scope() at :511; backend/app/Domain/Ai/Answer/Answerer.php:166; backend/app/Domain/Ai/Tools/ToolRegistry.php:270; backend/app/Http/Controllers/Api/V1/ExportController.php:165; backend/app/Jobs/RunReportExport.php:134; backend/app/Console/Commands/DeliverScheduledReports.php:186; backend/app/Http/Guardrails/GuardedExport.php:89; backend/app/Providers/Legal/RegisterRows.php (answers from legal entities, so a report would have rows); no test of the assistant or of an export for a reader who holds only a standalone company was found

Belongs in: The same files: AiChatController.php, Answerer.php, ToolRegistry.php, ExportController.php, RunReportExport.php, DeliverScheduledReports.php, GuardedExport.php under backend/app

## 3. Section 5 (R5.22), also 1 (claimed but not so, medium, certain)
Owner: مصادر البيانات المحاسبية

Missing: The books of a company that is not on Odoo lead nowhere. Its entries can be taken in from a file, but they appear only as income and expenses in its twin: no rule, registration threshold, tax estimate or tower amount reads them, because computed figures are read from verified Odoo companies only. Every rule on turnover therefore stays 'unknown' for such a company, and its remedy is to link a company, which it does not have. Turnover cannot be recorded by hand either (no such fact), and an entry typed one at a time has no form although the row names manual entry.

Looked at: backend/app/Domain/Legal/Derived/DerivedFigures.php:138-146 (gap no_company_is_linked_to_this_entity_with_a_verified_link); backend/app/Domain/Legal/EntityBooks.php (verifiedCompanies); backend/app/Domain/Legal/Derived/OwnBooks.php; grep LegalAccountingEntry over backend/app: only the file intake, OwnBooks, EntityBooksController and EntityTwin read it; backend/app/Http/Support/EntityTwin.php:252-289; backend/app/Domain/Legal/Obligations/FactEvidence.php:258; backend/app/Domain/Legal/Status/MissingFacts.php:106; backend/app/Domain/Legal/LegalFactKey.php (no turnover among the facts); backend/resources/js/components/legal/entity/BooksSection.vue; row R5.22: accept says 'an entity with no ERP still has an evidenced financial basis'; its 'remains' says entries typed one at a time have no form

Belongs in: backend/app/Domain/Legal/Derived/DerivedFigures.php and backend/app/Domain/Legal/Books; the entry form in backend/resources/js/components/legal/entity/BooksSection.vue

## 4. Section 4 (R4.23) (server only, small, certain)
Owner: ثم الالتزام والمستند والمعاملة المالية

Missing: From a duty nobody can open the paper that proves it. Both clients print the evidence's reference ('Document 17, version 2') as plain text; the server sends legal_document_id with every piece and neither client uses it. The form that records evidence has no field for a paper on either client although the server accepts one, so a paper becomes evidence only from its own page. Evidence of the kind 'transaction' is free text and leads to no transaction.

Looked at: backend/app/Domain/Legal/Status/StatusView.php:104; backend/app/Http/Controllers/Api/V1/Legal/LegalObligationController.php:428; backend/app/Domain/Legal/Documents/DocumentLinks.php; backend/resources/js/components/legal/duty/DutyEvidence.vue; mobile/lib/ui/screens/legal/duty_evidence.dart; grep legal_document_id over the duty files of both clients: nothing

Belongs in: backend/resources/js/components/legal/duty/DutyEvidence.vue and mobile/lib/ui/screens/legal/duty_evidence.dart

## 5. Section 4 (R4.23, R4.24) (server only, medium, certain)
Owner: Link every indicator to the jurisdiction, obligation, evidence, relevant transaction and rule version

Missing: The tower's amounts (tax estimated and recorded, penalties, costs) lead only to the company's record page, which shows the same sums with no link. A reader cannot go on to the duties, evidence, transactions or rule versions behind a figure: the server sends them in 'references' and neither client reads that field. The server's own comment says the lines are read in the tax ledger 'which the figure leads to', and no link goes there. Rows for papers to renew and changes in the law do lead to their paper and official text.

Looked at: backend/app/Domain/Legal/Tower/References.php; backend/app/Domain/Legal/Tower/TaxInScope.php:185; backend/app/Domain/Legal/Tower/StandingOfEach.php:59; backend/resources/js/components/legal/tower/AmountRows.vue:57 (to: company.link); backend/resources/js/components/legal/tower/WorkRows.vue:61-62 (the rows that do link); backend/resources/js/components/legal/entity/StandingPart.vue; mobile/lib/ui/screens/legal/tower_parts.dart; mobile/lib/models/tower.dart; grep 'references' over the tower files of both clients: nothing

Belongs in: backend/resources/js/components/legal/tower/AmountRows.vue and mobile/lib/ui/screens/legal/tower_parts.dart

## 6. Section 3 (R3.1) (claimed but not so, medium, likely)
Owner: يستطيع النظام تلقائياً: البحث عن القوانين

Missing: The officer never looks for the law by itself. Its step only says which places have approved law and that a person asks for the rest on the place's page. Drafting rules from law starts only when a person presses it there and reads only official texts already on file; the schedule re-checks sources already entered. Nothing finds a law or a text that nobody has entered. That a search provider needs the owner is known; that the officer does not even start the reading of texts on file is the part missing here.

Looked at: backend/app/Domain/Legal/Officer/Steps/LawCoverage.php; backend/app/Domain/Legal/Packs/Research/PlaceResearch.php ('It reads those texts and nothing else: no search'); backend/app/Domain/Legal/Monitoring/Watch/PaidResearch.php; backend/app/Domain/Legal/Fetch; backend/routes/console.php (premier:check-legal-sources only); backend/lang/en/officer.php; row R7.14: 'there is no on-demand research adapter the engine can call'

Belongs in: backend/app/Domain/Legal/Officer/Steps/LawCoverage.php and backend/app/Domain/Legal/Packs/Research/PlaceResearch.php

## 7. Section 5 (R5.8, R5.4) (server only, small, certain)
Owner: Validate changes with effective dates, evidence and version history

Missing: Nobody can see what a company's name, form, number, place or registration said before it was changed, nor who changed it, why and on which paper. The server keeps this and serves it (before, after, day, note, evidence, who), but no client asks for it: both print only 'Its particulars changed' and the day. The twin cannot be read for an earlier day either, although the server takes that day. Only dated facts show their earlier rows.

Looked at: backend/app/Http/Controllers/Api/V1/Legal/EntityChangeController.php (GET legal/entities/{entity}/changes); backend/app/Http/Controllers/Api/V1/Legal/EntityRegistrationController.php:86 (history of one registration); EntityProfileController::onADay (as_of), sent by neither client; backend/resources/js/api/endpoints.js (entityRecord has no such call); backend/resources/js/components/legal/entity/TimelineSection.vue; mobile/lib/data/company_repository.dart; mobile/lib/ui/screens/legal/company_life_screen.dart; grep '/changes' over both clients: only /legal/changes, the changes of official sources

Belongs in: backend/resources/js/components/legal/entity/TimelineSection.vue and mobile/lib/ui/screens/legal/company_life_screen.dart

## 8. Section 5 (R5.4, R5.28) (web only, small, likely)
Owner: Use explicit verified linking/unlinking with audit history

Missing: On the phone an Odoo company cannot be linked to a legal entity and a link cannot be undone; a proposed link can only be confirmed. The web does all three. The parity document names 'entering a company' and not this, so it may or may not be meant by the known omission.

Looked at: backend/resources/js/api/endpoints.js:1293-1295 (linkCompany, confirmCompany, unlinkCompany); backend/resources/js/components/legal/entity/CompaniesSection.vue; mobile/lib/data/company_repository.dart:88 (confirm only); mobile/lib/ui/screens/legal/company_part_screen.dart:237-262; grep unlink and linkCompany over mobile/lib: nothing; docs/v4/LEGAL_NAVIGATION_AND_PARITY.md

Belongs in: mobile/lib/ui/screens/legal/company_part_screen.dart and mobile/lib/data/company_repository.dart

## 9. Section 1 (R1.11) (server only, small, certain)
Owner: باختلاف دولها وأنشطتها وهياكلها القانونية

Missing: Duties and companies cannot be narrowed by legal form (LLC, branch, free-zone company) on either client; both offer only place, activity and day. The server narrows the list of duties by legal form, but the list of choices it sends has no forms, so the filter can be reached only by typing the address.

Looked at: backend/app/Http/Controllers/Api/V1/Legal/LegalObligationController.php:113; backend/app/Models/LegalEntity.php:122 (scopeOfForm); LegalChoiceController::view (GET legal/choices/view): places and activities only; backend/resources/js/components/legal/ViewChoices.vue; backend/resources/js/pages/legal/StatusPage.vue; backend/resources/js/pages/legal/EntitiesPage.vue; grep legal_form over backend/resources/js and mobile/lib: nothing

Belongs in: backend/resources/js/components/legal/ViewChoices.vue, the legal_view.dart of the phone, and LegalChoiceController on the server

## 10. Section 2 (R2.31) (claimed but not so, medium, likely)
Owner: Cash Flow Forecast, What-if, budgets: tax/legal liabilities, timing, estimated compliance costs

Missing: No budget can be set for legal or compliance costs, and their forecast stands beside no budget. The budget page offers only registered figures, and no legal cost is one of them (recorded taxes are). The cash flow forecast and what-if parts of the sentence are there on both clients; the row names the budget engine in its text and leaves it out of what it says is done.

Looked at: backend/app/Domain/Budgeting/BudgetMeasure.php; backend/app/Domain/Intelligence/MetricRegistry.php; grep 'budget' over the legal domain, its providers and controllers and the legal pages of both clients: nothing about business budgets; docs/v4/ARCHITECTURE_AND_REUSE.md:2162-2164 (planned it and says a metric is needed first); row R2.31

Belongs in: backend/app/Domain/Intelligence/MetricRegistry.php and backend/app/Domain/Budgeting

## Not looked at
- No screen was drawn and nothing was run (no server, test or database allowed): layout, themes, right-to-left and whether the written tests pass were not looked at. Every gap rests on reading the code.
- OCR and the shared document pipeline, the evaluations and the benchmark of the assistant (the table of section 2) were read only through their rows; their own sections belong to other groups.
- Decision 10 of section 2, integration with every existing section: only cash flow, what-if, budgets, data quality, dashboards, reports, financial statements and the assistant were looked at. The rest is section 31.
- The centre's settings page being only on the web was not counted: it is in the parity document and in R35.21, which is in hand.
- itemsChecked is a tally by section (about 12, 22, 37, 34 and 37 things in sections 1 to 5), rounded, and not a numbered list.
