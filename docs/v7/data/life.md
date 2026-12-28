# The life of an account (`life`)

An account goes from its first page to its last day by moves of a person. A provider can make its state worse, never better. `Connect\Life\AccountDesk` is the only writer: `Moves`, `Versions` and `Budgets` go through it, the row is held, and the version somebody saw (`lock_version`) is compared. Of two people who act at once the second is told that somebody was faster (409).

| What | Tables |
|---|---|
| A sum for a month that somebody proposed for asking an account that costs, why, and who approved it. One in force and one that waits at a time; it ends with its account | `connect_budgets` |
| What the questions of a month came to, worked out from the price of the manifest, by account and currency. Never what the provider billed | `connect_spendings` |

Beside these an account carries `proven_at` (a page came with this right, these settings and this version), `rights_allowed` (how far a right may reach by the word of a person) and `version_before` (where one step leads back to). What a person confirmed of a page stands in `connect_evidence`, each move in `connect_changes`.

## The moves

| Move | Holds only when | What comes of it |
|---|---|---|
| `test` | the account has a right and a source with a company | One page, shown and kept nowhere. The account is `tested`. A report the provider is still writing is no page: nothing is proven, and the next try asks for the same report |
| `confirm` | that page came in the last 24 hours by this very version, with these settings and this right, with rows; whoever says it had it brought and saw the rows | Proof of the kind `sandbox` or `live`. A page of an account whose settings said that it was a trial is never `live` |
| `activate` | a page came, and a source is some company's | Read by its rhythm |
| `pause`, `resume` | a reason; the right still holds | It stands as it stood before the pause, and is read only if it was read. Where the right ended meanwhile it stands at `needs_authority`, and where no source is a company's any more at `tested` |
| `rotate`, `renew` | a password | The new right is looked into and tried at once. `stopped` says why the account waits instead. What was missed is read from where it broke off. An account somebody had paused stands paused again |
| `allow` | the right to approve connectors, a password, the very list that was shown | A right that reaches further than agreed holds from then on. Without that, the same key given again is looked into first and stops again |
| `move_version`, `back_version` | the digest of what was shown; a page comes by that version | See below |
| `disconnect`, `retire` | a password, a reason; for `retire` a connector that is not kept up | Secrets are destroyed, waiting readings end, messages are read no more, sources end. The answer says how to end the right at the provider as well |

`GET accounts/{account}/life` tells in `may` which of them are open to whoever asks. A page draws its buttons from that and from nothing else.

## When a right ends

A right whose last day is known is told thirty days, seven days and one day before, once each (`premier:connect-rights`). When it has ended the account stops, one incident and one piece of work (`enterprise.renew_right`) are opened however many readings met it, and what rests on the source says how far it was read. The new right closes both once the account reads with it, by whichever way it came: pasted at once, by the steps of connecting, or from the page of the provider (`ARightThatEndsAndComesBackTest::the_task_is_done_once_the_account_reads_again_by_whichever_way_the_new_right_came`). It is told once for each end; a right that is only exchanged ends nothing and recovers nothing.

What a provider says of a key that was replaced while it was asked is said of that key only: the account stays as it is, and the reading or the message asks again with the new one (`right_replaced`).

## From one version to the next

Nobody goes over by itself. What it would mean is shown first: the contract held now over the invented answers of the connector, every difference, what is asked otherwise, and which of the kept records would be read otherwise. Moving changes no record. What was read before is read again only by the replay of `runs`, on a person's word, and nothing is there twice. A reading under way ends as `version_changed`; a list that is asked otherwise begins anew.

One step back keeps an account going only where a page had come by that version with these settings and this right. Otherwise it is `authorised` until somebody tries it.

A word nobody described is set aside, told once, and offered with what it could mean. For a connector written here a person takes it into the next version, which somebody else approves.

## One thing is read once

`sources.is_one_everywhere` of a manifest says that the key of a source names one thing at the provider whoever asks.

