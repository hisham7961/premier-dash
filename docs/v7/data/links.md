# Which things are one

What a source calls something is a key of that source and of nothing else. A thing (`fabric_entities`) is what several keys mean: an article, a customer, a supplier, an order, a campaign, a project, a place. Things are linked and never merged, belong to one company, and hold no copy of what anybody says of them.

| What | Tables |
|---|---|
| The things of a company: kind, what people call it (a customer has no name), whether it stands or became part of another | `fabric_entities` |
| What hangs on them: origin (`source:12`, `odoo:3`) and key, how it was found, the rule and its version, what speaks for and against it, how sure, who decided and why, from when to when. Questions and refusals are rows of it too | `fabric_entity_links` |
| Each decision and each time a rule made two into one: which links it ended and which it began, so that it can be turned round | `fabric_entity_changes` |

Held by the database: a key hangs on one thing of its kind at a time; a link, its thing and its source are of one company and of one kind; one question is asked once.

## Keys

`Fabric\Identity\Keys` is the one place that says what a row of a dataset calls its thing; the rules and the figures read the same expression. An article is `v:` its variant, else `p:` its number, else `s:` its SKU, else `b:` its bar code. A line of an order and a count of stock that name an article by its number and no variant say with the code beside it which one is meant (`w:P1 / abc-50`); it stands for the offer of that article that carries the code, or for its only one. A campaign is `c:` its number, and `u:` what a visitor came with. A project and a supplier are `k:` their number, a supplier without one `n:` its name, a source that is itself a project `self`. A customer is the digest, an order the key of the order, a place the key of the place, and whatever stands in the mirror its Odoo number.

## Rules (`Fabric\Identity\Rules`, version 1 each)

| Rule | What it finds | Then |
|---|---|---|
| `own_article` | a line or a count of stock that names an article by its number, for the one offer of it, or the one that carries the code told with it | linked |
| `own_sku` | a SKU on a line, for the one article of the same source that carries it | linked |
| `same_gtin` | a bar code whose check digit is right, once on both sides, not made in house | linked |
| `same_sku` | a SKU of three signs or more, once on both sides, with no bar code that differs | linked |
| `same_person` | the digest of an address, a telephone or an account, once on both sides | linked |
| `named_order` | an order of the mirror names the number of an order of one store only, in the same currency and amount and within seven days | linked |
| `marketplace_number` | an order names the number it has in another source, once | linked |
| `named_campaign` | a visitor came with the number of one campaign | linked |
| `like_name`, `campaign_words`, `same_campaign_name`, `same_project_name`, `same_name`, `same_place_code`, `same_tax_number`, `same_record` | names, codes and records that are alike | asked |

What falls short of a rule that links is asked as well, with what speaks against it: `stands_more_than_once, bar_code_differs, sku_differs, size_differs, price_differs, currency_differs, amount_differs, day_differs, made_in_house, too_short, shared_by_several, two_in_one_origin, refused_before, name_differs, tax_number_differs`. An order number that is equal in two stores is no rule. No rule looks beyond one company, puts two articles of one source or account on one thing, or undoes what a person decided.

Two people who are known by two things are asked about where only a record of the mirror carries both, in whichever order the three came in. How often a number stands is counted over everything that was told, linked already or not.

A link of a rule keeps what it was found by (`told`) and holds as long as that does. Where a code, an address or a number is another one now, the nightly look ends the link (`evidence_gone`) and the rules look at the key again; the hourly one leaves it for the night. A SKU that stands alone on lines stays with its article until another article of the store carries it, and goes with that one then. What a person decided stays.

A refusal is written for every key of the other thing and holds as long as both sides say of themselves what they said then (`mark`, `told`): code, bar code and name, not the price. After that it may be asked again and is never answered by a rule.

## When

`premier:things-match` looks at everything of every company each night, and at new orders and customers each hour (`LookForWhatIsOne`, one transaction for a kind). A join that is taken back is a refusal too, unless it opens a question between the two again, and whatever a rule hung on the thing since by what leaves it leaves with it. A person who is forgotten is taken out of the links with the number they have in Odoo (`LinksForget`), once a look that is under way is over.

## What holds it

