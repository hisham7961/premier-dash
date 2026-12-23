<?php

declare(strict_types=1);

/* What the registers of the Legal Center say as reports. The Arabic is in the file of the same name. */
return [
    'no_entity' => 'No registered company is on record behind the companies you are looking at, so there is nothing to list.',
    'no_rules' => 'No approved rules cover :places, so what is owed there is not known.',
    'nothing' => [
        'legal_duties' => 'No duty is on record. That does not mean nothing is owed.',
        'legal_licences' => 'No licence, certificate or registration is on record.',
        'legal_filings' => 'No filing has been prepared in the books you can see.',
        'legal_cases' => 'No case is open.',
        'legal_rules' => 'No open duty of these companies rests on a rule.',
    ],
    'once' => 'One time only',
    'no_proof' => 'Nothing accepted yet',
    'version' => 'Version :version',
    'filing' => 'A filing',
    'licence' => [
        'expired' => 'It has run out',
        'due' => 'It runs out within :days days',
        'not_recorded' => 'Its last day is not recorded',
        'later' => 'In date',
    ],
    'paper' => ['named' => 'On file', 'none' => 'Not on file'],
    'case' => [
        'type' => [
            'violation' => 'Violation', 'dispute' => 'Dispute', 'claim' => 'Claim',
            'objection' => 'Objection', 'appeal' => 'Appeal', 'proceeding' => 'Court proceeding',
        ],
        'forum' => [
            'authority' => 'An authority', 'court' => 'A court', 'arbitration' => 'Arbitration',
            'between_the_parties' => 'Between the parties',
        ],
        'stage' => [
            'draft' => 'Draft', 'lodged' => 'Lodged', 'under_review' => 'Under review', 'pleadings' => 'Pleadings',
            'hearing_set' => 'Hearing set', 'awaiting_decision' => 'Awaiting decision', 'decided' => 'Decided',
            'settled' => 'Settled', 'withdrawn' => 'Withdrawn', 'lapsed' => 'Lapsed',
        ],
        'next' => [
            'answer' => 'An answer is due', 'hearing' => 'A hearing', 'late' => 'An answer was due and none is recorded',
            'none' => 'No date is recorded',
        ],
    ],
];
