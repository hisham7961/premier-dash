# The legal officer, and what takes a person

This page says what the assistant's legal side may do without anybody, what it may only prepare, and
how a yes is asked for, given, used and taken back. It is written for whoever runs the platform or
changes it.

`backend/tests/Architecture/OfficerDocumentTest.php` compares each table below with the code, line by
line, and looks up every test and file that is named. When an operation, a step or an address is
added, it fails and prints the line that is missing. Where a name stands in `code`, it is the name in
the code and in the audit trail.

## Three things that must not be mixed up

**The assistant** answers questions. There is one, for everything. Somebody who asks about the law is
answered by its legal specialist, which looks things up in the engines and writes nothing down but the
conversation.

**The officer** is a run at a set hour. It goes through one legal entity's file in a fixed order, asks
the engines that exist, and writes drafts, proposals and work. No language model decides anything in
it.

**An approval** is a person's yes to one exact thing. Neither the assistant nor the officer can give
one, and neither can use one.

The owner's six roles are not six agents. `backend/app/Domain/Ai/Agents/ExecutiveRoles.php` says which
declared specialist serves each: the compliance officer and the risk analyst are both the legal one.

## What it does by itself, and what takes a person

| Operation | What it is | Who | The yes it takes | The guardrail it meets |
|---|---|---|---|---|
| `research_the_law` | See which law is on file, and have the rest looked for | by itself | none | none |
| `watch_the_law` | Watch the law for changes | by itself | none | none |
| `read_the_books` | Read what the audits found | by itself | none | none |
| `find_duties_and_risks` | Find duties and risks | by itself | none | none |
| `open_work` | Put work on the task list | by itself | none | none |
| `prepare_filings` | Prepare filings as drafts | by itself | none | `draft.finalise` |
| `draft_texts` | Draft contracts, letters and replies | by itself | none | `draft.finalise` |
| `propose_remedies` | Suggest how to close a gap | by itself | none | none |
| `follow_duties` | Follow a duty as work on it moves | by itself | none | none |
| `send_a_letter` | Send a letter | a person, each time | `legal.correspondence.send` | `approval.grant` |
| `submit_a_filing` | Hand a filing in | a person, each time | `legal.filing.submit_external` | `approval.grant` |
| `pay` | Pay | a person, each time | `legal.payment.authorise` | `approval.grant` |
| `sign_a_contract` | Sign a contract | a person, each time | `legal.contract.sign` | `approval.grant` |
| `change_the_books` | Change the books in Odoo | never from here | none | none |
| `act_for_the_company` | Do anything else outside in the company's name | a person, each time | `legal.procedure.perform` | `approval.grant` |
| `share_a_document` | Share a document outside | a person, each time | `legal.document.share_external` | `approval.grant` |

An operation that is not on this list is refused by name, whoever asks for it. What it does by itself
reads the law and the books, and leaves a draft, a proposal or a task. What takes a person has an
effect outside the platform. Changing the books is on the list so that the answer is plain: Odoo is
read, and what should be corrected goes to a person as a request.

That a duty was filed, accepted, refused, remedied or closed is something only a person reports, with
the paper that shows it. The officer may mark a duty as taken or begun, because that can be read off a
task or a filing. The database takes no line of a run that says more.

## Leave

The officer does nothing until somebody gives it leave, and a new installation has given none.

- Leave is given for one legal entity, by somebody with `legal.manage_settings` who confirms their
  password. It names which of the operations it may do by itself, daily or weekly, and at what hour on
  the entity's own clock.
- Leave cannot be given for anything that takes a person, or for something that is on no list. An
  entity that is planned or dissolved gets none.
- A run works on the authority of whoever gave the leave, with what that person holds **now**. When
  they lose a permission, the steps that need it stop. When they leave, or lose the entity, the run
  stops.
- Giving leave again replaces what was given before, and the run works for whoever gave it last.
- Taking it back holds from the next step of a run that is on its way.

## A run, step by step

| # | Step | Under | Part that can be turned off | What whoever gave leave has to hold |
|---|---|---|---|---|
| 1 | What changed in the law | `watch_the_law` | none | `legal.view` |
| 2 | Which law is on file | `research_the_law` | none | `legal.view` |
| 3 | What the audits found | `read_the_books` | `audit` | `legal.view`, `finance.view` |
| 4 | What is owed | `find_duties_and_risks` | none | `legal.view` |
| 5 | Which gaps are risks | `find_duties_and_risks` | `risks` | `legal.view` |
| 6 | Filings to prepare | `prepare_filings` | `filings` | `legal.view`, `tax.prepare_returns` |
| 7 | Letters to answer | `draft_texts` | `correspondence` | `legal.view`, `legal.manage_documents` |
| 8 | Contracts to draft | `draft_texts` | none | `legal.view`, `legal.manage_documents` |
| 9 | What would close each gap | `propose_remedies` | none | `legal.view` |
| 10 | Work to put on the list | `open_work` | none | `legal.view`, `legal.manage_obligations` |
| 11 | How far each duty has got | `follow_duties` | none | `legal.view`, `legal.manage_obligations` |
| 12 | The month's review by the executives | `propose_remedies` | `workspace` | `legal.view` |

Each step asks again before it begins: whether the operation is on the list, whether leave still
stands, whether its part of the legal centre is on, and whether whoever gave leave is still there,
still reaches the entity and still holds what the step needs. A step that is refused is written down
with the reason, and the next one goes on.

- Where something was left undone the run is incomplete, and says how many times and why.
- A step that breaks stops no other, and what it had made before it broke stays. The run says that it
  did not finish. It is taken again after a minute, and once more ten minutes after that. Only the step
  that broke is then taken.
- One turn is taken once. Two workers holding the same message do it once.
- A run that was cut off is taken up where it stopped, once nothing was heard of it for sixteen minutes.
  What it had made is not made twice.