- While one is given, a second one is not (`read_already`), in this company or another. The one that stands is named only to whoever may see its company.
- Connected again after its account ended, it goes on in the same row for the same company, so no order is there twice. Another company gets a row of its own.
- Where the key says nothing beyond its account, one of the same name and currency is shown and a person decides: `looks_like_one` (read now; `is_another`), `was_read_before` (its account is over; `goes_on_from` with its id, or `is_another`).

## What asking may cost

Without a sum somebody else approved (`enterprise.asking.budget`), questions that cost are not asked. Each is counted before it leaves, in one statement, so two at once cannot both take the last of it. A reading that ran out of its sum keeps its place and goes on in the next month or with the next sum.

## A diagnosis

Words of ours, days, versions and counts, in JSON. No secret and no mark of one, no address, no name, no setting, no digest of a person, and nothing a provider said but a word that looks like one of a list. It is shown before it is taken, and leaves by the policy for files of the company.

## Held by tests

| What | Test |
|---|---|
| The same key given again after a stop for its reach | `ARightThatEndsAndComesBackTest::a_right_that_was_stopped_for_how_far_it_reaches_is_looked_into_again_when_the_same_key_is_given` |
| A late answer to a key that was replaced | `ARightThatEndsAndComesBackTest::what_is_said_of_a_key_that_was_replaced_meanwhile_ends_nothing_and_the_reading_goes_on_with_the_new_one` |
| A pause outlives a new right | `ARightThatEndsAndComesBackTest::a_new_right_lets_nothing_go_on_that_somebody_had_paused` |
| What a page proves, and by whose word | `FromTheFirstPageToTheLastDayTest::a_page_of_a_trial_proves_a_trial_and_none_is_proof_once_the_account_is_another`, `FromTheFirstPageToTheLastDayTest::only_whoever_had_a_page_brought_and_saw_its_rows_says_that_it_is_right` |
| One step back without a page by that version | `FromOneVersionToTheNextTest::one_step_back_goes_on_only_where_that_version_had_read_with_this_right` |
| An account of another company is not there, and whoever may only look moves nothing | `FromTheFirstPageToTheLastDayTest::an_account_of_another_owner_is_not_there_and_whoever_may_only_look_moves_nothing` |
| A token that ends between two pages; renewed without doubles; one incident, one task | `ARightThatEndsAndComesBackTest::a_token_that_ends_between_two_pages_stops_all_of_it_and_a_new_one_restores_it_without_doubles` |
| Two who renew at once; more scopes than agreed | `ARightThatEndsAndComesBackTest::of_two_people_who_renew_at_the_same_moment_one_is_told_that_somebody_was_faster`, `ARightThatEndsAndComesBackTest::a_right_that_reaches_further_than_agreed_waits_for_whoever_approves_connectors` |
| A version that changes what was read; back after new rows | `FromOneVersionToTheNextTest::a_version_that_would_change_what_was_read_says_so_first_and_can_be_gone_back_from` |
| Ending with 400 readings in the line | `AnAccountIsLeftTest::four_hundred_readings_in_the_line_end_at_once_and_none_of_them_asks_anything` |
| One shop is counted once, and never told across companies | `OneThingIsReadOnceTest::a_shop_that_is_connected_again_goes_on_where_it_ended_and_no_order_is_there_twice`, `OneThingIsReadOnceTest::what_another_account_reads_is_not_given_a_second_time_and_whose_it_is_is_told_only_to_whoever_may_see_it` |
| What asking costs, and two at once | `WhatAskingMayCostTest::without_a_sum_nothing_that_costs_is_asked_and_with_one_each_question_is_counted_before_it_leaves`, `WhatAskingMayCostTest::two_questions_at_the_same_moment_do_not_both_take_what_is_left_for_one` |
| A diagnosis without anything of anybody; words of every refusal | `WhoeverHelpsTest::a_diagnosis_holds_no_secret_no_mark_of_one_no_address_and_no_name`, `WhoeverHelpsTest::the_words_of_every_refusal_are_there_in_both_languages` |
