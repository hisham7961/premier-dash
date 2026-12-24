# Briefs, the control tower and the executive office

A brief is what every part of the center said of the same days at one moment, asked on nobody's behalf. It is
kept as it was told and never changed: known better later, the same days have another edition. Whoever opens it
is judged at that moment, point by point. The tower is worked out when it is asked for and kept for minutes, so
it has no table. Notices, channels, quiet hours and files are those of the platform.

| What | Tables |
|---|---|
| A brief of a company: its days, what each part said with the permissions every point takes, the lines under it, which parts could not say or failed, how fresh the books were and which profile it was written of | `strategy_briefs` |
| Who opened a brief and who took it on | `strategy_brief_marks` |
| When somebody wants which brief, what stands first for them, what is told between two briefs, who is asked in their place, and which slot they were told of last | `strategy_brief_settings` |
| A meeting of one person over one brief: which of their conversations with the assistant it is held in and which of their reports lie beside it. What was said stands in the conversation alone, and `conversation_gone_at` says when that was deleted | `strategy_meetings` |

The company writes its own briefs at five in the morning on its own clock, whoever reads them. A person is told
at their own hour, in their own zone. The days a brief is about are days of the company in both cases.

## Who may open what

| What has to hold | Tests |
|---|---|
| That nothing changed, that something is not known, that a part failed and that something is closed to the reader are four answers | `WhatABriefSaysTest::nothing_changed_and_nothing_known_and_a_failure_are_three_answers`, `WhatABriefSaysTest::a_point_is_open_to_who_may_see_what_it_rests_on_and_only_then` |
| A figure of days whose books were not read is not told, and neither is a change against them | `WhatABriefSaysTest::days_whose_books_were_not_read_are_told_as_not_known` |
| What rests on something that was corrected since says so | `WhatABriefSaysTest::what_was_corrected_since_says_so_and_a_missing_proof_takes_the_point_with_it` |
| A brief of a company is not there for whoever does not hold it | `WhatABriefSaysTest::a_brief_of_one_company_is_not_there_for_another` |
| A notice of something critical reaches who may read of it alone, and nobody twice | `BriefsAreToldTest::something_critical_reaches_who_may_read_of_it_and_nobody_twice` |
| Whoever lost the company is told nothing more | `BriefsAreToldTest::whoever_lost_the_company_or_paused_is_told_nothing` |
| What is kept of the tower goes with a right, a version, a day or a change | `ExecutiveOfficeTest::what_is_kept_of_the_tower_goes_with_any_right_version_day_or_change` |
| A meeting is nobody else's, and is held in a conversation of one's own about that company alone | `ExecutiveOfficeTest::the_meeting_answers_out_of_the_brief_and_is_nobody_elses`, `ExecutiveOfficeTest::it_is_held_in_a_conversation_of_ones_own_about_this_company_alone` |
| The assistant is asked about a company only by who may enter it in the center | `ExecutiveOfficeTest::the_assistant_is_asked_about_a_company_only_by_who_may_enter_it_in_the_center` |
| A file of a brief holds what its maker may read, and closes with the center | `ExecutiveOfficeTest::a_report_beside_the_meeting_is_one_of_ones_own` |
