# What the final report has to tell the owner

Notes for whoever writes `docs/v4/FINAL_OWNER_REPORT_AR.md`. Each line is something the owner has to know, decide or do, and is not visible from the requirement matrix. The report itself is in Arabic and follows
the list in the owner's message of 22 December and §34 of the specification: baseline (V2.1, V3), all sections with their state, navigation, reused services, isolation, countries and rules covered, taxes, evidence, outside
dependencies, advisers and rooms, guardrails, AI evaluation, parity of web and phone, measurements, P1 and P2 with their limits, test results, deployment and rollback, invoice lines, commits, CI, V5 readiness. A line goes when it stops being true.

## What was tried, and what nobody has tried
The whole release was built and started in its containers, and the way from `main` to it and back in each of three ways was gone there with the guide's own commands, on a machine of GitHub's with invented records (`docs/v4/DEPLOYMENT_AND_ROLLBACK.md` §8). Never on the owner's server or data.
No live government service, e-mail or WhatsApp, no reading of a real Odoo of any release, no real model, no real phone and no real law was used. The reading of releases rests on Odoo's published source (14.0 to 20.0, saas-20.1) and on fixtures.
What the eight readers of 23 December did not look at stands in `gaps.json` (`read.*.notLookedAt`).

## Recovery of accounts
- Two other people need `admin.recover_accounts` with `admin.view`, each with an authenticator, before anybody can let the owner back in. An owner who is alone has no way in through the platform; `docs/RUNBOOK.md` §9 has the way by hand.
- A recovery waits 30 minutes, 120 with a second person; a link lives an hour, the set-up twenty minutes, five wrong answers end it; three recoveries for a person in seven days, ten for an administrator in a day. A link tapped on a phone opens in the browser. The second person has 24 hours. A link that takes a new password comes with six digits that are told by voice. A password or sign-in name somebody else gave in the last 14 days takes a second person, unless an owner opens the recovery. A link for a new password given out before the update has to be made again, and the phone app has to be built anew, because the old one cannot send the six digits.

## Who may give what
- An administrator no longer gives back a permission the owner had withheld from somebody by leaving the refusal out of a saved list. The trail (`admin.permissions_changed`) shows what was changed about whom.
- Only an owner gives a permission that approves (nine of them; `reports/fixrec.md` has the list). Whoever holds one from before keeps it: look through them once after the update and take away what should not stay.
- The approval gate takes no second yes from an account the asker made or whose password they set last. A colleague who still uses a password the owner gave them is therefore no second person for what the owner asks: have them change it.
- Whoever is not an owner sets no password of an adviser or of somebody who reaches more than they do.
- Tax: the migration gives `tax.approve_settings` to nobody, so only the owner agrees to a change of tax settings and nobody agrees to one the owner asks for, the first set-up included: give it to a second person; the same for `tax.review_calculations` and `tax.approve_returns` where the owner prepares.
  Reading takes the old permission and the new one, acting only the new one; sending a return takes `legal.approve_actions` too. That there is a registration for some tax and the day it ends is read with `legal.view`; which tax, number and state are not. A grant for one company holds even where the person's own setting takes that permission away. Penalties, transfer pricing files, tax certificates and other papers, and the balances of tax accounts in the ledger keep their old permissions.

- Making a link to a room of papers takes `legal.manage_documents` and `legal.view_sensitive_parties` besides `legal.manage_advisors`. A stock threshold that holds for every company is the owner's alone. Work that names a company or a letter is changed only by whoever holds the company or could open the letter.
- **For the owner to decide:** whoever types the entries of a company outside Odoo now needs the same permissions as everybody to read its reports, and no migration gives them. Give them where the bookkeeper should see the statements. Work that was given out before is not taken from whoever holds it.
- Whoever drafted a contract may approve it where they hold `legal.approve_actions`. That another record stands over the books of a company somebody may not open is told as a number only; the day of its paper stays on the calendar without words.
- A request to approve a form or a taxonomy that was waiting is to be asked for once more.
- A return is approved only by somebody who may see its figures: whoever has `tax.approve_returns` alone needs the permissions its page names (`finance.view_tax`, `tax.view_exposure`, `legal.view_financial_exposure`, as the return asks). Sending it back stays open to them.
- **For the owner to decide:** a dozen pages of before are offered to people whom the server then refuses the main answer (`/sales` without `dashboard.view`, `/payments` without receivables or payables, and so on: the table in `reports/q3-faults.md`). Nothing leaks and the page says why. The menu keeps what it offered before V4 until the owner says otherwise.