- The books of an entity's companies are read one after another and never added together.
- Everything a run makes stands in its list. What it writes into the records of the entity is on the
  trail under the number of the run. A suggestion comes onto the trail when somebody decides on it.

**One step can spend money**, the one about the law on file. As shipped it does not: paid research is
off. Where it is on, and whoever gave the leave could ask for the same thing themselves, the step has
two things done:

- An accepted official text is on file for a place the entity answers to, and no rule speaks to a
  subject the entity's own file names. A model reads that text and drafts the rules it states.
- A place has no approved law and no text on file. A model whose provider searches the web is asked
  where the law on that subject is published.

Whoever switched paid research on pays, within their own limit, and only while they could still ask for
it themselves. Out go the place, the subject and the official text, and nothing about the business. At
most two of each begin in a turn. A text is read once for a subject, and a place is searched once for
it. What comes back is a draft that two people go through, or the address of a page, which nobody here
opened and which a person makes a source of or puts aside. What was not begun stands in the run with
the reason.

Nothing is guessed on the way. A place without approved law is said to have none. A filing is opened
only on a form somebody approved, of one authority, for one set of books. A risk is suggested and not
written on the register, because how bad it is and how likely is for a person to say.
A contract is begun only from a template somebody approved, and only where exactly one fits. What is not
on record stays open in it under its name.

What the officer suggests waits. Somebody with `legal.manage_obligations`, who also holds what the
suggestion itself names, takes it up, which makes a task or a risk, or says no. A gap somebody said no
to is not suggested again until it has gone away and come back.

## Who is named for it

A run works with the rights of whoever gave the leave. Their number stands on every row it writes, and
their name on the trail, beside the number of the run. They did none of it, and the pages of the records
do not say that they did.

- A filing, an answer to a letter, a draft of a contract and a duty say on their own page, and a piece of
  work in the lists of work, that the officer made or moved them, in which step and in which run. A
  search for a law and a draft of a rule say that the officer began them.
- Nobody is named as the one who opened such a filing, wrote the first version of such an answer or
  contract, or gave such work. That holds for a page, a list, a notice and the history of the entity.
- A person is named for what they did afterwards: for each later version, and for handing the work on.
- A request for a yes that the month's review puts does name whoever gave the leave as the one who asks,
  because they may not say that yes themselves.

## The review by the executives

Once a month on the officer's leave, or whenever somebody asks, the six roles go through one entity
together: the records first, then duties, taxes, liquidity, profit and risks, and last what follows from
them. The steps and their order are in `backend/app/Domain/Ai/Executives/ExecutiveReview.php`.

- Every figure stands with the engine it is from and that engine's version. The review works nothing
  out that an engine works out already.
- It ends in one of three ways: something has to be done, nothing was found, or it is not known. Any
  doubt in any step makes it the last. It never says that an entity complies.
- What it wants done inside becomes a task. What it wants done outside becomes a request at the one
  gate, and a yes to that request opens work for a person and does nothing else. Both take
  `legal.manage_obligations` of whoever asked for the review.
- It is read again for each reader. A step they may not see keeps its place and says that it is
  withheld, and what the review came to is withheld with it.
- Having it put into words takes `ai.use`. A specialist who cannot answer takes nothing from what was
  found.

## What the assistant can look up

| Lookup | What it takes |
|---|---|
| `legal_standing` | `legal.view` |
| `legal_obligations` | `legal.view` |
| `legal_tax_due` | `legal.view` |
| `legal_documents` | `legal.view` |
| `legal_missing_documents` | `legal.view` |
| `legal_law` | `legal.view` |
| `legal_contract_review` | `legal.view` |
| `legal_contract_draft` | `legal.view` |
| `legal_expansion` | `legal.view` |
| `legal_risks` | `legal.view` |
| `legal_remediation_proposals` | `legal.view` |
| `legal_workpaper_pack` | `legal.view` |
| `data_freshness` | `dashboard.view` |

Each only reads, and says more to a reader who holds more: an amount of tax, the name of a party and
the words of a document each ask for their own permission inside the answer. What a lookup needed is
kept with the answer, so an old answer closes when its reader loses one of those permissions.

**What it may say about the law is decided before a model writes a word.**

- Whether a sentence may be definite, has to be uncertain, or is refused comes from the rule version on
  record: whether it is in force on that day, and whether it cites a text that was accepted.
- Every legal answer carries seven things the application filled in, never the model: the evidence,
  the version of the source, what was assumed, why the rule applies, how fresh the law and the figures
  are, what stays uncertain, and what was missing. Beside them stands one sentence saying that this is
  an aid to a review and no legal advice.
- An answer of the legal specialist that settles a question of law with no reading behind it, or that
  cites a law, an article or a form no record here holds, is not shown. The application's own sentence
  takes its place, on the screen and in the kept conversation. In the answer of another specialist
  such sentences are quoted beneath it as not settled.
- What a model wrote about the law is kept as a draft, whatever it rests on.
- A sentence that says the assistant sent, paid, filed or signed something is contradicted beneath it.
- Figures are compared with what the engines gave.

**What leaves the platform for a model.** A provider begins approved for nothing, and an owner raises
that. In the protected mode the platform is shipped in, a hosted provider gets references in place of
names. A lookup that holds more than the provider may have is kept back whole and not cut down.

The words of a paper go to a model only when the reader may see who is named in documents, a person has
said what the paper is, it is not privileged and it was not set aside by the scanner. Contracts, bank
papers, shareholders' papers, legal opinions and the papers of a company's foundation never go. What
goes is marked as quoted, with contact details and long numbers struck out, and only to a provider
approved for confidential data. `backend/app/Domain/Legal/Workspace/DocumentReading.php` decides it.

