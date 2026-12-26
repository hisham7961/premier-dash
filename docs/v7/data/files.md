# The tables of what people bring by hand

A statement of a bank, a table of a carrier or a price list comes in as a file. It goes the way of every other source: the file belongs to a source of one company, its rows pass the one intake, and nothing of the file itself is kept once it was taken in or let go.
What the columns of a table mean is told once by a person and held as a version, so that every row taken in can be led back to what it was read by.

| What | Tables |
|---|---|
| What the columns of a table mean: the kind of table, the headings it was told for, and for each field the column it comes from. A version that was changed ends and the next one begins; none is written over | `connect_mappings` |
| A file: whom it was brought for, its format, size and digest, what was found while it was looked through, who took it in on which digest, and how many of its rows were new, changed, there already, older or left out. The file stands sealed in the store for an hour, or a day while it is being taken in, and `file_path` is empty afterwards. An account is known by a digest of its number and its last four digits | `connect_imports` |
| Which rows a file brought: the key of the thing, its line, whether this file was the first to bring it, met it there, or was turned down with it and why, and which state in `fabric_records` it told for which moment. It is what a file is taken back by: what holds afterwards is the last state that the files that are left told. It holds no value of a row | `connect_import_rows` |
| What the books of another program say: the balance of an account in a period, an entry, and its lines. They are facts of the intake like any other, in the shape [`DATASETS.md`](DATASETS.md) gives them, and are never added to the books in Odoo | those of the facts, in [`facts.md`](facts.md) |

## What is held, and the tests that hold it

| What is held | Test |
|---|---|
| The same movement comes in once, whichever statement, format or order brings it | `StatementsAreTakenInOnceTest::two_statements_that_share_a_week_bring_each_movement_once_whichever_comes_first` |
| A table is read by the shape somebody confirmed and by no other, and what is ambiguous is asked | `TablesAreReadByTheirShapeTest::a_table_whose_columns_changed_is_not_read_by_the_old_shape`, `TablesAreReadByTheirShapeTest::days_that_can_be_read_two_ways_are_asked_and_never_guessed` |
| A number the bank gives again names a second movement; the first one stays, and it is asked where no balance proves it | `WhatStandsIsNeverLostToAFileTest::a_number_the_bank_gives_again_names_a_second_movement_and_the_first_one_stays` |
| Statements that share days, in one file or in two, count each movement once, and what stands under other numbers is asked | `WhatStandsIsNeverLostToAFileTest::statements_of_one_file_that_share_days_bring_each_movement_once`, `WhatStandsIsNeverLostToAFileTest::movements_that_stand_under_other_numbers_are_told_before_they_would_count_twice` |
| A file that is taken back leaves what the others say. The words a bank wrote are kept once, so words that were written over come back only with a file that tells them | `WhatStandsIsNeverLostToAFileTest::a_file_that_is_taken_back_leaves_what_the_others_say_and_can_be_brought_again` |
| One file of a source is taken in at a time, and one that was looked at before another came in is looked at anew | `WhatStandsIsNeverLostToAFileTest::a_file_is_looked_at_anew_where_another_one_came_in_since` |
| What is booked, what is newer and what a day ended with stay, whichever file comes last | `WhatStandsIsNeverLostToAFileTest::what_is_newer_stays_whichever_file_comes_last` |
| A line that was cut in the wrong places, another sheet, a column nobody reads and a word nobody explained are named | `ATableIsReadAsItIsWrittenTest::a_line_that_was_cut_in_the_wrong_places_is_told_and_not_taken_in`, `ATableIsReadAsItIsWrittenTest::the_other_sheets_of_a_workbook_are_named_and_change_nothing_of_the_one_that_is_read`, `ATableIsReadAsItIsWrittenTest::what_a_table_calls_pending_is_not_booked_and_columns_nobody_reads_are_named` |
| What columns mean is settled for each source by itself, and every day and amount of the file is held against it | `ATableIsReadAsItIsWrittenTest::what_columns_mean_is_settled_for_each_source_by_itself`, `ATableIsReadAsItIsWrittenTest::a_day_or_an_amount_that_can_be_read_two_ways_is_asked_wherever_in_the_table_it_stands` |
| The number of a card is kept nowhere | `ATableIsReadAsItIsWrittenTest::the_number_of_a_card_is_kept_nowhere_however_it_is_written` |
| Every format is read to the last line, and a file that is none, too deep, too large or packed to burst is refused with its reason | `FormatsTest::what_is_not_what_it_should_be_is_turned_down_whole` |
| A file of another company is not there, and what it holds is told only to those who may see it | `FilesComeInFromAPageTest::a_file_belongs_to_its_company_and_what_it_holds_to_those_who_may_see_it` |
| Two hundred thousand lines come in within a minute and 256 MB on a machine of its own | `ALargeFileTest::two_hundred_thousand_lines_come_in_within_a_minute_and_little_memory` |
