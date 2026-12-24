# Who may read and do what

How the server decides whose records a request may touch, and what its reader may do with them. This
document explains the rules. That each one holds is proven by the tests named in
[V4_ISOLATION_MATRIX.md](../V4_ISOLATION_MATRIX.md), one row for each way to reach a record, and what
could still go wrong stands in [V4_THREAT_MODEL.md](../V4_THREAT_MODEL.md). Approvals are in
[AI_CLCO_AND_APPROVALS.md](AI_CLCO_AND_APPROVALS.md), signing in and recovery in
[SECURITY.md](../../SECURITY.md).

Two questions are asked of every request, and one never answers the other:

1. **Whose records?** The scope: companies, legal entities, and for a few records more than that.
2. **What may be done with them?** The permission, for the very company the record is about.

---

## 1. The order in which a request is judged

`bootstrap/app.php` fixes it. Each step stands on the one before.

| Step | Class | What it settles |
|---|---|---|
| 1 | `EnsureAccountActive` | The account may be used at all |
| 2 | `KeepAdvisersToTheirEngagement` | For somebody from outside: which engagement this request is under, and whether it stands |
| 3 | `ResolveCompanyContext` | The companies |
| 4 | `ResolveLegalEntityContext` | The legal entities, worked out from the companies |
| 5 | route binding | Which record the address names. One out of reach is not found |
| 6 | `RecordsStandUnderTheirAddress` | Every record in the address belongs to the one before it |
| 7 | `AuthorityStandsUnderTheAddress` | Whose companies the request is about, so that a permission given for one company answers there |
| 8 | `permission`, `reauth`, `guardrail` on the route | What this reader may do, whether they gave their password lately, what the company's own policy says |

A record out of reach answers 404 with the words of one that never was. A 403 would say that it
exists. The record is looked up before what was sent is read, so 404 comes before 422.

## 2. The scopes

| Scope | On | Shows |
|---|---|---|
| `CompanyScope` | whatever belongs to the books of one company | the companies in view |
| `LegalEntityScope` | whatever belongs to one legal person | the entities in view |
| `ConsolidationScope` | a group and its figures | the group to whoever holds one of its companies, a figure to whoever holds every company added into it |
| `ApprovalScope`, `TaskScope`, `GuardrailScope` | records about the group, a company or an entity | by the kind the row names, each kind through its own scope |
| `LegalScenarioScope`, `ExpansionStudyScope` | a supposition or a study that names entities | only where every entity it names is in reach, whoever wrote or shared it |
| `PrivilegeScope` | papers under a lawyer's privilege | nothing without `legal.view_privileged`: they are absent, not masked |

**Empty is nothing.** A reader with no company or entity gets `1 = 0` and no row. An empty scope never
becomes "no filter".

**No legal record may be without its owner.** `legal_entity_id` is never empty on a legal table, and
there is no way round that (`LegalSchemaScopeTest`, `EveryTableIsIsolatedTest`). A mirrored row may be
without a company, because Odoo shares contacts and products between the companies of one database.
Then it is matched by the Odoo account it was read from, never by "company is empty" alone.

**The one exit is written down.** Reading without a scope is allowed only in the places that
`LegalEntityScopeOptOutTest` and `HttpCompanyScopeTest` name with their reason.

## 3. How somebody comes to a legal entity

| Way | What it opens |
|---|---|
| They hold a company with a **verified** link to the entity (`user_company_access`) | The entity, and of its papers and letters those filed under no company or under a company they hold |
| They were let in by name (`user_legal_entity_access`), with a purpose and a last day | The entity's whole file (`LegalEntityContext::givenWhole()`). Not the books of its companies |
| They are an adviser with an engagement for it | What was assigned to them under it, see section 6 |
| They are an owner | Everything |

- **A proposed link opens nothing.** Somebody who holds the company has to confirm it.
- **Letting in by name** is for an entity no company leads to: a planned one, one that is not on Odoo,
  or one whose company nobody can choose any more. Nobody gives more than they have, for longer than
  they have it, or to themselves (`LegalEntityAccessDesk`).
- **An entity with several companies.** Holding one of them opens the entity. It does not open what the
  companies come to together: that is read by whoever holds every one
  (`EntityBooks::whyNotReadable()`), and it is answered whole or not at all. A company somebody was not
  given is not named to them (`CompanyContext::nameableCompanyIds()`).
- **The company selector** narrows this. It never adds anything, and an entity no company leads to stays
  in view whatever is selected.