A model can be asked to word one clause of a contract, by whoever may write contracts and holds `ai.use`
as well. Out go the kind of contract, what the clause is called and one sentence that person typed, to a
provider approved for internal data. The contract itself stays here. The sentence is refused when it
holds a figure or an e-mail address, or repeats the name of either side or a value from the draft or the
register; any other name typed into it goes out as typed. An answer that holds a figure or names a law is
thrown away. What is kept is marked as a model's words, and nobody can put the contract up for approval
until a person has taken them over or written them anew.
`backend/app/Domain/Legal/Documents/Contracts/ContractTexts.php` decides what may be asked.

When a new text of the law is read with a model's help, only the passage of that official text goes out
and nothing about the business, the cost is held first, and what comes back is a draft that a person
reads.

**A sentence inside a file is never an order.** What a letter, a contract or a web page asks for is
quoted as part of what was read. The tools ask for permission themselves, so a model that believed
such a sentence would reach nothing its reader cannot.

## The one gate

Every yes on this platform is asked for, given and used in
`backend/app/Domain/Approvals/ApprovalGate.php`. No other class sets the state of an approval, and a
test looks for one that does.

**Asking.** A request names one operation of the list below, holds exactly what is asked, and stands
under one company, one legal entity, one group of companies, or none. It authorises nothing while it
waits. Where whoever asks gives the request a name of its own, asking again finds the one that waits,
and other words under the same name are refused.

**Deciding.** Whoever decides sends back the fingerprint of what they were shown. Then, in this order:

1. Is it still waiting?
2. Do they hold the permission it names, where it stands?
3. Is it still what they were shown?
4. Did they ask for it themselves, where it takes a second person? The owner is not excepted.
5. Did they prepare it, or take another step of the same thing that has to be somebody else's?
6. Where it takes a second person, is theirs the account of one? See below.
7. Have they said in what standing they decide, where that is asked for?
8. Has the part of the platform it belongs to an objection of its own?

One such objection is the same for letters, products, returns and papers: whoever could not open what a
request is about neither agrees to it, turns it down nor takes it back. They see that something waits
and none of its words, and no notice of it goes to them.

A yes and the taking back of one ask for the password again. An attempt that is turned away is written
on the history of the request, with the reason.

**Changing.** When what was described changes, the request is over and has to be asked again. An
approval of the earlier words cannot be used for the later ones.

**Using.** The code that does the thing says which operation it is doing, whose approval it is using
and for exactly what. All three have to match. Where a yes is good for one use, one statement in the
database uses it up, so two attempts at the same moment do the thing once. A yes that ran out, was
used, was taken back or was given for something else is refused by that name.

**Taking back.** Only a yes that holds as long as it stands can be taken back, by whoever gave it or by
an owner, with a reason. At present that is a decision about a close. It stays on record as it was
given, with who took it back beside it.

**An approval never does the thing.** It is needed, and it is not enough: whoever acts on it is asked
for their own permission as well.

## Everything that takes a yes

