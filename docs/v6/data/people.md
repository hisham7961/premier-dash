# People and employees beside each other

The people, employees and departments stand on the ground in [base.md](base.md), work in [board.md](board.md). This piece adds what was missing to tell their story.

| What | Tables |
|---|---|
| Why something was done to an employee, in the words of the person who did it, beside the event that tells what. Events themselves hold codes only | `workforce_event_reasons` |
| What a colleague says of work in their hands: accepted, declined, evidence, done outside. Evidence names a paper of the company or a number of its own, and what was done outside names its day | `workforce_order_notes` (`document_id`, `reference`, `happened_on`) |

`Staff\StaffDesk` alone writes the first with the change it belongs to, `Orders\OrderBoard` the second. The tree of an office, the history of an employee and the part of an officer are read and never kept: `Staff\Organisation`, `Staff\EmployeeHistory`, `OfficerPart`.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| The line to a manager and the one to a reviewer are two, and a line nobody drew never goes round in a circle | `OrganisationOfAnOfficeTest::a_line_that_nobody_drew_never_goes_round_in_a_circle` |
| Somebody who lost the company is told as gone, and their work goes to another | `PageOfAnEmployeeTest::a_colleague_who_lost_the_company_is_told_so_and_their_work_goes_to_another` |
| Why something was done is never written over | `PageOfAnEmployeeTest::why_something_was_done_is_never_written_over` |
| An officer is told as its own center tells it, and only to whoever may open that center | `PageOfAnEmployeeTest::the_officer_is_told_as_its_own_center_tells_it_and_only_to_whoever_may_open_that_center` |
| A level is never given by a promotion alone | `PageOfAnEmployeeTest::a_promotion_says_first_what_it_changes_and_then_changes_it_with_its_reason` |
| An employee never says that something was done outside, and the table takes no such word of one | `WorkOfAColleagueTest::the_table_itself_takes_no_word_of_an_employee_that_something_happened_outside` |
| Handing over loses nothing while something runs | `PageOfAnEmployeeTest::work_is_handed_over_while_something_runs_and_nothing_is_lost` |
| The older centers are told only of employees in offices open to the reader | `PageOfAnEmployeeTest::the_older_centers_are_told_who_stands_behind_what_they_show_and_only_from_offices_that_are_open` |
