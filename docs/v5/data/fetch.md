# Public pages, and what stood on them

These rows are public knowledge and belong to nobody. None says who asked for a page, for which company,
when first for whom, why, or in which words, and there is no column to write it in. Whoever follows a page
keeps that on a row of their own.

| What | Tables |
|---|---|
| A site: whether it may be read, how often, what its robots file says, and how it has answered | `research_hosts` |
| One public address, how it was last found, and since when it says what it says | `research_pages` |
| What a page said from one day on. The database refuses a change; only its words and its links leave it, after their time | `research_page_versions` |
| One fact of a version, with the short words it was read from, how it was read and what speaks against it. The database refuses a change | `research_observations` |
| One attempt at a site: when, with what result and what it took. Kept for 90 days | `research_visits` |
| One way to the web: whether it is on, its price, its limit of the day, and how it answered last. The key of a search service is encrypted; whoever turned a paid way on stands beside it, because they answer for its cost | `research_adapters` |
| A public list that is searched, entered for the whole installation | `research_lists` |
| The words of a fact in another language, with who made them and when, beside the original. The database refuses a change | `research_translations` |

The words of a search are in none of these. An address that would hold them is asked for and not kept, and
the visit is noted with the host alone.

Three days are kept apart: when something happened or began to hold (`happened_on`), when the page says it
was published (`published_on`), and when it was seen here (`observed_at`).

## Who may open what

| What has to hold | Tests |
|---|---|
| Which sites were read is seen only by whoever manages research; others see how much | `SourcesPageTest::which_sites_were_read_is_seen_only_by_whoever_manages_research` |
| A key goes in with a password, is kept encrypted and comes back to nobody | `SourcesPageTest::a_key_goes_in_with_a_password_and_never_comes_out`, `SearchingTheWebTest::the_key_is_kept_encrypted_and_is_told_to_nobody` |
| Nobody learns from a free search what another company reads | `SearchingTheWebTest::what_another_company_reads_is_no_place_to_search` |
| The words of a search are kept nowhere | `SearchingTheWebTest::the_words_of_a_search_are_kept_nowhere` |
| An order written into a page changes nothing | `HostilePageTest::an_order_written_into_a_page_is_a_sentence_on_a_page_and_changes_nothing` |
| A name that changes its answer leads nowhere inside, in the reader and in the browser | `HostilePageTest::a_name_that_changes_its_answer_is_reached_where_it_was_judged_or_not_at_all`, `RenderedPageTest::the_gate_refuses_an_address_inside_whatever_leads_there` |
| The browser sends nothing, opens nothing and stays on the site | `RenderedPageTest::the_browser_sends_nothing_opens_nothing_and_stays_on_the_site` |
| The container of the browser holds no secret and no store, and stands in sealed networks only | `WhatIsReadOutsideIsDescribedAsItIsTest::the_browser_has_no_secret_no_volume_no_port_and_no_network_but_the_two_sealed_ones` |
| Every state and reason is said in both languages | `WordsOfTheReaderTest::every_code_has_its_words` |