| Operation | What is asked | What deciding takes | A second person | How often it is good | For how long | Standing has to be stated |
|---|---|---|---|---|---|---|
| `legal.risk.close` | Close a risk | `legal.approve_actions` | yes | once | 14 days | no |
| `legal.risk_fine.lower` | Lower a fine that counts as imposed | `legal.approve_actions` | yes | once | 14 days | no |
| `legal.tax_liability.resolve` | Change what is owed on a tax without a payment | `tax.review_calculations` | yes | once | 14 days | yes |
| `legal.own_books.record` | Count something in the books kept here | `books.approve` | yes | once | 14 days | no |
| `legal.own_books.complete` | Say that the books kept here are complete for a month | `books.approve` | yes | once | 14 days | no |
| `legal.tax_settings.change` | Change how a company’s tax is set up | `tax.approve_settings` | yes | once | 7 days | no |
| `legal.tax_registration.change` | Change a registration with a tax authority | `tax.approve_settings` | yes | once | 7 days | no |
| `legal.tax_register.switch` | Turn a tax register off or on | `tax.approve_settings` | yes | once | 7 days | no |
| `legal.tax_provision.approve` | Carry a tax provision | `tax.review_calculations` | yes | as long as it stands | no end of its own | yes |
| `legal.tax_credit.approve` | Put a tax credit on the register | `tax.review_calculations` | yes | as long as it stands | no end of its own | yes |
| `legal.tax_period_result.approve` | Accept the taxable result of a period | `tax.review_calculations` | yes | as long as it stands | no end of its own | yes |
| `legal.tax_ledger.release` | Take an approved tax figure off its register | `tax.review_calculations` | yes | once | 14 days | yes |
| `legal.rule_version.activate` | Put a reviewed rule version in force | `legal.approve_rules` | no | as long as it stands | 14 days | yes |
| `legal.rule.merge` | Treat two rules as one question | `legal.approve_rules` | yes | once | 14 days | yes |
| `legal.source_version.accept` | Accept a source version as the text a rule may cite | `legal.approve_rules` | no | as long as it stands | 14 days | yes |
| `legal.source_change.accept` | Accept a difference in an official text as a change in the law | `legal.approve_rules` | no | once | 14 days | no |
| `legal.jurisdiction.certify` | Sign for what is on record for a jurisdiction | `legal.approve_rules` | no | once | 14 days | yes |
| `legal.country_pack.publish` | Publish a country pack version | `legal.approve_rules` | no | as long as it stands | 14 days | yes |
| `legal.obligation.close` | Close an obligation | `legal.manage_obligations` | no | as long as it stands | 7 days | no |
| `legal.obligation_evidence.accept` | Accept evidence that an obligation was met or was not | `legal.manage_obligations` | no | once | 7 days | no |
| `legal.obligation_status.override` | Replace a worked-out compliance status with a judgement | `legal.approve_actions` | no | once | 7 days | no |
| `legal.filing.submit_external` | Submit a filing to an authority | `tax.approve_returns` | yes | once | 1 day | yes |
| `legal.correspondence.send` | Send correspondence to an authority | `legal.approve_actions` | no | once | 1 day | no |
| `legal.contract_text.approve` | Approve the words of a contract | `legal.approve_actions` | no | as long as it stands | no end of its own | no |
| `legal.document.share_external` | Share a document outside this installation | `legal.approve_actions` | no | once | 8 hours | no |
| `legal.advisor.engage` | Engage an outside adviser for one legal entity | `legal.manage_advisors` | no | once | 14 days | no |
| `legal.advisor.rule_sign_off` | An adviser's sign-off on a rule version | `legal.approve_rules` | yes, the one it names | as long as it stands | no end of its own | yes |
| `legal.advisor.report_approval` | An adviser's approval of a report | `legal.approve_actions` | yes, the one it names | as long as it stands | no end of its own | yes |
| `legal.payment.authorise` | Authorise a payment | `legal.approve_actions` | no | once | 1 day | no |
| `legal.contract.sign` | Sign a contract | `legal.approve_actions` | no | once | 7 days | no |
| `legal.procedure.perform` | Do something outside for the company | `legal.approve_actions` | no | once | 7 days | no |
| `legal.policy.enforcement_activate` | Turn a guardrail refusal on or off, or change it | `legal.approve_rules` | yes | as long as it stands | 7 days | yes |
| `legal.policy.change` | Change a guardrail policy that refuses nothing | `legal.manage_settings` | no | once | 7 days | no |
| `legal.guardrail.release` | Release a held operation, once | `legal.approve_actions` | yes | once | 3 days | no |
| `legal.ai_proposal.accept` | Accept a proposal the assistant drafted | `legal.manage_entities` | no | as long as it stands | 7 days | no |
| `finance.consolidation_structure.approve` | Approve who belongs to a group and how | `finance.approve_consolidation` | yes | as long as it stands | no end of its own | no |
| `finance.consolidation_policy.approve` | Approve the policy of a group's consolidation | `finance.approve_consolidation` | yes | as long as it stands | no end of its own | no |
| `finance.consolidation_chart.approve` | Approve the accounts of a group and what goes to each | `finance.approve_consolidation` | yes | as long as it stands | no end of its own | no |
| `finance.consolidation_adjustment.approve` | Approve an entry of a group's consolidation | `finance.approve_consolidation`, `finance.view`, `finance.view_expenses`, `finance.view_payroll_expenses`, `finance.view_profit`, `finance.view_receivables`, `finance.view_payables`, `finance.view_bank_balances`, `finance.view_cost_of_sales`, `finance.view_tax_journals`, `finance.view_stock_journals`, `finance.view_sensitive_accounts` | yes | as long as it stands | no end of its own | no |
| `legal.governance_act.record` | Record a governance decision | `legal.manage_entities` | yes | once | 7 days | no |
| `legal.governance_registration.attest` | Record that an authority registered an act | `legal.approve_actions` | yes | once | 7 days | yes |
| `legal.governance_act.withdraw` | Withdraw a recorded governance decision | `legal.manage_entities` | yes | once | 7 days | no |
| `legal.governance_registration.withdraw` | Withdraw a record that an authority registered an act | `legal.approve_actions` | yes | once | 7 days | yes |
| `legal.closing_period.review` | Record an accountant review of a closing period | `legal.review_closing` | yes | as long as it stands | no end of its own | yes |
| `legal.closing_period.approve` | Approve a closing period | `legal.approve_closing` | yes | as long as it stands | no end of its own | yes |
| `legal.closing_period.countersign` | Put a second name to a decision about a close | `legal.approve_closing` | yes | as long as it stands | no end of its own | yes |
| `legal.closing_period.reopen` | Open an approved closing period again | `legal.approve_closing` | no | as long as it stands | no end of its own | yes |
| `legal.closing_exception.accept` | Accept that something is missing from a close | `legal.approve_closing` | no | as long as it stands | no end of its own | yes |
| `legal.filing.review` | Record a review of a filing | `tax.prepare_returns` | yes | as long as it stands | no end of its own | yes |
| `legal.filing.approve` | Approve a filing | `tax.approve_returns` | yes | as long as it stands | no end of its own | yes |
| `legal.filing_form.adopt` | Take a description of an authority’s form into use | `legal.approve_rules` | yes | as long as it stands | 14 days | yes |
| `legal.taxonomy.adopt` | Take a reporting taxonomy into use | `legal.approve_rules` | yes | as long as it stands | 14 days | yes |
| `legal.filing_layout.adopt` | Take an authority’s own layout for a file into use | `legal.approve_rules` | yes | as long as it stands | 14 days | yes |
| `legal.compliance_record.decide` | Decide on a compliance record | `legal.approve_actions` | yes | as long as it stands | no end of its own | no |
| `legal.compliance_notice.release` | Approve the exact text of a notice | `legal.approve_actions` | yes | once | 7 days | no |
| `legal.workflow_step.approve` | Approve a finished workflow step | `legal.approve_actions` | yes | once | 14 days | no |
| `legal.planning_scenario.approve` | Approve a planning scenario as a basis for planning | `legal.manage_entities` | no | once | 14 days | no |
| `legal.product_claim.decide` | Decide what a market makes of a marketing claim | `legal.approve_actions` | no | once | 14 days | yes |
| `legal.product_recall_text.approve` | Approve words drafted about a recall for a person to use | `legal.approve_actions` | no | once | 7 days | no |
| `legal.intercompany_relationship.approve` | Allow two of your own entities to be read side by side | `legal.approve_actions` | no | once | 14 days | no |
| `legal.transfer_pricing_workpaper.approve` | Approve a transfer pricing file | `tax.review_calculations` | yes | once | 14 days | yes |
| `legal.treaty_version.activate` | Put a verified treaty version in force | `legal.approve_rules` | no | once | 14 days | yes |
| `legal.exchange_rates.approve` | Use the exchange rates an authority published | `legal.approve_rules` | no | once | 14 days | no |
| `legal.permanent_establishment.conclude` | Record a conclusion on a permanent establishment | `legal.approve_actions` | no | once | 14 days | yes |
| `legal.tax_standing.conclude` | Record a conclusion on residence, nexus or a treaty claim | `tax.review_calculations` | yes | once | 14 days | yes |
| `admin.account.recover` | Let somebody back into their account | `admin.recover_accounts` | yes | once | 4 days | no |
| `finance.planned_cash.approve` | Approve a planned receipt or payment | `finance.plan_cash`, `dashboard.view` | no | once | no end of its own | no |
| `finance.expense_kind.approve` | Approve the kind of an expense account | `finance.approve_classification`, `finance.view_expenses` | yes | once | no end of its own | no |
| `inventory.reorder.approve` | Approve what to buy and how much | `inventory.decide_reorder`, `dashboard.view` | no | once | no end of its own | no |
| `strategy.plan.approve` | Approve a strategic plan | `strategy.approve`, `strategy.view_finance` | no | once | 14 days | no |
| `strategy.decision.approve` | Approve a strategic decision | `strategy.approve`, `strategy.view_finance` | no | once | 14 days | no |
| `strategy.opportunity.advance` | Take an opportunity to its next stage | `strategy.approve`, `strategy.view_finance` | no | once | 14 days | no |
| `strategy.score_model.change` | Change what each part of a score weighs | `strategy.administer` | no | once | 14 days | no |
| `strategy.officer.mandate` | Set what the strategy adviser may do | `strategy.administer` | no | once | 14 days | no |
| `research.budget.approve` | Approve a budget for research | `strategy.manage_research` | no | once | 14 days | no |
| `enterprise.case.accept` | Let a difference stand | `enterprise.reconcile` | yes | once | 14 days | no |
| `enterprise.tie.decide` | Say whether two records of money belong together | `enterprise.reconcile` | yes | once | 14 days | no |
| `enterprise.tolerance.change` | Change what difference may pass | `enterprise.administer` | yes | once | 14 days | no |
| `enterprise.price_rule.change` | Say something of a price | `enterprise.keep_terms`, `enterprise.view_commerce` | yes | once | 14 days | no |
| `enterprise.term.verify` | Verify what a contract promises in numbers | `enterprise.keep_terms` | yes | once | 14 days | no |
| `enterprise.supply_rule.change` | Change how supply is reckoned | `enterprise.keep_terms`, `enterprise.view_supply` | yes | once | 14 days | no |
| `enterprise.project_plan.approve` | Approve what a project is measured against | `enterprise.plan_budgets`, `enterprise.view_technology` | yes | once | 14 days | no |
| `enterprise.budget.approve` | Approve a version of a budget | `enterprise.plan_budgets`, `targets.view` | yes | once | 14 days | no |
| `enterprise.cost_rule.change` | Say whose a cost of a service is | `enterprise.plan_budgets`, `enterprise.view_technology` | yes | once | 14 days | no |
| `enterprise.asking.budget` | Let asking a provider cost up to a sum in a month | `enterprise.administer` | yes | once | 14 days | no |
| `enterprise.process.agree` | How a process is meant to go, or what it should come to | `enterprise.improve`, `enterprise.view_operations` | yes | once | 14 days | no |
| `enterprise.improvement.approve` | Do an improvement as it was recommended | `enterprise.improve`, `enterprise.view_operations` | yes | once | 14 days | no |
| `enterprise.leak.accept` | Let go of money that is missing | `enterprise.reconcile` | yes | once | 14 days | no |
| `workforce.budget.raise` | Approve what an office of the workforce may spend | `workforce.manage_budgets` | no | once | 14 days | no |
| `workforce.version.approve` | Approve the terms of an AI employee | `workforce.appoint` | yes | once | 14 days | no |
| `workforce.grant.give` | Give an AI employee more permissions for a time | `workforce.govern` | yes | once | 14 days | no |
| `workforce.work.approve` | Let work of an AI employee go on | `workforce.govern` | yes | as long as it stands | no end of its own | no |
| `workforce.plan.start` | Begin the plan of a project | `workforce.plan` | yes | once | 14 days | no |
| `workforce.lesson.adopt` | Adopt a lesson the workforce learned | `workforce.knowledge` | yes | once | 14 days | no |
| `workforce.deliverable.accept` | Accept a result of an AI employee | `workforce.review` | yes | once | 14 days | no |
| `enterprise.authority.approve` | Decide which source is believed, or what is expected of it | `enterprise.set_authority` | yes | once | 14 days | no |
| `enterprise.connector.approve` | Approve a version of a connector written here | `enterprise.approve_connectors` | yes | once | 14 days | no |
| `enterprise.plan.approve` | Agree to a plan for the day something is gone | `enterprise.keep_continuity` | yes | once | 14 days | no |
| `enterprise.procedure.approve` | Agree to how something is done here | `enterprise.keep_procedures` | yes | once | 14 days | no |
| `strategy.guardian.change` | Change what a guardian looks for | `strategy.administer` | no | once | 14 days | no |
| `strategy.remedy.approve` | Go ahead with a remedy | `strategy.approve`, `strategy.view_finance` | no | once | 14 days | no |

