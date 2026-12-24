# The tables of the guardians, their incidents and what is done about them

Every row is of one company and is read through its scope. Whatever concludes something from figures names
in `needs` the permissions they cost, and whoever lacks one is not shown it. How many incidents are left
out for that is said, and nothing else of them.

| What | Tables |
|---|---|
| The eight guardians of a company, each with how it watches and whom it tells | `strategy_guardians` |
| How a guardian was set before, who changed it and why; the database refuses a change of one | `strategy_guardian_versions` |
| Limits somebody asks for, or that follow from how its alarms were judged | `strategy_guardian_proposals` |
| Each look: the days, how the sources stood, and what each question came to | `strategy_guard_runs` |
| What was found, one row for one thing however often it is found again; `news` stands on it until somebody was told, and `judged_before` keeps the verdicts from before it came back | `strategy_incidents` |
| What each question said of it, with its figures, limits and method; the database refuses a change of one | `strategy_findings` |
| What happened to an incident, and who did it; the database refuses a change of one | `strategy_incident_steps` |
| The ways to go on, the one that was chosen, and what came of it; `waits` says which days have to be read before it is measured | `strategy_remedies` |
| What was forecast of a month, as it was first said, with its method and the version of that method, and what came in; `waits` as above | `strategy_forecasts` |

What the detectors ask is written in [AUTOPILOT_DETECTOR_MATRIX.md](../AUTOPILOT_DETECTOR_MATRIX.md).

## Who may open what

| What has to hold | Tests |
|---|---|
| An incident that rests on figures a reader may not see is not there for them, and how many there are is said | `GuardAddressesTest::what_rests_on_figures_a_reader_may_not_see_is_not_there_for_them` |
| Whoever may see an incident and not what a remedy would do to every figure is told that this is held back | `GuardAddressesTest::what_rests_on_figures_a_reader_may_not_see_is_not_there_for_them` |
| Whoever may not see what is open is not told that all is well | `GuardAddressesTest::what_the_guardians_found_stands_where_everybody_looks` |
| An incident is given only to somebody who may see all of it, and nobody learns from a refusal who is there | `GuardAddressesTest::an_incident_is_taken_given_put_off_silenced_opened_judged_and_closed` |
| How a guardian watches takes the permission and a password, and what it looks for a yes as well | `GuardAddressesTest::how_a_guardian_watches_takes_the_permission_a_password_and_a_reason`, `GuardAddressesTest::what_a_guardian_looks_for_is_asked_for_and_holds_from_the_yes_on` |
| A yes to a remedy holds for what was asked, and once | `WhatIsDoneAboutItTest::a_way_that_touches_prices_waits_for_a_yes_which_holds_for_what_was_asked_and_once`, `WhatIsDoneAboutItTest::a_yes_does_not_hold_for_something_that_was_changed_after_it` |
| A company is looked at with its own books and no other | `GuardiansLookTest::one_company_is_looked_at_with_its_own_books_and_no_other` |
| Only whoever may see every figure is told | `WhatIsDoneAboutItTest::who_may_see_every_figure_is_told_once_and_nobody_else` |
