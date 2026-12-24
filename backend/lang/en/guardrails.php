<?php

declare(strict_types=1);

/**
 * What the guardrails say to people.
 *
 * A sentence under `reason` is stored with the decision it explains, in both languages, so changing
 * one here changes what is said from now on and nothing already said. Each names the policy, where
 * somebody wrote one, and the rule where something is stopped over a breach. None names the record.
 */
return [
    'reason' => [
        'proceeded' => [
            'none' => 'Nothing on record concerns this operation.',
            'every_time' => 'This operation is watched. Nothing on record concerns it.',
            'violation' => 'An established breach is on record. No policy stops this operation over it, so it went ahead.',
            'suspected' => 'A possible breach is on record. No policy stops this operation over it, so it went ahead.',
            'evidence_missing' => 'A duty that applies has nothing on record to show it was met. That is a gap in the file and not a breach, so the operation went ahead.',
            'unknown' => 'Whether a rule applies here could not be determined. Nothing was stopped and no breach was recorded.',
            'rule_stale' => 'The rule behind a recorded breach can no longer be relied on, so the operation went ahead.',
            'engine_unavailable' => 'The registers could not be read and no policy covers this operation, so it went ahead unchecked.',
            'integration_unavailable' => 'The accounts behind this operation have stopped arriving. No policy stops it for that, so it went ahead.',
        ],
        'warned' => [
            'none' => 'Nothing on record concerns this operation.',
            'every_time' => 'The policy “:policy” asks that this operation be noted every time. It went ahead.',
            'violation' => 'The policy “:policy” points to an established breach on record. The operation went ahead.',
            'violation_with_no_policy' => 'An established breach is on record. This is advice only, and the operation went ahead.',
            'suspected' => 'The policy “:policy” points to a possible breach on record. The operation went ahead.',
            'evidence_missing' => 'The policy “:policy” points to a duty with nothing on record to show it was met. That is a gap in the file and not a breach, so the operation went ahead.',
            'unknown' => 'The policy “:policy” could not tell whether its rule applies here. Nothing was stopped and no breach was recorded.',
            'rule_stale' => 'The policy “:policy” rests on a rule that can no longer be relied on, so it stopped nothing.',
            'engine_unavailable' => 'The policy “:policy” could not be checked, because the registers could not be read. It says to go ahead then.',
            'integration_unavailable' => 'The policy “:policy” could not be checked fully, because the accounts behind this operation have stopped arriving. It says to go ahead then.',
        ],
        'held' => [
            'every_time' => 'The policy “:policy” asks for a second person every time. This is waiting for somebody who may release it.',
            'violation' => 'The policy “:policy” holds this while an established breach of :rule is on record. It is waiting for somebody who may release it.',
            'violation_of_no_named_rule' => 'The policy “:policy” holds this while an established breach is on record. It is waiting for somebody who may release it.',
            'suspected' => 'The policy “:policy” holds this while a possible breach is being looked into. It is waiting for somebody who may release it.',
            'evidence_missing' => 'The policy “:policy” holds this because a duty has nothing on record to show it was met. That is a gap in the file and not a breach. It is waiting for somebody who may release it.',
            'rule_stale' => 'The policy “:policy” rests on :rule, which can no longer be relied on, and holds this until somebody has looked. It is waiting for somebody who may release it.',
            'engine_unavailable' => 'The policy “:policy” could not be checked, because the registers could not be read. It holds the operation then, until somebody who may release it has looked.',
            'integration_unavailable' => 'The policy “:policy” holds this because the accounts behind it have stopped arriving. It is waiting for somebody who may release it.',
        ],
        'blocked' => [
            'violation' => 'The policy “:policy” refuses this. It rests on :rule, and an established breach of that rule is on record.',
            'rule_stale' => 'The policy “:policy” refuses this over a recorded breach of :rule. That rule can no longer be relied on, and the policy says to go on refusing until somebody has looked.',
            'engine_unavailable' => 'The policy “:policy” could not be checked, because the registers could not be read. It says to refuse then. Somebody with the authority can review it by hand.',
            'integration_unavailable' => 'The policy “:policy” refuses this because the accounts behind it have stopped arriving. Somebody with the authority can review it by hand.',
        ],
        'released' => [
            'approval' => 'The policy “:policy” would have stopped this. Somebody with the authority released it, once.',
            'override' => 'The policy “:policy” would have stopped this. An override with a stated reason and an end date let it through.',
            'correction' => 'The policy “:policy” would have stopped this. The decision was found to be wrong, and the correction let it through.',
            'emergency' => 'The policy “:policy” would have stopped this while it could not be checked. Somebody reviewed it by hand and let it through.',
        ],
    ],

    // To an adviser, who is not told which policy spoke or what is on record.
    'outside' => [
        'held' => 'The business wants somebody there to look at this before it goes on. It is waiting for them.',
        'blocked' => 'The business does not allow this at present. Ask whoever engaged you.',
    ],

    // Added to a warning for somebody who has no page to put anything right on.
    'who_can_say_more' => 'Whoever looks after compliance in your company can say what it is about.',

    // Said outside the page, so neither names whose operation it was nor what was on record.
    'alert' => [
        'advised' => [
            'title' => 'Work is going ahead over an established breach',
            'body' => 'An established breach is still open. Nothing was stopped or changed over it. Put right what it names and close it with proof.',
        ],
        'warned' => [
            'title' => 'An operation went ahead with a warning',
            'body' => 'A guardrail policy had something to say about this: :operation. The guardrails page says what was found and what to do about it.',
        ],
        'held' => [
            'title' => 'An operation is waiting to be released',
            'body' => 'A guardrail policy holds this until somebody releases it: :operation.',
        ],
        'blocked' => [
            'title' => 'A guardrail refused an operation',
            'body' => 'A guardrail policy refused this: :operation.',
        ],
        'unanswered' => [
            'title' => 'A held operation has waited too long',
            'body' => 'Nobody has answered this within the time its policy allows: :operation.',
        ],
    ],

    'not_found' => 'No such guardrail record.',
    'policy_rejected' => 'This policy could not be saved. The reasons are listed.',
    'activation_rejected' => 'This version could not be put in force. The reasons are listed.',
    'release_rejected' => 'This operation could not be released. The reasons are listed.',
    'release_turned_down' => 'Somebody looked at this and did not release it.',
    'policy_waits' => 'Nothing has changed yet. The change waits for the approval of these exact words, and what governed before goes on governing.',
    'enforcement_waits' => 'Nothing has changed yet. Turning a refusal on or off waits for a qualified second person, and the owner has to be one of the people who agree to it.',
    'without_a_policy' => 'Where no policy is written the platform only advises. Over an established breach it tells whoever acts and whoever is responsible, and it stops and changes nothing.',
    'reaches_only_this_platform' => 'Guardrails act on this platform’s own operations. They stop no sale, change nothing in Odoo and reach no outside system.',
    'overrides_end' => 'A release has a reason and an end. After it, the policy applies again by itself.',
    'dry_run_changes_nothing' => 'Nothing was decided, sent or held. This is what the policy would have answered.',
    'dry_run_reads_today' => 'Past operations are measured against the records that were open at the time, as those records read now.',
    'dry_run_ignores_arrivals' => 'Whether the accounts were arriving on those days is not kept, so it is left out.',
    'dry_run_counts_the_assistant' => 'What the assistant looked up is counted and never listed.',
    'company_without_a_person' => 'These companies are matched to no legal entity, so nothing on the registers can be read for them. Only policies about the company itself or the whole group speak.',

    'escalation_title' => 'A held operation is waiting for an answer',
    'escalation_detail' => 'Held by the policy “:policy” since :since. Nobody has answered it yet.',
    'remediation_title' => 'Put right the record behind a wrong decision',
    'remediation_detail' => 'A guardrail decision was corrected: :reason',

    /* Files made from a screen and not from a report. */
    'view' => [
        'ad_hoc' => 'A view put together on the spot',
        'reorder' => 'What to order again',
        'what_if_scenarios' => 'What-if scenarios',
        'budget_variance' => 'Budget against actual',
        'reconciliation' => 'Reconciliation with Odoo',
        'custom_report' => 'Custom report',
        'compliance_report' => 'Compliance report',
        'audit_findings' => 'Findings of the books audit',
        'transfer_pricing_workpaper' => 'Transfer pricing file',
        'closing_package' => 'Closing package',
        'filing_document' => 'Document of a filing',
        'tax_workpaper' => 'Tax workpaper',
        'evidence_package' => 'Evidence package',
        'advisor_pack' => 'Pack for an adviser',
        'consolidation' => 'Report of a group of companies',
        'own_books' => 'Statement out of the books kept here',
    ],

    'what' => [
        'letter' => 'Letter :number',
        'closing' => [
            'in_review' => ':period, on to review',
            'approved' => ':period, on to approval',
        ],
    ],

    'operation' => [
        'export.produce' => 'Producing a file from a report',
        'approval.grant' => 'Granting an approval',
        'draft.finalise' => 'Marking a draft as final',
        'assistant.tool_call' => 'The assistant reading company data',
        'closing.advance' => 'Moving a closing period forward',
        'closing.reopen' => 'Reopening a closed period',
    ],

    /*
     * The words for every value a screen can show, published once so that the web and the handset
     * say the same thing. `GuardrailVocabularyTest` holds each list to the constants it names.
     */
    'word' => [
        'posture' => [
            'observe' => 'Watches',
            'warn' => 'Warns',
            'hold' => 'Asks for a person',
            'block' => 'Refuses',
        ],
        'effect' => [
            'proceeded' => 'Went ahead',
            'warned' => 'Went ahead with a warning',
            'released' => 'Released',
            'held' => 'Held',
            'blocked' => 'Refused',
        ],
        // What would happen, for an answer nobody has asked for yet.
        'would' => [
            'proceeded' => 'Would go ahead',
            'warned' => 'Would go ahead with a warning',
            'held' => 'Would wait for a person',
            'blocked' => 'Would be refused',
        ],
        'finding' => [
            'violation' => 'An established breach',
            'suspected' => 'A possible breach',
            'evidence_missing' => 'A duty with nothing on record to show it was met',
            'unknown' => 'Not known whether a rule applies',
            'none' => 'Nothing found',
            'rule_stale' => 'A breach of a rule that can no longer be relied on',
            'engine_unavailable' => 'The check could not be made',
            'integration_unavailable' => 'The accounts have stopped arriving',
            'proposed' => 'Suggested by the assistant, confirmed by nobody',
        ],
        'what_to_do' => [
            'violation' => 'If the breach still stands, put right what it names and close it with proof.',
            'suspected' => 'If nobody has settled it yet, have somebody look into it and say whether it is a breach.',
            'evidence_missing' => 'If the duty was met, add the document that shows it. If it was not, record that.',
            'unknown' => 'Record the facts the rule asks about, so that it can be answered.',
            'rule_stale' => 'Have the rule checked against its official text before anybody relies on it.',
            'engine_unavailable' => 'Try again when the registers can be read. If it cannot wait, somebody with the authority can review it by hand.',
            'integration_unavailable' => 'Find out why the accounts stopped arriving, then try again.',
        ],
        'trigger' => [
            'on_finding' => 'When something is on record',
            'every_time' => 'Every time',
        ],
        'behaviour' => [
            'proceed' => 'Let it go ahead, and say so',
            'hold' => 'Ask for a person',
            'block' => 'Refuse',
        ],
        'situation' => [
            'outage' => 'When the registers cannot be read',
            'stale_rule' => 'When the rule can no longer be relied on',
            'integration_unavailable' => 'When the accounts stop arriving',
            'missing_evidence' => 'When nothing on record shows a duty was met',
        ],
        'violation_type' => [
            'late_or_missing_filing' => 'A late or missing filing',
            'missing_registration' => 'A missing registration',
            'incomplete_records' => 'Incomplete records',
            'wrong_tax_treatment' => 'The wrong tax treatment',
            'penalised_conduct' => 'Something that carries a penalty',
            'unclassified' => 'Not classified',
        ],
        'severity' => [
            'critical' => 'Critical',
            'high' => 'High',
            'medium' => 'Medium',
            'low' => 'Low',
            'none' => 'Not graded',
        ],
        'severity_threshold' => [
            'critical' => 'Critical only',
            'high' => 'High or worse',
            'medium' => 'Medium or worse',
            'low' => 'Low or worse',
        ],
        'scope_kind' => [
            'global' => 'The whole group',
            'legal_entity' => 'One legal entity',
            'company' => 'One company',
        ],
        'dimension' => [
            'scope' => 'Whose operation',
            'rule_version' => 'Which rule',
            'violation_type' => 'What kind of breach',
            'severity' => 'How severe',
            'activity' => 'Which activity',
            'jurisdiction' => 'Which place',
            'operation' => 'Which operation',
        ],
        'dimension_state' => [
            'matched' => 'Matches',
            'not_asked' => 'Any',
            'not_matched' => 'Does not match',
            'not_known' => 'Not on record',
        ],
        'because' => [
            'no_policy_covers_this' => 'No policy covers this, so the platform advises over an established breach and stops nothing.',
            'the_only_policy_that_covers_this' => 'It is the only policy that covers this.',
            'the_closest_of_several' => 'It is the closest of the policies that cover this.',
            'what_the_policy_says_it_does_then' => 'It is what the policy says it does in this situation.',
        ],
        'closer_by' => [
            'scope' => 'is closer to this entity',
            'rule_version' => 'names the rule',
            'violation_type' => 'names the kind of breach',
            'severity' => 'names a narrower severity',
            'activity' => 'names the activity',
            'jurisdiction' => 'names a nearer place',
            'operation' => 'names the operation',
            'equally_close' => 'is equally close, and firmer or older',
        ],
        'release_kind' => [
            'override' => 'Override',
            'correction' => 'Correction',
            'emergency' => 'Emergency release',
        ],
        'basis' => [
            'engine_unavailable' => 'The registers could not be read',
            'rule_source_unavailable' => 'The rule could no longer be relied on',
            'integration_unavailable' => 'The accounts had stopped arriving',
        ],
        'made_by' => [
            'person' => 'A person',
            'schedule' => 'A schedule',
            'assistant' => 'The assistant',
        ],
        'version_state' => [
            'proposed' => 'Not in force yet',
            'live' => 'In force',
            'superseded' => 'Replaced',
        ],
        'policy_state' => [
            'in_force' => 'In force',
            'waiting_for_approval' => 'Waiting for approval',
            'approved_not_in_force' => 'Approved, not in force yet',
            'not_agreed' => 'Not agreed',
            'ended' => 'Ended',
            'cannot_run' => 'Not applied',
        ],
        'source' => [
            'risk' => 'Risk register',
            'obligation' => 'Obligations',
        ],
        'missing' => [
            'proof_the_duty_was_met' => 'Proof that the duty was met',
            'the_rule_says_it_does_not_apply_here' => 'The rule itself says it does not apply here',
            'whether_the_rule_applies' => 'Whether the rule applies',
        ],
        'detail' => [
            'every_time' => 'This policy speaks every time.',
            'only_suggested' => 'Nobody has confirmed it, so it counts for nothing here.',
            'registers_could_not_be_read' => 'The registers could not be read.',
            'policies_could_not_be_read' => 'The policies could not be read, so none could be applied.',
            'accounts_are_failing_to_arrive' => 'The accounts are failing to arrive.',
            'accounts_have_never_arrived' => 'The accounts have never arrived.',
            'accounts_have_stopped_arriving' => 'The accounts have stopped arriving.',
            'rule_version_no_longer_active' => 'The rule version is no longer in force.',
            'rule_version_not_in_force_on_this_date' => 'The rule version was not in force on this date.',
            'rule_source_not_checked_recently' => 'The text the rule rests on has not been checked recently.',
            'rule_source_unreachable_or_withdrawn' => 'The text the rule rests on can no longer be reached, or was withdrawn.',
            'approval' => 'Released once, by an approval.',
            'override' => 'Released by an override.',
            'correction' => 'Released by a correction.',
            'emergency' => 'Released in an emergency.',
        ],
    ],

    'field' => [
        'title' => 'the title in English',
        'title_ar' => 'the title in Arabic',
        'rationale' => 'the reason for the policy',
        'mode' => 'what the policy does',
        'advice' => 'whether it warns',
        'trigger' => 'when it speaks',
        'on_outage' => 'what to do when the registers cannot be read',
        'on_stale_rule' => 'what to do when the rule can no longer be relied on',
        'on_integration_unavailable' => 'what to do when the accounts stop arriving',
        'on_missing_evidence' => 'what to do when nothing on record shows a duty was met',
        'escalate_after_hours' => 'how long before it is escalated',
        'scope_kind' => 'whose operations it covers',
        'company' => 'the company',
        'company_id' => 'the company',
        'legal_entity' => 'the legal entity',
        'legal_entity_id' => 'the legal entity',
        'jurisdiction' => 'the place',
        'legal_rule_version' => 'the rule',
        'legal_rule_version_id' => 'the rule',
        'violation_type' => 'the kind of breach',
        'severity' => 'the severity',
        'activity_code' => 'the activity',
        'operation' => 'the operation',
        'policy' => 'the policy',
        'version' => 'the version',
        'approval' => 'the approval',
    ],

    /*
     * Why something was turned away, one sentence each. A key that ends in a colon and a name uses
     * the sentence for the part before the colon, with the name said by `field`.
     */
    'problem' => [
        'unknown' => 'Choose :field from what is offered.',
        'missing' => 'Fill in :field.',
        'empty' => 'There is nothing in it to decide on.',
        'scope_mismatch' => 'Name :field when the policy is about one, and leave it out when it is not.',
        'firmer_than_the_mode' => 'A policy cannot be firmer in an exception than it is otherwise. Change :field.',
        'every_time_does_not_look_at' => 'A policy that speaks every time looks at no breach, so it cannot name :field.',
        'operation_is_outside_this_platform' => 'That happens in another system. This platform does not see it start and cannot stop it, so no policy may claim to.',
        'operation_is_not_one_a_guardrail_may_cover' => 'That is not an operation a guardrail may cover.',
        'a_policy_that_stops_names_its_operation' => 'A policy that holds or refuses has to name its operation.',
        'refusing_needs_a_finding' => 'A policy may refuse only over something on record. To stop every time, ask for a person instead.',
        'an_absence_never_refuses' => 'A gap in the file never refuses anything. The most it may do is ask for a person.',
        'a_policy_for_exactly_this_exists' => 'A policy about exactly this already exists. Write its next version instead.',
        'refusing_needs_a_rule_version' => 'A refusal has to rest on a named version of a rule.',
        'rule_version_is_the_assistants_reading' => 'That rule version is the assistant’s own reading. Nothing may be refused over it.',
        'rule_version_is_not_approved' => 'That rule version has not been approved, or is no longer in force.',
        'rule_version_is_invented' => 'That rule was invented to try the software. Nothing may be refused over it.',
        'rule_version_cites_no_official_source' => 'That rule version cites no official source.',
        'rule_version_no_longer_active' => 'That rule version is no longer in force.',
        'rule_version_not_in_force_on_this_date' => 'That rule version is not in force today.',
        'rule_source_not_checked_recently' => 'The text that rule rests on has not been checked recently.',
        'rule_source_unreachable_or_withdrawn' => 'The text that rule rests on can no longer be reached, or was withdrawn.',
        'policy_is_not_in_force' => 'This policy is not in force.',
        'policy_was_written_in_an_older_vocabulary' => 'That version was written before the words it uses changed their meaning. Write it again.',
        'policy_names_an_operation_that_no_longer_exists' => 'That version names an operation that no longer exists.',
        'policy_uses_a_word_this_version_does_not_know' => 'That version uses a word that is no longer known.',
        'version_belongs_to_another_policy' => 'That version belongs to another policy.',
        'version_is_not_waiting' => 'That version is not waiting to be put in force.',
        'not_approved' => 'It has not been approved yet.',
        'not_pending' => 'It is no longer waiting.',
        'already_consumed' => 'That approval has already been used.',
        'expired' => 'The approval has run out. Propose the change again.',
        'digest_mismatch' => 'Something changed after it was approved. Propose the change again.',
        'needs_a_second_person' => 'Somebody other than the person who asked has to decide.',
        'needs_a_stated_qualification' => 'Whoever approves it has to state the qualification they approve it with.',
        'needs_the_owner' => 'The owner has to ask for it, approve it or put it in force.',
        'a_group_policy_needs_somebody_who_holds_every_company' => 'A policy for the whole group is written by somebody who holds every company.',
        'approved_by_somebody_who_does_not_hold_every_company' => 'It was approved by somebody who does not hold every company. A policy for the whole group needs one who does.',
        'not_permitted' => 'Your role does not include this.',
        'idempotency_key_holds_another_payload' => 'This was already asked for in other words.',
        'decision_stopped_nothing' => 'That operation was not stopped, so there is nothing to release.',
        'decision_is_not_waiting' => 'That operation is not waiting for anybody.',
        'decision_was_answered' => 'Somebody has already answered it.',
        'reason_is_too_short' => 'Write the reason in at least 10 characters.',
        'expiry_is_past' => 'Choose an end that has not passed yet.',
        'expiry_is_too_far' => 'That is longer than this kind of release may last.',
        'nobody_to_release_it_to' => 'Nobody in particular was stopped. Correct the decision instead.',
        'the_check_was_made' => 'The check was made and it found something. Use an override, which says so.',
        'release_has_ended' => 'That release has already ended.',
        'other' => 'It could not be done as asked.',
    ],
];
