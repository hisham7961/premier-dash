# What is kept of competitors

Who a competitor is stands with the other parties outside a company. What was seen of it is kept by the day and is
the company's own: two companies that watch the same shop each have their own rows.

| What | Tables |
|---|---|
| What a competitor is to the company: which kind, who says so and why, what is worked out, on what terms its prices are shown | `strategy_rivals` |
| Its public pages that are read again and again, and how the last reading went | `strategy_rival_pages` |
| What it offers, with size, pack, period, features and limits, and when each was first and last seen | `strategy_rival_items` |
| What it asked, by day, kind, country and seller, in the currency it was shown in and as it was worth that day. A row is never changed | `strategy_rival_prices` |
| Everything else that was seen in public, by dimension. A figure about its business is marked as its claim | `strategy_rival_sightings` |
| Which offer of the company stands beside which item, with what speaks for and against it, who decided, and a digest of what was compared then | `strategy_item_matches` |
| What changed, with what it was before, its weight, whether it was news on that day and whether somebody was told | `strategy_rival_changes` |
| What the series show, in five kinds, and what came of a forecast | `strategy_rival_outlooks` |
| Which answer somebody chose, with the effect as it was worked out then, and what was seen afterwards | `strategy_rival_responses` |

## Who may open what

| What has to hold | Tests |
|---|---|
| What a company knows of a competitor is not there for another | `RivalDoorsTest::what_a_company_knows_of_a_competitor_is_not_there_for_another` |
| Everybody who sees the center reads it, and naming, judging and answering each take a permission of their own | `RivalDoorsTest::each_thing_takes_the_permission_that_is_named_for_it` |
| A company or a brand of the reader's own is no competitor | `RivalDoorsTest::a_competitor_is_named_judged_joined_and_never_one_of_our_own` |
| An effect shows figures only to who may read them, and an answer that rests on them is there for the same people | `WhatMayFollowTest::an_effect_is_supposed_in_cases_and_shown_only_to_who_may_read_the_figures`, `WhatMayFollowTest::an_answer_is_chosen_carried_out_and_looked_at_and_no_price_of_ours_moves` |
| A price that was written down stays as it is, and a large move is told once | `SideBySideTest::a_large_move_of_an_article_beside_ours_is_told_once_and_a_reading_that_was_written_stays` |
| A figure about their business is kept only as their claim, with its page | `ReadingRivalsTest::a_figure_about_their_business_is_only_ever_their_own_claim` |
| What a person decided about a match is not taken back | `SideBySideTest::a_person_says_what_belongs_together_and_the_reckoning_does_not_take_it_back` |
