# The way from the release before, and back

This piece brings no table and no figure. It says what happens to a database in use when this release comes, and to what this release wrote when an older one runs again. The guide is [UPGRADE.md](../../UPGRADE.md), what the way costs and loses is in [PERFORMANCE_AND_MIGRATION.md](../PERFORMANCE_AND_MIGRATION.md), what to do in [RUNBOOKS.md](../RUNBOOKS.md).

## Where it stands

| What | Where |
|---|---|
| Each word of this release that an older one has no name for, by table | `App\Domain\Platform\Upgrade\WordsOfThisRelease` |
| Setting it aside and bringing it back | `App\Domain\Platform\Upgrade\WorkSetAside`, the table `set_aside_by_v7`, `premier:before-older-release` and `premier:upgrade` |
| A matter that guardians of both releases saw | `App\Domain\Platform\Upgrade\MattersInOlderWords` |
| The rehearsal, without containers and in them | `tools/upgrade/rehearse.sh`, `tools/upgrade/containers.sh` |
| How long each migration holds a table people work in | `tools/upgrade/holds.php` |

## What an older release is not shown

Work, requests, notices, rights, talks and files of the center wait whole, under their numbers. Beside them wait, because the older release would name them bare or answer with an error:

- a budget, a plan of one, a goal, a saved question and a planned file in a figure that came with this release (named one by one in `WordsOfThisRelease`; a figure that comes later has to be named there, and a test says so);
- a scenario of the business, which has a model where the older one knows changes to a margin;
- a guardian of the connected areas with its looks, matters, ways out and what was asked, given and told about them.

**A matter that an older guardian saw as well stays.** It is told by that one: its title, its reasons, what it asks of its reader, how bad it found it. The part of the newer one waits. Decided meanwhile, the decision holds. **A matter from before that only a new guardian goes on with is still a record of before.** Its own guardian may have been turned off, or saw it no more. What that one last said of it is kept beside (`as_before`), and an older release finds that, on both ways back. If the older release finds a matter again by itself while the same one waits, both become one afterwards, under the number that waited, with the history of both.

**What stays and is shown with a bare name.** A plan of the strategic center that was handed in is never changed, also not here. A goal in it that is measured by one of the new figures shows the name of the figure and no value in an older release. On a page somebody laid out for themselves, a part with such a figure says that it is of a kind no longer offered, and the rest of the page stands.

## What holds it

| What is held | Test |
|---|---|
| Nothing of it is in a table the older release reads, and all of it comes back as it was | `WhatTheOlderReleaseIsNotShownTest::nothing_of_the_center_stands_in_a_table_the_older_release_reads_and_all_of_it_comes_back` |
| Every new word is among those that wait, asked of the registers | `WhatTheOlderReleaseIsNotShownTest::every_word_that_is_new_is_among_those_that_wait` |
| A right to a company comes back only to an account that still stands as it stood, so that nobody finds a company open they were taken out of | `WhatTheOlderReleaseIsNotShownTest::a_right_comes_back_only_to_an_account_that_stands_as_it_stood` |
| A matter of both, whoever saw it first | `AMatterBothReleasesSeeTest::test_the_release_before_reads_the_part_of_its_own_guardian_and_afterwards_both_are_there` |
| The same matter found again meanwhile is one | `AMatterBothReleasesSeeTest::test_what_it_finds_again_by_itself_becomes_one_matter_with_the_one_that_waited` |
| One from before that a new guardian goes on with, open or over, on both ways back | `AMatterBothReleasesSeeTest::test_a_matter_from_before_that_a_new_guardian_goes_on_with_is_there_again_as_its_own_last_said_it` |
| Work, requests and notices about it wait with it | `AMatterBothReleasesSeeTest::test_work_requests_and_notices_about_what_only_a_new_guardian_saw_wait_with_it` |
| Each step of the schema there and back loses no older record | `EachStepThereAndBackTest::every_record_of_the_release_before_stays_as_it_was_on_the_way_back_and_forward_again` |
| Each part of the runbooks, as it is written | `WhatToDoAboutAReadingTest`, `WhatToDoAboutWhatItSaysTest`, `WhatToDoAboutAMessageTest` |
