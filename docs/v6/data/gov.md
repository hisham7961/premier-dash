# The tables of governance

Each table names its office, never null, and is found only while that office is in scope; one kind of row alone has no office,
a stop of everything. Requests live in `approvals`, the one table every center uses, and what was done in `audit_logs`.

| What | Tables |
|---|---|
| A rule of an office: for a department or all, a brand (`brand_id`) or all, an activity or all, an act and a class of data or either, forbidden or only with a yes. It is never rewritten: the next one for the same ends it | `workforce_policies` |
| Permissions and acts an employee holds beside its terms until a day, with the kinds of data (`fields`, none named means all) an answer read with them may give, for all its work or one piece of it, with who asked, who gave them and why | `workforce_grants` |
| What rests: an office, a department, an employee, a piece of work with all cut from it, a schedule, the money of an office, or everything; pause or stop; asked for, come to rest, lifted | `workforce_holds` |

A level never adds a right: it says what an employee may begin. A permission that was lent is asked for again at each
use, of the employee, of its terms and of whoever gave it.

What the database holds by itself: one standing rule for the same thing, one standing hold over the same thing, a grant
in force only with its approval and its day, a reason on each.

Proved by:
`PausesAndStopsTest::a_stop_is_asked_first_and_confirmed_when_the_last_work_has_come_to_rest`,
`PausesAndStopsTest::whoever_may_pause_lets_go_on_and_a_stop_is_lifted_by_who_governs_with_a_reason`,
`PausesAndStopsTest::a_result_that_comes_after_an_emergency_stop_waits_for_a_person`,
`PoliciesAndGrantsTest::permissions_are_lent_by_somebody_else_who_holds_them_until_a_day_and_taken_back_at_once`,
`PoliciesAndGrantsTest::another_office_and_somebody_from_outside_find_nothing_here`,
`ProjectsInTheOneApprovalCenterTest::a_plan_waits_there_with_whom_each_part_is_given_to_and_begins_as_it_was_read`,
`WhatWaitsForAnApprovalTest::what_changed_after_somebody_read_it_is_not_approved_as_they_read_it`,
`WhatAnEmployeeMayDoTest` with a case for each verdict.
