# The tables of what people bring by hand

A statement of a bank, a table of a carrier or a price list comes in as a file. It goes the way of every other source: the file belongs to a source of one company, its rows pass the one intake, and nothing of the file itself is kept once it was taken in or let go.
What the columns of a table mean is told once by a person and held as a version, so that every row taken in can be led back to what it was read by.

| What | Tables |
|---|---|
| What the columns of a table mean: the kind of table, the headings it was told for, and for each field the column it comes from. A version that was changed ends and the next one begins; none is written over | `connect_mappings` |
| A file: whom it was brought for, its format, size and digest, what was found while it was looked through, who took it in on which digest, and how many of its rows were new, changed, there already, older or left out. The file stands sealed in the store for an hour, or a day while it is being taken in, and `file_path` is empty afterwards. An account is known by a digest of its number and its last four digits | `connect_imports` |
| Which rows a file brought: the key of the thing, its line, and whether this file was the first to bring it, met it there, or was turned down with it and why. It is what a file is taken back by. It holds no value of a row | `connect_import_rows` |

The rows of the books of another program (`fabric_ledger_balances`, `fabric_ledger_entries`, `fabric_ledger_lines`) stand in [`DATASETS.md`](DATASETS.md).

## What is held, and the tests that hold it

| What is held | Test |
|---|---|
| The same movement comes in once, whichever statement, format or order brings it | `StatementsAreTakenInOnceTest` |
| A table is read by the shape somebody confirmed and by no other, and what is ambiguous is asked | `TablesAreReadByTheirShapeTest` |
| Every format is read to the last line, and a file that is none, too deep, too large or packed to burst is refused with its reason | `FormatsTest` |
| A file of another company is not there, and what it holds is told only to those who may see it | `FilesComeInFromAPageTest::a_file_belongs_to_its_company_and_what_it_holds_to_those_who_may_see_it` |
| Two hundred thousand lines come in within a minute and 256 MB on a machine of its own | `ALargeFileTest` |
