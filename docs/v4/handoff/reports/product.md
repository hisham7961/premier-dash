# product: what follows from a product's papers

All six gaps are closed (S16.10, S16.11, S16.12, S16.17, S16.18, S16.20) on the server, the web and the phone. **No test was run and nobody has looked at a rendered page of either client.** Last commit `d79549c7`, one commit after the sixth merge of the shared branch (`09398e19`). Checked on the merged tree: all migrations on `pd_product`, `php -l`, `pint`, `vuecheck.mjs`, `dart analyze lib test`, both hand-in files. The acts below were also asked of the server through their addresses, over filled data that was rolled back. That is no substitute for the tests.

## What was built
- **Harm and recalls (S16.10).** An approved rule may name four events more: a report of harm, a report of serious harm, a recall, a correction. The page of the case then names the authority and the last day. Without a rule it says that none is on record and that this proves nothing. Serious harm and a recall are told at once. A draft for the authority is approved by a second person and handed in outside by a person. Words about the harmed person are refused in the letter, in a recall, in work and in notes.
- **Sales and stock (S16.12).** Beside each file: what was sold in its country in 365 days and what its company has now, for who may see it. Sold where no file is in force: flagged on the product, in the list, in the markets and by a new check of the audit.
- **Classes (S16.20).** Several for one market, each with scheme, code, source and days. A new one leaves the old one readable. A rule is answered by the class of its own scheme.
- **Work (S16.17) and steps (S16.18).** Work is given from a file: a renewal beside a paper that runs out, a label, whatever a market still asks. A run of steps begins on the page of an incident or a requirement and stands there with whose turn it is.
- **Dates (S16.11).** Every day of a product's papers is in the one calendar and in the tower's licences that run out.

## Decided where the brief left it open
- A rule counts from the day a report reached the company, and for a recall from the day the case, or the country in it, was opened. Harm nobody has weighed is a doubt and never "not serious". A recall found not needed begins nothing. Only rules of the country it happened in are asked, unless the rule says it reaches further.
- "Sold" is posted customer invoices less credit notes, by the country in the books. A file for a part of a country shows the whole country's figure and says so. Whether a registration was due is never decided. The audit's check needs the right to the books and to the legal center, and judges nothing where the part for products is turned off.
- A class without a day means that the day is not known. An old paper stops running out once another from the same authority covers the days after it. What is unclear is shown as running out. The one alert that existed stays the only one.

## Not built
Nothing of the brief is open. No real rule about products is shipped, so until one is approved the pages name no authority. Not checked: a running app, a real phone, a web build, dark or Arabic pages by eye, a push to a phone, telling at once after a real commit (the hourly look and the sending were asked by hand, the hook after the commit was not), the new check over several companies or Odoo accounts at once, a PDF of the report of licences.

## Holes found on the way and mended
Another company of the same legal entity could read work on a recall, and read, answer or take back a request about a recall or a claim, and it was told of a paper it cannot open. All three are closed on the server, and opening such a notice brings the right company into view on both clients. That company still sees that a request waits, who asked and when, as it does for letters, and the tower counts it. A file that another company of the entity already keeps answered 500 and is now refused in words. Saving a workflow on either client wiped who does each step.

## Written or changed and never run (23)
New, `Feature/Legal`: `Product{CaseFollows,Trade,Classes,FileWork,Dates}Test`. Changed there: `Product{MarketStatus,FileApi,Recall}Test`, `Legal{Inbox,EntityIsolation,Calendar}Test`, `Modules/WorkflowsTest`. Elsewhere: `Notifications/ProductPaperExpiryTest`, `Intelligence/Audit/{EveryCheckIsolation,BooksSweep}Test`, `Architecture/{LegalControllersAreThin,NoOutboundCorrespondence,WordsOfCodes,WhatAnAdviserIsTold}Test`. Clients: `productPages.test.mjs`, `compliancePages.test.mjs`, `legal_{products,compliance}_test.dart`. Helpers: `Support/{MirroredBooks,DefectiveBooks}.php`, `testing/compliance.mjs`.

## Shared files touched
Server: `Task`, `TaskBoard`, `Inbox`, `RequestedRecords`, `DecisionsInMemory`, `LegalApprovalController`, `RecordPage`, `CalendarEntry`, `LegalCalendar`, `CalendarView`, `TaskDates`, `Tower/*`, `WorkKinds`, `Happening`, `Happenings`, `ObligationEngine`, `ObligationRegistry`, `DutyEvent`, `RuleOutcome`, `RuleWords`, `RecordAttribute`, `GivesWork`, `ReEvaluation`, the letters' classes, `NoticeRows`, `NotificationTypes`, `{Waiting,Given,Centre}Notices`, `BooksAudit`, `BooksReading`, `Audit/Link`, `AuditTool`, `AuditFindingsView`, `DimensionRegistry`, `CapabilityRegister`, `RegisterRows`, `ReportCatalogue`, `GenerateOpenApi`, `LegalServiceProvider`, `{Audit,Notification}ServiceProvider`, the controllers of the compliance registers, `routes/{api,console}.php`, `lang/*/{legal,legal_products,legal_rules,legal_tower,monitoring}.php`, `NOTIFICATIONS.md`. Clients: `router.js`, `endpoints.js`, `i18n/{en,ar}.js`, `complianceForms.js`, letters' components, `strings.dart`, `repositories.dart`, `legal_links.dart`, `audit_pieces.dart`.

## Defects outside my piece
- `CalendarView` never asks `PagesOfParts`: a day of a part that is turned off still leads to a page that answers 403. Asked with products turned off; by reading, no other kind asks either. Left alone, because the calendar's shared classes were not mine to change.
- `ApprovalGate::withdraw()` asks only for the permission. The approvals page now asks for the company as well, the gate does not.
- Not looked into: other work of a company, such as what the audit found, may show no link while its holder looks at another entity.
- Left as it was in my own piece: the alert about a site's certificate opens the list of products, while the calendar opens the makers.