- **Several entities at once** cost `reports.view_combined` and leave a line on the trail (`GroupView`,
  `NamedEntities`).

**A paper named as proof** can be named only by somebody who could open it. One check stands before
every form of the center (`ProofIsOpenToWhoeverNamesIt`). Whoever holds only one company of an entity
learns that a letter of the other is there, with its day and number, and none of its words.

**Work follows what it is about.** A task says in its words what the record behind it says, so one
question stands before every place that prints work and before every person it is given to: may this
person open what it is about (`WorkIsAbout`)?

- Work about a letter somebody does not reach is not listed for them at all (`TaskScope`).
- A review in an area that asks for more than the centre, what a check of the books found, and what an
  adviser was asked stand with their kind, their day and who has them. Their words are withheld, and that
  is said.
- Nobody is offered work they could not open, at the first giving or when it is handed on, and naming them
  is refused with the reason. A notice about such work repeats none of its words.

**Own books.** An entity that is on no Odoo can have entries of its own. They belong
to it alone, and ask for what the same figures of a company on Odoo ask for (`OwnBooksDoor`): the
income of a month `finance.view`, expenses and the net what the profit and loss asks, single entries,
the lines of a file and the checks what the general ledger asks. What is closed names the permission
that opens it. Whoever types, reverses, reads in or accepts entries has to be allowed to read them. Where a company on Odoo is
verified as the entity's, Odoo alone is read.

## 4. Two Odoo accounts

Two databases both number their first invoice 1. So a mirrored row is found by its number **and** by
its account, and every join names both.

- A company given in one account opens nothing in another, and the other is not said to be there.
- One entity may have companies in two accounts. What a record's account is and which account a reader
  may cite are two questions: `LegalEntityContext::connectionIds()` answers the second and is bounded by
  the companies the reader holds.
- Figures of two accounts are never added, except in a consolidation that was asked for, permitted and
  approved: [CONSOLIDATION.md](CONSOLIDATION.md). `BooksOfTwoAccountsAreKeptApartTest` finds whoever
  else tries.

## 5. The permissions

`Permissions::catalogue()` is the list, with the words both clients show. Administration, Roles shows it
to an owner with who holds each. None is repeated here except where a rule rests on it.

**One inside another.** Some permissions refine another and open nothing without it
(`Permissions::parentsOf()`): `legal.view_sensitive_parties`, `legal.view_financial_exposure`,
`legal.view_adverse_events` and `legal.view_privileged` need `legal.view`; the three about closing need
it too; the ones about consolidation need `finance.view_consolidation`, and that needs `finance.view`.

**What `legal.view` alone shows.** The center, with what is protected withheld and said to be withheld:

| Without | A reader sees |
|---|---|
| `legal.view_sensitive_parties` | that a fact about owners, banks or beneficiaries is on record, not what it says nor the note beside it |
| `legal.view_financial_exposure` | that an exposure or a claim is on record, not its amount |
| `legal.view_adverse_events` | a report of harm without the person |
| `legal.view_privileged` | nothing at all of a privileged paper |

**Tax** has permissions of its own, so that somebody can see where a company is registered without
seeing what it owes:

| Permission | For |
|---|---|
| `tax.view_registrations` | registrations and settings |
| `tax.view_exposure` | amounts of tax, wherever they stand: on a page, in a report, in an answer of the assistant |
| `tax.manage_settings`, `tax.approve_settings` | asking for a change of a setting or registration, and deciding on one that changes figures |
| `tax.manage_registrations` | recording a registration |
| `tax.prepare_calculations`, `tax.review_calculations` | a calculation, and the second person's yes to it |
| `tax.prepare_returns`, `tax.approve_returns` | a return, and the second person's yes to it |
| `tax.export` | taking anything about tax out in a file, beside `reports.export` |

`Permissions::figuresNeed()` and `filesNeed()` answer what a figure or a file costs, for every door.

**Given with the role, or for one company.** A role gives a permission for every company its holder
reaches. The three about closing and the ten about tax can also be given to one person for named
companies, with a first and a last day (`Permissions::givenByCompany()`, `CompanyAuthorityDesk`). The
list is closed, because every other permission is asked without naming a company. `CompanyAuthority`
answers for which companies somebody holds one, and `StandingGrant` which grants count today. A legal
entity with two companies needs it for both.

**Given by an owner only.** `Permissions::givenByAnOwnerOnly()` lists the ones that are the second yes
of an act of two people, or that let somebody back into an account. Nobody else gives one, whether with
a role, by name, for a company or with a new account, and whoever holds one does not pass it on. What
somebody has already stays when another change of their account is saved.

