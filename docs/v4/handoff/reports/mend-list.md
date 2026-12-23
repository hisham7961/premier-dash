# Defects somebody saw: where named, still in the code, who has it

Read on `d2b735f8` and brought up to date at the hand-in. A commit in the last column is on `wt/mend`; a letter is the engineer who had it.
Named in: `b` = briefs/mend.md, reports and left files by the engineer's letters, `g` = found by asking the guards by hand (point 15), `L` = LOOSE_ENDS.md.

## Told somebody something untrue, or showed too much
| # | Defect | Named in | State |
|---|---|---|---|
| 1 | Readings of every Odoo account counted together in the coverage of the past, and the same mistake elsewhere | b1, x1 | settled: u1, `b024fdec`, guard `98120344` |
| 2 | Refusals without Arabic | b2, a1 | settled: `bf6ae510`, `03b69a3b`, `43bd4f85`, guard made wider |
| 3 | The Arabic reason of a missing figure lost, and 42 figures with a reason in English alone | b3, e1 | settled: `c8d30fef` with a guard |
| 4 | Whether a part of a country finds its country's rate, limit and relief | b4, e1, a1 | it does; held by `TaxInPartOfACountryTest`, `LawOfAPlaceTest` and `26ea022b` |
| 5 | Section numbers, permission keys, repository files and counts without a plural in words people read | b5, e1 | settled: `9e4d7683`, `5645227d`, guard `WordsAreForReadersTest` |
| 6 | Notices of scheduled reports had a type nobody could turn off and a class name as the reason | b6, h1 | settled: `14378314` |
| 7, 8 | The tower said cases are not recorded; a page of an entity outside the chosen companies showed another one | b7, b8 | done before I began |
| 9 | Points 9 and 12 of the brief | b | u1 |
| 10 | "Settled earlier" narrowed to one country listed the others too | b13, n2 | settled: `28f5731b` |
| 11 | The tower said that no rule can read the kind of a company | b13, n2 | settled: `d5f421ef` |
| 12 | A request to engage an adviser led nowhere; five files wrote a record's address by hand | q2 | settled: `32623a00` |
| 13 | A form or a taxonomy adopted by whoever wrote it | wave5 | done before |
| 14 | An invented form or taxonomy nobody marks (R33.22) | wave5 | the marking stands and `InventedFormsProveNothingTest` holds it; the row is with `proof` |
| 15 | A hand-in with neither a number nor a receipt, without anybody saying so | wave5 | settled: `35ace3b6` |
| 16 | An adviser asked for pages that are closed to them | j2 | settled: j3 |
| 17 | A company whose tax ledger is off still led to it from the cash statement | i1 | nothing to do: d4 looked, a ledger that is off opens and is read |
| 18, 19 | The check that a login only reads; one missing model over the older protocol | x1 | settled: u1 and `versions` |

## Guards that would have failed in the test round
| # | Defect | Named in | State |
|---|---|---|---|
| 20 | `LegalCodeNeverReachesOdooTest` allowed none of the three datasets asked for | b10 | done before |
| 21 | `FinancialEngineTest` let three folders of the centre add money in SQL | b13, u1 | settled: `9dc2addb`, sharper |
| 22 | Money of invoice lines that would go, totalled outside the engine | b14, t1 | settled: ops, the total is taken in the engine's own folder |
| 23 to 26 | Entries nobody needs, families of words listed nowhere, advisers unseen by the register of parts, a reason on the phone | g, q2 | settled: `0c01c206`, `2a0ff519` |
| 27 | `strings_parity_test.dart` on `signing_pieces.dart` | d1p | settled: d4 |

## Small
| # | Defect | Named in | State |
|---|---|---|---|
| 28, 32, 33 | Doubled classes on the phone; middle dots; a name in the code only | b11, y1, i1 | nothing to do |
| 29, 31 | A menu group beside its pages; days written as codes in sentences | j3, a1 | settled: `1be903fa` |
| 30 | The description of the address of the limits | i1 | settled by somebody |
| 34 | One chooser of people on each client; long pages | wave5 | `pages` |
| 35 | Tests that now and then took an id for the figure they look for; a fixed wait on the phone | e1 | settled: `c41737d8`, `fbefd29f` |
| 36 | Three page tests that failed when last seen | a1 | settled by `197d18b5` |

