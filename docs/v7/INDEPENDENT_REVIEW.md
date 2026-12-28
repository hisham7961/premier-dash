# The one independent review before the end

What section 19 of the specification asks for: one bounded review by speciality after everything was built, its findings mended and tried again. It was made on 28 December 2026 over the whole of V7, and there is no second one.

**How it was done.** Seven readers, each with a speciality of their own and none of whom had built any of V7, went through the scenarios of section 17.3 from end to end, by the addresses the product has and as the person a page offers the act to. They looked for what lies *between* the pieces, because the inside of each piece had been read before by somebody who did not build it ([IMPLEMENTATION_TRACKER.md](IMPLEMENTATION_TRACKER.md)). A finding counted only with a trial of its own that failed and with the sentence of the specification it broke. Each was then reproduced by somebody else, mended, and given a test that was red before the mending. Everything was tried on invented records: no account was opened, no key asked for and no provider called.

**What came of it.** 37 findings: 2 critical, 16 high, 13 medium and 6 low. All 37 are mended. The two critical ones were amounts of the center itself, a margin and a trial of a price, that came out wrong in a normal month. None let anything of one owner reach another, and none changed anything at a provider or in Odoo. As the center is off until somebody turns it on, nobody had seen any of them.

What each mending holds stands below, with the test that holds it. The states of the requirements stand in [REQUIREMENT_COMPLETION_MATRIX.md](REQUIREMENT_COMPLETION_MATRIX.md).

## What was gone through, and what holds now

### Architecture and integration

Scenario E from end to end (a right that ends, the figures that rest on it, one incident and one task, the new right, the replay), the change of a source from one company to another, two accounts disconnected with every view asked before and after, one case played through the scheduled commands, every interface against the class that is bound to it.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| High | D01.08, D01.14, D11.08.b | Once an account reads again, the piece of work and the incident of its ended right close, by whichever way the new right came | `the_task_is_done_once_the_account_reads_again_by_whichever_way_the_new_right_came` |
| High | D01.14, D11.08.b, S15.2.6 | A store that ended here carries its days until then as before, and a page about them is as ready as it was | `the_past_of_an_account_that_is_left_is_read_as_before` |
| High | D11.04, S3.4.6 | Every type of event that is offered is told by somebody. Money that came with less, or late, is told once with its case and sets off what was chosen for it | `every_type_that_is_offered_is_told_by_somebody`, `a_payout_that_came_with_less_is_told_once_with_its_case_and_sets_off_what_was_chosen`, `money_that_did_not_come_in_time_is_told_as_late_and_what_is_only_on_its_way_is_not` |
| Medium | D11.05.a, T06 | A page about days a store was with another company says so, with the day it came. Those days stay counted with the company that had it | `a_page_about_days_a_store_was_elsewhere_says_so_and_is_no_quiet_month` |

### Finance and accounting

The contribution of an order worked out by hand and asked of the page, many orders in one payment, a payment to its payout, budgets of two companies in two currencies, the edge of a period in Kuwait, one short payout as a case, a loss and an improvement.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| High | D04.05, T07 | A refund a payer tells as a record of its own goes off what its order left, once. One that names no payment makes the sales of its payer unsure and is taken off none | `what_a_refund_gave_back_is_not_waited_for_when_the_payment_itself_does_not_say_it`, `a_refund_that_names_no_payment_makes_the_sales_of_its_payer_unsure` |
| High | D04.05, D05.09, S15.3.1 | One payment for several orders costs each of them its part of the fee and of what was given back, by the open amounts of their invoices, and the parts come to the whole. Where nobody can divide it, the fee is not known | `a_payment_for_two_orders_costs_and_gives_back_what_it_did_and_not_that_for_each`, `the_parts_of_a_payment_come_to_the_whole_of_it`, `a_payment_nobody_can_divide_leaves_its_fee_unknown_for_its_orders`, `one_payment_for_two_orders_pays_each_its_part` |
| Medium | D04.05 | What was lost to a dispute goes off what the order left. One that is not over is named | `a_dispute_that_is_not_over_is_named_and_not_taken_for_nothing` |
| Medium | D05.04, D02.05 | The case of a day at a payer waits for the same amount as the figure beside it | `what_a_refund_gave_back_is_not_waited_for_when_the_payment_itself_does_not_say_it` |
| Medium | D11.03.a, S15.3.1 | A rate keeps the digits that count, however weak the currency, where it is offered, typed and multiplied by | `the_rate_of_a_weak_currency_is_offered_and_taken_with_the_digits_that_count`, `an_amount_times_the_rate_of_a_weak_currency_is_what_the_amount_converts_to`, `a_rate_that_stood_still_makes_no_difference_and_is_read_in_few_digits` |