| What is held | Test |
|---|---|
| Equal in two companies or in two stores links nothing; what a rule links and what it asks | `WhichThingsAreOneTest::an_order_an_article_and_a_customer_that_are_equal_in_two_companies_are_two_of_each`, `WhichThingsAreOneTest::one_order_number_in_two_stores_of_a_company_is_two_orders_while_an_article_and_a_customer_are_one` |
| Yes, no, another, split, join, back again; a refused one stays out of a chain; forgetting; the tables go and come back | `WhatPeopleDecideTest::yes_brings_everything_of_the_other_along_and_taking_it_back_brings_back_what_was`, `WhatPeopleDecideTest::in_a_chain_the_one_that_was_refused_stays_out_whatever_comes_later`, `WhatPeopleDecideTest::a_person_who_is_forgotten_is_found_by_no_link_and_not_in_odoo_either`, `WhatPeopleDecideTest::with_rows_in_them_the_tables_go_and_come_back` |
| A link holds as long as what it was found by; the order of arrival changes nothing; a number two sources have links nothing, by the hour or by night | `WhatALinkRestsOnTest::a_link_by_a_code_ends_when_the_code_is_put_right_and_a_code_goes_with_the_article_that_carries_it_now`, `WhatALinkRestsOnTest::two_customers_known_by_two_things_are_asked_about_in_whichever_order_they_came`, `WhatALinkRestsOnTest::two_stores_with_one_order_number_have_two_sales_whether_the_second_is_seen_by_the_hour_or_by_night` |
| Stock and lines stand with the variant they mean | `WhatALinkRestsOnTest::what_a_store_has_of_each_variant_stands_with_that_variant_and_its_code_still_joins_the_other_store` |
| Taken back is taken back, and a no is said of two things | `WhatALinkRestsOnTest::what_a_person_takes_back_no_rule_does_again_and_what_came_by_it_leaves_with_it`, `WhatALinkRestsOnTest::a_no_is_said_of_two_things_whichever_of_their_keys_was_asked_about` |
| Forgetting waits for the rules | `WhoIsForgottenWaitsForTheRulesTest::somebody_forgotten_while_the_rules_look_is_forgotten_once_they_are_done_and_stands_in_no_link` |
| Two people at once | `TwoAtOnceAnswerOneQuestionTest::of_two_people_with_opposite_answers_one_is_heard_and_the_other_told` |
| Each side says its own beside the others; a customer has no name; a number two stores have is shown with neither | `OneThingFromAllSidesTest::a_customer_is_a_number_and_what_they_bought_and_never_a_name`, `OneThingFromAllSidesTest::a_payment_that_names_a_number_two_stores_have_is_shown_with_neither` |
| The questions through the interface: both sides, several at once, a side that is not shown, another company | `TheReviewIsAskedTest::who_may_not_see_a_side_sees_that_there_is_one_and_decides_nothing`, `TheReviewIsAskedTest::what_is_of_another_company_is_not_there_whatever_is_said_with_it` |
| A page of the queue with a million links and 200,000 questions behind it answers within 700 ms | `AMillionLinksTest::a_page_of_the_queue_does_not_wait_for_a_million_links` |
| The pages of the review | `enterprise_links_test.dart::a thing shows its parts and its decisions, in Arabic` and `pages/enterprise/links/links.test.mjs` |

## One thing as every side says it

`commerce.product_360`, `commerce.customer_360`, `commerce.order_360` and `treasury.payment_360` are views like any other (`Things\Views`). Each names its thing in a filter (`product`, `customer`, `order`, `payment`), found by number, SKU or bar code. What two sides say of one thing stands in two rows and is never added up or evened out. An order shows a payment or a parcel only where the number it names belongs to one order of the company.

## The review

| Address (`permission:enterprise.match`) | What |
|---|---|
| `GET matches` | open questions, most money first; `kind`, `sureness`, `currency` |
| `GET matches/{id}` | both sides, for and against, and what a yes would move |
| `POST matches/{id}/confirm`, `POST matches/{id}/reject`, `POST matches/{id}/another`, `POST matches/several` | the answer, with a reason and the state that was read |
| `POST matches/look` | let the rules look now |
| `GET things`, `GET things/{id}`; `POST things/{id}/split`, `POST things/{id}/join`, `POST things/changes/{id}/undo` | what a thing is made of, and changing it |

Several are answered at once only where one rule asks for the same reasons and nothing speaks against any of them. Who may not read a side sees that there is one, not what it says, and cannot decide (`side_not_shown`). Money is a rank within its own currency: nothing is converted, and the page says so. Nothing here changes a record at a source or in Odoo.
