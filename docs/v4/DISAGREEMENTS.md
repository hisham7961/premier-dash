# Where V4 and an earlier decision disagree

One line for each place where a requirement of V4 cannot be met together with something approved before it,
or where two sentences of V4 itself cannot both be met. It names the two, what holds in the code now, and whether
the owner has to rule. "Earlier" is the specification of
[V2.1](../specifications/MASTER_V2_1.md), the one of [V3](../specifications/MASTER_V3.md), or a word of the owner
from before the one it meets. The sections of V4 are numbered as the owner numbered them, which is also how
[REQUIREMENT_COMPLETION_MATRIX.md](REQUIREMENT_COMPLETION_MATRIX.md) has them.

Two rules decide until somebody rules. The later word of the owner goes before the earlier one. Where the
owner has said nothing, the stricter reading holds: less is shown, less is added up, one more person is asked,
nothing is written to Odoo.

Answers the owner gave are in [OWNER_DECISIONS.md](OWNER_DECISIONS.md) and are not asked again.

---

## 1. Settled by the owner

| # | Asked by V4 | Asked or held earlier | What holds now |
|---|---|---|---|
| D1 | §36: figures of several Odoo accounts are added together, with eliminations | V3 §8: no consolidated statements until elimination and consolidation rules are built and verified | Only in the approved consolidation ([CONSOLIDATION.md](CONSOLIDATION.md)). Everywhere else each account stands by itself |
| D2 | §37: a colleague without a phone and without codes gets the account back | The owner's standing rule: a second factor is never bypassed | The second factor is not switched off by anybody. A recovery is opened by an authorized person, checked outside the platform, waits, and ends in a new enrolment. An owner who is alone has no way in through the platform |
| D3 | §38: separate permissions for each act on a tax, company by company | V3 §27: `finance.view_tax` opens everything about taxes | Reading takes the earlier permission and the new one, acting only the new one |
| D4 | §39: a close is approved by several people, and nobody approves their own work, the owner included | V3 §27: the owner holds every permission | The owner counts as one person. A business with one person can prepare a close and cannot sign it, and the page says so |
| D5 | §40: known taxes stay in the statements and the cash forecast after the register of taxes is turned off | The owner's word of 19 December: a company that is not registered shows no tax reports | The reports are hidden only where no tax is on record. The word of 22 December is the later one |
| D6 | §33, §34: each milestone is tested as it is finished | The owner's word of 22 December: build first, test once at the end | A requirement is `implemented` until its test has passed. `docs/IMPLEMENTATION_TRACKER.md` §10 has the results |

## 2. Settled by the stricter reading, the owner need not rule

| # | Asked by V4 | Asked or held earlier | What holds now |
|---|---|---|---|
| D7 | §5, §30: companies that are planned, or whose books are elsewhere, on the existing `companies` | V3 §5, §13: `companies` mirrors Odoo, and each row belongs to a connection | A table of its own, `legal_entities`, tied to a company by a link a person verified. `companies` still holds only what Odoo has |
| D8 | §11, §12: corrections to the books that follow from a check or a closing | V3 §1, §58: Odoo is read and never written | A correction is a text for a person who makes it in Odoo. No approval changes that |
| D9 | §13, §23: returns are filed and letters are sent | The owner: nothing leaves without approval, and no such connection is authorized | An approval of exactly one content, then a connection. None is shipped, so the act is a person's, recorded with its paper |
| D10 | §7, §12, §39: approvals of the legal center | V4 §2: no approval engine of the legal center's own | One gate for all (`ApprovalGate`). What a module adds are the rules of its own acts |
| D11 | §20: a legal and tax simulator | V4 §2 with V3 §36: one engine for scenarios, one for forecasts | The rules are worked out in the center, a scenario is kept and its cash is shown by the engine there was |
| D12 | §27: an assistant for the law | V3 §40: one assistant with one gateway | One answerer. Three more classes write to a model, each for one job and named in `OneAssistantTest`: explaining a change, drafting a rule, checking a model |
| D13 | R27.23: acts on the law ask the legal permissions | §38, decision 3: approving and handing in a return ask the tax permissions | Decision 3 for returns. Putting a rule in force stays with `legal.approve_rules` |
| D14 | §27, §31: the assistant works by itself on level 3 | A permission or an approval is never bypassed for convenience | Unattended work reads, compares, drafts and tells. It approves nothing, sends nothing, puts no rule in force |
| D15 | R28.7, R28.21: a refused door answers 403 | V3 §4, §49: a reader learns nothing of a record that is not theirs | 404, in the same words as something that is not there |
| D16 | R7.12: each act on a rule carries the company | A rule of a country belongs to no company | The act carries the person and no company. Every act on a company's own record carries the company |
| D17 | §3, §35: one entry in the menu for everything legal and tax | Before V4 the tax page stood under administration | The page is `/legal/tax`. The earlier address leads there, with the permissions it had |
| D18 | §35: every function on the phone as on the web | V3 §46: administration of credentials may stay on the web | On the web alone: the credentials of Odoo and of services, roles, and setting up an administrator's own authenticator. The phone says so where it matters |
| D19 | §14: dealings between companies are matched | V3 §4: companies of two accounts are kept apart | A match is offered only to somebody who reaches both companies, and verified by a person |
| D20 | §4, §35: the center shows several companies at once | V3 §7: combining costs a permission of its own | Lists over several companies cost `reports.view_combined`. Figures stay one company at a time |
| D21 | §11: findings about earlier years are worked out | Never represent what is missing as nought or as compliance | A period about which nothing is recorded is said to be that: neither done nor late, and out of the share |

## 3. Waiting for the owner

Each has a way that holds until then. Nothing stands still for it.

| # | The question | The two sides | What holds until then |
|---|---|---|---|
| D22 | Does a sale that falls under a registration abroad leave the estimate of the home country? | R10 asks for an estimate of each registration. A total must count nothing twice | It stands in both, and the page says so. It is a question of tax law, so a qualified person has to answer it |
| D23 | May a model look for laws on the web, at what price and on which hosts? (S6.11) | §8 asks for research. The owner allows no paid call without a budget | Off. A person enters a source, and its host is allowed by hand |
| D24 | What does an adviser engaged for "compliance reports" see? | §28 opens an adviser only the categories named. The word covers many registers | The reports assigned to them by name. An engagement for reports says that they may be assigned, and opens none |
| D25 | Does an expense whose kind Odoo does not say count with the everyday operating expenses? | §12 asks for complete statements. No figure rests on a guess | Decided by the owner: it does not. It stands beside them with its amount until Odoo says its kind, or one person has proposed one and another approved it. Every total it belongs to keeps it |
| D26 | Who may read the accounts of tax and of stock in the journal entries of an invoice? | The journal of an invoice is to be shown whole. V3 §27: each kind of account is opened by a permission, and there is none for these two | They stay closed to everybody, and the list says how many lines are withheld (`LedgerDisclosure`) |
| D27 | May the platform reach an Odoo on a private network, and under which conditions? | Accounts that are hosted by the business itself are supported. The owner asks for an approved security policy first, and there is none | Refused, whoever approved the host (`HostGuard`) |

## 4. Adding one

A line is added here before the code is written. It names both sentences with their place, the way that holds
until then, and whether the owner has to rule. When the owner has ruled, the answer goes into
[OWNER_DECISIONS.md](OWNER_DECISIONS.md) and the line moves to section 1. The number stays.