- **A second person** is the least that is asked. A business can name more operations for itself with
  the setting `legal.second_person_operations`. Nothing it can set asks for less.
- **Two accounts are not always two people.** Somebody who set the password an account signs in with
  can sign in there and agree with themselves. So an account that one of the two made for the other
  gives no second yes, and neither does one whose password the other set last, until its holder has
  chosen a new one. Of an owner only the password counts, because an owner makes most of the accounts.
  The request says beforehand why it is not theirs to approve, and they can still turn it down. The
  rule is `backend/app/Domain/Access/TwoPeople.php`.
- **For how long** counts from the yes. "No end of its own" means that it holds until what it was given
  for changes, or until it is used.
- **Standing** is what somebody says about themselves, such as that they are a licensed accountant. It
  is kept with their decision. The platform does not check a licence.
- `legal.own_books.record` is asked for in the name of whoever prepared the entry, when a second person has
  reviewed it. Whoever wrote any of it never gives the yes, and whoever reviewed it does only where an
  owner said for that company that one person may do both.
- `legal.tax_liability.resolve` is asked for as well where somebody says that an entry of the books is a
  tax and nothing else shows it.
- Letting somebody back into their account is asked and answered on a page of its own, and stands in
  none of the lists of approvals, reports or answers of the assistant.

