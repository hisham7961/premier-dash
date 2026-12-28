# What the sources said, and what stands of it

Every source tells its things in the fields of `Fabric\Datasets\Datasets` (in words: `DATASETS.md`). Each state it tells is kept once in `fabric_records`; what holds now stands in a table of its own for each dataset, and what belongs to it (a line, a cost, an event) in a table below that. Every row names its company and its source together with one key, a part its parent as well, so the database refuses a row that mixes two.
Only `Fabric\Intake\Intake` writes here. A model of a fact and of a record cannot be saved, and the database refuses to change or to delete a record.

| What | Tables |
|---|---|
| Each state of each thing as it was told: its key, the moment of the source and ours, its digest, the declared fields, who read it in which version and in which run, and whether it holds now. The body of one that is gone is empty | `fabric_records` |
| Selling | `fabric_orders`, `fabric_order_lines`, `fabric_returns`, `fabric_return_lines`, `fabric_listings`, `fabric_promotions` |
| Being paid | `fabric_charges`, `fabric_refunds`, `fabric_disputes`, `fabric_payouts`, `fabric_payout_items` |
| At the bank. The text of a movement is sealed and read with a right of its own | `fabric_balances`, `fabric_movements` |
| On the way and in store | `fabric_parcels`, `fabric_parcel_events`, `fabric_stock`, `fabric_supplies`, `fabric_supply_lines`, `fabric_freights`, `fabric_freight_lines`, `fabric_freight_costs`, `fabric_defects` |
| Being found | `fabric_campaigns`, `fabric_creatives`, `fabric_ad_days`, `fabric_ad_claims`, `fabric_web_days`, `fabric_search_days` |
| Subscribers, systems and work | `fabric_subscriptions`, `fabric_plans`, `fabric_bills`, `fabric_cost_lines`, `fabric_usage_days`, `fabric_service_checks`, `fabric_incidents`, `fabric_resources`, `fabric_work_items`, `fabric_case_events` |
| What the digests of a company's persons are made with, sealed. It outlives a new key of the platform, so a customer stays the same one | `fabric_person_keys` |
| For how long a company keeps what a dataset told, each choice with its reason and who made it | `fabric_keep_rules` |
| The books of another program, as a file or a connection told them | `fabric_ledger_balances`, `fabric_ledger_entries`, `fabric_ledger_lines` |

## Which state holds

| It comes | Then |
|---|---|
| with a later moment of the source | it holds |
| with an earlier one | it is kept as a record and changes nothing that stands |
| with the same moment and other fields | the one that came later holds, and `Fabric\Contracts\NotesAConflict` is told. The same two again are nothing new; only a reading made to compare says again which holds |
| without a moment | the one that came later holds; one that is played again does not |
| with the same fields | nothing is written, except that the source stood by it later |
| missing from everything the source has of a span | it is gone, counted by the days of the source's own clock. Read again, or in the next whole file, it is back. What a message brought in while the source was read is not missing |
| gone once more, with a later moment | the later deletion holds, against every state from before it too |
| silent of a field, of its lines or of a field of a line | that stays as it was. One that tells it empty takes it away. An older row is filled with what was known then, and not with what came since |

An amount is kept as told in the record and with six places in the fact. A row without a currency takes that of its source, one without both is turned down. A fact of a thing that stands (an offer, a campaign, a plan) has the day it was last told; a promotion without a beginning has that day too.

## Persons

A person is a letter and 64 signs: `e` an e-mail address, `t` a telephone number, `a` a bank account, `s` a number of one shop, `x` nobody any more. A number of a shop is made one of its source by the intake, because `1001` is somebody else in every shop. What is not such a digest is turned down (`person_in_clear`); an address or a telephone number inside a text is taken out of it. A dash, a nought or a word for nobody makes no digest, and nobody is forgotten by one. A key somebody is reached by is turned down. A name inside a sentence cannot be seen by a machine: a manifest takes no field of free words that it does not need.

## Keeping and forgetting

Nothing goes before a person with `enterprise.administer` chose for how long. The longest rule holds (`Fabric\Contracts\SaysHowLongToKeep`), and what something rests on stays (`Fabric\Contracts\HoldsFacts`; a closed and approved period answers already). `premier:fabric-clear` runs each night, takes a dated fact away with all its states, a standing one only once it is gone, and writes on the trail what went, by whose rule and what was held. While the center is off for a company, or for all, nothing of it goes: its rule waits, and holds again from the first night after the center was turned on. What is older than a company keeps is not taken in again, except news of a thing that stands here. A thing that lasts (a subscription, a dispute, a parcel: `GOES_ON` in `Datasets`) stays while it goes on and is as old as its end.
`Fabric\Keep\Forget` puts one digest made of nothing in place of a person in every fact and state of a company; the trail holds how many rows and not who.

## What holds it

| What is held | Test |
|---|---|
| Definition, table, model and words agree, field by field | `EveryDatasetHasItsTableTest::every_field_is_a_column_of_its_kind_and_every_column_a_field` |
| Twice, late, in any order, by a poll and a message: one fact, one record of each state | `TheSameIsTakenInOnceTest::in_whatever_order_the_pages_come_the_newest_state_stands_and_each_state_is_kept_once`, `TheSameIsTakenInOnceTest::one_number_in_two_shops_and_two_companies_is_three_things`, `TwoAtOnceTakeTheSameInOnceTest::two_workers_with_the_same_orders_and_one_newer_state_leave_one_fact_and_one_state_of_each` |
| What a row is silent of stays, in its own currency; what it tells empty does not | `WhatARowIsSilentOfStaysTest::a_field_stays_until_it_is_told_otherwise_and_one_that_is_told_empty_is_unknown`, `WhatARowIsSilentOfStaysTest::an_amount_stays_in_the_currency_it_was_told_in_or_it_does_not_stay` |
| What goes on is not cleared away, and what stands hears how it went | `KeepingAndForgettingTest::what_goes_on_stays_and_is_as_old_as_its_end`, `KeepingAndForgettingTest::what_stands_goes_on_hearing_how_it_went` |
| What is not an amount is turned down and never a nought | `ARowIsReadStrictlyTest::what_was_not_told_is_not_a_nought` |
| A page that puts a person everywhere leaves no trace of one | `NobodyIsKeptByNameTest::a_hostile_page_leaves_no_trace_of_a_person`, `NobodyIsKeptByNameTest::the_text_of_a_bank_is_sealed_left_out_and_opened_with_a_right_of_its_own` |
| What stood on a day, and only for the company in scope | `WhatStoodThenAndWhoseItIsTest::facts_and_states_are_read_inside_the_company_in_scope_whatever_is_asked_for`, `WhatStoodThenAndWhoseItIsTest::the_database_takes_no_fact_and_no_part_of_another_company` |
| Keeping, holding and forgetting, and who may ask for it | `KeepingAndForgettingTest::the_longest_rule_holds_and_what_something_rests_on_stays`, `WhoChoosesHowLongTest::whoever_runs_the_center_of_a_company_chooses_for_it_and_for_no_other` |
| The tables go and come back with rows in them | `TheTablesGoAndComeBackTest::with_rows_in_them_the_tables_go_and_come_back_as_they_were_and_the_sources_stay` |
