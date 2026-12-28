# How far the data can be trusted

Who is believed for a fact, what contradicts, what changed at a source, how whole and how fresh a kind of data is, and where a figure comes from. Nothing here corrects a record: what a source told stays as it was told, and the figure says what stands in its way.

| What | Tables |
|---|---|
| Who is believed for a fact of a company from a day on: proposed by one, decided by another, each a version of its own, with the figures of a month as they were and would be | `fabric_authorities` |
| The sources, or accounts of the books, that decision names | `fabric_authority_voices` |
| What is expected of a dataset of a company: whole since when, how fresh, which difference is let pass; approved and versioned the same way | `fabric_trust_targets` |
| Two records that say different things: the fields with both values (of a person only that they differ), whether a figure rests on it, and the answer | `fabric_conflicts` |
| A field that vanished, a word nobody knows, a day far from the usual: from when, how much of it, and who looked | `fabric_drifts` |
| Each figure of a report as it was told: version of the rule, value, who was believed, and the last record there was | `fabric_told_figures` |

## Who is believed

`Fabric\Authority\Facts` names the facts and which source is the usual one for each. `for` of `Authorities` answers for a company, a fact and a day; `ApprovedVoices` hands it to every figure (`Intelligence\Told\SaysWhoSpeaks`). Without a decision the usual one speaks and is told as "usual, not approved".

What was decided for a source holds as long as the source is here. From the day it ended on the usual ones speak again, and the page and the quality center ask for somebody to decide. A source that came after a decision is not counted on its days and is named on the figure; one that was there and passed over is not.

Among the usual ones (`Fabric\Authority\UsualOnes`) a source that is believed sooner, as a payment account is before a shop, takes the word from the first day it is read from and told anything of the fact on. The days before stay with whoever told them. On the days of a closed period those speak that were there when it was closed; whoever joined since is named and not counted.

A change is proposed with a reason, waits in the approval center as `enterprise.authority.approve`, and is decided by somebody else. It takes the days it names and leaves the others as they were. A day of a closed month is never among them, neither when it is asked nor when it is approved. What the figures of a chosen month are and would be is worked out before anybody is asked and kept with the proposal; whoever may not see a figure is told how many were left out.

## What contradicts and what changed

One source that says two things for one moment is found as it is taken in; two that tell one order, payment or message otherwise once `links` has tied them, each hour by `premier:trust-look`. A difference is material where a figure uses the field and it is larger than what was agreed to let pass. The later one counts, both stay, and the figures that use the field say so for the days it is about. The answer (`counts`, `other`, `neither`) is kept beside them. Found wrong, the mark stays until the source tells it right.

After each reading its shape is compared with what the source told before. A field that was told as a rule and is gone lowers the figures that use it from that day on, and where nothing of it is left there is no figure and never a nought. Words and states nobody knows, and days the detector of `Intelligence` finds far from the usual, are asked about until somebody looked. A vanished field comes back only by being told again.

Every tied pair is looked at, however many there are. A question ends as "they agree again" only where both are there and tell the same; two that turn out not to be one order end as that. The same two values for a later moment of one source are a new question. Where another source is believed the pair is turned round and the answer goes with it. What is let pass today is asked of what was found before, once it was approved and each hour. Only a reading of the days on which a field was gone can bring it back: older months, read later, say nothing about it.

## How far it can be trusted

`Fabric\Trust\Trust`, `of(company, dataset)`, answers five shares, each with what it is a share of, or with why there is none:

| Share | Of |
|---|---|
| completeness | the days since the one that was agreed on; without it there is no share |
| validity | the rows that came |
| freshness | the sources that are read, by what was agreed or by their own rhythm |
| uniqueness | the facts, where two sources tell the same |
| consistency | what could be tied to its other side; without it the things two sources tell, each counted once |

A share is cut off and never rounded up, and has no more digits than its count carries. The state is the worst that holds: unavailable, conflicting, stale, incomplete, inferred, estimated, verified.

## Where a figure comes from

`Fabric\Lineage\Lineage`, `of(FigureReference, reader)`, answers the rule and its version, each source with the approval by which it is believed and its holes, and page by page the records: when the source said it, when it was taken in, by what, under which mapping. It is a page (`data.figure_origin`) and an address (`GET views/figures/{figure}/trace`).

A report that was made keeps what it said. `data.report_made` sets each figure beside what it would be today and says why it is another one: records were read again, came late, another source is believed, or the rule changed.

What is kept is what the engine answered while the file was written, with who was believed then. Where a file told several companies together, what each of them came to is worked out right after and the page says so.

## Addresses (of a company; `enterprise.view_trust`, to propose and to answer `enterprise.set_authority`)

`GET trust/authorities`, `POST trust/authorities/preview`, `POST trust/authorities`, `GET trust/targets`, `POST trust/targets`, `GET trust/conflicts`, `GET trust/conflicts/{id}`, `POST trust/conflicts/{id}/decide`, `GET trust/drifts`, `POST trust/drifts/{id}/look`. The quality page has eight conditions of the same readings (`Quality\Checks\ConnectedSources`), each with who answers for it, what was expected and where it is mended.

## What holds it

