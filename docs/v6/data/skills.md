# The tables skills stand on

A skill is a definition in code. The database keeps what people decided about it and that it was used.

| What | Tables |
|---|---|
| Each version of a skill that somebody looked at: whether it is on, the mark of what it did then, what the last check found, who reviewed it and in which words. One row for every office of the installation, so it names no office, company or figure | `workforce_skills` |
| That a skill was used in one office: which version, for whom, by which employee, how it ended, how long it took, how many sources, which permissions it rests on and what it left behind by kind and number. Neither what was asked nor what came out | `workforce_skill_uses` |

A use is kept 400 days (`premier.workforce.skill_uses_keep_days`). What a skill left behind stands in the tables of its
own part: a draft of a decision, a plan, a study, a file for one person.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| The library is told to whoever may open the workforce, and the reviewer and their words to whoever governs it | `SkillAddressesTest::reviewing_and_turning_off_is_for_who_governs_and_with_a_password` |
| Uses are told to the person they were made for, and those of everybody only with the audit trail | `SkillAddressesTest::an_office_tells_what_can_be_used_there_who_holds_it_and_what_does_part_of_it_instead` |
| Holders and uses of another office are told nowhere | `SkillAddressesTest::nothing_of_one_office_is_told_in_another` |
| No private word or figure is in the line of a use | `SkillDeskTest::an_employee_uses_a_skill_of_its_terms_and_the_figure_is_the_one_of_the_books` |
| Every skill, in every kind of office, tells nothing of a stranger and rests on no permission it does not name | `EverySkillInEveryOfficeTest::every_skill_answers_in_every_office_and_none_of_them_acts_outside_or_tells_of_a_stranger` |
