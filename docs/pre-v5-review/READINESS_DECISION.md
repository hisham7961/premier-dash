# Is the ground ready for V5?

**Decision: yes.** V5 begins on commit `d43778c3` of `claude/exciting-turing-klbbly`. Nothing was merged into `main` and nothing was deployed: both wait for the owner's own word.

This page answers section 19 of the owner's directive. It rests on four others beside it: what was found and what holds since (`REVIEW_AND_REMEDIATION.md`), the nine decisions (`OWNER_DECISIONS.md`), how fast it is (`PERFORMANCE_RESULTS.md`), and what only the owner or an outside party can bring (`EXTERNAL_PREREQUISITES.md`).

## What was asked, and where it stands

| Step of section 19 | Stands |
|---|---|
| Baseline | V4's own claims were held against the repository. All true, one figure one higher (`REVIEW_AND_REMEDIATION.md` section 1) |
| One round of discovery | Eight specialists, 73 findings with a probe each. It is closed |
| Findings held against evidence | Two readers who had found none of them: 65 confirmed, 7 narrowed, 1 refuted |
| Corrections | Every confirmed and narrowed finding corrected, each with a test that fails on the code of V4. What was left as it is stands there in section 4, with the reason |
| The nine decisions | Eight built. The ninth, legal research (number 2), stands on the research service of V5 and is built there, as section 19 allows |
| Speed and regression | V4 and this release were asked about the same 8 million records, 129 cases of both. Of the nine answers the owner named, eight are about two to five times as fast, or are written by a worker while the reader goes on. The cash flow gained a tenth; since then a finished statement is kept until something behind it changes, so that only who asks first waits. Each page that is still over its time is named, with why. One page had become slower for no good reason (what to order again); it was corrected and measured again (`PERFORMANCE_RESULTS.md`) |
| Readers after the join | Three, one round, on the joined tree. What they reproduced is corrected (`REVIEW_AND_REMEDIATION.md` section 4) |

## The pipeline

Run [51520188437](https://github.com/hisham7961/premier-dash/actions/runs/51520188437) on `d43778c3`: every job green. 13,378 cases on the server, 2 of them left out as in V4 because the database cannot be asked what they ask; 2,189 on the web; 2,849 on the phone, 1 left out because no older contract exists yet; the analysers, the contract of the interface, the search for secrets, the advisories on what is used, the images and the Android bundle. After that commit only documents changed.

The upgrade was rehearsed from V3 (`d61d8c7`) and from V4 (`fb44e9e6`), forward, back and forward again: every step answered 0, no record of before was lost or changed that was not meant to be, and each older release came back in each of the three ways, on one machine with 68,183 records and in containers of GitHub's (run [51510571649](https://github.com/hisham7961/premier-dash/actions/runs/51510571649)). `docs/UPGRADE.md` section 7 has the figures.

## What had to stay as it was

| | Held by | Changed here |
|---|---|---|
| **P1, invoices and quantities.** `CommercialBasis`; commercial lines apart from journal lines; right repetitions; refunds and returns; down payments out of quantities; units; honest unavailable and estimated states | The tests of V4, unchanged to the letter: `Intelligence/CommercialQuantityTest`, `Intelligence/DownPaymentsOnOrdersTest`, `Intelligence/DoubtfulChangeTest`, `Sync/InvoiceLineRefreshTest`, `Analytics/CustomerProductsTest`, `Reporting/FileOfEstimatesTest`, `Architecture/PhysicalQuantityFilterTest`; and, new, `Intelligence/OneUnitPerProductTest` and `Intelligence/OneInvoiceEverywhereTest`, which follows invoices worked out by hand through every page that speaks of them | Nothing in how an invoice is read. A quantity is now spoken of in one unit wherever two were mixed, with the source's own factors. No quantity is divided or multiplied to make it fit |
| **P2, several Odoo accounts.** JSON-2, JSON-RPC and XML-RPC; discovery and choice by hand of version and protocol; credentials of each account; database by name or none; approval of hosts; guided setup; fields, capabilities, answers 303, preflight; several accounts at once | Every test of V4 under `Odoo/`, unchanged to the letter, among them `ProtocolAdapterTest`, `ProtocolSelectionTest`, `CapabilityLadderTest`, `SecondAccountSynchronisationTest`, `AccountSetupJourneyTest`, `HostApprovalTest`, `NotFoundDiagnosisTest`, `OptionalDatasetsTest`; and four new ones: three for private networks, and `ThreeReleasesAtOnceTest`, in which accounts on three releases and three protocols are read side by side | The address that is judged is the address that is spoken to. A private network can be opened for one account, address by address, and is off |

No release of Odoo is called tested live on the ground of recorded answers: only Odoo 19 was ever read from a real server, and the owner's second account is not called connected: no authorized evidence of it is in this repository.

## Defects that are known and open

None that touches security, the separation of companies, the integrity of data, approvals or a financial figure. Known limits, each written down where a reader meets it:

| Limit | What it means |
|---|---|
| Some pages are over the time they were given | Each is named, with why: `PERFORMANCE_RESULTS.md` section 5 |
| Only Odoo 19 was ever read from a real server, and no Odoo inside a private network was tried | No version is called tested live that was not: `docs/ODOO_INTEGRATION.md`, `docs/PRIVATE_ODOO.md` |
| A way out through a proxy was tried against a stand-in | It is off as delivered: `docs/UPGRADE.md` section 5 |
| Long files are written by a worker | While none runs on the lane `exports` they wait: `docs/UPGRADE.md` section 5 |
| Budgets follow the calendar year | A company with another fiscal year plans in calendar months |
| A limit over the last twelve months is not dated for a business formed within them | The months before it existed count as not known, so no day is given |
| Accounts of stock and of loans that nobody named are of no kind | Their lines open to whoever holds the permission of every kind, and are counted for everybody else: `docs/UPGRADE.md`, "Who may open journal lines" |
| Whoever says what kind an account is sees the names of all accounts, without amounts | Nobody can name what they do not see |
| An act done outside the platform and written down after its approver has left | It needs a new approval |
| What an outside style sheet hides on a public page is read as if it were shown | The words stand beside their source for a person to compare. The research service of V5 comes back to it |
| A paper of a data room that may only be read is not shown on the phone | The page of the room says to open it on the web |

## What stays off until somebody brings what it needs

The list with the reason and the way is `EXTERNAL_PREREQUISITES.md`. None of it stands in the way of V5.
