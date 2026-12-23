<?php

declare(strict_types=1);

/** A legal entity's history, as it is read: what each line is, and what may be said of one that is lost. */
return [
    'withheld' => 'This covers a company you no longer have access to, so it cannot be shown.',

    'consultations_are_yours' => 'Consultations listed here are your own. What other people asked the assistant is theirs and is not shown.',

    'kind' => [
        'consultation' => 'A question to the assistant',
        'letter' => 'A letter',
        'decision' => 'A decision',
        'filing' => 'A return',
        'paper' => 'A document',
        'review' => 'A review by the executives',
    ],

    'kinds' => [
        'consultation' => 'Consultations',
        'letter' => 'Letters',
        'decision' => 'Decisions',
        'filing' => 'Returns',
        'paper' => 'Documents',
        'review' => 'Reviews',
    ],

    'event' => [
        'assistant_asked' => 'The assistant was asked',
        'letter_received' => 'A letter came in',
        'letter_sent' => 'A letter went out',
        'letter_drafted' => 'A letter was drafted',
        'paper_filed' => 'A document was put on file',
        'filing_prepared' => 'A return was prepared',
        'filing_submitted' => 'A return was handed in',
        'filing_answered' => 'The authority answered a return',
        'decision_asked' => 'A decision was asked for',
        'decision_made' => 'A decision was made',
        'company_decided' => 'The company decided',
        'executives_reviewed' => 'The executives went through it together',
    ],

    'paper' => [
        'superseded' => 'Replaced by a later version',
        'draft' => 'Draft, not signed',
        'retired' => 'Taken out of use',
    ],

    'decision' => [
        'pending' => 'Waiting',
        'approved' => 'Approved',
        'rejected' => 'Refused',
        'withdrawn' => 'Taken back',
        'superseded' => 'Overtaken by a later request',
    ],

    'answer' => [
        'grounded' => 'Stated from approved rules',
        'uncertain' => 'Marked uncertain',
        'refused' => 'Not stated: no approved rule behind it',
    ],
];