## Closing and liabilities
- A year end takes four people (preparer, reviewer, two approvers), a month or a quarter three, the owner counted as one; in a smaller business the page says that nobody is left for a part. The reviewer may be one of the two for a reopening or an exception. What was accepted as missing changes what was reviewed, so the review is given again. An exception that runs out after the signature is reported and does not undo it. Years with one signature from before stand on it.
- `reports_visible` (owner, 19 December) hides tax reports only where no tax is on record, because the decision of 22 December is later. An estimate past its day that nobody said anything about is named, not counted. Two periods that only overlap are both counted, with a warning. The register takes taxes only; any other fine stays with its risk, where a decided one stands in the calendar and the cash forecast and counts once. The cash statement leaves out a tax that has no filing duty on record, on purpose, and the executives' review says so.
- **A balance of tax can be higher after the update:** a payment nobody filed a receipt for is kept and shown and no longer lowers what is owed. The tax ledger names each; add the receipt there. What a return declared stays owed when the authority refuses it.
- One entry of the books can carry several taxes, each with its part. An entry that is not plainly a tax waits for a document or a second person. The cash statement warns where an open entry may be a tax counted beside it; nobody but a person ties the two.
- A close whose explanations have words or documents asks for its review and approval once more after the update. Whoever set an amount of a tax on profit does not approve its return.

## Questions that wait for the owner
`docs/v4/DISAGREEMENTS.md` section 3 has them with the way that holds until then; nothing stands still for one. Whether a sale that falls abroad leaves the estimate at home (a qualified person has to answer it); whether a model may look for laws on the web, at what price and where;
what an adviser engaged for "compliance reports" sees; whether an expense whose kind Odoo does not say (15 and older) counts as an everyday one; who may read the tax and stock accounts in the entries of an invoice; whether an Odoo on a private network may be reached, which needs a security policy of theirs first.

## What a tax comes to
- A tax on profit set in bands is charged part by part, at the rate approved for each. A part without an approved rule leaves no figure, and the page names it.
- **For the owner to decide:** a sale that falls under a registration abroad stands in the home country's estimate as well as in the other country's, and the page says so. Taking it out of the home estimate is a question of tax law and not of the platform.
- Not worked out, each with its reason on the page: what the other side of a payment gets back; the tax at home on a single payment received where the rate is in bands; what a changed credit, limit or penalty costs; an exemption that raises the rate on the rest, or stands beside a division of the same profit; a tax a customer took off only when paying, which is typed on the register.
- "Tax collected" in the ordinary reports adds every line of tax Odoo posted on a sale, the tax customers held back among them. The tax centre keeps the two apart.
- The data quality page compares books, rules and register for four periods of a tax at most.

## Consolidation
- Only the owner holds the three permissions as shipped and nobody approves what they wrote, so a second person needs a grant before anything can be approved. Even the combined view needs an approved policy. A group put away cannot be brought back.
- Loans, dividends, interest and equity between companies are named with their amount until an approved entry of the group takes them out. Goodwill, what was paid for a company and profit left in stock are named and not worked out: that takes a person's judgement, carried by an approved entry.
- An entry in Odoo that names no contact cannot be found as a dealing between companies, and goods delivered and on no invoice yet are said in words without an amount. Every report of several companies says so.
- Contacts are recognised as companies of the group by name, tax number, register or a person's word; the unclear ones are listed with their amount and settled once.
- Whoever tried an earlier state of this release verifies pairs once more and puts waiting entries up again (`docs/UPGRADE.md` §5). Nobody has tried any of it on a real Odoo.

