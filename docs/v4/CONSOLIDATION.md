# Books of a group, across Odoo accounts

The one place where the books of several companies kept in several Odoo accounts are brought to one
currency, one list of accounts and one total under rules somebody approved. It is decision 1 in
[OWNER_DECISIONS.md](OWNER_DECISIONS.md). Books, taxes and legal figures of two accounts are added here and
nowhere else.

The pages of sales and finance are another matter. They show one company, unless somebody who may view
companies together chooses several, of one account or of two. Then what each has is added as it stands,
and nothing is taken out. Where companies are chosen both clients say so, and name two that look like one
business kept in two accounts, because it would be counted twice there.

The code of the consolidation is `backend/app/Domain/Consolidation`, the pages are under
`/finance/consolidation` on both clients, and the tables are those that begin with `consolidation_`.

Nothing is written to Odoo, no policy, rate, ownership or match is made up, and what is missing is said
in place of the figure.

---

## 1. Two reports that are never called by one name

| | Combined view | Formal consolidation |
|---|---|---|
| What it is | What each company has, added up, less the dealings somebody verified | The books of the group: each company by its method, with the group's entries and the part of outside owners |
| Needs | The approved policy | The approved policy, structure and accounts of the group, and every company of the report placed in the structure |
| Ownership | Not looked at: every company counts in full | As the approved structure says, day by day |
| Entries of the group | None | Those approved for the days of the report |
| Outside owners | Not stated | Stated on lines of their own |

`Prerequisites` answers what is still missing, before anybody asks for a report and again when one is
worked out. Where something is missing there is a report without figures that names it, so that the
question and its answer are both kept.

Two companies that look like one business kept in two accounts hold up both kinds until a person has
said which of the two counts, or that they are two (`Duplicates`).

## 2. What a person approves first

Each of the four is drafted by one person and approved by another through the shared gate, the owner
included. It has a first day, and an approved version is replaced and not edited.

| Paper | Says |
|---|---|
| Structure | Who belongs to the group from when to when, how it is controlled, how much of it is the group's, and how it is taken in: in full, by share, as one line for the net worth and one for the result, or left out with the reason |
| Policy | The currency of the group, whose rates are used, the rate of each class of account, how different year ends are laid side by side, how the part of outside owners is measured |
| Accounts | The accounts of the group, and where each account of each company goes. A class is read from Odoo's own type and never guessed from a code or a name |
| Entry | A balanced entry in the group's currency, with its reason and what it rests on. It is in no company's books. It is undone by another that turns it round |

## 3. Dealings between the companies

1. **Who a contact is.** A contact in one company's books is another company of the group by what somebody
   settled, by the legal register, or by its tax number and name (`KnownPartners`). One that is not
   certain is on a list and is settled once for the group.
2. **What is one dealing.** The platform proposes two documents that may be one dealing, with the reason.
   A person verifies it, on what was on the screen. A pair whose documents have changed since is looked at
   again (`MatchDesk`).
3. **What is taken out.** Only verified pairs, on both sides, and never more than the two still show
   (`Eliminations`). What does not agree stays on a line of its own.
4. **What is still inside.** Documents without a counterpart, loans, dividends, interest and other amounts
   between two companies are named with their amount until an approved entry takes them out
   (`StillInside`). Until then the report is not called complete.

## 4. Currency

- What is owned and owed is taken at the rate of the last day, what was earned and spent at the average of
  the month or at the rate of its day, as the policy says. What makes up the net worth is taken at the
  day it arose, or the last day where the policy says that. The difference is a line of its own.
- Rates are the ones mirrored from Odoo: each company's own, or those of the one the policy names. A day
  without one leaves the figure out. A rate older than its day says so.
- Nothing is rounded before the line is stated.

## 5. What is kept, and the way back

A report is worked out by a job (`RunConsolidation`) and kept as it came out: each line, each part of a
line with its amount, its rate and its share, the versions that governed it, how complete each company's
books were, and when they were read. From a line one goes to its parts, from a part to the entries in the journal,
and from there to the document.

`Reconciliation` then asks the stored rows and the ledgers again whether the report is what it says it is
made of. One that does not reconcile says so above its figures. A report is never recomputed in place:
"work it out again" makes another.

## 6. Who may see it

| Permission | For |
|---|---|
| `finance.view_consolidation` | the group, and its reports |
| `finance.prepare_consolidation` | drafting, asking for reports, verifying dealings |
| `finance.approve_consolidation` | the second person's yes. Given by an owner only |

- As shipped, only an owner holds them. So a second person has to be given the last one before anything can
  be approved.
- A figure is shown to whoever holds **every** company added into it, because a total less what somebody
  knows is the books of the company they were not given. The group itself is known to whoever holds one.
- The amounts take the permissions of a balance sheet besides, those for tax, stock, cost of sales and the
  owners' accounts among them. The entries behind an amount take `finance.view_journal_details`, and a file
  takes `reports.export` and `finance.export_sensitive_journals`.
- The three open no company, no account and no page beside these.

## 7. Withheld, and why

A figure that is not there has a code from `Reason`, with the company or the day it is about, in both
languages. It is never nought, and a total with such a part has no figure either. A report says of each
company whether its books were read, up to when, which accounts stand nowhere and which rates are missing.

## 8. What it does not work out

- What was paid for a company, goodwill, and a profit that still lies in goods one company sold another.
  The books do not say them. An approved entry of the group can.
- A statement of cash flows or of changes in the net worth of the group, and a comparison with an earlier
  period.
- A dealing that is on no document and names no contact: an entry in Odoo without a contact, or goods
  delivered and not yet invoiced. Every report over several companies says so.
- Whether the policy, the methods or the result satisfy an accounting standard. A person who may say that
  has to.
- It has not been tried on real books. Every group in the tests is invented.

## 9. The tests

`backend/tests/Feature/Consolidation` for the figures, the doors, contacts, pairs, entries, changes over
time and what is stated. In `backend/tests/Architecture`: `ConsolidationNeverReachesOdooTest`, that no
client of Odoo is named here, and `BooksOfTwoAccountsAreKeptApartTest`, that nobody else adds over two
accounts.
