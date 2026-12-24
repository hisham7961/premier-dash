<?php

declare(strict_types=1);

/**
 * What a decision's record says about itself, and why it cannot take something.
 *
 * "Recorded" is this platform's word and "registered" is an authority's. The two are never swapped:
 * that one does not follow from the other is the whole point of keeping them apart.
 */
return [
    'not_saved' => 'Nothing was saved. Some of this needs another look.',
    'not_found' => 'That decision was not found.',

    'problems' => [
        // What any record can be refused for is worded in one place.
        ...(require __DIR__.'/legal_entities.php')['problems'],

        'unknown_act_kind' => 'This kind of decision is not recorded here.',
        'not_a_list' => 'This has to be a list.',
        'too_many' => 'There are more of these than one decision keeps.',
        'a_row_is_not_whole' => 'One of these lines is missing something, or says something that is not kept here.',
        'twice' => 'The same one is here twice.',

        'decided_on_is_in_the_future' => 'A decision is recorded once it has been taken. That day has not come yet.',
        'period_is_not_ordered' => 'It ends before it begins.',
        'reason_is_too_short' => 'Say a little more about why.',
        'minute_reference_is_already_used' => 'Another decision of this company already has this minute reference.',

        // Where it stands.
        'not_drafted' => 'Only a draft can be changed. What is on record is replaced or taken back.',
        'not_recorded' => 'This is still a draft. Record it first, or discard it.',
        'already_settled' => 'This has already been replaced or taken back.',
        'digest_does_not_match_the_content' => 'This is not what was saved. Open it again before going on.',
        'the_draft_changed_while_it_was_being_recorded' => 'The draft changed while it was being recorded. Read it again and ask for approval again.',
        'a_draft_needs_no_approval_to_be_discarded' => 'A draft is discarded without anybody approving it.',
        'a_recorded_act_needs_an_approval_to_be_withdrawn' => 'Two people put this on record. A second person has to agree to take it back.',

        // What it points at.
        'subject_is_not_whole' => 'Say both what kind of record this is about and which one.',
        'not_own_relative' => 'A decision cannot refer to itself.',
        'authorising_act_is_not_standing' => 'The decision this rests on is not on record as standing.',
        'authorising_act_may_not_authorise' => 'That decision gives nobody the power to take this one.',
        'the_authorising_act_was_not_operative_on_that_date' => 'The authority this rests on was not in force on that day.',
        'superseded_act_is_not_recorded' => 'What this would replace is not on record as standing.',
        'superseded_act_is_already_superseded' => 'Something else has already replaced that decision.',
        'successor_is_not_recorded' => 'What replaces this has to be on record first.',
        'the_successor_does_not_name_this_act' => 'That decision does not say that it replaces this one.',
        'not_a_holder_that_day' => 'One of these holdings was not held on the day of the meeting.',
        'not_an_authority' => 'Choose the authority or the delegation that this ends.',
        'it_already_stands_so' => 'That is where it stands before the decision. Choose what it changes to.',

        // What came of a decision, and one company following another.
        'needs_a_decision' => 'Choose the decision behind this. It has to be on record first.',
        'not_what_was_decided' => 'The decision says something else. Choose what it decided.',
        'this_decision_already_led_to_something' => 'This decision has already led to something, and one decision leads to one thing.',
        'it_was_there_before_the_decision' => 'That company was already there before this was decided.',
        'not_in_that_country' => 'That is in another country than the one the decision chose.',
        'one_or_the_other' => 'Say either which company this one took over, or which one took it over.',
        'the_same_company' => 'A company cannot follow itself. Choose the other one.',
        'already_recorded' => 'This is already on record.',
        'it_was_already_absorbed' => 'This company has already been absorbed by another.',
        'they_would_follow_each_other' => 'The record already says that company\'s business went to this one. Take that back first if it is wrong.',

        // What was paid of a dividend.
        'that_decision_declares_no_dividend' => 'This decision declares no dividend, so nothing can have been paid of it.',
        'not_an_owner_that_day' => 'This owner was not on record for the day the dividend goes by. Choose one of the owners it is divided between.',
        'more_than_is_left' => 'That is more than this owner is still due. Count what was already paid and the tax held back.',
        'more_than_was_declared' => 'That is more than what is left of the dividend that was declared.',

        // The proof an authority gave.
        'reference_needs_a_registered_outcome' => 'Only what an authority has registered has its number and its date.',
        'not_required_states_no_ground' => 'Say why no registration is needed, or name the rule that says so.',
        'the_ground_is_not_an_approved_rule' => 'Name a rule that has been approved. A draft or an invented one is no ground for this.',
        // Two notices and no refusal: it was asked for, and it was done.
        'it_would_be_the_last_proof_holding_the_entity_in_existence' => 'This is the last proof that the company exists. Once it is taken back, the company\'s record will still say it is registered, and nothing here will change that by itself.',
        'this_is_the_last_proof_holding_the_entity_in_existence' => 'This was the last proof that the company exists. Its record still says it is registered, and nothing here changes that by itself.',
        'another_proof_from_this_counterpart_stands' => 'A proof from the same authority is already on record for this decision. Say that this one takes its place, or take that one back.',

        // A second person's answer.
        'not_approved' => 'Nobody has approved this yet.',
        'expired' => 'The approval has run out. Ask for it again.',
        'already_consumed' => 'That approval has already been used.',
        'approver_may_not_any_more' => 'Whoever approved this may not approve it any more. Ask for the approval again.',
        'digest_mismatch' => 'What was approved is not what is here now. Ask for approval of this version.',
        'not_pending' => 'Somebody has already answered this request.',
        'not_permitted' => 'Your account cannot do this.',
        'needs_a_second_person' => 'Somebody other than the one who asked has to answer this.',
        'needs_a_stated_qualification' => 'Say what qualifies you to answer this.',
        'scope_mismatch' => 'That approval belongs to another company.',
        'idempotency_key_holds_another_payload' => 'This was already asked for with something else in it. Open it again and ask once more.',
        'empty' => 'There is nothing in this request.',
    ],

    /** Where a decision stands, in the order it goes through them. */
    'stages' => [
        'draft' => 'Draft',
        'proposed' => 'Waiting for a second person',
        'agreed' => 'Agreed, not yet on record',
        'recorded' => 'On record here',
        'superseded' => 'Replaced',
        'withdrawn' => 'Taken back',
    ],

    /** What a decision has done in law, which is nothing until somebody outside says so. */
    'effects' => [
        'draft' => 'A draft. It decides nothing.',
        'awaiting_registration' => 'This is our own record of a decision. It has no effect in law until the authority registers it.',
        'registration_not_settled' => 'This is our own record of a decision. Nobody has settled whether an authority has to register it, so it is not taken as having effect in law.',
        'no_registration_expected' => 'This is our own record of a decision. No authority is expected to register it, and it proves nothing to one.',
        'refused' => 'The authority refused to register this. It has no effect in law.',
        'registered' => 'An authority has registered this. Its proof is below.',
        'ended' => 'This no longer stands. It is kept as it was.',
    ],

    /** What moving a holding here does, said where it is done. */
    'transfer' => [
        'registered' => 'The register here has changed. An authority has registered the transfer.',
        'internal' => 'The register here has changed. Nothing has passed in law until the authority registers the transfer.',
    ],

    /** What one company following another means here, said where it is shown. */
    'succession' => [
        'registered' => 'An authority has registered the decision behind this. Neither company\'s record was changed by linking them.',
        'internal' => 'Our own record of a decision. No authority has registered it, so nothing has passed in law. Neither company\'s record was changed by linking them.',
    ],

    /** What happened, in a few words each, on the line of a company's life. */
    'timeline' => [
        'formed' => 'The company was formed',
        'dissolved' => 'The company was dissolved',
        'particulars_changed' => 'Its particulars changed',
        'decided' => 'A decision was taken',
        'came_of_a_decision' => 'Another company decided to form it',
        'registered_in_law' => 'An authority registered it',
        'refused_in_law' => 'An authority refused it',
        'place_opened' => 'A place opened',
        'place_closed' => 'A place closed',
        'registration_began' => 'A registration began',
        'registration_ended' => 'A registration ended',
        'work_opened' => 'Work began',
        'work_finished' => 'Work finished',
        'work_stopped' => 'Work was given up',
        'step_done' => 'A step was finished',
        'step_not_needed' => 'A step was not needed',
        'step_refused' => 'A step was refused',
        'bank_asked' => 'A bank was asked for an account',
        'bank_opened' => 'A bank opened an account',
        'bank_refused' => 'A bank refused an account',
        'bank_withdrawn' => 'A request to a bank was withdrawn',
        'went_to_another' => 'Its business went to another company',
        'took_over_another' => 'It took over another company\'s business',
    ],

    /** What a registered change to the company did here. */
    'applied' => [
        'applied' => 'The company\'s record now says what was registered.',
        'already' => 'The company\'s record already said this.',
        'not_applied' => 'The proof is on record. The company\'s own record was not changed, for the reason given.',
    ],

    'authorities' => [
        'in_force' => 'In force',
        'not_yet' => 'Not yet in force',
        'ended' => 'Ended',
        'undated' => 'No start day on record',
    ],

    'endings' => [
        'term' => 'It ran its term',
        'revoked' => 'It was revoked',
        'replaced' => 'Another took its place',
    ],

    'quorum' => [
        'met' => 'There was a quorum',
        'not_met' => 'There was no quorum',
        'unknown' => 'Whether there was a quorum is not known',
    ],

    'notice' => [
        'met' => 'Notice was given in time',
        'not_met' => 'Notice was given too late',
        'unknown' => 'Whether notice was given in time is not known',
    ],

    /** Why nobody is given a part of a dividend, and what to know before relying on the parts. */
    'dividend' => [
        'because' => [
            'no_day' => 'The decision says neither the record day nor the day it was taken, so which owners it is for cannot be told.',
            'owners_changed' => 'The decision names no record day, and the owners on record changed between the decision and the payment. Which of them it is for has to be decided: write a decision that names the record day and replaces this one.',
            'no_owners_recorded' => 'No owner is on record for that day, so there is nobody to divide it between.',
            'owners_over_one_hundred' => 'The owners on record for that day come to more than the whole company, so it is not divided between them. Correct the register of owners first.',
            'several_classes' => 'There is more than one class of shares, and how the dividend is divided between them is not on record.',
            'owners_incomplete' => 'Nobody is on record for :share% of the company on that day, so it is not divided between the others. Complete the register of owners first.',
        ],
        'notes' => [
            'only_a_draft' => 'This is still a draft. Nobody is due anything until it is on record.',
            'no_longer_stands' => 'This decision no longer stands, so nothing is due under it. What was paid under it is kept.',
            'any_day_would_do' => 'The decision names no record day. The owners on record are the same on every day from the decision to the payment, so the day makes no difference.',
            'record_day_to_come' => 'The record day has not come yet. These are the owners on record for it today, and they may change until then.',
            'by_the_rules_of_today' => 'The decision names no day of payment, so tax is worked out by the rules in force today.',
            'a_treaty_is_on_record' => 'A tax treaty with the country of one of these owners is on record. Its rate is not used here until it has been settled that it applies.',
            'day_of_payment_passed' => 'The day of payment has passed, and not all of it is on record as paid.',
            'paid_to_somebody_else' => 'Something is on record as paid to somebody who was not an owner on that day, or in another currency. It is listed apart and not counted for any owner.',
        ],
    ],

    /** Why a question about a meeting has no answer. */
    'unanswered' => [
        'no_date' => 'The day of the meeting is not on record.',
        'nobody_recorded' => 'Nobody is recorded as having been there.',
        'no_owners_recorded' => 'No owner was on record on that day.',
        'several_classes' => 'There is more than one class of shares, and how each one votes is not on record here.',
        'not_held_that_day' => 'One of the holdings named was not held on that day.',
        'owners_over_one_hundred' => 'The holdings on record for that day come to more than the whole company.',
        'no_jurisdiction' => 'Where the company is registered is not on record.',
        'no_rule' => 'No approved rule says how many it takes.',
        'rules_conflict' => 'More than one approved rule applies, and they are not settled between them.',
        'not_enough_recorded' => 'Too little is recorded about the company to tell whether the rule applies to it.',
        'no_notice_rule' => 'No approved rule says how much notice is needed.',
        'the_rule_is_silent' => 'The approved rule does not say how much notice is needed.',
        'no_notice_date' => 'The day notice was given is not on record.',
    ],

    'capital' => [
        'first' => 'First on record',
        'increase' => 'Increase',
        'reduction' => 'Reduction',
        'same' => 'Issued amount unchanged',
        'restated' => 'Stated in another currency',
    ],

    /** The particulars of a decision, by name. */
    'fields' => [
        'agenda' => 'Agenda',
        'article' => 'Article',
        'as_at' => 'As at',
        'attendance' => 'Who was there',
        'attendance_note' => 'About attendance',
        'bank_name' => 'Bank',
        'basis' => 'Ground for it',
        'business' => 'What was decided',
        'capital' => 'Capital',
        'changes' => 'Changes to the company\'s record',
        'class' => 'Class of shares',
        'conditions' => 'Conditions to be met first',
        'consideration' => 'Price',
        'consideration_amount' => 'Price',
        'consideration_currency' => 'Currency of the price',
        'consideration_on' => 'Day of the price',
        'counterparty_note' => 'About the other side',
        'currency' => 'Currency',
        'delegate' => 'Who receives the authority',
        'delegator' => 'Who gives the authority',
        'direction' => 'What changes',
        'document_ids' => 'Documents behind it',
        'effective_note' => 'About when it takes effect',
        'entity_form' => 'Legal form',
        'establishment_kind' => 'Kind of place',
        'final_accounts_note' => 'About the final accounts',
        'findings' => 'What was found',
        'founders_note' => 'About the founders',
        'from_status' => 'Standing before',
        'instrument' => 'Instrument',
        'jointly_with' => 'Signs together with',
        'jurisdiction' => 'Place',
        'limit_amount' => 'Up to',
        'limit_currency' => 'Currency of the limit',
        'liquidator_note' => 'About the liquidator',
        'method' => 'How',
        'new_amount' => 'New amount',
        'new_name' => 'New name',
        'new_name_ar' => 'New name in Arabic',
        'new_text' => 'New wording',
        'notice_on' => 'Notice given on',
        'parties' => 'Parties',
        'payment_date' => 'Payment day',
        'previous_amount' => 'Earlier amount',
        'previous_name' => 'Earlier name',
        'previous_name_ar' => 'Earlier name in Arabic',
        'previous_text' => 'Earlier wording',
        'price_per_share' => 'Price per share',
        'purpose' => 'Purpose',
        'quorum_note' => 'About the quorum',
        'rationale' => 'Why',
        'reason' => 'Reason',
        'record_date' => 'Record day',
        'register' => 'Register',
        'registration_kind' => 'Kind of registration',
        'role' => 'Position',
        'scope' => 'What it covers',
        'shares_issued' => 'Shares issued',
        'shares_transferred' => 'Shares transferred',
        'signatory' => 'Who may sign',
        'signed_by' => 'Signed by',
        'signs' => 'Signs alone or together',
        'specimen_reference' => 'Where the specimen signature is kept',
        'structure' => 'Structure',
        'study_id' => 'Country comparison behind it',
        'target_jurisdiction' => 'Place chosen',
        'text' => 'Wording in English',
        'text_ar' => 'Wording in Arabic',
        'to_status' => 'Standing after',
        'total_amount' => 'Total',
        'vehicle' => 'How it is to be done',
        'what_changed' => 'What changed',
        'what_was_deregistered' => 'What was deregistered',
        'what_was_revoked' => 'What was revoked',
    ],

    'choices' => [
        'draft' => 'Being prepared',
        'active' => 'Active',
        'dormant' => 'Dormant',
        'suspended' => 'Suspended',
        'liquidating' => 'In liquidation',
        'dissolved' => 'Dissolved',
        'increase' => 'Increase',
        'reduction' => 'Reduction',
        'new_class' => 'New class of shares',
        'alone' => 'Alone',
        'jointly' => 'Together with somebody else',
        'planned_entity' => 'A new company',
        'establishment' => 'A branch or another place of this company',
        'registration' => 'A registration only',
        'share_purchase' => 'Purchase of shares',
        'asset_purchase' => 'Purchase of assets',
        'merger_by_absorption' => 'Merger by absorption',
    ],

    /** The particulars of the company itself that an amendment can change. */
    'amendable' => [
        'name' => 'Name',
        'name_ar' => 'Name in Arabic',
        'entity_form' => 'Legal form',
        'registered_address' => 'Registered address',
    ],
];