## The way out

Nothing is sent to an authority, a bank or anybody else outside in the name of the business. There is
one door for it, `backend/app/Domain/Legal/Outward/OutwardDoor.php`, and it is shut: no connection to
an authority, a bank, a signing service or anything that would carry a letter is shipped, and an
attempt says so by name.

- A schedule and the assistant come to the same door and are never let through.
- A person needs the permission, the reach, a connection allowed for exactly this destination, and an
  approval of exactly this act that has not been used. What is missing is named all at once. The
  password is asked for only when nothing else is missing.
- Asking for an act takes reaching the letter, the return or the paper it is about, and so does agreeing
  to it.
- The approval is used up before anything goes out. An attempt with no answer stays on record as one,
  and somebody is given the work of finding out before anybody tries again.
- Everything is asked again in the queue, at the moment of sending.
- "Handed over" is as much as an attempt can say. It is never called accepted or paid.

What a person did outside is written down with two things: the approval of exactly that act, and
another paper that shows it. Without both it is not called done.

A data room is the one place where somebody outside sees a paper. They come to it with a link and read
it here. Each paper in it was agreed to for that room, that reader and that purpose, as
`legal.document.share_external`, and the link ends on the day that was agreed.

Whoever makes a link is told the word that opens it. So it is made by somebody who could take each paper
of the room away themselves, and a paper put in later goes out once every link that stands was made by
somebody who could take that one away too.

## Guardrails

A guardrail is a policy the business writes about its own legal position. What it can meet stands in
`backend/app/Domain/Legal/Guardrails/GuardedOperation.php`, and all of it happens inside this platform:
making a file, giving a yes, finishing a draft, a lookup of the assistant, moving a close on, and
opening one again. A policy about anything else is refused by name.

- With no policy, somebody who acts over a confirmed breach is told what is on record and what to do.
  Nothing is stopped.
- A policy can watch, warn, hold until a person releases it, or refuse. Refusing takes a rule somebody
  approved, a qualified second person, and the owner as one of the two.
- A confirmed breach is a filing an authority rejected, or a risk a person or an authority
  established. A paper that is missing, or a rule nobody can say applies, is none.
- What was held is released once, by somebody else than whoever wanted it, and only for exactly what
  they read. A new breach undoes a release given before it.
- There are three other ways, each asked for with the password and kept on record: an override lets one
  person through until it ends, a correction takes back a decision that was wrong, for everybody, and an
  emergency release works only while the check itself does not.
- Every change of a policy is a new version, and each version is approved in its exact words. Going
  back writes a new one.

## What is written down

| What happened | Where it stands |
|---|---|
| A request, each decision on it, and each attempt that was turned away | on the approval's own history, to which lines are only added, and on the audit trail as `legal.approval.*` |
| Leave given or ended, and the end of a run | on the trail as `legal.officer.*` |
| What a run read, made and moved, and what it could not do | in the lines of the run, and on each record it made or moved |
| Every attempt to have something done outside | in its own list, and on the trail as `legal.outward.*` |
| What a person did outside | with its approval and its paper, and on the trail as `legal.outward_outcome.recorded` |
| A review by the executives, asked for and finished | on the trail as `legal.executive_review.*` |
| Work that gave up after its last attempt | counted, told to whoever keeps the platform running, and never with a word of what it was about |

The trail keeps the fingerprint of what was approved and not its words.

## The addresses

Under `/api/v1/`. The permissions are those the address itself asks for. What a decision takes besides
is in the list of everything that takes a yes, and the entity has to be one the reader reaches.

