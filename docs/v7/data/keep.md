# What we hang on, and how things are done here

| What | Tables |
|---|---|
| A thing a company hangs on: a service, a supplier, a payer, a role, with how much it matters, the share that goes through it and where that was read or who said it | `enterprise_essentials` |
| What needs what, and what could do the work of what, with how ready that is | `enterprise_dependencies` |
| A plan for the day something is gone, and each version of it with its aims, days, writers and approval | `enterprise_recovery_plans`, `enterprise_recovery_plan_versions` |
| That a plan was tried: what was played, what was found, how it did, what its owner decided | `enterprise_exercises` |
| A procedure, a policy, a rule, a lesson or a guide, and each version of it as a text or as a paper | `enterprise_procedures`, `enterprise_procedure_versions` |

Held by the database: two approved versions of one plan or one procedure never hold on the same day; what waits, was approved or refused has its approval; a share has its basis; what is talked through at a table takes no time; a thing is once by its kind and key.

## What we hang on (`Enterprise\Continuity`)

The center proposes what it sees (`premier:keep-look`, each night): the sources, the payers, carriers and suppliers of the figures of the last 90 days, the services that are watched. A proposal is a question. It counts nowhere until a person says yes, and what was dropped is not asked again. A share from figures is held back from whoever may not see the figure; a share a person said is told as an estimate with the name and the day.

Weak are: nothing could take over; most goes through one; the other way is only named; both ways hang on the same; a chain; a circle. Only what people confirmed is looked at.

Down is only what a watching that still works says is down. Where the watching ended, it is to be looked at and no outage, also where the last it said was down. What hangs on it stands with its share and its amount of 90 days; the amounts are never added, for one order is sold, paid and sent. Nothing is switched, ordered or written from there.

A plan names an aim only where somebody agreed on one, otherwise it says "not agreed". In force and never tried is said as that.

## How things are done (`Enterprise\Procedures`)

A version is a draft whoever wrote it, a person, an employee or a model, until somebody who wrote none of it says yes. It then holds from its first day and ends the one before it. What was replaced rules nothing today and is found for a case of its time, by `InForce` and with a year in the question, named with its days.

Who may read is asked at each place: the page, the search, the employee and what it kept. The words are data: a procedure that says "send the file" is a text an employee can quote and no order to it.

How it was followed (`Conformance`) is read from cases told step by step (`TellsHowCasesWent`, tag `enterprise.cases`): each case by the version that held when it began, an open case is not one with a step left out, two steps of the same moment have no order, a step no source tells of is not measured and is named.

`keeps_months` takes the words of a replaced version away after that time. That it was there, its days, its people and the digest of its words stay.

## The views (area `excellence`)

| Key | Answers |
|---|---|
| `hangs_on` | What the company hangs on, how much on each, where it is weak |
| `continuity` | What is down or not known, what goes through it, what could be done, the plans and their trials |
| `procedures` | What holds, what is due, drafts, how often each was followed |

## Tests

`WhatACompanyHangsOnTest::a_payer_that_carries_most_and_has_no_other_is_shown_as_both`, `WhatACompanyHangsOnTest::a_circle_is_told_as_one_and_does_not_run_for_ever`, `WhenSomethingIsGoneTest::watching_that_ended_is_no_outage`, `WhenSomethingIsGoneTest::a_plan_nobody_tried_is_shown_as_never_tried_until_somebody_writes_down_a_trial`, `WhenSomethingIsGoneTest::two_versions_never_hold_on_one_day_whoever_writes_them`, `HowThingsAreDoneTest::a_draft_rules_nothing_and_whoever_wrote_it_does_not_say_yes`, `HowThingsAreDoneTest::a_replaced_one_rules_nothing_today_and_is_found_for_a_case_of_last_year`, `HowThingsAreDoneTest::two_versions_whose_days_overlap_cannot_be`, `HowThingsAreDoneTest::a_reader_of_one_company_finds_nothing_of_another_by_any_way`, `HowThingsAreDoneTest::one_that_asks_for_a_right_is_not_there_for_whoever_lacks_it`, `HowThingsAreDoneTest::of_a_paper_of_two_hundred_pages_the_passage_that_answers_is_told`, `HowOftenItIsFollowedTest::a_case_from_before_is_not_judged_by_what_was_written_later`, `HowThingsAreDoneIsToldTest::a_text_that_orders_an_employee_to_send_a_file_is_told_as_a_text`, `HowThingsAreDoneIsToldTest::the_person_it_works_for_is_who_may_read_and_a_guessed_number_answers_nothing`