## Odoo accounts
- An account that was being read is carried over with a record of where its permission came from, one allowed only through `ODOO_ALLOWED_HOSTS` too. A first reading holds up only the alerts of its own companies; figures are as old as the oldest account in view and each account in trouble is named; any account can be compared with its own Odoo. The workers need one restart with the upgrade.
- From the moment of deployment every amount is right, but quantities from invoices are withheld or shown as estimates until the lines are read again: `docs/UPGRADE.md` §5 and `DEPLOYMENT_AND_ROLLBACK.md` §6 have the exact steps (`odoo:invoice-lines --all` first, then the reading account by account, look, allow the removal, `odoo:verify-completeness`, and the way back). It was never measured on a real Odoo.
- Lines of a document Odoo removed no longer count in tax figures. `odoo:verify-readonly` fails where a model the platform needs may not be read. `odoo:compare-figures` starts a comparison of one account.
- Only 19.0 over JSON-2 was ever read for real, by the owner's own installation. What the other releases (14.0 to 18.0, 20.0, 20.1) call by another name is taken from Odoo's published source, and what a release does not say is shown as not known. Trying one is the owner's: `docs/v4/DEPLOYMENT_AND_ROLLBACK.md` §5. Subscriptions of Odoo 16 and older stay unread, because their names could not be verified.
- **To confirm:** an expense whose kind Odoo does not say (15 and older) now counts with the everyday operating expenses and is shown as an estimate; before, it was in no figure.
- The lines of tax of the accounts concerned are read again once, by themselves, at the next synchronisation, because what a tax was charged on is now counted once a document.

## Law and rules
- The platform ships no rate, form or taxonomy of any country as approved. A rule goes in force only on a text that was accepted **and** compared with the official one; rules already in force are not switched off. Texts nobody compared are listed and become work (`premier:follow-uncompared-texts --dry-run` counts them).
- Looking for sources on the web sends out only the place, the subject and the language. It needs a model recorded as one that searches the web with its price, paid research allowed and a spending limit; a find is entered as an unreviewed source by a person and its host allowed in `LEGAL_FETCH_ALLOWED_HOSTS`.
- A place marked as not in use brings no new duty to any company from this release on: look through Legal, Countries & places before the first evaluation is relied on.
- A limit in another currency is compared only at the exchange rate its rule names; a rule that says nothing is not compared. The books take no rate more than a month old, so days without a fresh one are said to be unknown. Limits are watched wherever a company has a branch or registration, deals or sells.
- The platform looks back once, at most 24 months (`LEGAL_LOOK_BACK_MONTHS`) or to the day of formation, by the law of then; what nothing is recorded about is said as such, neither done nor late, and is left out of the share.
- R7.12: acts on a public rule carry the person and a null `company_id`.
- Once, in the first night after the upgrade, every company is looked back over. New duties, periods "nothing is recorded" about and duties that are late can appear at once; that is what the law on record says and no fault of the update.
- A fact recorded for one country answers rules of that country only. Duties are worked out again after the upgrade, and one that only a fact of another country had answered is open again.
- No rule about products is shipped either: what a product needs in a market is asked only once a rule for it is approved. The classifications recorded before are carried over.

- A rule or a pack goes in force in the wording and for the days that were approved. Other cases or other texts send a checked version back to be checked.
- The time to register counts from the oldest day a limit was passed and no registration followed. Falling back under a limit ends the duty only where the rule says so.
- A limit says of which days the books on Odoo cannot speak: before the first document, an unconfirmed company, records not read or not read lately. What is known is then "this much or more". A person can say that nothing was sold in the months before the books, and that settles it. A relief or a share of a cost that changed inside a period leaves the tax on its profit without a figure, with the day named.
- **For the owner to decide:** in books kept by hand one accepted entry covers its month, the running month too. Stricter would make every figure of a running month "this much or more".
- A duty of a rule that somebody adds by hand is worked out at once.

