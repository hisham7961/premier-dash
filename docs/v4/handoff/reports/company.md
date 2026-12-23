# company: what a company was, what it owes its owners and what it shows, on the server, the web and the phone

All seven gaps are closed: S1.7, S11.6, S16.14, S16.16 and S16.19 here, while S1.8 and S16.15 stood already (they landed with `add`, `74021648`). Loose ends 4 and 5 are mended. **No test was run, there was no web build, and nobody has opened a page or looked at a picture on either client.** Last commit `3b0778df`, one migration. Checked: `php -l` and `pint` on what I changed, `migrate`, `route:list`, `dart analyze lib test`, `dart format`, `vuecheck.mjs`, words in both languages, both hand-in files. Each new answer of the server was asked for with one-off scripts on `pd_company`, all rolled back, as somebody who writes and as a reader without the names.

## What was built
- **What the record said before (S1.7).** Every change says in both languages what is said now and what was said before, who wrote it down, when, why, on which paper and by which decision. It stands in the life of a company and in a list of every change. An owner, a tax number, a tax registration or a warehouse out of reach is told only to whoever may see it.
- **The company as it stood on a day (S16.14).** A page of its own with the day in its address and always in view: standing, particulars, owners and who is behind them, who could sign, capital, places, activities, licences, registrations. It offers no act. What nobody recorded for that day is named as unknown.
- **What each owner is due of a dividend (S16.16).** By the owners of its record day, with the tax an approved rule holds back (else unknown, never nought) and what was paid, when and on which paper. Owners that do not come to the whole get no parts, and the page says why. The audit holds each distribution in the books against the decisions on record by its day.
- **The last day of an agreement and the day a dividend is payable (S11.6)**, in the calendar and the notices.
- **Who is behind an owner that is a company (S16.19)**, on the phone in three places, with the words of the web.
- **Loose ends 4 and 5.** A correction opens with what was said before, and is offered after the work is finished. A tax registration that is over is not offered. What only `legal.approve_actions` may do is offered only to its holder. The day of filing and the English title are marked as needed. The notice about the last proof of existence is shown when it is asked for and when it is done.
- Seen on the way and mended: a finished step can be put right although the registration that proved it has ended since, and a company's standing has the same words in lists, changes and pages.

## Decided where the brief left it open
- A decision without a record day is divided only where the owners never changed until it was paid, and that is said. Several classes of shares get no parts, because nothing on record says how they share.
- Parts are rounded down to the smallest coin. What is left over goes to those who lost most.
- The tax is that of the rule in force on the day of payment, and before that day the rule of today, which is said. A treaty on record is pointed out and never taken off.
- One person records a payment (`legal.manage_entities` with `legal.view_sensitive_parties`), never more than its owner still has to come. One recorded under a decision that was replaced counts for the one that replaced it.
- The end of an agreement is told ahead and once after, and never stands as missed. A dividend is asked about again until all of it is on record as paid. A day that was over before it was recorded is neither missed nor told of.

## Not built
Nothing of the brief is open.

## Existing tests I changed
`companyLife.test.mjs` said that a step of finished work offers no correction. The brief asks for the opposite, so it demands one now, and none for work that was given up. `LegalCalendarTest` lists two kinds more. `LegalEntityIsolationTest` holds the new table.

## Written or changed and never run
Server, new: `Legal/WhatARecordSaidBeforeTest`, `Legal/WhatEachOwnerIsDueTest`, `Legal/AgreementAndDividendDatesTest`, `Intelligence/Audit/DistributionsAgainstDecisionsTest`. Changed: the two above, and on the web `companyLife.test.mjs`, `decisionPages.test.mjs` and `testing/company.mjs`. Phone: no test, only the invented company of `mobile/test/legal_company.dart`.

## Shared files touched
`Audit/Checks/LoansAndDistributions.php`, `AuditServiceProvider.php`, `Legal/Tax/WithholdingRates.php`, `Calendar/{LegalCalendar,CalendarView}.php`, `DatedNotices.php`, `NotificationTypes.php`, `AdviserDoors.php`, `GenerateOpenApi.php`, `lang/{en,ar}/monitoring.php`, `useDialog.js`, `LegalDialog.vue`, `DatedItem.vue`, `company_life_acts.dart`, `decision_acts.dart`, `docs/NOTIFICATIONS.md`.

## Seen outside my piece, by reading
- `CrossBorder/Arrangements.php` refuses a repayment after the last day of a loan, so one that is paid back late cannot be recorded.
- Web: a field in two languages that is marked as needed lets one language through (`stillNeeded` in `lib/formFields.js`, 31 fields). Some addresses take one, others refuse it after it was sent.
- A second certificate of one authority for one decision is refused until the first is taken back. The server takes `supersedes_registration_id`, and neither client can give it.
