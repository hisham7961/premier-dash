# The tables of work in an office

They stand on the ground in [base.md](base.md): every row names its office, never null, a key between two of them carries
the office on both sides, and with no office in scope there is nothing.

| What | Tables |
|---|---|
| Every aim a piece of work had: what it was for, what was to come of it, within which limits, by when, who changed it and why. The newest is the one on the order | `workforce_order_aims` |
| What was said on a piece of work: a question, its answer, why it was handed on, with what was done and what was open. Added to and never rewritten | `workforce_order_notes` |
| What one person narrowed a page of the office to, under a name of their own | `workforce_saved_views` |

`workforce_orders` also holds which zone its day is in, what it is about, whether it waits for a question, a result or a
turn, and which alert found it. `tasks` is written by `TaskBoard` alone, also here.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| Work of another office is not found by its number, as something waited for, as a parent, by a search or by a view | `OrdersOverTheWireTest::no_office_reaches_into_another_by_a_number_a_need_a_parent_a_search_or_a_view` |
| Every act asks for its own right, and says why it is not there | `OrdersOverTheWireTest::every_act_asks_for_its_right` |
| Work about a record kept from its reader says that much, and none of its words | `OrdersOverTheWireTest::work_about_a_record_kept_from_its_reader_says_that_and_not_its_words` |
| A kept view is one person's in one office | `OrdersOverTheWireTest::a_view_is_kept_for_one_person_in_one_office` |
| An employee changes nothing but its own work | `ActsOnWorkTest::an_employee_touches_nothing_but_its_own_work` |
| Work rests once whoever it is done for may no longer have it done | `ActsOnWorkTest::work_does_not_go_on_for_somebody_who_lost_the_company_or_with_an_employee_who_was_suspended` |
| A record of the law keeps its own rules when an employee has the work about it | `OlderWorkTest::what_ends_with_a_persons_word_or_belongs_elsewhere_is_not_given_to_an_employee` |
| Somebody is told of work they may open, and of no other | `GivingWorkTest::a_person_is_told_of_work_somebody_else_gave_them_and_of_nothing_they_may_not_open` |
| The release before has its own work with a person, and the orders find their tasks again | `OlderWorkTest::the_release_before_has_its_own_work_with_a_person_and_the_orders_find_their_tasks_again` |
| A secret typed on the board, into a question or an answer is kept nowhere, not on the trail either | `NoSecretIsKeptFromTheBoardTest::a_secret_typed_into_the_title_the_aim_the_inputs_a_note_a_question_or_an_answer_is_kept_nowhere` |
