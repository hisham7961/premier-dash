# Advertising, the web and the search (`ads`)

Read on 2026-12-26 from official pages only. Nothing was called: every connector stands on invented answers (`fixture`). What a provider does not tell stands in `gaps` of its manifest and on the page of the connector.

| Provider | State | Reads | Key | What only the owner can do |
|---|---|---|---|---|
| Meta Ads | built | days with countries and purchases, campaigns with sets and ads, creatives | token of a system user with `ads_read` alone | make the app and the system user |
| Google Ads | built | days by campaign with conversions by category, campaigns with groups and ads, creatives | service account with the role Read only; the scope could also change (`wide`) | Explorer access for the project, invite the account |
| Snapchat Ads | built | days by campaign with purchases, campaigns with squads and ads, creatives | OAuth by a user with the role Reports; the scope could also change (`wide`) | make the OAuth application |
| Google Analytics 4 | built | visits by day, source, campaign, country, device | service account as Viewer, `analytics.readonly` | invite the account, enter the property |
| Search Console | built | clicks by day, page and words | service account as Restricted, `webmasters.readonly` | invite the account |
| Apple Ads | built on the Apple Ads Platform API v1; the older interface ends on 2027-01-26 | days by campaign with installs, campaigns | role API Account Read Only | invite the user, make the pair of keys |
| Marketing of one's own | built | campaigns, days, visits by `OWN_MARKETING.md` | reading key made by whoever looks after it | have the four questions answered |
| TikTok Ads | by file | `ad_report` | - | what it answers is documented only inside the developer portal |
| Microsoft Advertising | built | days by campaign, told by a report that is made first; campaigns | OAuth by a user with the role Viewer; the scope could also change (`wide`) | register the application, ask for the developer token, confirm the name of the storage once |
| Amazon Ads (Europe, Middle East and Africa) | built on the unified interface v1; the older reports end on 2027-06-30 | days by campaign with purchases, told by a report that is made first; campaigns, one for each market | OAuth by a user who may only look; the scope could also change (`wide`) | apply for access to the interface, confirm the name of the storage once |

Affiliate and e-mail programmes come as totals: as a campaign of the kind `affiliate` or `email` of one's own marketing, or by the file `ad_report`. No question and no column has a place for a person.

## Rules all of them keep
- What a platform claims stands in `ad_claims`, apart by window and by model, and is never added to what the shop sold. Each claim says whether figures are made of it (`is_counted`): clicks and taps are, views are not, whichever came first. The same purchase claimed by both is not two.
- The last days are asked again (`overlap_days`): Meta 29, Google and Apple 31, Snapchat 9, Analytics 13, Microsoft 31, Amazon 61, one's own 29. Analytics and one's own marketing tell all of these days each time, so a row they no longer name is gone; Meta, Snapchat, Apple, Microsoft and Amazon may leave out what was deleted since, so there a day once told stays (`keeps`). `is_final` says from which day on nothing changes any more.
- A day is that of the account. Search Console counts by the clock of California, Microsoft always by UTC, Amazon by that of the campaign.
- Microsoft does not say which conversions are purchases, so its claims are `other` and never compared with orders. Amazon tells purchases after a click (counted) beside those after a click or a look (not counted); what it has no value for stays empty.
- A campaign of Amazon that runs in several markets is several, each with the number its days are told by, its own state and its own budget (`Shapes\AmazonAds`).
- How the rows of a packed report of Amazon are named is shown nowhere: they are read by the names that were asked for, and a report that names them otherwise is refused as a whole.
- Reach over several days or countries is no sum and is not made.
- A budget shared by several campaigns is not written to each of them.
- Of a landing page only the way is kept (`Shapes\Landing`), of a page of the search the address without its question mark (`Shapes\SearchConsole`): what stands behind it names clicks and people.
- Audiences, targeting and lists of customers are not asked for.
- An answer of Analytics that is sampled, thresholded or cut says so on each of its rows (`is_sampled`).
- Money is in the currency of the account, and in one's own marketing in that of its day: `money:micro` at Google and Snapchat, `money:minor` with `places` at Meta, as told at Apple, Microsoft and Amazon.