## Found while mending
| What holds now | Commit |
|---|---|
| A figure over two Odoo accounts says when one was never read; sales, customers, units and stock nobody read are no zero; a first reading that has not ended makes an estimate, for the assistant too (L22) | `36d3b147` `a252b3e0` `76743b4f` |
| A kind of revenue no account was given to is not known | `99b5744e` |
| A ranking's file says how many groups it holds, in the order it names; a cut comparison says so; a figure that is none is no percentage | `346685a1` `034eca4d` |
| An estimated month has its word | `1e978f87` |
| Why an entity has no one currency is said truly; a finding about a budget opens the budgets | `58d42dc6` |
| A decision given on a page of the business is told to whoever gives it there, and no decision to somebody the gate would turn down (L2) | `cd5bde16` |
| A paper or a letter is shown with something only by whoever can open it | `76d11aa4` |
| A stored file goes to a scanner only on a private network, and the settings say so where the address is given | `c4e6b26c` `4c4837a7` |
| Why a report of harm was corrected can be sealed again under a new key | `d7f8207d` |
| An adviser is not offered months of the books no engagement opens | `7d508ea0` |
| A report whose storage cannot be reached says that it failed | `7f4f8966` |
| A refusal to use an approval given for something else names both fingerprints (R3.11, R29.2) | `9c8229d9` |
| A loan that comes back late can be recorded; a second certificate names the one it replaces; a letter's subject can be taken out | `dff55b7f` `127f4e69` `815319e5` |
| Every form marks what its address asks for, in which language, and why a decision need not be registered | `815319e5` `127f4e69` `4c4837a7` |
| A duty recorded by hand is offered by its name (L19) | `af17dc26` |
| What was done, and what is wrong with a field, is said in the reader's language | `43bd4f85` `cf1ab2ed` |
| A step of the data quality page is named by what it reads and measured by its real pace; the comparison page hides nothing itself | `6ba1e407` `7cfc7650` |
| The name of whoever decided stays readable after their account is closed | `a717b19e` |
| A second firing of the officer's turn does nothing twice (R30.14) | `5cd645c3` |
| The class behind the days of a filing's sheet and file is named again; without it neither could be made | `a51a7500` |
| A stored file's row takes only a format this platform writes (L26) | `3640af96` |
| On the phone: two long classes parted (L10), a mark that waits, a refusal said once (L27), the search knows what only Settings leads to (L28), ways back that open the right page | `c2cfca2e` `f1cc1dea` `cfaffc2d` |
| The page of limits has parts of a readable length; one function names a paper by its number (L20) | `48278e2b` `f2560fbd` |
| The walks over every legal page refuse one that breaks and open those with a word in their address (L31) | `1e7f3a96` |
| Lists over several companies are held for the legal form and a register's own choices (L24); two evaluation cases rest on an estimate (L25), two more ask for the draft of a contract | `fca743da` `e8146402` `138b476f` |
| New guards: a class named without its import, a paper named without the check, short figures in whole answers, readings that name no account, figures without Arabic, words not for readers | `b0f41ba7` `76d11aa4` `c41737d8` `98120344` `c8d30fef` `9e4d7683` |
| Lists of the guards know what landed beside them: tables, addresses, words, budgets, retention, the search, scenarios, the words and documents of a credit for tax paid elsewhere | `fe44106f` `3620b88d` `3320bc34` `75e3e232` `a717b19e` `cd5bde16` `61bb1fd5` `19d21762` |
| A dealing whose books were not read has its words on the phone, which printed a key | `19d21762` |
| What a tax was charged on is counted once a document, also where the tax is posted in parts or owed by the buyer, and for the releases 14 to 18, which say it on another line (L32) | `4ef2f888` |
| A policy tried on the past finds what was done for a company without Odoo (L34) | `60727fa6` |
| A fine on a tax of a company's own books stands on the register of those books: the code came with `own`, the test is mine (L21) | `727965ba` |
| A day in the calendar leads nowhere while the part its page belongs to is turned off; the alert about a site's certificate opens the makers (both named by `product`) | `d8f24bbd` |
| What is recorded about a product's classes stands in a part of its own on both clients (L33); one part shows how far something is that is still going | `0730af25` `61bb1fd5` |

## Seen and left, with the reason
| What | Why |
|---|---|
| The analysis engine's totals give nought over a source never read | Written down there as a decision and held by over 300 assertions: it needs a test round. The assistant says it beside the figure. Ask `WhatWasRead` at the totals for the datasets of `FactSource::syncSteps()` |
| The phone's insights and findings of data quality open no page but an account's (L23) | No requirement asks for it, and a link to a section opens nothing there on purpose |
| Work about one company, opened while its holder looks at another (named by `product` as not looked into) | Asked by hand for what a closing waits for and for a finding of the books: both keep their link, and the addresses behind it answer. Nothing to mend |
| `ApprovalGate::withdraw()` asks for the permission, the page of approvals for the company too | The gate is with `fixrec` |
| `PrivilegedAccountTest`, `RedactedCopyPrivilegeTest` and `SecondFactorCodesTest` without a row in the security matrix | The matrix is a document of the lead |
| `tools/screens/fixtures/analytics-dimensions.json` holds 18 of the 40 ways to group a figure | Many widget tests of the phone read it, so a longer list needs a test round. Write it from the answer of `AnalyticsController::dimensions()` and let `ScreenFixtureDriftTest` hold it as it holds the metrics |
| Sales goals and the budget for legal costs have forms, the other budgets the server takes have none (L30); two spinners; remarks of administration in English no client prints | no requirement, or nobody reads them |
