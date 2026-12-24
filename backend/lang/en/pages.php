<?php

declare(strict_types=1);

/** The sections of a page that ask for more than the page, by the id of the page and of the section. */
return [
    'parts' => [
        'sales' => ['analysis' => 'The sales analysis'],
        'finance' => ['latePayers' => 'Who pays late'],
        'reports' => ['schedules' => 'Scheduled reports'],
        'admin' => ['thresholds' => ['brands' => 'The list of brands']],
        'consolidation' => [
            'group' => ['figures' => 'The group’s figures'],
            'reports' => ['figures' => 'The group’s figures'],
        ],
        'strategy' => [
            'guardian' => ['settings' => 'How the guardian watches'],
            'incident' => ['acts' => 'What may be done about it'],
            'knowledge' => ['imports' => 'Tables and papers of the company'],
            'sources' => ['sites' => 'The sites that were read'],
            'expansion' => ['manage' => 'Choosing which markets are followed', 'prepare' => 'Plans and what they ask for'],
            'entry' => ['prepare' => 'Plans and what they ask for'],
            'markets' => ['manage' => 'Choosing which markets are followed'],
            'market' => ['manage' => 'Choosing which markets are followed', 'judge' => 'Writing down what was seen and judging it', 'prepare' => 'Plans and what they ask for'],
            'gaps' => ['judge' => 'Writing down what was seen and judging it'],
            'partners' => ['judge' => 'Writing down what was seen and judging it'],
            'partner' => ['judge' => 'Writing down what was seen and judging it'],
        ],
        'legal' => [
            'thresholds' => ['forecast' => 'The forecast of when a limit is reached'],
            'tax' => ['consistency' => 'The check of what was charged against these settings'],
        ],
    ],
];