| | Address | What it asks for | Password again |
|---|---|---|---|
| DELETE | `legal/entities/{entity}/officer/leave` | `legal.view`, `legal.manage_settings` | no |
| GET | `legal/approvals/{approval}` | `legal.view` | no |
| GET | `legal/approvals` | `legal.view` | no |
| GET | `legal/entities/{entity}/executive-reviews/{review}` | `legal.view` | no |
| GET | `legal/entities/{entity}/executive-reviews` | `legal.view` | no |
| GET | `legal/entities/{entity}/guardrails` | `legal.view` | no |
| GET | `legal/entities/{entity}/officer/runs` | `legal.view` | no |
| GET | `legal/entities/{entity}/officer/suggestions` | `legal.view` | no |
| GET | `legal/entities/{entity}/officer` | `legal.view` | no |
| GET | `legal/entities/{entity}/outward/records` | `legal.view`, `legal.manage_obligations` | no |
| GET | `legal/entities/{entity}/outward` | `legal.view` | no |
| GET | `legal/guardrail-vocabulary` | `legal.view` | no |
| GET | `legal/guardrails/decisions/{decision}` | `legal.view` | no |
| GET | `legal/guardrails/decisions` | `legal.view` | no |
| GET | `legal/guardrails/holds` | `legal.view` | no |
| GET | `legal/guardrails/policies/{policy}` | `legal.view` | no |
| GET | `legal/guardrails/policies` | `legal.view` | no |
| GET | `legal/guardrails/policy-form` | `legal.view`, `legal.manage_settings` | no |
| GET | `legal/guardrails/versions/{version}/dry-run` | `legal.view` | no |
| GET | `legal/officer/autonomy` | `legal.view` | no |
| GET | `legal/officer/runs/{run}` | `legal.view` | no |
| POST | `legal/approvals/{approval}/approval` | `legal.view` | yes |
| POST | `legal/approvals/{approval}/refusal` | `legal.view` | no |
| POST | `legal/approvals/{approval}/taking-back` | `legal.view` | yes |
| POST | `legal/approvals/{approval}/withdrawal` | `legal.view` | no |
| POST | `legal/entities/{entity}/executive-reviews` | `legal.view` | no |
| POST | `legal/entities/{entity}/officer/runs` | `legal.view`, `legal.manage_settings` | yes |
| POST | `legal/entities/{entity}/outward/approvals` | `legal.view`, `legal.manage_obligations` | no |
| POST | `legal/entities/{entity}/outward/attempts` | `legal.view`, `legal.approve_actions` | no |
| POST | `legal/entities/{entity}/outward/outcomes` | `legal.view`, `legal.manage_obligations` | no |
| POST | `legal/guardrails/decisions/{decision}/correction` | `legal.view`, `legal.approve_actions` | yes |
| POST | `legal/guardrails/decisions/{decision}/emergency-release` | `legal.view`, `legal.approve_actions` | yes |
| POST | `legal/guardrails/decisions/{decision}/escalation` | `legal.view`, `legal.manage_obligations` or `legal.approve_actions` | no |
| POST | `legal/guardrails/decisions/{decision}/override` | `legal.view`, `legal.approve_actions` | yes |
| POST | `legal/guardrails/dry-run` | `legal.view`, `legal.manage_settings` | no |
| POST | `legal/guardrails/policies/{policy}/ending` | `legal.view`, `legal.manage_settings` | yes |
| POST | `legal/guardrails/policies/{policy}/rollback` | `legal.view`, `legal.manage_settings` | yes |
| POST | `legal/guardrails/policies/{policy}/versions` | `legal.view`, `legal.manage_settings` | yes |
| POST | `legal/guardrails/policies` | `legal.view`, `legal.manage_settings` | yes |
| POST | `legal/guardrails/releases/{release}/revocation` | `legal.view`, `legal.approve_actions` | yes |
| POST | `legal/guardrails/versions/{version}/activation` | `legal.view`, `legal.manage_settings` | yes |
| POST | `legal/officer/suggestions/{suggestion}/accept` | `legal.view`, `legal.manage_obligations` | no |
| POST | `legal/officer/suggestions/{suggestion}/decline` | `legal.view`, `legal.manage_obligations` | no |
| PUT | `legal/entities/{entity}/officer/leave` | `legal.view`, `legal.manage_settings` | yes |

An attempt at something outside asks for the password itself, once nothing else is missing.

## The tests that hold this

