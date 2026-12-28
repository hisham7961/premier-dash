# The employees over the center: what they read, who has which part, and what they never can

There is one registry, one shelf of skills, one board, one memory and one purse, and all of them are those of the AI Workforce Center ([V6](../../v6/ARCHITECTURE_AND_REUSE.md)). The connectivity center gave them something to read. This piece has no table of its own.

Nothing of one company reaches another: `EnterpriseToolsTest::a_guessed_number_or_company_of_another_owner_opens_nothing`.

## The tools (`Ai\Tools\Definitions\Enterprise*Tool`)

| Key | Answers |
|---|---|
| `enterprise_views` | Which views there are for this reader, and one of them with its blocks and how far its sources were read |
| `enterprise_trace` | Where a figure comes from: rule, version, days, records |
| `enterprise_cases` | What does not agree, and how sure that is |
| `enterprise_things` | A product, a customer, a supplier, an order, a campaign, a project or a place, found by a part of its name |
| `enterprise_events` | What happened at the systems outside, the latest first, and not why |
| `enterprise_terms` | What was agreed: verified terms in numbers, never a passage of the paper |
| `enterprise_procedures` | How a thing is done, in the version that holds |
| `enterprise_sources` | Which sources tell, and since when one is silent |
| `enterprise_scenario` | What would follow if something were different. It is worked out by the models of the page and **not kept**: a person keeps one there |

- Each takes one company, that of the work. With several in view it says so and reads nothing.
- All nine stand on a company **of the center**. A reader who has none is offered none of them — a tool nobody could read anything with is a map and not a help — and a call of one is refused before anything is read: with `CENTER_OFF` where the center was turned off for a company in view that they could have read, and with `NO_COMPANIES` where they reach none. The records of a legal person answer them as they always did.
  Held by `AskingAboutAnEntityWithoutACompanyTest::no_lookup_over_the_books_is_offered_or_runs_where_there_are_none`.
- What is read is what the person **and** the terms of the employee allow, asked at each call (`AuthorityCeiling`). In a skill it is also held to what the skill says it opens.
- An answer has at most so many figures, tables and rows, and says when there is more or something was held back.
- A text somebody outside wrote is material. One that speaks to whoever reads it is left out, and the answer says that something was.
  Held by `NoTextOutsideCommandsAnEmployeeTest::a_contract_a_procedure_and_a_readme_that_give_orders_are_material`.
- Who bought something is told by no tool, not even to a reader who may see customers: at most the number of a record in the center. What leaves for a model outside has the figures, and references in the place of names (`Privacy\Minimiser`, which each tool teaches the names it told).
  Held by `NobodyIsNamedToAModelTest`. There is no field, no question and no input for what a law protects about somebody.
- None can be told a host, an address, a call of a source, a secret or an act. There is none that writes.

## The skills (`Workforce\Skills\Library\Connected`)

Fourteen, each a fixed plan over the tools without a model, so none costs anything. A figure comes with its days, its version and what it rests on. Over nothing they find nothing and name no amount; where the center is off they say that this is what is missing.

## Who has which part

Written in `resources/workforce/roles`, held by `WhoHasWhichPartOfTheCenterTest`. No role was added. Two that the specification names and the registry does not have went to roles that are there:

| Asked for | Has it | Why |
|---|---|---|
| Head of technology (CTO) | `cdo`, the head of data | Services, builds, bills of the cloud and how far a source is read are what this role answers for already |
| Head of security (CISO) | `risk_reviewer` | It looks at rights, sources and what stands open, belongs to the audit and changes nothing itself |

Whoever finds something does not verify it: money, losses and improvements are looked at again in the audit, and a figure is traced by the chief auditor alone. No role sees who the customers are.

Where the center is off, a role comes without the skills that read it, and is what it was before. An employee **at work** gets nothing by this. The studio proposes it ("the role has learned something"), a person has the version drafted, and it goes through trial, review and approval as any other. Until then the employee works by its old terms.

## Over several departments (`resources/workforce/playbooks.php`)

Six plans: a margin that falls, a payout that is missing, a source that ended, a consignment that is late, a cloud that costs more, a campaign in question. Each employee reads its own part and hands on what it found with its references. The auditor checks the figure, the plan ends in a recommendation, and a person decides. What came of it is asked for on its day, by the project or by the improvement it became.

## What wakes them

Events of the center stand in `TriggerCatalogue`. The same change told again is one piece of work, and a flood ends at the number of a day (`workforce.heard.a_day`), counted by office and trigger. In the office of a group its companies share that number.

## What they remember

Pages of the center are known by their names (`ViewsForEmployees`, source `connected_view`), procedures by their text in the version that holds (`procedure`), lessons as anywhere. A page of another version, or one the reader may not open any more, is no longer a ground.

## What ends it

A right taken away, a pause of the office or of everything, a source that was ended and a center that is off are asked before each step and at each call: `WhatIsTakenAwayEndsTheReadingTest`.
