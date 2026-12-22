<?php

declare(strict_types=1);

/*
 * What the compliance calendar, regulatory monitoring and the evidence register say to a reader.
 */
return [
    'notice_needs_no_answer' => 'This notice is news. There is nothing in it to take on.',

    // Why an obligation's status is what it is.
    'because' => [
        'the_rule_does_not_reach_it' => 'The rule in force does not apply to this entity.',
        'an_exemption_lets_it_go' => 'An approved exemption releases this entity from the duty.',
        'nobody_could_tell_whether_it_applies' => 'Something the rule needs to know is missing, so nobody can say yet whether the duty applies.',
        'its_rule_is_not_approved' => 'The rule version behind this duty is not approved, so nothing can be concluded from it.',
        'its_rule_was_withdrawn' => 'The rule version behind this duty was withdrawn after it was published.',
        'its_rule_does_not_cover_the_period' => 'The rule version behind this duty was not in force for this period.',
        'it_names_no_rule' => 'No rule version is recorded behind this duty.',
        'accepted_evidence_shows_it_was_not_met' => 'Accepted evidence shows that the duty was not met.',
        'accepted_evidence_shows_it_was_met' => 'Accepted evidence shows that the duty was met.',
        'evidence_awaits_a_decision' => 'Evidence has been recorded and nobody has accepted or refused it yet.',
        'the_evidence_expired' => 'The evidence that was accepted has expired.',
        'the_rule_changed_since_the_evidence_was_accepted' => 'The rule changed after the evidence was accepted, so the evidence no longer answers it.',
        'the_file_behind_the_evidence_changed' => 'The file behind the accepted evidence is gone or is no longer the one that was read.',
        'its_date_passed_and_nothing_shows_it_was_met' => 'The due date has passed and nothing accepted shows that the duty was met. That is not proof that it was missed.',
        'its_date_is_near_and_nothing_shows_it_was_met' => 'The due date is near and nothing accepted shows that the duty was met.',
        'threshold_forecast_to_be_crossed' => 'The duty does not apply today. A forecast says the threshold behind it is about to be crossed.',
        'nothing_shows_it_was_met_yet' => 'The duty applies and nothing accepted shows yet that it was met.',
        'nothing_shows_it_was_met_and_no_date_is_known' => 'The duty applies, nothing accepted shows that it was met, and no due date is known.',
        'an_approved_override' => 'A person replaced the worked-out status, with a reason and an approval.',
    ],

    'rule_standing' => [
        'in_force' => 'Approved, and in force for this period.',
        'stated_by_hand' => 'Recorded by hand. Its stated origin stands where a rule would.',
        'not_approved' => 'Not approved.',
        'withdrawn' => 'Withdrawn after it was published.',
        'outside_its_dates' => 'Not in force for this period.',
        'names_no_rule' => 'No rule version is recorded.',
    ],

    'evidence_standing' => [
        'stands' => 'Accepted, and still proves it.',
        'awaiting_a_decision' => 'Waiting for somebody to accept or refuse it.',
        'rejected' => 'Refused. It proves nothing.',
        'replaced' => 'Replaced by a later version.',
        'withdrawn' => 'Accepted once and taken back.',
        'expired' => 'Accepted, and expired since.',
        'rule_changed' => 'Accepted under a rule that has changed since.',
        'file_changed' => 'The file is not the one that was accepted.',
        'file_gone' => 'The file that was accepted is no longer held.',
    ],

    // What was missing when a duty could not be decided.
    'gap' => [
        'nobody_recorded_it' => 'Nobody has recorded this for the entity.',
        'recorded_but_not_verified' => 'It is recorded and nobody has verified it, so no rule may rely on it.',
        'the_recorded_fact_does_not_answer_this_input' => 'It is recorded without the detail this rule reads.',
        'the_recorded_figure_is_not_exact' => 'The recorded figure is a range or an estimate, and this rule compares an exact one.',
        'the_entity_has_several_and_the_rule_reads_one' => 'The entity has several of these and the rule was written to read only one.',
        'the_record_states_no_order_for_this_kind' => 'The rule compares these values as if they had an order, and they have none.',
        'this_kind_records_one_state_and_not_a_set' => 'The rule expects a list here and the record holds one value.',
        'no_recorded_fact_answers_this_type' => 'The rule asks for a kind of value that no recorded fact can give.',
        'no_recorded_fact_states_this_unit' => 'The rule compares in a unit that no recorded fact is stated in.',
        'input_declares_no_known_fact_key' => 'The rule names a fact this platform does not know.',
        'the_rule_does_not_say_which_figure_it_means' => 'The rule compares a figure and does not say which one.',
        'the_rule_does_not_say_over_what_window' => 'The rule compares a figure and does not say over which months.',
        'no_computed_figure_answers_this_type' => 'The rule asks a computed figure for a kind of value it cannot give.',
        'this_platform_does_not_compute_that_figure' => 'The rule names a figure this platform does not work out.',
        'this_platform_cannot_place_that_window_on_a_date' => 'The rule names a window of time this platform cannot place on a date.',
        'this_question_is_not_asked_of_a_sale' => 'The rule asks this of a single sale and it is being read for a whole entity.',
        'nobody_supplied_it' => 'The rule waits for somebody to supply this by hand, and a scheduled reading has nobody to ask.',
        'what_was_read_does_not_fit_the_rule' => 'What was read is not in the form the rule expects.',
        'the_stored_rule_could_not_be_evaluated' => 'The approved rule could not be run as it is written.',
        'no_company_is_linked_to_this_entity_with_a_verified_link' => 'No company is linked to this entity with a verified link, so its books cannot be read.',
        'this_entity_states_no_currency_and_its_companies_do_not_agree' => 'The entity states no currency and its companies use different ones, so their figures cannot be added.',
        'the_figures_could_not_be_stated_in_one_currency' => 'An exchange rate is missing, so the figures cannot be stated in one currency.',
        'no_fiscal_period_is_recorded_for_this_entity' => 'No financial year is recorded for this entity.',
    ],

    // Why a duty that applies has no due date.
    'no_date' => [
        'the_filing_rule_names_no_dating_rule' => 'The filing rule does not name the rule that dates it.',
        'the_dating_rule_has_no_version_in_force' => 'The rule that dates this filing has no approved version for the period.',
        'the_dating_rule_does_not_cover_this_entity' => 'The rule that dates this filing does not cover this entity.',
        'the_dating_rule_is_undecidable' => 'The rule that dates this filing needs something nobody has recorded.',
        'the_anchor_is_not_one_this_platform_can_place' => 'The rule counts from an event this platform cannot place on a date.',
        'the_anchor_date_is_not_on_record' => 'The date the rule counts from is not recorded.',
        'no_jurisdiction_in_the_chain_states_a_timezone' => 'No time zone is recorded for the jurisdiction or for those above it.',
        'the_obligation_has_no_period_end' => 'The rule counts from the end of a period, and this duty has none.',
        'the_obligation_has_no_period_start' => 'The rule counts from the start of a period, and this duty has none.',
        'the_entity_has_no_recorded_fiscal_period' => 'The rule counts from the end of the financial year, and none is recorded for this entity.',
        'no_registration_in_this_jurisdiction_states_a_date' => 'The rule counts from the registration date, and no registration here states exactly one.',
        'the_entity_has_no_recorded_formation_date' => 'The rule counts from the formation date, and none is recorded for this entity.',
    ],

    // Whose move it is.
    'remedy' => [
        'record_it' => 'Record it on the entity, with where it came from.',
        'verify_it' => 'Somebody who can vouch for it has to verify the record.',
        'complete_it' => 'Complete the record with the exact detail the rule reads.',
        'link_a_company' => 'Link the entity to its company and have the link verified.',
        'state_the_currency' => 'State the entity\'s own currency.',
        'add_the_rate' => 'Add the missing exchange rate for the period.',
        'correct_the_rule' => 'The rule has to be corrected and approved again. Nothing recorded on the entity will answer it.',
        'approve_a_rule' => 'A rule for these dates has to be reviewed and approved.',
        'state_the_time_zone' => 'Record the time zone of the jurisdiction.',
    ],
];
