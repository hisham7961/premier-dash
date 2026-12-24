# What is kept of the digital presence

Everything is the company's own. What a page said is kept once for the whole platform with the pages that were read;
here stands what it means for one company.

| What | Tables |
|---|---|
| The sites and channels of the company and of its confirmed competitors, and how the last look at each went | `strategy_presence_places` |
| One look at one page: its state, redirects, time and what was found on it. Kept for 400 days | `strategy_site_checks` |
| What came of holding a site against the profile, with who decided what, and in short about what they decided, so that something else is asked anew | `strategy_presence_findings` |
| Public posts: address, title, form, topics and day. Nobody who reacted to one is kept | `strategy_social_posts` |
| A table of statistics or comments that was brought: who, when, from where, what was not read | `strategy_channel_imports` |
| Figures of a post or a channel by day, each marked as seen in public or taken from an export. Money has its currency | `strategy_channel_figures` |
| What people wrote, in sum and by language: how many, themes, tone, rating, how sure | `strategy_feedback_sums` |
| Public pages of others that name the company, with signs, strength and what a person made of them | `strategy_mentions` |
| Advice with what it rests on, its draft and what became of it | `strategy_presence_advice` |

## Who may open what

| What has to hold | Tests |
|---|---|
| What was found for one company is not there for another | `PresenceDoorsTest::what_was_found_for_one_company_is_not_there_for_another` |
| Everybody who sees the center reads it; having something looked at, judging, and working with advice each take a permission of their own | `PresenceDoorsTest::each_thing_takes_the_permission_that_is_named_for_it` |
| What was spent on advertising is there for whoever may read figures of money | `ChannelsTest::statistics_that_were_exported_keep_their_origin_and_an_amount_is_there_for_whom_figures_are` |
| Of what people wrote neither words nor names stay | `ChannelsTest::of_what_people_wrote_only_the_sum_is_kept_with_its_language_its_sample_and_how_sure_it_is` |
| No cart, checkout or account is ever asked for | `ReadingOurSitesTest::a_shop_is_gone_through_and_nobody_ever_asks_for_a_cart_a_checkout_or_an_account` |
| Only names marked as public are searched for | `OurNameElsewhereTest::only_names_that_were_marked_public_are_searched_for_and_a_page_somebody_read_is_heard_of` |
| What was held against an article that is withheld is withheld with it, in findings, advice, drafts and signs | `WhatADecisionCoversTest::what_is_held_against_a_withheld_article_is_told_to_nobody_who_may_not_read_that_article` |
| Words of our pages that may be those of a customer are not repeated and not kept with a finding | `WhatADecisionCoversTest::a_claim_is_quoted_in_its_own_words_and_never_in_those_of_a_customer` |
| No address publishes a draft | `PresenceDoorsTest::a_draft_stays_a_draft_whoever_writes_it_and_no_address_publishes_one` |
