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
        'fine' => 'Fine',
        'decided_on' => 'Decided on',
        'due_on' => 'To be paid by',
        'paid' => 'Payment',
        'paid_on' => 'Day of the payment',
        'rewritten' => 'Written anew',
    ],

    /* The figures a piece of evidence can bear on. */
    'affects' => [
        'penalty' => 'The penalty',
        'financial_impact' => 'The other cost',
        'sales' => 'Sales',
        'purchases' => 'Purchases',
        'tax_on_sales' => 'Tax on sales',
        'tax_on_purchases' => 'Tax on purchases',
        'tax_on_profit' => 'Tax on profit',
        'tax_withheld' => 'Tax withheld',
        'filed_return' => 'A return that was handed in',
        'customer_balances' => 'What customers owe',
        'supplier_balances' => 'What suppliers are owed',
        'stock' => 'Stock',
        'cash_and_bank' => 'Cash and bank',
        'wages' => 'Wages',
        'fixed_assets' => 'Fixed assets',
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

    'fine_waits' => 'Nothing has changed yet. The lower amount counts once a second person has agreed to it.',
    'withheld' => 'Not shown to you',
    'out_of_reach' => 'One you cannot open',
];
