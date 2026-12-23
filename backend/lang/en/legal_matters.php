<?php

declare(strict_types=1);

/* What is said of risks and cases: what was corrected on one, and who was put in charge. The Arabic is in the file of the same name. */
return [
    'given' => [
        'risk' => [
            'title' => 'A risk was given to you',
            'body' => ':who put you in charge of a risk of :whose. Open it to see what it is about.',
            'body_plain' => 'You were put in charge of a risk of :whose. Open it to see what it is about.',
        ],
        'case' => [
            'title' => 'A case was given to you',
            'body' => ':who put you in charge of a case of :whose. Open it to see what it is about.',
            'body_plain' => 'You were put in charge of a case of :whose. Open it to see what it is about.',
        ],
    ],

    'field' => [
        'severity' => 'Severity',
        'likelihood' => 'Likelihood',
        'confidence' => 'Certainty of the facts',
        'statutory_deadline' => 'Legal deadline',
        'responsible_user_id' => 'Responsible',
        'legal_obligation_id' => 'The duty it belongs to',
        'required_closure_documents' => 'Documents needed to close it',
        'penalty' => 'Penalty',
        'financial_impact' => 'Other cost',
        'filed_on' => 'Filed on',
        'hearing_on' => 'Hearing',
        'action_deadline' => 'Answer by',
        'jurisdiction_id' => 'Place',
        'forum' => 'Where it is heard',
        'authority_id' => 'Authority',
        'forum_name' => 'Name of the authority or the court',
        'posture' => 'Which side we are on',
        'counterparty' => 'The other side',
        'reference' => 'Reference',
        'rewritten' => 'Written anew',
    ],

    /* As parts of a list, after "Written anew". */
    'sentence' => [
        'title' => 'the title in English',
        'title_ar' => 'the title in Arabic',
        'description' => 'the description in English',
        'description_ar' => 'the description in Arabic',
        'remediation_plan' => 'what we intend to do',
    ],

    'likelihood' => [
        'almost_certain' => 'Almost certain',
        'likely' => 'Likely',
        'possible' => 'Possible',
        'unlikely' => 'Unlikely',
        'rare' => 'Rare',
    ],
    'evidence_kind' => [
        'document' => 'Document',
        'transaction' => 'Transaction',
        'filing_receipt' => 'Filing receipt',
        'correspondence' => 'Correspondence',
        'calculation' => 'Calculation',
        'external_reference' => 'External reference',
    ],
    'posture' => [
        'brought_by_us' => 'Brought by us',
        'brought_against_us' => 'Brought against us',
    ],

    /* A penalty in one line: the amount, and what it rests on. */
    'penalty' => [
        'actual' => ':amount, imposed by an authority',
        'confirmed' => ':amount, agreed by the business',
        'expected' => ':amount, estimated from a rule',
        'assumed' => ':amount, assumed',
    ],
    'between' => 'between :low and :high',

    'withheld' => 'Not shown to you',
    'out_of_reach' => 'One you cannot open',
];
