# What is said and met about in an office

A talk with an employee, with a personal assistant and in a meeting is a conversation of the one assistant of the
platform and is kept where every conversation is. These tables hold what belongs to the work of an office instead.

| What | Tables |
|---|---|
| A meeting: what it is about and for, its agenda and evidence, the work, project or department it belongs to, who called it or which employee asked for it, when it was planned, began and ended and how, its room while it runs, the limits of what employees do for it, whether words are kept, and the print of the minutes somebody confirmed | `workforce_meetings` |
| Who is asked into it. Of a person: when they joined, last did something and left, and whether what they say may be kept. Of an employee: what it is asked, the piece of work that became, or why it could not be asked | `workforce_meeting_people` |
| What was laid before it: words, evidence, questions, options, disagreement, decisions and actions, by whom, how they stand, who decided, which work an action became | `workforce_meeting_items` |
| A message about a piece of work, a project, a department or a meeting: its kind, from whom and for whom, its words, what it points to, what it takes to be read, and which work a request became | `workforce_messages` |
| Whose inbox it stands in and why, whether they were told and whether they read it | `workforce_message_reads` |

Two columns stand elsewhere: `workforce_orders.private_to`, the person a piece of work of their assistant belongs to, and
`workforce_deployments.person_allows`, what that person lets it read. An empty list allows nothing.

Minutes, the summary for whoever was away and the answer to a request are kept nowhere. They are read from the records
each time, by the rights of whoever reads.

Words go when those of a conversation would, by the same setting. What was said in a meeting goes when it ends, of
everybody who did not agree that it is kept. That there was a message, and what was decided, stays.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| A request is one piece of work, and its answer is the result of that | `MessagesTest::a_request_is_one_piece_of_work_and_its_answer_is_the_result_of_that` |
| Two employees never ask each other in a circle | `MessagesTest::two_employees_never_ask_each_other_in_a_circle` |
| A message is no way round a right | `MessagesTest::a_message_is_no_way_round_a_right_not_by_pointing_not_by_repeating_and_not_by_asking_the_next` |
| Words that give orders are only words | `MessagesTest::words_that_give_orders_are_only_words` |
| Attendance is what somebody did | `MeetingsTest::attendance_is_what_somebody_did_and_never_who_was_invited` |
| Nobody stands in a meeting that does not run | `MeetingsTest::nobody_stands_in_a_meeting_that_is_planned_and_the_picture_takes_one_query_for_all_of_them` |
| Whoever is not in a meeting learns that it runs and no more | `MeetingsTest::whoever_is_not_in_it_learns_that_it_runs_and_no_more` |
| Words are kept of those who agreed | `MeetingsTest::what_was_said_is_kept_of_those_who_agreed_and_of_nobody_else` |
| What a result takes to be read is asked when it is told and when the turn is opened again | `InTheOneConversationTest::what_a_result_takes_to_be_read_is_asked_when_it_is_told_and_again_when_the_turn_is_opened` |
| Work of a personal assistant is closed to everybody but its person | `PersonalAssistantTest::nobody_but_its_person_learns_of_its_work_at_any_door` |
| An assistant reads what its person allows and holds | `PersonalAssistantTest::nothing_is_allowed_until_the_person_allows_it_and_no_more_than_they_hold` |
| Words go in their time and never from open work | `SkillsOfTalkTest::words_go_when_those_of_a_conversation_would_and_never_from_work_that_is_open` |