### Marketing and commerce

Scenario B from end to end, and its pieces varied one by one: tax, cancelled and refunded orders, the fees of a marketplace, a second store; the overview of marketing against the page of selling for the same month; the trials of a price and of a budget with nothing changed.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| Critical | D03.07 | What is left of the sales is one definition on the pages of commerce and of marketing: a cancelled order is in neither part, and what was given back and what was sold are both told without the tax | `an_order_that_was_paid_cancelled_and_given_back_takes_nothing_off_the_others`, `what_was_given_back_and_what_was_sold_are_both_told_without_the_tax` |
| Critical | D04.15, T17 | A trial of a price with nothing changed comes to what was, also where some of the pieces came back | `an_article_sold_as_before_leaves_what_it_left_where_some_came_back` |
| High | D03.03 | A trial of a budget that stays sells and leaves as before, also where the prices bear a tax | `a_budget_that_stays_sells_and_leaves_as_before_where_the_prices_bear_a_tax` |
| High | D03.07 | What a marketplace keeps is a cost of the sale in marketing as it is in commerce | `what_a_marketplace_keeps_is_a_cost_of_the_sale_as_the_goods_are` |
| High | D03.15, T08 | Each store stands with its own last count, and one that was counted empty hides nothing of another | `what_lies_in_one_store_is_there_after_another_was_counted_empty`, `what_is_gone_stays_gone_after_another_store_was_counted`, `an_article_that_lies_in_one_store_was_not_gone_because_another_was_counted_empty` |
| Medium | D03.11 | An experiment that ended before its planned day says so in its record, in the list and in the question to the board | `an_experiment_ended_before_its_planned_day_says_so_in_its_record_the_list_and_the_question` |
| Low | S2.2.6 | An account whose days begin at another hour is named where its days meet those of the company | `an_account_whose_days_begin_at_another_hour_is_named_where_its_days_meet_those_of_the_company` |

### Supply, operations and software companies

The logistics half of scenario C by connector and by file, a lot over five days of looks, a company without Odoo with the bill of its cloud (scenario D), two sources that tell one charge and one plan, a log with holes.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| High | D06.05, S9.1.1, T11 | A consignment that was called off is listed with what was billed for it and is in no sum | `a_consignment_that_was_called_off_is_listed_with_its_bill_and_is_in_no_sum`, `a_consignment_that_was_called_off_sent_nothing` |
| High | S9.1.1, T11 | A consignment is one of an article however many lines or purchases of it stand in it, and the time before is another consignment | `two_purchases_of_an_article_in_one_consignment_are_one_consignment_of_it`, `an_article_on_two_lines_of_an_order_was_bought_once` |
| High | D07.03, D07.06, S15.4.3 | A cost is told of days that were read. A month whose bill has not come has none, and nothing is worked out from it | `a_month_whose_bill_has_not_come_has_no_cost_and_the_month_of_a_bill_has_all_of_it` |
| High | D06.18, T11 | A lot that passed its last day unsold is one open matter until the store no longer counts it | `a_lot_that_passed_its_day_unsold_is_the_same_matter_until_the_store_no_longer_counts_it` |
| Medium | D06.18 | A question about supply is asked by what its answer rests on, so a company that tells of consignments alone hears that goods became dearer | `a_question_about_supply_is_asked_by_what_its_answer_rests_on`, `a_company_that_tells_of_consignments_alone_hears_that_goods_became_dearer` |
| Medium | D07.05, S15.4.3 | What is rented leads to the page that tells of it, and every link inside the center names a page that is there | `what_is_rented_leads_to_the_page_that_tells_of_it`, `every_view_named_in_a_link_is_registered` |
| Medium | D08.04, S11.1.2, T13 | A case of which only the end is told is done and in no time, and the page says how many there are | `a_case_of_which_only_the_end_is_told_is_done_and_says_nothing_of_how_long_it_took` |
| Medium | D07.19, S3.4.7 | What two sources tell under one name is told as one thing or two, from the one to the other, on every page that adds it up | `what_two_sources_tell_under_one_name_is_told_as_one_thing_or_two` |

### Security and privacy

All 294 addresses of the center listed by machine; 202 of them that read, asked as the lowest reader, as a reader with every right to act and none to see an area, and as the readers of two companies one source moved between; requests, files, alerts, search and reports about records their reader may not open.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| High | T20, S15.1.1 | A request tells and offers nothing of a case, a loss or an improvement to whoever may not read that record, at every address where requests are read or answered | `a_difference_with_the_bank_is_told_and_answered_by_those_who_may_read_the_case`, `an_improvement_and_a_loss_are_told_by_no_request_to_whoever_may_not_read_them` |
| High | T20 | The lines of a file are told to whoever brought it in and to those who may read everything in it | `the_lines_of_a_table_are_for_whoever_brought_it_and_those_who_may_read_everything_in_it` |
| Medium | T20 | A case about the books asks for the right to the finances on its page, in the alerts, the reports and the search | `a_case_of_the_books_takes_the_right_to_the_finances_at_every_address` |

