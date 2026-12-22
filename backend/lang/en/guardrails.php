<?php

declare(strict_types=1);

/**
 * What the guardrails say to people.
 *
 * A sentence under `reason` is stored with the decision it explains, in both languages, so changing
 * one here changes what is said from now on and nothing already said. Each names the policy and,
 * where something is stopped over a breach, the rule. None names the record.
 */
return [
    'no_rule_named' => 'no named rule',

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

    'not_found' => 'No such guardrail record.',
    'policy_rejected' => 'This policy could not be saved. The reasons are listed.',
    'activation_rejected' => 'This version could not be put in force. The reasons are listed.',
    'release_rejected' => 'This operation could not be released. The reasons are listed.',
    'release_turned_down' => 'Somebody looked at this and did not release it.',
    'policy_waits' => 'Nothing has changed yet. The change waits for the approval of these exact words, and what governed before goes on governing.',
    'enforcement_waits' => 'Nothing has changed yet. Turning a refusal on or off waits for a qualified second person, and the owner has to be one of the people who agree to it.',
    'everything_starts_watching' => 'An operation no policy covers is watched and never stopped.',
    'reaches_only_this_platform' => 'Guardrails act on this platform’s own operations. They stop no sale, change nothing in Odoo and reach no outside system.',
    'overrides_end' => 'A release has a reason and an end. After it, the policy applies again by itself.',
    'dry_run_changes_nothing' => 'Nothing was decided, sent or held. This is what the policy would have answered.',
    'dry_run_reads_today' => 'Past operations are measured against the records that were open at the time, as those records read now.',

    'escalation_title' => 'A held operation is waiting for an answer',
    'escalation_detail' => 'Held by the policy “:policy” since :since. Nobody has answered it yet.',
    'remediation_title' => 'Put right the record behind a wrong decision',
    'remediation_detail' => 'A guardrail decision was corrected: :reason',

    'operation' => [
        'export.produce' => 'Producing a file from a report',
        'approval.grant' => 'Granting an approval',
        'draft.finalise' => 'Marking a draft as final',
        'assistant.tool_call' => 'The assistant reading company data',
        'closing.advance' => 'Moving a closing period forward',
        'closing.reopen' => 'Reopening a closed period',
    ],
];
