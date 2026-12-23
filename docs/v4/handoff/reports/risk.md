# risk: risks and cases that can be kept up to date

All five gaps are closed on the server, the web and the phone (S16.1, S16.2, S16.5, S16.8, S16.9). **No test was run and nobody has looked at a rendered page.** Last commit `a9ceedd7`.
Checked after the last merge: migrations on `pd_risk`, `dart analyze lib test`, `vuecheck.mjs`, `php -l` and `pint` on my files, words in both languages for the keys I use. The two commits since then: `php -l` and `pint`. The new tests were held against the code by reading. Not checked: the guards, a web build, a running app, any page by eye.

## What was built
- **Risks (S16.1, S16.8).** An open risk is corrected and completed with a reason: words, severity, likelihood, confidence, deadline, person, duty, plan, papers needed to close, financial impact, penalty as one amount or between two. The history says what each was and why it changed. Whoever is put in charge has to be able to open it, and is told. A suggestion of the officer asks for the same when it is taken over.
- **Cases (S16.2).** New days and corrected particulars at any stage that is not final. The day it was stays in the history with its reason and its paper; calendar, notices, list of what is due and tower read the new one.
- **A decided fine (S16.5).** Amount, currency, day, last day to pay and paper go on the risk and its case, and the estimate stays readable as one. It counts once in exposure, tower and forecast, is owed on the risk or on the register of its tax (d4's kept liabilities) and never on both, and shows what was paid and what is left.
- **Evidence (S16.9).** Chosen from the archive and opened from the risk, with the hash the server reads off the file and the figures it affects. Papers tied from their own page appear.

## Decided where the brief left it open
- Whoever lowered a risk from critical neither asks for its closing nor closes it. They may still agree to somebody else's request.
- One decision about a fine stands at a time. A lower one, or none any more (recorded as nought), waits for a second person who may see amounts. A mistake is put right by recording the decision again as the paper says.
- The first decision says where a fine is owed, and it stays there. One on the risk can be moved to its tax once, while nothing was paid of it. On a tax, less of it needs a document or a letter, and whoever agrees states a qualification, as for every change there.
- A fine counts in the period of the day it was decided. Closing the risk takes it out of the exposure, as before, and what is unpaid stays in the forecast. One without a known day is named there and is in no balance.
- An adjournment needs a paper, a plain correction only its reason. Nobody shows a paper or a letter they could not open themselves.
- Restoring one company stops at a decision about a fine that waits, as it does at a tax change that waits.

## Not built
Nothing of the brief is open. The day a risk was noticed and its country stay as recorded: the version of its rule and an estimate rest on them. A company without Odoo books has its fines on the risk alone, until the ledger of taxes takes its own books.

## A test that demanded the old behaviour
`riskPages.test.mjs`, "recording a risk sends what was typed": it chose an imposed penalty and now chooses an agreed one. Neither form offers `actual` for a new risk, because "when an authority decides a fine, its amount, currency, day and paper go on the risk that stands". The server still takes it.

## Written or changed and never run
New: `RiskKeptUpToDateTest`, `CaseKeptUpToDateTest`, `FineOfARiskTest` (backend/tests/Feature/Legal). Changed: `LegalEntityIsolationTest`, `ActsOnTheTrailAreNamedTest` (lists), `riskPages.test.mjs`, `casePages.test.mjs`, `mobile/test/legal_matters.dart` (fixtures).

## Shared files touched
Server: `ApprovalOperation`, `CapabilityRegister`, `RecordPage`, `ProblemSentences`, `ProblemWords`, `WorkHolder`, `OfficerProposals`, `LegalCostEntries`, `CalendarView`, `RiskDates`, `Tax/{TaxLiabilityDecision,TaxLiabilityEvents,TaxSettlementWords}`, `CashFlow/LegalPayment{,Schedule,Source}`, `ReportCatalogue`, `NotificationTypes`, `Providers/Legal/{CentreNotices,DatedNotices,LegalCostsInCash,TaxLateness}`, `LegalServiceProvider`, `NotificationServiceProvider`, `Requests/{AboutARecord,RequestInWords,Said}`, `RequestsInAList`, `Legal{Approval,Cost,Obligation}Controller`, `OfficerSuggestionController`, `LegalCost`, `LegalObligation`, `GenerateOpenApi`, `api.php`, `console.php`, `lang/{en,ar}`. Web: `endpoints.js`, `useChoices.js`, `{formFields,legalOfficer,legalRequests}.js`, `{FactList,RecordTrail,LegalPayments,CostPanel,OfficerSuggestions}.vue`, `i18n`. Phone: `strings`, `legal_choices`, `choosing`, `common_asks`, `form_asks`, `record_trail`, `request_words`, `legal_payments`, `compliance_reports`, `officer_screen`.

## Seen outside my piece (read, not run)
- Repaired: a change of a tax liability whose request was taken back on the page of approvals went on waiting for good (`TaxLiabilityDecision`).
- Not repaired: `components/legal/compliance/choices.js` and the phone's `compliance_form.dart` name a duty by the title of its rule, so one recorded by hand is offered without a name. The server sends both in `title`.
- Not repaired: the registers of the taxes ask of a paper or a letter named as proof only whether it is of the entity, not whether whoever names it could open it.
