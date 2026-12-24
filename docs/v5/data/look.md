# What a company looks for outside, and what it follows

Every row belongs to one company and is read under its scope. What was read on the web itself is public and
stands in [fetch.md](fetch.md); what is kept here is why this company asked, in which words, and what it makes of it.

| What | Tables |
|---|---|
| One question to the web on one day, with what it may take and how it ended. The same question on the same day is the same row | `strategy_research_runs` |
| One step of it, a search or a site, so that it goes on where it was cut off | `strategy_research_steps` |
| One search that left: its words, and for each word where it came from. Of a run or of something that is followed. Words that were no longer public when their turn came are deleted from the row | `strategy_searches` |
| One thing that was found, how well it fits and why, what speaks against it, what the sources say, and what a person decided. Somebody outside is decided about in `strategy_parties`, and the row follows that | `strategy_finds` |
| A site, a company or a word that is left alone, with who said so and why. It is lifted and not deleted | `strategy_research_exclusions` |
| A list of what is followed, with its owner, its threshold and what it may read in a month | `strategy_watchlists` |
| One thing on it: how it is followed, what it was and is, when it was seen, why not since, and when it is looked at next | `strategy_watch_items` |
| One change that was seen, with both values. The database refuses to rewrite it | `strategy_watch_changes` |

## What leaves the installation

A search is made of three kinds of words: names the approved profile marks as public, common words from the
language file, and names of countries. A person may type words of their own. All of them pass one gate, once when
the search is planned and once more before it is sent. It stops a figure, an amount, a contact, anything the
profile holds and does not mark as public, another company of the reader, and any customer or supplier in the
books. The refusal does not say which of these it was. What was typed and stopped is not kept.

Two things the gate does not know: the names of employees, and the other sides of contracts in the compliance
center. Whoever types such a name sends it.

## Who may open what

| What has to hold | Tests |
|---|---|
| Whoever opens the center reads what was found and followed. The words that left are for whoever may see sources, and nothing is asked or decided without its permission | `LookAddressesTest::opening_the_center_shows_what_was_found_and_neither_the_words_nor_a_button` |
| A record of another company is not there | `LookAddressesTest::a_record_of_another_company_is_not_there` |
| What is not public stops the question | `WordsThatLeaveTest::what_is_not_public_stops_the_question_and_says_why`, `WordsThatLeaveTest::what_was_public_when_it_was_planned_and_is_not_any_more_is_kept_back` |
| What the law center has on record is told only to whoever may read it there | `WatchingTest::a_law_is_read_from_the_compliance_center_and_told_only_to_whoever_may_read_it_there` |
