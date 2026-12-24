# What is kept of markets

A place comes from the register of places. Nothing about its law, taxes or fees is kept here: that stands with the
compliance center, is read from there each time, and is shown to whoever may read it there. A country nobody
entered on the register can still be a market. It then has only its name, and says that it is not on the register.

| What | Tables |
|---|---|
| A country, a part of one, a segment, a niche or an online market, why it is looked at, and what somebody decided about it. Where the company sells already is what its profile says and is never kept here | `strategy_markets` |
| One thing somebody saw or said of a market, with its source, what it counts, the days it is about and the day it was seen. A row is never changed; a later one takes its place | `strategy_market_facts` |
| A paper on going into a market and how far it has come | `strategy_market_entries` |
| Its versions: the plan and the figures as the feasibility engine worked them out, what has to be settled, what would end it, and a mark of the law it was written against that says nothing of it. A version is never changed | `strategy_market_entry_versions` |
| What is asked for and not well served, with what speaks for it and against it, and what somebody decided | `strategy_market_gaps` |
| What a possible partner handles, and the contact its business shows the public, with the page and the day. Who it is stands with the other parties outside | `strategy_partners` |
| Each point that has to be settled about a possible partner, with the paper it rests on | `strategy_partner_checks` |

Numbers of official statistics are read from the open interface of the World Bank by the one reader of public pages,
with its limits and its robots file. That way is off until somebody turns it on under the sources. The numbers become
facts of the market with their source, year and day of publication. No number about a real country stands in the
code, in a seed or in a test.

## How two markets are compared

A number is turned into a place between the lowest and the highest of the markets that were compared, so a score says
how they stand to each other and not how good one is. Numbers are laid beside each other only where they count the
same thing and are at most three years apart. Amounts are put into the currency of the company with the age of the
rate. Two sources that disagree are told and not weighed. What nobody wrote down stays unknown, and under forty per
cent of known weight there is no score.

## Who may open what

| What has to hold | Tests |
|---|---|
| What a company knows of a market is not there for another, and naming, judging and planning each take a permission of their own | `MarketsAreKnownTest::what_one_company_knows_of_a_market_is_not_there_for_another_and_each_thing_takes_its_permission` |
| A fact is replaced and never changed | `MarketsAreKnownTest::a_fact_says_what_it_counts_and_is_replaced_and_never_changed` |
| A market that customers speak for is told only to whoever may read the sales | `WhatMarketsTellTest::customers_from_a_country_the_profile_does_not_name_speak_for_it_and_only_whoever_may_read_sales_is_told` |
| The law is read each time, a paper keeps nothing of what it says, and one it blocks is never ready | `GoingInTest::the_law_is_read_each_time_and_a_paper_it_blocks_is_never_ready` |
| Nobody is authorised, exclusive, vetted or under contract without a paper of this company | `GapsAndPartnersTest::nobody_is_authorised_or_vetted_without_a_paper_and_a_fit_counts_only_what_is_settled` |
| Nobody is asked for official numbers before somebody turned that way on | `OfficialStatisticsTest::it_is_off_until_somebody_turns_it_on_and_asks_nobody_before` |