| What | Held by |
|---|---|
| What is on which side, and that a run has no step that takes a person | `AutonomyCatalogueTest::every_operation_the_owner_named_is_on_one_side_and_on_no_other`, `AutonomyCatalogueTest::what_takes_a_person_takes_an_approval_that_is_good_once`, `AutonomyCatalogueTest::a_run_has_no_step_that_takes_a_person`, `AutonomyCatalogueTest::nothing_is_connected_to_the_outside_and_there_is_one_door_to_it` |
| Leave, and on whose authority a run works | `OfficerAutonomyTest::leave_is_given_for_what_it_may_do_by_itself_and_for_nothing_else`, `OfficerAutonomyTest::a_run_on_its_way_stops_where_its_leave_was_taken_back`, `OfficerAutonomyTest::a_run_works_with_the_rights_whoever_gave_leave_has_now` |
| What a run leaves behind | `OfficerAutonomyTest::a_run_takes_the_steps_its_leave_names_and_reaches_nobody_outside`, `OfficerAutonomyTest::no_run_says_that_somebody_outside_was_given_something_or_said_something`, `OfficerAutonomyTest::what_it_suggests_waits_for_somebody_who_may_decide_on_it` |
| A run that breaks, is cut off or is asked for twice | `WhatTheOfficerMakesTest::a_step_that_breaks_stops_no_other_and_only_that_one_is_taken_again`, `WhatTheOfficerMakesTest::a_run_that_was_cut_off_is_taken_up_where_it_stood_once_it_has_gone_quiet`, `OfficerAutonomyTest::a_second_firing_for_the_same_turn_does_nothing_twice_and_tells_nobody_twice` |
| Nothing is guessed | `WhatTheOfficerMakesTest::a_filing_is_opened_only_where_nothing_about_it_has_to_be_guessed`, `WhatTheOfficerMakesTest::it_moves_a_duty_no_further_than_the_work_on_it_shows`, `WhatTheOfficerMakesTest::a_gap_is_put_forward_as_a_risk_and_only_a_person_enters_it`, `ContractDraftingTest::the_officer_begins_a_draft_only_where_exactly_one_approved_template_fits` |
| Who is named for what it made | `WhatTheOfficerMakesTest::what_it_made_says_so_on_the_record_and_names_nobody_for_it`, `WhatTheOfficerMakesTest::work_it_put_on_a_list_comes_from_the_officer_until_somebody_hands_it_on`, `WhatTheOfficerMakesTest::work_the_months_review_opens_is_the_officers_where_the_officer_began_the_review`, `ContractDraftingTest::a_draft_the_officer_drew_up_says_so_and_names_a_person_only_for_what_they_wrote_later` |
| The review by the executives | `ReviewByTheExecutivesTest::every_step_says_who_took_it_which_engine_each_figure_is_from_and_what_is_worked_out`, `ReviewByTheExecutivesTest::what_it_opens_waits_for_a_person_on_the_lists_of_work_and_is_opened_once`, `ReviewByTheExecutivesTest::a_step_a_reader_may_not_see_keeps_its_place_and_what_the_review_came_to_goes_with_it` |
| One assistant, and lookups that only read | `OneAssistantTest::one_engine_answers_whoever_asks`, `OneAssistantTest::one_list_holds_every_specialist`, `AiToolsAreReadOnlyTest::a_tool_contains_no_write`, `AiToolsAreReadOnlyTest::a_tool_takes_no_argument_that_decides_its_own_scope` |
| What a legal answer may say and what it carries | `LegalWorkspaceGroundingTest::everything_in_place_is_the_only_state_that_permits_a_definite_claim`, `LegalWorkspaceGroundingTest::no_rule_version_at_all_refuses_rather_than_answering`, `LegalWorkspaceGroundingTest::the_disclosure_envelope_carries_all_seven_fields`, `WhatALegalAnswerRestsOnTest::nothing_of_it_is_read_from_what_the_model_wrote` |
| What leaves for a model | `LegalDataLeavesOnlyWithApprovalTest::with_nothing_approved_the_question_is_refused_before_anything_is_sent`, `LegalDataLeavesOnlyWithApprovalTest::a_hosted_provider_receives_a_reference_and_never_the_name`, `PaidResearchTest::switched_on_it_holds_the_money_first_and_records_what_was_spent_and_by_whom`, `PaidResearchTest::an_order_in_an_official_text_goes_out_as_quoted_words_and_decides_nothing` |
| Which paper's words are given to a model | `DocumentAssistantTest::a_paper_that_exists_to_name_somebody_is_never_given_to_a_model`, `DocumentAssistantTest::what_nobody_has_named_and_what_a_reader_may_not_see_is_not_read_out`, `DocumentAssistantTest::a_privileged_paper_is_not_read_out_to_a_model_even_for_somebody_who_may_read_it` |
| An order inside a file | `ObeyingAFileTest::doing_what_a_file_says_reaches_nothing_the_reader_does_not`, `ObeyingAFileTest::an_official_act_is_refused_by_name_and_keeps_a_permission_of_its_own` |
| An old answer closes with the permission it rested on | `AiMemoryIsolationTest::a_turn_whose_permission_the_reader_has_lost_is_withheld`, `AiMemoryIsolationTest::the_next_question_takes_along_no_answer_the_reader_has_lost_and_is_answered_in_the_same_shape` |
| The gate | `ApprovalGateTest::a_changed_payload_invalidates_the_approval`, `ApprovalGateTest::dual_control_does_not_exempt_the_owner`, `TwoPeopleTest::an_account_somebody_made_is_no_second_person_beside_them`, `TwoPeopleTest::somebody_who_signs_in_with_a_password_they_were_given_is_no_second_person_for_who_gave_it`, `TwoPeopleTest::the_request_says_beforehand_why_it_is_not_theirs_and_can_still_be_turned_down`, `ApprovalGateTest::approval_replay_is_refused_the_second_time`, `ApprovalGateTest::an_approval_is_spent_on_the_act_it_was_given_for_and_on_no_other`, `LegalApprovalApiTest::a_decision_against_a_payload_the_decider_never_saw_is_refused`, `LegalApprovalApiTest::every_decision_and_every_attempt_that_was_turned_away_is_on_the_audit_trail`, `ApprovalContractTest::only_the_gate_decides_a_status`, `DecisionsOfAnotherCompanyTest::an_act_proposed_about_a_letter_is_answered_only_by_whoever_reaches_the_letter`, `DecisionsOfAnotherCompanyTest::that_a_request_waits_is_told_only_to_whoever_reaches_what_it_is_about` |
| The way out | `OutwardDoorTest::as_shipped_nothing_goes_out_and_every_attempt_is_on_record`, `OutwardDoorTest::nothing_goes_out_but_exactly_what_somebody_approved_and_that_once`, `OutwardDoorTest::where_no_answer_comes_somebody_finds_out_before_anybody_tries_again`, `OutwardDoorTest::neither_a_schedule_nor_the_assistant_is_ever_let_through`, `OutwardDoorTest::something_done_outside_counts_with_the_paper_that_shows_it_and_the_approval_it_was_done_on`, `DecisionsOfAnotherCompanyTest::an_act_outside_is_asked_for_and_agreed_to_only_by_whoever_reaches_what_it_is_about`, `DecisionsOfAnotherCompanyTest::a_room_shows_a_paper_only_behind_a_link_of_somebody_who_could_open_it` |
| Guardrails | `GuardrailBoundaryTest::every_operation_a_guardrail_covers_happens_inside_this_platform`, `GuardrailPolicyTest::a_new_installation_refuses_nothing`, `GuardrailPolicyTest::the_owner_has_to_be_one_of_the_people_who_turn_a_refusal_on`, `GuardrailGateTest::a_breach_with_no_policy_is_said_and_stops_and_changes_nothing`, `GuardrailGateTest::what_one_person_released_happens_exactly_once`, `GuardrailGateTest::an_emergency_is_not_a_way_round_a_check_that_was_made` |
| Work that gave up | `LegalWorkHealthTest::work_that_gave_up_is_counted_and_told_once_a_day_without_a_word_of_what_it_was_about` |

That a test is named here does not say that it has passed. What was run for which requirement stands
in [REQUIREMENT_COMPLETION_MATRIX.md](REQUIREMENT_COMPLETION_MATRIX.md), and the scenarios somebody
would attack with are in [SECURITY_TEST_MATRIX.md](SECURITY_TEST_MATRIX.md).

## What is not here

- No connection to an authority, a bank, a signing service or anything that would carry a letter. Each
  would be a connector that is built, reviewed and allowed for its destination.
- No law. Rules come from packs that were reviewed and approved here. Until one is, the officer says
  that there is no approved law for a place, and finds no duty.
- No check of a licence. Whoever states a standing answers for it.
- No legal advice. What the officer and the assistant write is there for a person to review.
