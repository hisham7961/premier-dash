# The tables of the way back to an older release

| What | Tables |
|---|---|
| Work an older release cannot open, whole and with its number, until the upgrade brings it back | `tasks_set_aside` |

What has to be done with it, and when: [../PERFORMANCE_MIGRATION_AND_ROLLBACK.md](../PERFORMANCE_MIGRATION_AND_ROLLBACK.md) §3.

| What has to hold | Tests |
|---|---|
| It comes back as it was, and no route reads it meanwhile | `ThereAndBackTest::work_an_older_release_cannot_open_waits_beside_it_and_comes_back_whole_with_the_upgrade` |
| It is not put away while somebody works on it | `ThereAndBackTest::work_is_not_set_aside_while_the_workers_run` |
| What an older release recorded reads the same on the way back and forward again | `EachStepThereAndBackTest::every_record_of_the_release_before_stays_as_it_was_on_the_way_back_and_forward_again` |