**Nobody hands on what they do not have.** `Escalation` holds every other grant to that, and nobody
changes the rights of their own account.

**Shipped roles.** No role for colleagues opens the center: an owner decides who sees it. The roles for
advisers carry `legal.view` alone, and their engagement says what that comes to. Manager and accountant
see and export tax, because they could before tax had permissions of its own.

## 6. Somebody from outside

An adviser's account opens nothing by itself. An **engagement** says what may be assigned, for one legal
entity, from a first to a last day, which it always has (`EngagementInForce`).

- **Areas** say which kinds of record may be assigned, and open none. An **assignment** names the record,
  what it is for, its last day and whether a copy may be taken (`AdviserAssignments`). One scope narrows
  every table a record or anything kept about it is in (`AdviserScope`), in a page, a file, an export and a
  job alike, and is closed where no engagement is held. A page that counts over the whole entity is assigned
  by its own name.
- **Categories** are what may be read on them (accounting, payroll, owners,
  privileged), and taking a copy away is a third thing. A page opened without its category says that
  something is withheld (`Engagement`).
- Somebody engaged by two of the owner's businesses acts under one engagement at a time. What the other
  opened is not open.
- They reach only the addresses that `AdviserDoors` lists, and are told only of what is on the list in
  `Engagement`: what is written to them, and the days of records that were assigned to them.
- When an engagement ends, the open session, a finished file, an open question and a notice on its way
  end with it. The engagement is read again each time, also by a job in the queue.
- No company and no permission can be added to such an account by hand (`OutsideAccounts`).
- An adviser's name counts under a review only once a second colleague has said that the account is in
  the adviser's own hands (`Vouching`).
- A **data room** is opened by a link and by no account. It shows the papers put into it until its last
  day.

## 7. When it takes two people

`ApprovalGate` is the one gate. Which operations need a second person is said by `ApprovalOperation`,
and an owner is not excused from it.

- **Two accounts are not always two people.** Whoever made an account, or last set the password it signs
  in with, could be sitting behind both. `TwoPeople` refuses that yes. For what an owner asked, only the
  password counts.
- **A close** has three parts: preparing, reviewing, approving. Nobody takes two of them in one period,
  the owner neither (`ClosingDuties`). Where the books are kept here, whoever read or accepted figures
  into them for the period is among those who prepared it, and whoever set an amount of a tax on profit is
  among those who prepared its return. A review can be given only to somebody who holds the permission to
  review. The words and the documents of an explanation are part of what is signed. An owner can give the review or the approval of named companies
  to somebody from a first to a last day, with a reason. A year, a reopening and an accepted exception
  take two approvers.
- **Own password asked again** (`reauth`): for whatever changes who may see something, puts a rule or a
  text in force, or has an effect outside.

## 8. Outside a page

| Where | How it stays inside |
|---|---|
| A job, a schedule | Runs for one entity (`runOnly`), for keeping its papers (`runUpkeepOf`) or for named companies (`CompanyContext::runOver`). What its person may do is asked again when it runs |
| A file | Leaves through the export pipeline or `LegalDocumentDelivery`, and is judged where it is asked for, made and handed over |
| The assistant | Its lookups run as the person who asked. A stored answer is judged again each time it is read |
| A notice | Goes to whoever may read what it is about, asked when it is sent |
| The audit trail | Is read under the same rights as the records it is about, and repeats nothing they withhold |
| A consolidated figure | Is read by whoever holds every company in it, with a permission of its own |

## 9. What this does not hold

What is not proven is listed at the end of [V4_ISOLATION_MATRIX.md](../V4_ISOLATION_MATRIX.md), and what
remains possible at each threat in [V4_THREAT_MODEL.md](../V4_THREAT_MODEL.md). Neither is repeated here.

## 10. Adding something

1. A new table: section 10 of [DATA_MODEL_AND_MIGRATION.md](DATA_MODEL_AND_MIGRATION.md).
2. A new address: a row in `LegalEntityIsolationTest::strangersRecords()` for each number in it, and a
   place in `NARROWED_BY` for each number a list is narrowed by.
3. A new permission: `Permissions`, with its words in both languages, and a migration that writes it
   into a database in use and gives it to nobody. If it is somebody's second yes, it joins
   `givenByAnOwnerOnly()`.
4. A new figure: declare its permission with it and ask `figuresNeed()`.
5. Then `scripts/isolation-gate.sh`.
