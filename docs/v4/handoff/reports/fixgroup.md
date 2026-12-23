# fixgroup: the figures and the doors of a group of companies

Everything the brief asks for is built, on the server, the web and the phone. Last commit `7bc310d2` on `wt/fixgroup`, which takes in the shared branch for the third time, as it stood at `4debbec0`. Every test written or changed here was run and passes. **Nobody has looked at a page of either client yet; the rules leave that to the lead, for all pages together.**

## What holds now
- **Who a contact is.** A contact is a company of the group by what somebody settled, by the legal register, or by its tax number and name. Dots, spaces, capitals and the way a legal form is written make no difference. One that may be several companies, or whose number and name point apart, stands on a list on the page of dealings with what is at stake, and is settled once for the group, with a note.
- **What is one dealing.** Two documents go together only where each is with the company the other is of. A contact that is not certain takes a note, and the report says that this rests on somebody's word. Verifying is said of what was on the screen: a document that has changed since, or is made out to somebody else, is looked at again.
- **What is taken out.** What is open from before the period counts for balances. Of what is owed no more goes than the accounts of the two still show. A sale made before a company joined stays earned.
- **What is still inside.** Loans, dividends, interest and other amounts between companies are added up for each two of them and named with their amount until an approved entry takes them out. What a company that is only influenced paid out is named too, because the report holds a share of its result already.
- **What is a company's own.** Odoo writes the contact by itself on what goods are worth as they go in and out of the stock, on what equipment loses in worth and on what currencies did to a debt. Those stay in the report and are not named. A bill that is spread over months is a dealing, and is named.
- **What an entry takes out.** An entry of the group counts between two companies where it names both, or is for the purchase of one or a dividend. It takes nothing out where it only moves a loan to another line. One that takes out more than the two still hold with each other is named with the amount, and the report is not called complete.
- **Which day counts.** A share that changed is worked out stretch by stretch. A company taken in another way before, or days nobody had approved a structure for, make the report incomplete, with the day. What a company had when it joined is taken at the rate of that day. A rate that is older than its day says so.
- **Entries of the group** keep what their accounts were called, count only while a company they are about is in the report, and are taken back in their own currency on their own accounts. What belongs to outside owners is worked out through a chain of companies too.
- **What is stated.** There is no gross profit without a cost of sales, and a company that entered none where others did is named. The result of an influenced company stands on a line of its own. Earlier results and companies taken in as one line open to their entries.
- **The audit trail.** A change of a budget, a plan, a target, a limit for stock, a rule for notices, the name of a group or a company itself is read by whoever was given that company.

## What somebody who has a group already does after the upgrade
They verify its pairs once more, because a pair keeps whom both documents are with. They take back entries that wait for approval and put them up again. They see that every day of a period has an approved structure, and that the exchange rate of the day a company joined is on record. `docs/UPGRADE.md` §5 says the same. As before, only the owner holds the three permissions as shipped and nobody approves what they wrote, so a second person needs a grant first.

## Decided where the brief left it open
- What the ledgers of two companies hold with each other is found by the contact on each line. An entry in Odoo without a contact is not found, and neither are goods that were delivered and are on no invoice yet. Every report of several companies says so.
- The worth of goods is told by the number of the delivery its line begins with, depreciation by the type of the account in Odoo. Where a chart of accounts keeps depreciation on ordinary cost accounts it is named like a dealing, until those accounts have the type for it.
- A payment from an influenced company makes a report incomplete only where that company's own books show it going out of equity. Otherwise it is a note, because nobody can tell it from interest. What one influenced company pays another is not asked about.
- A pair may rest on a note where a contact may be that very company, or where one contact is not recognised and the legal register records the two companies as related. Pairs verified several at a time carry no note, so one that needs a note is verified alone.
- An account that approved entries stand on keeps its code, name and kind until they are taken back. After the group changed its currency, entries are taken back in the old one and entered again from that day.
- An entry about a company that is not in the report waits. Only one for its purchase leaves the report complete.
- Where nobody had approved a structure yet, the share stated next is used and the report is incomplete. The policy of the last day governs the whole report.
- Of a record that goes over to another company the trail keeps only which fields changed. What was on the trail before stays as it is.

## Not built, and not checked
Goodwill, what was paid for a company and profit left in stock are named and never worked out: that takes a person's judgement, which an approved entry carries. Not checked: any page by eye, a group with real books or a real Odoo, the demonstration world as a whole (its section about the group was run alone), `i18n/manifest.test.mjs` (the lead generates its file).

## Tests
Run one class at a time, all passing: the eight of `Feature/Consolidation`; `AuditTrailTest`, `ThresholdPolicyApiTest`, `CompanySelectionTest`, `BudgetApiTest`, `TargetApiTest`, `LegalWriteTrailTest`, `DecisionWaitingTest`, `BooksInTwoAccountsTest`, `DetectorCompanyScopeTest`, `ReadOnlyGuaranteeTest`, `FinancialStatementsTest`, `BooksInTwoCurrenciesTest`; twenty of `Architecture`; three web files, two phone files; one web build and `dart analyze lib test`. The eight, eleven of the twenty and the files of both clients were run again on the joined tree. No whole suite.

## Shared files touched
`AuditLogger`, `CompanyAdminController`, `Reporting/Statements/{AccountMovement,DocumentPostings,LedgerBalances,PartnerBalances}`, `RegistersOfCompanies`, `GenerateOpenApi`, `routes/api.php` (two addresses more), `lang/*/consolidation.php`, `endpoints.js`, `usePaperDrafting.js`, `i18n/{en,ar}.js`, `lib/format.js`, `formats.dart`, `strings.dart`, `docs/UPGRADE.md`, `docs/V4_ISOLATION_MATRIX.md`, `tools/screens/demo/sections/group.php` (the demonstration group has dealings now). Migrations `2027_04_14_090000` to `093000`; the last gives deliveries an index by company and number.
