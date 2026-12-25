# What an office remembers

Most of what an office knows is not stored here at all. Profile, plans, decisions, reviewed lessons, the law in
force, the history of the company and finished work are read where they live, each time and by today's rights. What
stands in these tables is only what has no record of its own.

| What | Tables |
|---|---|
| What was noted, learned, instructed or put right: for the company, a department or one employee of the office. Its words, where it comes from and by which version, the days, how sure, who may read it, the permissions it costs, who said it, who agreed, what replaced it, a legal hold | `workforce_knowledge` |
| What an office agreed on for each kind: whether an observation or a draft is taken without a person, how long it holds, and after how many days its words are removed | `workforce_knowledge_terms` |
| Who was told what: for whom, through which employee, for which order, what was asked and which items. Never the words of an item | `workforce_knowledge_reads` |
| What somebody wishes for themselves, for one office or, with no office named, for all of theirs. It is neither a fact nor a right, and nobody else finds it, an owner included | `workforce_preferences` |
| What is true for everybody: public law, a concept, a public observation, a template. It names no office, no company, no person and nobody who looked for it | `workforce_public_knowledge` |

Forgetting takes the words, the title of the source and the prints away and leaves that something was there, who
removed it and why. It reaches former versions and whatever was made from it, unless a legal hold stands on any of them.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| One persona in two offices is told in each what that office keeps | `RecallTest::one_persona_in_two_offices_is_told_in_each_only_what_that_office_keeps` |
| An employee is not told what another one learned | `RecallTest::an_employee_is_not_told_what_another_employee_of_the_office_learned` |
| Whoever lost the company is told nothing from that moment, also by work that was waiting | `RecallTest::whoever_lost_the_company_or_the_center_is_told_nothing_from_that_moment` |
| The words of a department are for those who belong to it today | `RecallTest::the_words_of_a_department_are_told_to_who_belongs_to_it_and_to_nobody_who_left` |
| What rests on two permissions costs both, of the person and of the terms of the employee | `RecallTest::an_item_that_rests_on_two_rights_is_told_to_nobody_who_lacks_one_of_them` |
| The record stands before the memory, and what was said of an older version says so | `RecallTest::the_record_comes_before_the_memory_the_reviewed_before_the_concluded_and_the_new_before_the_old`, `RecallTest::what_was_said_of_a_plan_says_that_the_plan_says_something_else_since` |
| What an employee concluded is no fact until a person agrees, and the database refuses it too | `KeeperTest::what_an_employee_concluded_is_a_proposal_and_no_fact_until_a_person_says_so`, `KeeperTest::the_database_itself_refuses_a_fact_that_only_an_employee_concluded` |
| Hostile words stay words | `KeeperTest::hostile_words_stay_words_and_are_approved_only_by_somebody_who_read_them` |
| Forgetting reaches what quoted it, and a legal hold stops it | `KeeperTest::forgetting_takes_the_words_of_it_of_its_former_versions_and_of_what_was_made_from_it`, `KeeperTest::a_legal_hold_on_any_of_it_stops_the_forgetting_of_all_of_it` |
| An item of another office was never there, before anything sent is looked at | `KnowledgeAddressesTest::an_item_of_a_stranger_or_of_a_sister_office_was_never_there_before_anything_sent_is_looked_at` |
| A preference is found by its person alone and opens nothing | `KnowledgeAddressesTest::a_preference_is_for_its_person_alone_and_one_said_for_an_office_stands_before_the_general_one` |
| Common knowledge names nobody and keeps nobody who asked | `KnowledgeAddressesTest::common_knowledge_names_nobody_is_read_by_a_person_first_and_tells_nobody_who_looked_for_it` |
| The law in force and the history of the company are read under legal permissions, and what was made of a letter costs what the letter costs | `RecallTest::the_law_in_force_and_the_history_of_the_company_are_read_there_by_who_may_open_them` |