## Notices, risks, guardrails
- Whoever is given a duty, a task, a risk or a case is told within the hour. What is still open after its day is asked about again, weekly for a month and then every thirty days.
- Whoever lowered a risk from critical neither asks for its closing nor closes it, and closing takes a second person, the owner included. The day a risk was noticed and its country cannot be changed, on purpose; an adjournment needs its paper.
- Over a confirmed breach the guardrails advise aloud by default and stop nothing. A suspicion, a gap in the file and a model's suggestion are written down and announce nothing. Watching in silence is a policy somebody writes; policies written before keep their word.
- A party somebody confirmed to be on a sanctions list is marked wherever its name stands, told of, and carries a risk until somebody lifts it.

## Companies
- Restoring one company from a backup: whatever could still be used comes back closed (open requests withdrawn, unused agreements expired, links and releases taken back, advisers' engagements ended); signatures stay readable and a closed year keeps them.
- A company without Odoo: entries are typed or brought in by file, a mistake is reversed by a second entry, nothing is deleted; its books are closed as others are, and a return and a payment of tax can be of them.
- Dividends: parts are rounded down to the smallest coin and what is left over goes to those who lost most; a treaty on record is pointed out and never taken off; one person records a payment, never more than its owner still has to come.
- For books kept outside Odoo the tax on sales, the tax withheld and the cash flow statement are not worked out, because an entry does not say what they need; a return takes them typed from its papers. The reports over Odoo's own tax lines and ledger, the simulator's before and after, and a budget for legal costs read Odoo alone.

## Lists over all companies
Several at once cost `reports.view_combined`; without it the list of companies shows only those of the books chosen at the top. Exposure, risk grid, forecast, comparison with the books and payments stay one company at a time, on purpose, and the page says so.

## Advisers
- One engaged for duties but not risks still sees that a confirmed critical risk exists, without its title. Closed to advisers are forms of company, rule drafts, trying a rule, discovery, dealings across borders, transfer pricing, simulations, expansion and custom reports. A signature under a rule or report needs a licence from the country it is about. R28.7 and R28.21 answer 404 on purpose where the rows say 403.
- **To do after the update:** an adviser's signature counts only once a second colleague has said that the account is in the adviser's own hands and how they know. Where one person alone manages advisers, a second needs `legal.manage_advisors`. A new link, address, name or password given by somebody else ends it. Signatures given before stay and say that they are from before.
- **For the owner to decide:** which registers an engagement for "Compliance reports" shows. It shows all of them today, and the form says so.
- Copies that left a room before the update are with whoever took them and are not made anew: `docs/UPGRADE.md` §5 says to look through the logs of open rooms.
- A question put to an adviser ends with the engagement it was asked under, or goes on to the next one that opens the record.

## The assistant
What is kept (answers, files, reviews, exports, links) closes with the access that opened it; a review kept before this stays closed until a new one is asked for. Besides the answerer three named classes write to a model (a change explained, a rule drafted, a model verified). An estimate written as a fact is named in the answer. A real model was never run: it needs an authorisation, a budget and a provider.

## Pages
Every page was opened by a machine in both languages, light and dark, at a desk and on a phone, as the owner, as other readers and as an adviser, also with answers held back, refused and cut off (`reports/q3.md`). The longest pages are much shorter: lists show their first rows and say how many there are, settings and forms unfold. Study, inbox, everybody's work, calendar and review stay a little longer on purpose, because what is late or open is not folded away. Seen in Chromium and in Flutter's own test window, on no other browser and no real phone. The conversation with the assistant was opened by no walk, for want of a model.
On the phone rules are now written, sources compared and packs put up for approval too. Approving stays on the page of approvals, and a version leaves as a file only with `reports.export`.

## Files
With a scanner connected a file opens for nobody until it was scanned, and a person decides about one with a finding; without one every screen says that nothing was scanned. Files the platform makes are sealed on disk (`php artisan premier:seal-files` seals those from before). The scanner is off as shipped and takes 3 to 4 GB of memory more (RUNBOOK §10). Reading scans and photographs is on wherever its programs are, and the image brings them (`TEXT_RECOGNITION=false` turns it off); `php artisan premier:read-scans` reads what was filed before. On invented pages it read 97 to 99 words in 100 and most figures; a wrong figure happens, so everything it reads is a proposal. Arabic figures written ٠ to ٩ are never given, and the file says so. A picture of a law is never taken for its text.
Arabic scans lost whole lines with the engine the image brings, for example the subject of a letter, until 23 December; what it reads now was compared with invented letters line by line. A backup is refused where it could not be read back, and on a machine that has `psql` itself `COMPOSE_FILE` belongs into the nightly line (`DEPLOYMENT.md`).
A PDF read before this release keeps its old words until somebody has it read again; from now on Arabic in it comes out in its order.
**To do after the update** (`docs/UPGRADE.md` §5): run `php artisan premier:reencrypt --check`, which says how many files are still under an older key; make documents for an authority that were not handed in yet once more where they carry a number or name on record; look at approved layouts that fill with noughts. A long file reaches the assistant in all its parts now, and what was cut or could not be opened is named; a paper read before says so only once somebody reads it again.

## Contracts
A contract is drafted only from templates the business wrote and approved. What is not on record stays an open place with a name, and a draft with open places is not approved. A model words a single clause where somebody asks, marked until a person takes it over, and an answer with a figure or a law in it is thrown away. Every page says draft and not signed.

## A budget for legal costs
What was spent stays unknown until accounts of the books are given to "Legal and compliance costs" at `/admin/accounts` (web only). Setting the budget takes `targets.manage`.

## Planned cash, purchases, simulations
Deciding asks for the password again; a plan waits in the list of approvals once entered; a second person only where Legal, Settings asks. "Sells most" is the rank by confirmed orders of 365 days, without amounts, 50 of each list. What the home country charges on a branch abroad, and sales between companies of the group, are not worked out by the simulator, and the page says so.

## Only on the web, on purpose
The benchmark page (it starts paid runs), reading invoice lines again and allowing a removal, setting up filing (forms, layouts, taxonomies, connections with their keys).

## Before this release
The last runs of CI on `main` were red: formatting alone on the server and in one file of the phone. Of two packages with a published advisory one was raised, and the other is guarded by a check of our own (next section).

## From outside, before some of it can be used
**PHP 8.4, later:** one package that reads workbooks has its correction only in a release for PHP 8.4. Until then the platform checks every workbook itself before it is opened (`SECURITY.md` §6). The move to PHP 8.4 is a step of its own and not part of this release.
A professional register to check licences, a mail service for invitations and notices, a qualified person on what is privileged in each country, a qualified reviewer for references of real law, a run of a real model, an authority's own test service, the scanner for files switched on (it is part of the installation, off as shipped).

## Behaves differently after the upgrade
**The bank and cash balance** counts everything posted on those accounts, an opening balance entered in a general journal too; such entries were left out before, though the definition the page shows always said otherwise. The balance and the cash forecast change where there are any. **What was never read** is said to be so in place of a nought: an analysis, a ranking and the cost of a change without an approved rate no longer show 0 where nobody knows. **The assistant** now takes the last turns of a long conversation along and not the first ones; the installation of today has that fault.
Keeping an earlier tax working again makes a second record. Product and brand lists of the sales overview convert or withhold mixed units like their total. Guardrails advise by default instead of only watching. A rule needs a compared text before it goes in force. The settings of the second factor on the web work and new recovery codes ask for it (`reports/fixrec.md`).
