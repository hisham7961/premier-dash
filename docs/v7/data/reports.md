# Reports that are made first (`reports`)

Some providers write a report and hand out an address for it. How a manifest says that stands in [`MANIFEST.md`](MANIFEST.md), §2a. Here stands what is kept for it.

| What | Tables |
|---|---|
| The whole name of a storage a provider answered with, for one account, and who said yes or no to it. Only names under a family the manifest gives; one waits at a time | `connect_storages` |

A name is asked for by the reading (`asked`), and becomes `approved` or `refused` by a person; a yes that is taken back is `taken_back`. The name alone is kept, never the address: whoever has the address has the report. A yes holds for this account and this name; another account, and a new name at the same account, ask anew.

`PUT accounts/{account}/storages/{storage}` with `approve` and `host` decides (right `enterprise.connect`, and the password). The name goes along so that nobody says yes to another one than they saw; where it changed meanwhile the answer is `look_again`: the name that waits is replaced where it stands and keeps its number. `GET accounts/{account}/life` tells them under `storages`, and `decide_storage` in `may`. What was decided stands with the changes of the account and on the trail. A reading that stood for it goes on by itself, with the report it had ordered where that is still there, and so does whoever tries the account by hand.

While a reading stands for it the health of the account says so (`storage_not_approved`) and names the step (`decide_storage`), before whatever is late or was never read. The same holds for a reading that waits for a sum it may cost (`set_budget`).

## Held by tests

| What | Test |
|---|---|
| Another company, another account, another name, no right or no password of a moment ago decide nothing | `AReportThatIsMadeFirstTest::where_nobody_has_said_yes_to_the_storage_it_stands_still_and_the_account_shows_the_whole_name` |
| Ordered once, its number kept at once | `AReportThatIsMadeFirstTest::it_is_ordered_once_its_number_is_kept_at_once_and_nobody_waits_beside_it` |
| One that broke off waits for the same report | `AReportThatIsMadeFirstTest::a_reading_that_broke_off_keeps_the_report_it_waited_for` |
| Failed or forgotten: once more, then it stands | `AReportThatIsMadeFirstTest::one_that_failed_or_was_forgotten_is_ordered_once_more_and_then_it_is_said_why_it_stands` |
| Fewer columns, other days, days in another form, sums | `AReportThatIsMadeFirstTest::it_is_the_report_that_was_asked_for_or_none_of_it_is_taken` |
| A list with nothing in it, and a file with nothing in it | `AReportThatIsMadeFirstTest::a_list_of_amazon_tells_the_day_of_each_row_and_one_with_nothing_in_it_is_still_a_list` |
| The name changed between the page and the yes | `AReportThatIsMadeFirstTest::whoever_says_yes_to_a_name_that_changed_meanwhile_is_told_to_look_again` |
| Tried by hand, before and after the yes | `AReportThatIsMadeFirstTest::whoever_tries_an_account_again_after_the_yes_to_its_storage_gets_the_report_that_was_ordered_first` |
| What the health says while it stands | `AReportThatIsMadeFirstTest::an_account_that_waits_for_a_yes_to_a_storage_says_so_and_names_the_step` |
| Never ready, another host, a private address, a redirect, too much, cut, a page to sign in | `EveryConnectorKeepsTheContractTest::what_is_no_answer_is_never_data` |
