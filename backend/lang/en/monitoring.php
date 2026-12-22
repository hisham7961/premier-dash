<?php

declare(strict_types=1);

/*
 * What the compliance calendar, regulatory monitoring and the evidence register say to a reader.
 */
return [
    'notice_needs_no_answer' => 'This notice is news. There is nothing in it to take on.',
    'it_was_refused' => 'Nothing was changed.',
    'calendar_span' => 'Choose a last day on or after the first, no more than a year later.',
    'standing_task_not_found' => 'That recurring work is not on record.',
    'company_out_of_reach' => 'That company was not found.',

    // Days ahead, inside a sentence.
    'when' => '{0} today|{1} tomorrow|[2,*] in :count days',

    // The day a deadline is counted from.
    'anchor' => [
        'period_end' => 'The end of the period',
        'period_start' => 'The start of the period',
        'financial_year_end' => 'The end of the financial year',
        'event_date' => 'The day it happened',
        'registration_date' => 'The day of registration',
        'notice_date' => 'The day of the notice',
        'invoice_date' => 'The day of the invoice',
        'incorporation_date' => 'The day of formation',
        'fixed_date' => 'A fixed day of the year',
    ],

    // Why a rule's answer about an entity is what it is.
    'applies_because' => [
        'the_rule_names_everybody' => 'The rule sets no condition. It applies to every entity in this place.',
        'its_conditions_are_met' => 'What is recorded about this entity meets the conditions of the rule.',
        'its_conditions_are_not_met' => 'What is recorded about this entity does not meet the conditions of the rule.',
        'something_it_reads_is_missing' => 'Something the rule needs to know is missing, so nobody can say yet.',
        'an_exemption_lets_it_go' => 'An approved exemption releases this entity from the duty.',
        'recorded_by_hand' => 'Somebody recorded it by hand. No rule was asked.',
    ],

    // What a compliance share leaves out, and why there is none.
    'share' => [
        'no_place' => 'No place is in scope.',
        'no_rules_anywhere' => '{1} One place is in scope and it has no approved rules.|[2,*] :count places are in scope and none of them has approved rules.',
        'no_rules_here' => '{1} One place in scope has no approved rules, so nothing owed there is counted.|[2,*] :count places in scope have no approved rules, so nothing owed there is counted.',
        'none_known' => '{1} No duty is known to apply. One could not be decided either way.|[2,*] No duty is known to apply. :count could not be decided either way.',
        'undecided' => '{1} One duty could not be decided either way, so it is not counted.|[2,*] :count duties could not be decided either way, so they are not counted.',
        'nobody_stands_behind' => '{1} One duty rests on a rule nobody stands behind, so it cannot count as met.|[2,*] :count duties rest on rules nobody stands behind, so they cannot count as met.',
    ],

    /*
     * The title of a notice about a day, ahead of it and once it has passed. It names nobody: a
     * notice is kept, and the record's own title stays behind the permission that guards it.
     */
    'notice' => [
        'duty' => ['falls_due' => [
            'ahead' => 'A duty falls due :when',
            'passed' => 'A duty passed its due date with no filing on record',
        ]],
        'risk' => ['act_by' => [
            'ahead' => 'A compliance deadline falls :when',
            'passed' => 'A compliance deadline has passed',
        ]],
        'case' => [
            'act_by' => [
                'ahead' => 'The last day to act in a case falls :when',
                'passed' => 'The last day to act in a case has passed',
            ],
            'hearing' => ['ahead' => 'A hearing takes place :when'],
        ],
        'letter' => ['answer_by' => [
            'ahead' => 'The last day to answer a letter falls :when',
            'passed' => 'The last day to answer a letter has passed',
        ]],
        'task' => ['aimed_for' => [
            'ahead' => 'A task reaches its target date :when',
            'passed' => 'A task has passed its target date',
        ]],
        'registration' => ['runs_out' => [
            'ahead' => 'A licence or registration runs out :when',
            'passed' => 'A licence or registration has run out',
        ]],
        'document' => ['runs_out' => [
            'ahead' => 'A document on file runs out :when',
            'passed' => 'A document on file has run out',
        ]],
        'evidence' => ['runs_out' => [
            'ahead' => 'The evidence for a duty runs out :when',
            'passed' => 'The evidence for a duty has run out',
        ]],
        'act' => ['ends' => ['ahead' => 'A company decision or authority ends :when']],
        'change' => ['takes_effect' => ['ahead' => 'An announced change in the law takes effect :when']],
    ],

    'notice_about' => [
        'named' => ':entity: :title. Date: :on.',
        'unnamed' => ':entity, date: :on.',
    ],
    'notice_found' => ':whose: :what.',
    'new_among' => ':all, of which new: :new',
    'notice_decision' => [
        'title' => 'A decision is waiting',
        'whose' => ':what, for :whose, asked for on :on.',
        'law' => ':what. Asked for on :on.',
    ],
    'notice_source' => [
        'overdue' => 'An official source was not read in time',
        'out_of_reach' => 'An official source cannot be read',
        'withdrawn' => 'An official source is no longer published',
        'since' => ':source was last read on :on. A change in it could go unseen.',
        'never' => ':source has never been read. A change in it could go unseen.',
    ],

    // What working an old answer out again came to.
    'replay' => [
        'same' => 'Worked out again from what was kept, it comes to the same answer.',
        'different' => 'Worked out again from what was kept, it comes to a different answer.',
        'cannot_tell' => 'Something it needs is no longer readable, so nobody can say either way.',
    ],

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
        'no_formation_date_is_recorded_for_this_entity' => 'No formation date is recorded for this entity.',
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

    // How far a source can still be relied on.
    'source_health' => [
        'current' => 'It is read when it should be, so a change in it would be noticed.',
        'not_watched' => 'Nobody watches it, so nobody would notice if it changed.',
        'overdue' => 'It should have been read again by now, so it may have changed.',
        'out_of_reach' => 'It could not be read the last several times.',
        'withdrawn' => 'It is no longer published.',
        'never_read' => 'It is on the list and has never been read.',
    ],

    // The same in a word or two, for a list.
    'source_health_name' => [
        'current' => 'Read on time',
        'not_watched' => 'Not watched',
        'overdue' => 'Not read in time',
        'out_of_reach' => 'Could not be read',
        'withdrawn' => 'No longer published',
        'never_read' => 'Never read',
    ],

    // What a source is, and how much a citation from it weighs.
    'source_kind' => [
        'official_website' => 'Official website',
        'tax_authority' => 'Tax authority',
        'ministry' => 'Ministry',
        'official_gazette' => 'Official gazette',
        'government_api' => 'Government data service',
        'legal_pdf' => 'Legal text in a file',
        'other_official' => 'Another official website',
        'user_supplied' => 'Text a person brought',
        'expert_rule' => 'Opinion of an expert',
    ],

    // How the text of a source gets here.
    'source_access' => [
        'by_hand' => 'A person brings its text.',
        'network' => 'It is read at its own address.',
        'credentials' => 'This is a government data service. It answers only with credentials, and there are none here, so a person brings its text.',
    ],

    'trust_tier' => [
        'official' => 'Official',
        'semi_official' => 'Semi-official',
        'secondary' => 'Reported by somebody else',
        'user_supplied' => 'Brought by a person',
        'expert' => 'An expert\'s view',
    ],

    'review_state' => [
        'proposed' => 'Nobody has accepted it yet',
        'accepted' => 'Accepted as a source',
        'rejected' => 'Refused as a source',
        'retired' => 'No longer used',
    ],

    // How a copy of a text came here.
    'text_from' => [
        'fetched' => 'Read from its address',
        'uploaded' => 'A file somebody brought',
        'typed' => 'Words somebody typed',
    ],

    // Where a version of a text stands.
    'version_state' => [
        'draft' => 'Waiting to be accepted',
        'pending_review' => 'Under review',
        'accepted' => 'Accepted',
        'rejected' => 'Refused',
        'superseded' => 'Replaced by a later text',
        'withdrawn' => 'Acceptance taken back',
    ],

    // What came of one look at a source that could be read.
    'look' => [
        'same' => 'It says what is on record.',
        'changed' => 'It says something other than what is on record.',
        'not_compared' => 'It was read, and there is no accepted text to compare it with.',
    ],

    // How far a text or a rule was checked.
    'verification' => [
        'human_verified' => 'A person compared it with the official text.',
        'machine_checked' => 'A machine compared it. No person has.',
        'unverified' => 'Nobody has compared it with the official text.',
        'unknown' => 'Nothing is recorded about where it came from or whether anybody checked it.',
        'disputed' => 'Somebody disputes that this is what the official text says.',
    ],

    // What kind of difference it is, once a person has read it.
    'change_kind' => [
        'unclassified' => 'Nobody has read it yet',
        'amendment' => 'The text was amended',
        'repeal' => 'The text was repealed',
        'new_instrument' => 'A new text',
        'future_effective' => 'Announced, and not in force yet',
        'correction' => 'A correction of a mistake',
        'reissue' => 'The same law, issued again',
    ],

    // What sort of text a version of a source is.
    'version_kind' => [
        'initial' => 'A new text',
        'amendment' => 'An amendment',
        'repeal' => 'A repeal',
        'correction' => 'A correction of a mistake',
        'future_effective' => 'Announced, and not in force yet',
        'reissue' => 'The same law, issued again',
    ],

    'change_state' => [
        'open' => 'Waiting for a decision',
        'accepted' => 'Accepted as a change in the law',
        'refused' => 'Refused. It is not a change in the law',
    ],

    'found_by' => [
        'monitoring' => 'The scheduled reading found it.',
        'upload' => 'It was in a file somebody uploaded.',
        'typed' => 'It was in a text somebody typed.',
    ],

    // What came of reading a copy of an official text.
    'text_state' => [
        'read' => 'The words were read and are kept.',
        'not_kept' => 'The words were read. The source does not allow a copy, so only their fingerprint is kept.',
        'no_text_layer' => 'The file is a picture of a page, so there are no words to read in it.',
        'unreadable_text' => 'The file holds text that cannot be made out.',
        'empty' => 'The file holds no words.',
        'unsupported' => 'There is no reader here for this kind of file.',
        'failed' => 'The file could not be read.',
    ],

    // Why somebody is asked to bring a text themselves.
    'why_asked' => [
        'not_authorised' => 'Nobody has allowed this source to be read automatically.',
        'needs_credentials' => 'This is a government data service, and there are no credentials here to read it with.',
        'host_not_allowed' => 'The address of this source is not on the list that may be read.',
        'host_moved' => 'The source moved to an address nobody has allowed.',
        'not_encrypted' => 'The address is not a secure one, so it is not read.',
        'host_does_not_resolve' => 'The address of this source could not be found.',
        'address_is_not_public' => 'The address leads somewhere that is not public.',
        'too_many_redirects' => 'The source kept sending the reader somewhere else.',
        'redirect_without_a_target' => 'The source sent the reader elsewhere without saying where.',
        'not_found' => 'The source says that this page is not there.',
        'refused_by_the_server' => 'The source refused to show the page.',
        'server_error' => 'The source was not working when it was read.',
        'too_large' => 'The page is larger than this platform reads.',
        'not_a_document' => 'What came back is not a document.',
        'did_not_complete' => 'The reading did not finish.',
        'no_text_layer' => 'What came back is a picture of a page, with no words to read.',
        'unreadable_text' => 'What came back holds text that cannot be made out.',
        'empty' => 'What came back holds no words.',
        'unsupported' => 'There is no reader here for what came back.',
        'failed' => 'What came back could not be read.',
    ],

    // Why a change in the law concerns an entity.
    'impact' => [
        'in_the_jurisdiction' => 'The entity is present where this law applies.',
        'a_rule_in_force_there_quotes_it' => 'A rule in force where the entity is quotes this text.',
        'owes_under_a_rule_that_cites_it' => 'It has duties decided by a rule that quotes this text.',
        'carries_on_an_activity_it_names' => 'It carries on an activity that such a rule names.',
    ],

    // What could be done about a change.
    'recommendation' => [
        'review_rule' => 'Read this rule again',
        'amend_rule' => 'Change this rule',
        'end_rule' => 'End this rule',
        'new_rule' => 'Write a new rule',
        'record_text' => 'Record the new text as a version of the source',
    ],

    'recommendation_state' => [
        'proposed' => 'Proposed',
        'accepted' => 'Accepted',
        'rejected' => 'Not followed',
    ],

    'recommendation_from' => [
        'derived' => 'Worked out from which rules quote the text',
        'person' => 'Proposed by a person',
        'ai_proposed' => 'Drafted by the assistant. No person has confirmed it',
    ],

    // Where two approved rules disagree.
    'conflict' => [
        'two_versions_of_one_rule' => 'Two approved versions of one rule cover this day, and nothing says which replaced which.',
        'two_rules_for_one_question' => 'Two approved rules answer the same question differently for this day.',
    ],

    // Whether anybody qualified signed for what is on record for a jurisdiction.
    'certification' => [
        'unknown' => 'No official source is recorded, so nobody can say what applies here.',
        'uncertified' => 'Sources are recorded and no qualified person has signed for them.',
        'certified' => 'A qualified person signed for the texts and rules as they stand.',
        'lapsed' => 'It was signed for, and a text or a rule has changed since. The signature no longer covers it.',
    ],

    'certification_name' => [
        'unknown' => 'Nothing on record',
        'uncertified' => 'Not signed',
        'certified' => 'Signed',
        'lapsed' => 'Signed, and changed since',
    ],

    // What a scheduled pass looks at.
    'subject' => [
        're_evaluation' => 'What it owes, worked out again',
        'regulatory_changes' => 'Changes in the law',
        'sales' => 'Sales',
        'tax_thresholds' => 'Tax thresholds',
        'critical_risks' => 'Critical risks',
        'transactions' => 'Transactions',
        'missing_invoices' => 'Missing invoices',
        'missing_documents' => 'Missing documents',
        'reconciliations' => 'Reconciliations',
        'obligations' => 'Obligations',
        'financial_readiness' => 'Financial readiness',
        'risk' => 'Open risks',
        'tax' => 'Tax position',
        'international_transactions' => 'International transactions',
        'filings' => 'Annual filings',
        'renewals' => 'Renewals',
        'annual_audit' => 'Annual audit',
        'standing_task' => 'Recurring work',
    ],

    // What came of one pass over one entity.
    'run_state' => [
        'running' => 'Running',
        'finished' => 'Finished',
        'failed' => 'Did not finish',
        'refused' => 'Was not allowed to run',
    ],

    'run_why' => [
        'it_did_not_finish' => 'It stopped before it finished. Nothing it would have found is known.',
    ],

    'run_cause' => [
        'schedule' => 'On schedule',
        'rule_change' => 'A rule was put in force or taken back',
        'source_change' => 'A change in the law was accepted',
        'fact_change' => 'A fact about the entity was recorded',
        'days_off_change' => 'The days off of a place were recorded',
        'asked' => 'Somebody asked for it',
    ],

    'finding' => [
        'a_rule_came_into_force' => 'Rules that came into force',
        'a_text_it_is_under_has_changed' => 'Changed official texts waiting for a decision',
        'sales_rose_sharply' => 'Confirmed orders rose sharply',
        'sales_fell_sharply' => 'Confirmed orders fell sharply',
        'a_limit_was_passed' => 'Limits passed',
        'a_limit_is_near' => 'Limits nearly reached',
        'something_critical_is_confirmed' => 'Confirmed and critical',
        'something_critical_is_possible' => 'Critical risks not yet confirmed',
        'ledger_checks_found_something' => 'Ledger checks that found something',
        'tax_checks_found_something' => 'Tax checks that found something',
        'orders_wait_to_be_invoiced' => 'Confirmed orders with no invoice',
        'purchases_wait_for_their_bill' => 'Goods received with no bill',
        'work_was_reported_done_with_nothing_to_show_it' => 'Duties reported as done with no accepted evidence',
        'a_paper_ran_out_and_none_replaced_it' => 'Documents that ran out and were not replaced',
        'a_close_waits_for_papers' => 'Accounting periods waiting for documents',
        'settlement_marks_disagree_with_balances' => 'Settlement marks that disagree with the balances',
        'a_period_that_ended_is_not_reconciled' => 'Ended periods with bank and cash not reconciled',
        'a_duty_is_open_after_its_period_ended' => 'Duties still open after their period ended',
        'a_duty_cannot_be_judged' => 'Duties whose status is unknown after their period ended',
        'the_close_was_not_opened' => 'Last period never opened for closing',
        'the_close_is_held_back' => 'Periods held back from closing',
        'risks_are_still_open' => 'Risks still open',
        'tax_in_the_books_is_not_what_the_rules_give' => 'Tax in the books differs from what the rules give',
        'tax_could_not_be_worked_out' => 'Tax for the period could not be worked out',
        'two_versions_of_a_rate_claim_the_period' => 'Two approved versions of a tax rule claim the same dates',
        'dealings_crossed_a_border' => 'Invoices and bills with parties in another country',
        'annual_filings_fall_due_this_year' => 'Annual filings due in the next twelve months',
        'an_annual_filing_has_no_date' => 'Annual filings with no date',
        'renewals_fall_due_this_year' => 'Licences, registrations and documents that run out in the next twelve months',
        'last_year_was_not_audited' => 'Last year has no compliance audit',
        'last_years_audit_is_unfinished' => 'Last year\'s compliance audit is unfinished',
    ],

    'not_looked' => [
        'the_books_could_not_be_read' => 'The books of this company could not be read.',
        'a_limit_could_not_be_compared' => 'At least one limit could not be compared with a figure.',
        'two_versions_of_a_limit_claim_today' => 'Two approved versions of a limit claim the same day, so neither was used.',
        'some_ledger_checks_could_not_run' => 'Some ledger checks could not run on what is recorded.',
        'orders_were_never_read' => 'Orders have never been read from Odoo for this company.',
        'reconciliations_were_never_read' => 'Reconciliations have never been read from Odoo for this company.',
        'this_company_has_never_been_closed_here' => 'No accounting period of this company has ever been opened here.',
        'some_partners_state_no_country' => 'Some of the parties it dealt with have no country in Odoo, so more dealings may have crossed a border.',
        'the_entity_states_no_country' => 'The entity has no country on record, so no border can be told.',
        'invoices_were_never_read' => 'Invoices or contacts have never been read from Odoo for this company.',
        'the_sales_could_not_be_stated_in_one_currency' => 'An exchange rate is missing, so the two stretches of sales could not be compared.',
        'there_were_no_sales_to_compare_with' => 'There were no confirmed orders in the days before to compare with.',
    ],

    'left_out' => [
        'the_link_is_no_longer_verified' => 'Its link to the entity was taken back after the look was set.',
        'the_company_is_not_active' => 'The company is not active in Odoo.',
        'the_company_is_not_followed_here' => 'The company is not followed on this platform.',
        'its_account_is_not_connected' => 'Its Odoo account is not connected.',
    ],

    'research' => [
        'off' => 'Paid research is turned off, so no model was asked and nothing was spent.',
        'not_needed' => 'No changed text was waiting to be put into plain words.',
        'done' => 'A model put a changed text into plain words, within its spending limit.',
        'stopped_at_the_ceiling' => 'Paid research stopped at its spending limit, so some changed texts were not put into plain words.',
        'unavailable' => 'Paid research is turned on and could not be used. It needs a model that answers, a spending limit, and somebody who may still pay for it.',
    ],

    // What was settled under a version of a rule that another now governs.
    'restatement' => [
        'open' => 'It was settled under a version of the rule that no longer governs its dates. Somebody has to say whether it stands.',
        'left_as_it_was' => 'Somebody decided that it stands as it was.',
        'to_be_corrected' => 'Somebody decided that it has to be corrected with the authority.',
    ],

    // How a record came to be settled.
    'settled_how' => [
        'legal_obligation' => 'Handed in',
        'legal_audit_period' => 'Examined',
    ],

    // The calendar: what sort of record a day comes from, what the day is for, and how far to trust it.
    'calendar_kind' => [
        'duty' => 'Duty',
        'risk' => 'Risk',
        'case' => 'Case',
        'letter' => 'Letter',
        'registration' => 'Registration or licence',
        'document' => 'Document',
        'evidence' => 'Evidence',
        'act' => 'Company decision',
        'rule' => 'Rule',
        'change' => 'Announced change',
        'closing' => 'Accounting period',
        'task' => 'Task',
        'approval' => 'Approval',
    ],

    'calendar_moment' => [
        'falls_due' => 'Due',
        'act_by' => 'Act by',
        'hearing' => 'Hearing',
        'decision' => 'Decision',
        'answer_by' => 'Answer by',
        'runs_out' => 'Runs out',
        'begins' => 'Begins',
        'ends' => 'Ends',
        'takes_effect' => 'Takes effect',
        'ceases' => 'Last day it applies',
        'period_ends' => 'Period ends',
        'aimed_for' => 'Target',
        'lapses' => 'Approval lapses',
    ],

    'date_standing' => [
        'confirmed' => 'Checked',
        'recorded' => 'Recorded, not checked',
        'uncertain' => 'Not certain',
        'ours' => 'Our own date',
        'not_worked_out' => 'No date',
    ],

    'date_because' => [
        'typed_by_a_person' => 'Somebody typed it in, and nobody has checked it.',
        'its_text_has_changed' => 'The official text behind it has changed, and nobody has decided what that means yet.',
        'its_source_was_not_read_in_time' => 'The official source behind it was not read in time, so it may have changed.',
        'its_text_is_disputed' => 'The official text behind it is disputed.',
        'a_rule_somebody_checked' => 'Worked out from an approved rule whose text a person checked.',
        'a_rule_only_a_machine_checked' => 'Worked out from an approved rule whose text only a machine has checked.',
        'nobody_checked_its_text' => 'Worked out from a rule whose text nobody has checked.',
        'nobody_knows_if_it_applies' => 'Nobody knows yet whether this duty applies.',
        'it_may_move_off_a_day_off' => 'Its rule moves it off a day off, and nobody has recorded the days off there, so it may still move.',
        'nobody_recorded_a_date' => 'Nobody has recorded a date.',
        'no_last_day_is_on_record' => 'No last day is on record, so it could run out without anybody hearing.',
        'a_person_checked_it' => 'A person checked it.',
        'read_from_the_document' => 'Read from the document itself.',
        'its_date_is_only_a_suggestion' => 'An assistant suggested a date, and nobody has confirmed it.',
        'nobody_checked_the_date_in_the_letter' => 'The date was read from the letter, and nobody has checked it.',
        'nobody_read_the_letter_for_a_date' => 'Nobody has read this letter for a date to answer by.',
        'the_letter_states_no_date' => 'The letter states no date to answer by.',
        'the_books_own_calendar' => 'The last day of this accounting period.',
        'the_team_chose_it' => 'Your own target. Missing it breaks no rule.',
        'an_approval_is_good_for_a_time' => 'It was approved and has not been used. After this day it has to be asked for again.',
        'the_evidence_says_so' => 'After this day the evidence proves nothing.',
        'no_approved_rule_follows_it_yet' => 'Somebody read this day in the new text. No approved rule follows it yet.',
    ],

    // What kind of day a date is where it falls.
    'working_day' => [
        'working' => 'Working day',
        'weekend' => 'Weekend',
        'holiday' => 'Official holiday',
        'unknown' => 'Nobody has recorded whether this is a working day.',
    ],

    // What a day off does to a date that a rule worked out.
    'day_off' => [
        'moved_on' => 'It would have fallen on a day off there. The rule that dates it moves it to the next working day.',
        'moved_back' => 'It would have fallen on a day off there. The rule that dates it brings it forward to the working day before.',
        'stays' => 'This is a day off there. The rule that dates it does not say whether the date moves, so it has not been moved.',
        'may_move' => 'The rule that dates it moves it off a day off, and nobody has recorded the days off there, so it may still move.',
    ],

    'registration' => [
        'vat' => 'VAT registration',
        'gst' => 'Goods and services tax registration',
        'sales_tax' => 'Sales tax registration',
        'corporate_tax' => 'Corporate tax registration',
        'income_tax' => 'Income tax registration',
        'withholding' => 'Withholding tax registration',
        'payroll' => 'Payroll registration',
        'social_insurance' => 'Social insurance registration',
        'customs' => 'Customs registration',
        'excise' => 'Excise registration',
        'commercial_licence' => 'Commercial licence',
        'chamber_of_commerce' => 'Chamber of commerce membership',
        'economic_substance' => 'Economic substance registration',
        'digital_services' => 'Digital services registration',
        'other' => 'Registration',
    ],

    // Why something was refused, by the code the server answers with.
    'inbox_kind' => [
        'task' => 'Work given to you',
        'decision' => 'Waits for your decision',
        'step_in' => 'You were asked to step in',
    ],
    'due_state' => [
        'overdue' => 'Overdue',
        'next_7_days' => 'In the next 7 days',
        'next_30_days' => 'In the next 30 days',
        'later' => 'Later',
        'no_date' => 'No date',
    ],
    'work_state' => [
        'open' => 'Not started',
        'in_progress' => 'In progress',
        'blocked' => 'Stopped',
        'done' => 'Done',
        'cancelled' => 'Called off',
        'waiting' => 'Waiting',
    ],
    'task_kind' => [
        'obligation_filing' => 'Prepare a filing',
        'obligation_evidence' => 'Bring evidence',
        'obligation_review' => 'Review an obligation',
        'source_review' => 'Read a changed official text',
        'rule_review' => 'Review a rule',
        'registration_renewal' => 'Renew a registration',
        'risk_corrective_action' => 'Put a risk right',
        'general' => 'Other legal work',
    ],
    'cadence' => [
        'daily' => 'Every day',
        'weekly' => 'Every week',
        'monthly' => 'Every month',
        'quarterly' => 'Every quarter',
        'annual' => 'Every year',
    ],
    'standing_outcome' => [
        'opened' => 'A task was opened',
        'still_open' => 'The last one is not finished, so no second one was opened',
        'refused' => 'It was not allowed',
        'failed' => 'It was cut off before it finished',
    ],
    'refusal' => [
        'there_is_no_such_decision' => 'There is no such decision.',
        'nobody_else_could_decide_it' => 'Only one person may decide this, so asking for a second would leave a decision nobody can take. Give somebody else the permission first.',
        'there_is_no_such_subject' => 'There is no such subject to look at.',
        'there_is_no_such_rhythm' => 'Choose every day, week, month, quarter or year.',
        'paid_research_needs_a_model_and_a_spending_limit' => 'Paid research needs the assistant to be turned on and a spending limit that covers you.',
        'something_else' => 'It was refused for a reason this screen has no words for.',
        'evidence_not_found' => 'This evidence is not on record here.',
        'evidence_is_awaiting' => 'This evidence has not been accepted yet.',
        'evidence_is_accepted' => 'This evidence was already accepted.',
        'evidence_is_rejected' => 'This evidence was already refused.',
        'evidence_is_replaced' => 'A later version already replaced this evidence.',
        'evidence_is_withdrawn' => 'The acceptance of this evidence was already taken back.',
        'evidence_is_already_accepted' => 'This evidence was already accepted.',
        'evidence_is_already_rejected' => 'This evidence was already refused.',
        'evidence_is_already_replaced' => 'A later version already replaced this evidence.',
        'evidence_is_already_withdrawn' => 'The acceptance of this evidence was already taken back.',
        'a_refusal_says_why' => 'Say why it is refused.',
        'a_withdrawal_says_why' => 'Say why the acceptance is taken back.',
        'a_hold_says_why' => 'Say why it is held or released.',
        'already_held' => 'It is already under a legal hold.',
        'not_held' => 'It is not under a legal hold.',
        'the_evidence_changed_since_it_was_put_forward' => 'The evidence is not what was put forward for approval. Put it forward again.',
        'unknown_kind' => 'Choose a kind of evidence.',
        'unknown_provenance' => 'Choose where the evidence came from.',
        'unknown_meaning' => 'Say whether it shows the duty was met or was not met.',
        'reference_is_blank' => 'Give the evidence a reference.',
        'source_evidence_cites_no_version' => 'Name the version of the official text it cites.',
        'source_version_not_found' => 'That version of the official text is not on record.',
        'it_ends_before_it_starts' => 'Its end date is before its own date.',
        'document_not_found' => 'That document is not on this entity\'s file.',
        'the_document_has_no_file_any_more' => 'That document no longer has its file, so it can prove nothing.',
        'the_version_it_replaces_was_not_found' => 'The evidence it corrects is not on this duty.',
        'a_later_version_already_replaces_it' => 'A later version already corrects that evidence. Correct the later one.',
        'already_compliant' => 'This duty is already recorded as met.',
        'compliance_needs_an_applicable_duty' => 'It cannot be called met until it is known to apply.',
        'compliance_rests_on_a_rule_version_or_a_stated_provenance' => 'No rule is recorded behind this duty, so it cannot be called met.',
        'compliance_needs_an_approved_rule' => 'The rule behind this duty is not approved for its period, so it cannot be called met.',
        'compliance_needs_evidence' => 'It cannot be called met without evidence that it was.',
        'compliance_needs_a_person' => 'Only a person can accept evidence.',
        'compliance_did_not_follow' => 'The evidence was accepted, and something else still stands against calling the duty met.',
        'closure_states_no_reason' => 'Say why it is being closed.',
        'already_closed' => 'It is already closed.',
        'the_obligation_is_closed' => 'The duty is closed, so nothing more is done on it.',
        'the_work_cannot_go_there_from_here' => 'The work cannot move to that step from where it is.',
        'nobody_is_named' => 'Name who holds it first.',
        'an_escalation_says_why' => 'Say why somebody has to step in.',
        'they_were_already_asked' => 'This person was already asked and has not answered yet.',
        'it_was_already_answered' => 'Somebody already answered this.',
        'somebody_else_was_asked' => 'Only the person who was asked can answer.',
        'the_person_was_not_found' => 'That person is not on record.',
        'the_person_has_no_active_account' => 'That person\'s account is not active.',
        'the_person_may_not_read_legal_work' => 'That person may not open the legal centre.',
        'the_person_does_not_reach_this_entity' => 'That person has not been granted this entity.',
        'the_person_does_not_reach_this_company' => 'That person has not been granted this company.',
        'an_override_says_why' => 'Say why the worked-out status should be replaced.',
        'an_override_cannot_say' => 'A judgement cannot say that. Met takes evidence, and not applicable takes a rule.',
        'the_status_already_says_that' => 'The worked-out status already says that.',
        'nobody_could_tell_whether_it_applies' => 'Nobody knows yet whether the duty applies, so nobody can say it was missed.',
        'it_would_already_be_over' => 'Its end date has already passed.',
        'another_override_stands_or_waits' => 'Another judgement stands or is waiting for a decision.',
        'ending_an_override_says_why' => 'Say why the judgement is taken back.',
        'the_override_is_over' => 'That judgement is already over.',
        'the_override_is_not_waiting' => 'That judgement is not waiting for a decision.',
        'unknown' => 'That request is not on record.',
        'not_pending' => 'That request was already decided.',
        'not_permitted' => 'You may not decide this.',
        'digest_mismatch' => 'What you are deciding on changed since you opened it. Open it again.',
        'needs_a_second_person' => 'Somebody other than the person who asked has to decide.',
        'needs_a_stated_qualification' => 'State the qualification you decide with.',
        'not_approved' => 'The request has not been approved.',
        'expired' => 'The approval ran out. Ask again.',
        'already_consumed' => 'That approval was already used.',
        'idempotency_key_holds_another_payload' => 'A different request is already waiting for this.',
        'empty' => 'Say what is being asked for.',
        'scope_mismatch' => 'The request belongs to another company or entity.',
        'missing' => 'Something needed here was left blank.',
        'missing:name' => 'Give the source its name.',
        'missing:url' => 'This kind of source needs its web address.',
        'missing:version_label' => 'Name this text, for example by the number of the law.',
        'missing:effective_from' => 'Say from which day it applies.',
        'missing:effective_to' => 'Say on which day it stops applying.',
        'missing:takes_effect_on' => 'Say from which day the change applies.',
        'missing:what' => 'Say what should change.',
        'missing:reason' => 'Say why.',
        'unknown:kind' => 'Choose one of the kinds in the list.',
        'unknown:trust_tier' => 'Choose how much a citation from it weighs.',
        'unknown:jurisdiction' => 'That country or place is not on record.',
        'unknown:authority' => 'That authority is not on record.',
        'unknown:review_state' => 'A source is accepted, refused or no longer used.',
        'unknown:change_kind' => 'Choose one of the kinds of change in the list.',
        'unknown:verification_state' => 'Say who compared it with the official text.',
        'unknown:source_text' => 'That copy is not on record.',
        'unknown:supersedes' => 'The text it replaces is not on record.',
        'unknown:supersedes_id' => 'The rule version it replaces is not on record.',
        'malformed' => 'Something here is not written the way it has to be.',
        'ends_before_it_starts' => 'Its last day is before its first.',
        'pack_version_is_already_published' => 'Those rules are already published. The change goes into a draft of the next version.',
        'pack_version_belongs_to_another_pack' => 'That draft belongs to the rules of another subject.',
        'not_a_date' => 'That is not a date.',
        'already' => 'Somebody already decided this.',
        'already_in_effect' => 'A change that is still to come needs a day in the future.',
        'text_not_permitted_for_this_source' => 'The terms recorded for this source do not allow a copy of its text to be kept.',
        'not_this_sources_file' => 'That file belongs to another source.',
        'the_text_is_empty' => 'There are no words in it.',
        'the_text_is_unreadable_text' => 'The words in it cannot be made out.',
        'nobody_has_said_what_kind_of_change_it_is' => 'Read the change and say what kind it is first.',
        'the_change_was_refused' => 'This change was refused, so nothing more is done with it.',
        'already_recorded_as_a_version' => 'The new text is already recorded as a version of the source.',
        'names_no_rule' => 'Name the rule version it is about.',
        'the_change_has_not_been_accepted' => 'A rule is changed only after the change itself has been accepted.',
        'names_no_pack_version' => 'Name the draft pack version the new rule version goes into.',
        'two_texts_for_one_version' => 'Give the words or name the kept copy, not both.',
        'the_kept_text_has_been_altered' => 'The kept copy is no longer what was read, so it cannot be used.',
        'the_kept_text_has_no_words' => 'No words are kept for that copy, so it cannot stand as the text.',
        'no_accepted_text_to_sign_for' => 'No accepted text is on record for this jurisdiction, so there is nothing to sign for.',
        'cites_nothing' => 'Give the words of the text, or a reference to it.',
        'period_out_of_order' => 'Its last day is before its first.',
        'not_a_language_code' => 'Give the language as two letters.',
        'translation_and_its_language_go_together' => 'Give the translation and its language together.',
        'confidence_is_only_for_a_machine_reading' => 'Only a machine reading carries a confidence.',
        'effective_before_publication_must_be_declared_a_correction' => 'It takes effect before it was published. Record it as a correction if that is right.',
        'supersedes_another_source' => 'It replaces a version of a different source.',
        'the_person_may_not_decide_a_change' => 'That person may not decide a change in an official text, so it cannot be left with them.',
        'no_host_to_fetch' => 'This source has no address to read, so it cannot be read automatically.',
        'needs_credentials' => 'This is a government data service. It answers only with credentials, and there are none here, so it cannot be read automatically.',
        'source_not_accepted' => 'Nobody has accepted this source yet, so nothing may be read from it.',
        'not_a_draft' => 'This version is no longer a draft, so it cannot be changed. Record a new version.',
        'not_awaiting_acceptance' => 'This version is not waiting to be accepted.',
        'another_version_is_already_in_force_from_that_date' => 'Another accepted version starts on the same day. Say which one it replaces.',
        'not_accepted' => 'This version was never accepted, so there is nothing to take back.',
        'no_change_was_detected' => 'That reading found no difference, so there is nothing to review.',
        'already_reviewed' => 'Somebody has already reviewed it.',
        'not_a_country_code' => 'That is not a two-letter country code.',
        'not_a_url' => 'That is not a web address.',
        'the_text_is_no_text_layer' => 'It is a picture of a page, so there are no words to compare. Upload a file with text in it.',
        'the_text_is_unsupported' => 'There is no reader here for that kind of file.',
        'the_text_is_failed' => 'The file could not be read.',
        'a_holiday_says_where_it_was_read' => 'Say where the holidays were read.',
        'there_is_no_such_text' => 'That version of an official text is not on record.',
        'a_day_belongs_to_another_year' => 'One of the days is not in this year.',
        'a_holiday_is_named_in_both_languages' => 'Name each holiday in Arabic and in English.',
        'a_holiday_is_listed_twice' => 'The same holiday is listed twice on one day.',
        'an_empty_list_is_not_a_whole_one' => 'A list with no days in it cannot be called complete.',
        'a_weekend_says_where_it_was_read' => 'Say where the weekend was read.',
        'the_company_is_not_one_of_this_entitys' => 'That company is not linked to this entity.',
        'whoever_set_it_may_no_longer_give_out_work' => 'Whoever set this up may no longer give out legal work here.',
        'the_entity_is_no_longer_in_use' => 'The entity is no longer in use.',
        'already_done' => 'This work is already finished.',
        'already_cancelled' => 'This work was called off.',
        'blocked_states_no_reason' => 'Say what is stopping it.',
        'the_text_is_not_decided_yet' => 'This work ends when the changed text is decided on. Open the text and decide there.',
        'title_is_blank' => 'Give it a title.',
        'it_did_not_finish' => 'It was cut off before it finished.',
    ],
];
