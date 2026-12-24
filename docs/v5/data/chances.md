# The tables of opportunities and feasibility papers

Every row is of one company and is read through its scope. A row that rests on figures names in `needs` the
permissions they cost, and whoever lacks one is not shown it. That a reader may miss something is told from what
they hold, and never from what there is.

| What | Tables |
|---|---|
| An opportunity from its first sign to what was learned: why it fits, what people said of it, the parts of its score and its blockers; `round` counts how often it was taken up, and `newest_signs` which sign each question gives now, the only ones that count in the score | `strategy_opportunities` |
| What was seen, with its figures, days, method and size; the database refuses a change of one | `strategy_opportunity_signs` |
| Each look, with what every question came to; the needs of a question stand beside its answer, so that the look itself is told to everybody and an answer only to those who may see its figures | `strategy_opportunity_looks` |
| Each step to another stage, each sum and outside act somebody asked for, each reopening with the sign it follows; only one that waits can still be answered | `strategy_opportunity_moves` |
| A feasibility paper of one round | `strategy_papers` |
| Its versions, with the figures, gaps, outcome and law as they stood; the database refuses a change of one | `strategy_paper_versions` |
| What came in against what was agreed, by measure and day | `strategy_opportunity_readings` |
| What people concluded, and the lesson; the database refuses a change of one | `strategy_opportunity_reviews` |

How a score, a paper and a reading are worked out is written in
[OPPORTUNITY_AND_STRATEGY_CALCULATIONS.md](../OPPORTUNITY_AND_STRATEGY_CALCULATIONS.md).

## Who may open what

| What has to hold | Tests |
|---|---|
| An opportunity that rests on figures a reader may not see is not there for them, and neither its look nor a count tells of it | `WhatIsFoundTest::test_whoever_may_not_see_the_sales_learns_nothing_of_what_was_found_in_them` |
| One company learns nothing of another | `WhatIsFoundTest::test_whoever_may_not_see_the_sales_learns_nothing_of_what_was_found_in_them` |
| A paper is opened only by those who may see money and whatever it measures | `YesToAPaperTest::test_a_version_is_never_changed_and_its_digest_is_that_of_what_is_kept` |
| A yes holds for the version that was read, takes the permission and a password, and is refused once the law or the profile speaks against it | `YesToAPaperTest::test_a_yes_is_given_for_what_was_read_and_no_longer_when_it_changed`, `StagesAndPapersTest::test_from_the_first_thought_to_what_was_learned` |
| Whoever may not read the law learns nothing of it from a paper, changes nothing of what is on record of it, and says no yes | `YesToAPaperTest::test_whoever_may_not_read_the_law_changes_nothing_of_it_and_learns_nothing_of_it` |
| A sum somebody asked for is not told to whoever may not see money | `YesToAPaperTest::test_money_during_preparation_takes_a_yes_of_its_own_and_moves_nothing` |
| A file is made only for those who may take papers along, and opening it later asks again | `YesToAPaperTest::test_a_paper_is_taken_along_in_both_languages_and_as_two_kinds_of_file` |
