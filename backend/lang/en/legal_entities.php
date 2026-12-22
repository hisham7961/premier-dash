<?php

declare(strict_types=1);

/**
 * What a company's record says when it cannot take something, one sentence for each reason.
 *
 * The key is the part of the problem before the colon. What follows it is the field, and the client
 * puts the sentence beside that field.
 */
return [
    'not_saved' => 'Nothing was saved. Some of this needs another look.',
    'not_found' => 'That record was not found.',

    'problems' => [
        // What any field can say.
        'missing' => 'This is needed.',
        'unexpected' => 'This is not something recorded here.',
        'unknown' => 'Nothing you can open matches this.',
        'unknown_fact_key' => 'This kind of fact is not recorded here.',
        'malformed' => 'This is not written the way it has to be.',
        'not_text' => 'This has to be words.',
        'too_long' => 'This is too long.',
        'not_on_the_list' => 'Choose one from the list.',
        'not_yes_or_no' => 'Answer yes or no.',
        'out_of_range' => 'This is outside what is possible.',
        'too_precise' => 'This has more decimal places than are kept.',
        'not_an_amount' => 'This is not an amount.',
        'not_a_reference' => 'This does not point at a record.',
        'not_a_country_code' => 'This is not a country.',
        'not_a_currency_code' => 'This is not a currency.',
        'not_a_date' => 'This is not a day.',
        'not_an_address' => 'This is not an email address.',
        'not_four_characters' => 'Give the last four characters and no more.',
        'no_such_day_in_that_month' => 'That month has no such day.',
        'out_of_order' => 'This day comes before the one it has to follow.',
        'not_yet' => 'This day has not come yet.',

        // Since when, on whose word, by which decision.
        'not_recordable_by_a_person' => 'A person says what they know or what they checked. This says a model found it.',
        'that_decision_cannot_cause_this' => 'That decision is about something else.',
        'act_is_not_recorded' => 'That decision is not on record as standing.',
        'needs_a_reason_or_a_decision' => 'This is what is registered. If it was recorded wrongly, say why. If the company changed it, choose the decision that did.',
        'no_authority_has_registered_it' => 'No authority has registered this decision yet, so what stood before still stands.',
        'not_what_was_decided' => 'The decision you chose says something different.',

        // Following, correcting and ending.
        'already_replaced' => 'Something later has already replaced this.',
        'already_withdrawn' => 'This was already taken back.',
        'already_verified' => 'This has already been checked.',
        'a_proposal_is_recorded_by_a_person' => 'A model proposed this. Read the paper and record what it says.',
        'dated_on_or_before_what_it_replaces' => 'What this follows began on or after that day. Give a later day, or say the earlier entry was wrong.',

        // Holdings and capital.
        'over_one_hundred' => 'This would take the holdings of this class past one hundred per cent.',
        'not_the_functional_currency' => 'Capital is recorded in the currency the company keeps its accounts in.',
        'more_than_was_authorised' => 'More was issued than was authorised.',
        'more_than_was_issued' => 'More was paid up than was issued.',

        // Who the company is.
        'planned_entity_cannot_be_registered' => 'This company is planned, so no authority can have registered it yet.',
        'already_registered_in_that_country' => 'Another company here already has this number. If it is on a different register, say which register each one is on.',
        'not_dissolved_but_dated' => 'Only a dissolved company has a day it was dissolved.',
        'not_in_that_country' => 'That place is in another country.',
        'a_registered_company_is_not_planned_again' => 'A company that was registered does not go back to being planned.',
        'no_incorporation_act' => 'There is no decision on record to form this company.',
        'the_incorporation_act_is_still_a_draft' => 'The decision to form this company is still a draft.',
        'the_incorporation_act_was_withdrawn' => 'The decision to form this company was withdrawn.',
        'the_incorporation_act_has_been_superseded' => 'A later decision replaced the one to form this company.',
        'the_incorporation_act_has_no_decision_date' => 'The decision to form this company does not say when it was taken.',
        'the_proof_was_withdrawn' => 'The proof that an authority registered it was taken back.',
        'no_lifecycle_act_for_this_move' => 'There is no decision on record for this move.',
        'the_lifecycle_act_is_still_a_draft' => 'The decision for this move is still a draft.',
        'the_lifecycle_act_was_withdrawn' => 'The decision for this move was withdrawn.',
        'the_lifecycle_act_has_been_superseded' => 'A later decision replaced the one for this move.',
        'the_lifecycle_act_has_no_decision_date' => 'The decision for this move does not say when it was taken.',
        'a_dissolution_needs_the_registrar_and_not_only_the_board' => 'A company is dissolved when the registrar removes it. No proof of that is on record.',

        // Places and registrations.
        'close_it_instead' => 'Close this place to give it a last day.',
        'already_closed' => 'This place has already closed.',
        'belongs_to_another_company' => 'That belongs to a company that is not linked to this one.',
        'another_registration' => 'One kind of registration does not become another. End this one and record the other.',
        'ended_but_active' => 'This ended in the past and is marked as still running. One of the two is wrong.',
        'not_an_authority_there' => 'That authority has no say in that place.',
        'already_recorded' => 'This registration is already recorded for this company.',
        'same_tax_on_the_same_days' => 'This company already has a registration for this tax there on some of these days. End that one first, or correct the dates.',
        'held_by_another_entity' => 'Another company here holds this number. If they file together as a group, mark it as a group registration on both.',
    ],
];