## Files
| Kind | For | What it needs |
|---|---|---|
| `ad_report` | every ad account, affiliate and e-mail programme | a day and a campaign (its number or its name); purchases and their value become `ad_claims` |
| `web_report` | every counter of visits | a day and the visits |

The day, campaign, set, ad, country and device number a line together (`'key' => 'together'`), so a report with the same days brought in again changes them instead of adding to them. The same days cut by other columns (with the country, or with the number of the campaign for its name) stop the file until the earlier report is taken back (`days_by_other_columns`), or they would stand twice. A total at the end of the file has no day and is refused by its line.

## Words added to the contract
`parts` (several questions make one dataset), `beside` (a second question gives the children of rows already read), `with.<child>.each`, `older_than`, `places` beside `money:minor`: `MANIFEST.md`. In `files.php`: `'key' => 'together'`.

`keeps`, `any_of` and `whole` for days are in `MANIFEST.md` as well.

Tests: `EveryConnectorKeepsTheContractTest`, `WhatSeveralQuestionsTellTest`, `WhatAdvertisingSaysTest`, `WhatAdvertisingToldIsCountedOnceTest`.

## Held by
| What | Test |
|---|---|
| Every connector against its answers, page for page; what is no answer is never data | `EveryConnectorKeepsTheContractTest::it_is_a_manifest_and_what_must_come_out_comes_out`, `EveryConnectorKeepsTheContractTest::what_is_no_answer_is_never_data` |
| No right that could change a campaign is asked for in silence | `WhatAdvertisingSaysTest::no_right_to_change_a_campaign_is_asked_for_in_silence` |
| Nobody is asked for by name, and people in an answer are not taken | `WhatAdvertisingSaysTest::nobody_is_asked_for_by_name`, `WhatAdvertisingSaysTest::people_in_an_answer_are_not_taken` |
| What a click and what a view is credited with stand apart | `WhatAdvertisingSaysTest::a_click_is_counted_before_a_view_and_never_with_it` |
| A day is that of the account, and one that comes again is changed and not added | `WhatAdvertisingSaysTest::a_day_begins_at_midnight_of_the_account`, `WhatAdvertisingSaysTest::a_day_brought_in_again_is_changed_and_a_total_is_no_day` |
| Of an address only the way is kept | `WhatAdvertisingSaysTest::of_an_address_only_the_way_is_kept` |
| Figures are made of clicks, whichever claim came first, and every connector says which claim counts | `WhatAdvertisingToldIsCountedOnceTest::figures_are_made_of_clicks_whichever_claim_came_first`, `WhatAdvertisingToldIsCountedOnceTest::every_connector_that_tells_a_way_of_counting_says_which_one_counts` |
| What was spent on something deleted later stays | `WhatAdvertisingToldIsCountedOnceTest::what_was_spent_on_an_advertisement_stays_when_it_is_deleted`, `WhatAdvertisingToldIsCountedOnceTest::campaigns_that_were_archived_are_asked_for` |
| A visit told from elsewhere later stands once, and an estimate says so | `WhatAdvertisingToldIsCountedOnceTest::a_visit_that_is_told_from_elsewhere_later_stands_once` |
| A long Arabic address is read, without what stands behind its question mark | `WhatAdvertisingToldIsCountedOnceTest::a_page_with_a_long_arabic_name_is_read_and_nothing_behind_its_question_mark_is_kept` |
| The same days come in from a file by the same columns only | `WhatAdvertisingToldIsCountedOnceTest::days_come_in_from_a_file_by_the_same_columns_only`, `WhatAdvertisingToldIsCountedOnceTest::visits_come_in_from_a_file_by_the_same_columns_only`, `WhatAdvertisingToldIsCountedOnceTest::the_same_day_written_another_way_is_the_same_day` |
| A limit of one business is waited for | `WhatAdvertisingToldIsCountedOnceTest::a_limit_of_one_business_is_waited_for` |
| What a programme brought is in the currency of its day | `WhatAdvertisingToldIsCountedOnceTest::what_a_programme_brought_is_in_the_currency_of_its_day` |
