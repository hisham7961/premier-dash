# The tables of what comes again and what is heard

Each table names its office, never null, and is found only while that office is in scope.

| What | Tables |
|---|---|
| What comes again: for which employee, or the end of a day for one person; how often, at which hour and on whose clock; what is done and for whom; the next time, why it waits, and what came of the last one | `workforce_schedules` |
| What an office heard of that an employee is set to hear of: the change once by its key, its facts as codes and numbers, and what came of it: work, work that stood there, or nothing with its reason | `workforce_heard` |

The times themselves are not a table of this center. Who has a time, and what came of it, stands in `work_turns`, as for
every other work of the platform that comes by the clock. The hours in which nothing begins stand on `workforce_offices`,
a pause of one schedule in `workforce_holds`, and what came of either in `workforce_orders` under `came_from`.

What the database holds by itself: a schedule that is on has a next time and any other has none; work has an employee and
the end of a day has none; somebody it is done for; a day that fits its rhythm; a reason for what stopped, was missed or was
refused; one row for one change in one office.

Proved by:
`SchedulesTest::a_time_that_is_due_becomes_work_once_and_is_carried_out`,
`SchedulesTest::what_was_missed_while_the_server_was_down_is_made_up_once_and_only_while_it_makes_sense`,
`SchedulesTest::being_due_gives_no_right`,
`SchedulesTest::what_the_terms_name_follows_their_version_and_keeps_an_hour_that_was_moved_by_hand`,
`CadenceTest::the_hour_of_the_wall_stays_when_the_clocks_change`,
`TriggersTest::the_same_change_ten_times_and_a_hundred_like_it_are_one_piece_of_work`,
`TriggersTest::one_office_hears_nothing_of_another_and_a_change_reaches_the_group_as_well`,
`TriggersTest::a_flood_ends_at_the_number_of_a_day_and_says_so`,
`TriggersTest::an_alert_that_was_called_false_while_it_waited_begins_no_work_and_one_that_comes_back_does`,
`TowerTest::every_number_is_the_length_of_its_list_for_every_reader`.

A schedule of the Chief of Staff may ask for a project (`does` = `project`): it keeps the request in the reader's words
and `last_project_id`, and names no skill, method or version. What was heard keeps the projects that came of it in
`projects`, beside the single pieces of work. Proved by
`ProjectsThatBeginByThemselvesTest::only_the_chief_of_staff_takes_a_request_and_only_one_that_asks_for_nothing_more`,
`ProjectsThatBeginByThemselvesTest::an_hour_gives_no_right_and_a_chief_who_is_none_any_more_plans_nothing`.