| What is held | Test |
|---|---|
| The usual one is told as that; a change in the middle of a month; two facts with different speakers in one figure | `WhoIsBelievedTest::until_somebody_decides_the_usual_ones_speak_and_are_told_as_such`, `WhoIsBelievedTest::a_change_in_the_middle_of_a_month_counts_from_its_day_on`, `WhoIsBelievedTest::two_facts_with_different_speakers` |
| The approval by the proposer is refused; a closed month is never touched; before and after; only a source of this company | `WhoIsBelievedTest::nobody_approves_what_they_proposed_themselves`, `WhoIsBelievedTest::a_closed_month_is_never_touched`, `WhoIsBelievedTest::a_month_that_was_closed_since_stops_the_approval`, `WhoIsBelievedTest::the_figures_of_a_month_are_shown_before_and_after_and_nothing_of_it_is_kept`, `WhoIsBelievedTest::only_a_source_of_this_company_that_tells_of_it_can_be_chosen` |
| A decision and the end of its source; who came later; whose the days before a payment account are; a closed month | `WhoIsBelievedTest::an_approved_shop_is_believed_as_long_as_it_is_here_and_the_usual_ones_after_it`, `WhoIsBelievedTest::a_shop_that_came_after_the_decision_is_named_and_one_that_was_passed_over_is_not`, `WhoIsBelievedTest::a_payment_account_takes_the_word_from_its_first_day_on_and_leaves_the_days_before_to_the_shop`, `WhoIsBelievedTest::the_figures_of_a_closed_month_stay_whoever_joins_later` |
| How a question goes on and how it ends | `TwoThatContradictTest::what_is_let_pass_today_is_asked_of_what_was_found_before`, `TwoThatContradictTest::the_same_two_words_for_a_later_moment_are_asked_about_anew`, `TwoThatContradictTest::an_answer_stays_with_the_shop_it_was_given_for_when_another_one_is_believed`, `TwoThatContradictTest::two_that_turn_out_to_be_two_orders_are_not_said_to_agree`, `TwoThatContradictTest::every_pair_is_looked_at_and_one_stays_open_however_many_there_are` |
| A field that vanished lowers what uses it and nothing else, and is never a nought | `WhatStandsInTheWayOfAFigureTest::a_field_that_vanished_lowers_what_uses_it_and_nothing_else`, `WhatStandsInTheWayOfAFigureTest::where_nothing_of_it_is_told_any_more_there_is_no_figure_and_never_a_nought` |
| What brings a field back, and what does not | `WhatStandsInTheWayOfAFigureTest::looking_does_not_bring_a_field_back_and_telling_it_again_does`, `WhatStandsInTheWayOfAFigureTest::older_months_do_not_bring_a_field_back`, `WhatStandsInTheWayOfAFigureTest::a_field_that_came_back_and_goes_again_is_asked_about_again` |
| States and days nobody has looked at; told once | `WhatStandsInTheWayOfAFigureTest::a_state_nobody_has_seen_is_asked_about_and_lifted_once_somebody_looked`, `WhatStandsInTheWayOfAFigureTest::a_day_far_from_the_usual_is_asked_about_and_only_that_day_is_lowered`, `WhatStandsInTheWayOfAFigureTest::a_changed_shape_is_told_once_to_whoever_may_see_it` |
| Both records stay; what an answer does; what may be let pass; what is of a person | `TwoThatContradictTest::one_source_that_says_two_things_for_one_moment_is_kept_with_both`, `TwoThatContradictTest::found_wrong_the_figure_stays_marked_until_the_source_tells_it_right`, `TwoThatContradictTest::a_difference_that_was_agreed_to_let_pass_lowers_nothing`, `TwoThatContradictTest::what_is_of_a_person_is_said_to_differ_and_not_how` |
| Nobody sees the number of another company's contradictions | `TwoThatContradictTest::the_reader_of_one_company_sees_no_number_of_another`, `WhatStandsInTheWayOfAFigureTest::nobody_sees_what_another_company_waits_for`, `WhatSourcesLackTest::nobody_is_told_of_the_company_of_another_nor_without_the_right` |
| No whole, no share; no more digits than the count; every state reached and told in both languages; three moments apart | `HowFarItCanBeTrustedTest::without_a_whole_no_share_is_told`, `HowFarItCanBeTrustedTest::a_share_is_no_surer_than_its_count`, `HowFarItCanBeTrustedTest::every_state_is_reached_and_told`, `HowFarItCanBeTrustedTest::the_last_attempt_the_last_success_and_the_newest_at_the_source_stand_apart` |
| Agreement is measured among what two tell, each thing once; a dataset of two facts waits for both | `HowFarItCanBeTrustedTest::agreement_is_measured_among_what_two_tell_and_nothing_else`, `HowFarItCanBeTrustedTest::what_tells_two_facts_waits_until_somebody_is_approved_for_both` |
| From a figure to its records; no origin without the right to the figure; an older report after a replay | `WhereAFigureComesFromTest::a_figure_leads_to_its_rule_its_sources_and_its_records`, `WhereAFigureComesFromTest::whoever_may_not_read_the_figure_is_told_no_origin_and_no_company_reaches_another`, `WhereAFigureComesFromTest::a_report_stays_as_it_was_and_says_what_it_would_be_after_a_replay` |
| Each window counts its own records; a report is held to what its file was told | `WhereAFigureComesFromTest::each_window_of_an_authority_counts_the_records_of_its_own_days`, `WhereAFigureComesFromTest::a_report_is_held_to_what_its_file_was_told_and_not_to_what_came_after`, `WhereAFigureComesFromTest::what_a_file_told_of_several_companies_together_is_said_to_be_worked_out_later` |
| The conditions of the quality page, and that not known is not clean | `WhatSourcesLackTest::each_lack_is_counted_with_whose_it_is_and_the_way_to_mend_it`, `WhatSourcesLackTest::what_nobody_counted_is_not_known_and_never_clean` |
| Ten sources with a million rows within two seconds | `TenSourcesAndAMillionRowsTest::the_pages_answer_within_two_seconds` |
| The pages | `pages/enterprise/trust/trust.test.mjs` and `enterprise_trust_test.dart` |
