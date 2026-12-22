<?php

declare(strict_types=1);

/*
 * What the compliance calendar, regulatory monitoring and the evidence register say to a reader.
 */
return [
    'notice_needs_no_answer' => 'This notice is news. There is nothing in it to take on.',
    'it_was_refused' => 'Nothing was changed.',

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
        'current' => 'Read on time, and it still says what is on record.',
        'not_watched' => 'Nobody watches it, so nobody would notice if it changed.',
        'overdue' => 'It should have been read again by now, so it may have changed.',
        'out_of_reach' => 'It could not be read the last several times.',
        'withdrawn' => 'It is no longer published.',
        'never_read' => 'It is on the list and has never been read.',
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

    'change_state' => [
        'open' => 'Waiting for a decision',
        'accepted' => 'Accepted as a change in the law',
        'refused' => 'Refused. It is not a change in the law',
    ],

    'found_by' => [
        'monitoring' => 'Found by the scheduled reading',
        'upload' => 'Found in a file somebody uploaded',
        'typed' => 'Found in a text somebody typed',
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
        'review_rule' => 'Read this rule again. It quotes the text that changed',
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
        'asked' => 'Somebody asked for it',
    ],

    'research' => [
        'off' => 'Paid research is turned off, so nothing was looked up outside this platform.',
        'not_needed' => 'Nothing needed looking up.',
        'done' => 'Paid research was done within its budget.',
        'stopped_at_the_ceiling' => 'Paid research stopped at its budget, so some questions were not looked up.',
        'unavailable' => 'Paid research is turned on and could not be reached.',
    ],

    // What was settled under a version of a rule that another now governs.
    'restatement' => [
        'open' => 'It was settled under a version of the rule that no longer governs its dates. Somebody has to say whether it stands.',
        'left_as_it_was' => 'Somebody decided that it stands as it was.',
        'to_be_corrected' => 'Somebody decided that it has to be corrected with the authority.',
    ],

    // Why something was refused, by the code the server answers with.
    'refusal' => [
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
    ],
];