### Autonomy of the workforce

Scenarios F and G, the nine tools as the employee of a person whose rights are taken, the 23 playbooks against the register of roles and rights, one question to the assistant with every right taken between two lookups.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| High | D08.18, D10.13 | The options and the money of an improvement are for whoever may read the improvement, also where its request is read | `an_improvement_and_a_loss_are_told_by_no_request_to_whoever_may_not_read_them` |
| Medium | D10.09 | An office names the center a request is of and leads to the page its reader may open | `an_office_names_the_center_a_request_is_of_and_leads_to_the_page_its_reader_may_open` |
| Low | D10.17 | Where the only company in view is turned off, the tools say that the center is off | `without_the_center_or_with_several_companies_in_view_it_is_said_why_nothing_comes` |
| Low | S13.1.3 | A right that is taken away while a model thinks ends its next lookup | `what_was_taken_away_between_two_lookups_ends_the_second` |

### Web, phone and quality

Every address that changes something matched against every call of the web and of the phone, both ways; their bodies against the rules of the server; the roles of the release before against those of today (scenario H); the forms opened and sent on both clients.

| Grave | Requirement | What holds now | Held by |
|---|---|---|---|
| High | D04.06, D11.02, S15.4.1 | The boxes that look for an article, a partner or a consignment send what was typed, and the one place that builds an address refuses what it cannot write | "the words typed for an article are the ones it is looked for by", "the words typed for a consignment are the ones it is looked for by", "a supplier is looked for by the words typed, and the articles a term names by their numbers", "what stands beside an address are words, numbers and lists of them" |
| Medium | D01.12, S18.7 | The page of an account tells the words its connector does not know. What one means goes into the next version as a proposal, on web and phone | `a_new_word_of_a_connector_written_here_becomes_a_proposal_and_changes_nothing_by_itself`, "a word a source uses and nobody described is told, and what it means goes into the next version", "a word nobody described is told, and what it means goes into the next version" |
| Medium | S15.1.10 | Whoever administers the platform stops one provider or everything for every company on the page of the stops, and lets it go on there | "whoever administers the platform stops a provider for every company, and lets it go on", "reading is stopped for every company, and goes on, by whoever administers" |
| Low | S15.4.1 | A number goes as it was typed, so that what is no number is told and not taken for an empty box | "a whole number is sent as one, and anything else as it was typed", "a share at which to warn goes as it was typed, and is left out only where nothing was", "how many people a team has goes as it was typed", "how long something is kept is sent as it was typed, so that the server refuses what is no number" |
| Low | S15.4.5 | What waits for a second person leads its reader to where they may answer: the legal center, or the tower | "whoever may answer a request of the center is led to it, with the legal center and without", "what waits leads whoever has no legal center to what waits for them in the tower" |
| Low | D01.04, D01.14 | A box that may stay empty is left empty, and one that is needed is not | `a_box_that_may_stay_empty_is_left_empty_and_one_that_is_needed_is_not` |

## Left as it is, with the reason

- **The way of one sale shows the whole of a payment that several orders share**, because that is the record the payer keeps. What one order bears of it stands in what the order left.
- **A refund a payer tells without naming its payment** makes the earlier sales through that payer in that currency unsure, and that can be many. It is taken off none of them.
- **PayPal and MyFatoorah do not tell how a dispute ended.** Such a loss is named as not known, and no amount is made of it.
- **The cost of an article in the contribution of an order** is the one the store or the books tell, and the page says so. What a piece came to on its way here stands in Supply.
- **The days a store was with another company stay counted there**, also where it had been given to that company by mistake. That each day counts with the company that held the source is a written rule, and moving a past is a change to a calculation: a question to the owner ([OWNER_DECISIONS.md](OWNER_DECISIONS.md), 16). The page of the new company says from which day on it tells.
- **The tax on a payment fee**: the treasury tells what the payer kept, tax and all, and the contribution of an order is told without tax. Whether that tax is a cost, where nobody can claim it back, is a question to the owner ([OWNER_DECISIONS.md](OWNER_DECISIONS.md)).

## What nobody tried

- A real provider, a real Odoo or a real model, and a real person at the pages.
- Figures of money for a company whose day begins at another hour than that of Kuwait, beyond the tests of the periods.
- One bill two companies of the group share, and both claim a saving of.
- A company changed while an answer is still on its way.
- The phone on a device: its screens were opened and pressed by the tests and by the walk through the app, not in a hand.
