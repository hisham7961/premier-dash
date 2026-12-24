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
            'capitalOption' => ['write' => 'Writing and asking for it'], 'capitalOptions' => ['write' => 'Writing down what capital would be used for'], 'portfolio' => ['export' => 'Taking it out as a file'], 'portfolioCapital' => ['write' => 'Saying how options depend on each other'], 'portfolioCompare' => ['reports' => 'Finished reports of a group'], 'portfolioRecord' => ['write' => 'Changing it'], 'portfolioRecords' => ['write' => 'Writing a new one'],
            'guardian' => ['settings' => 'How the guardian watches'], 'incident' => ['acts' => 'What may be done about it'], 'knowledge' => ['imports' => 'Tables and papers of the company'], 'sources' => ['sites' => 'The sites that were read']],
        'legal' => [
            'thresholds' => ['forecast' => 'The forecast of when a limit is reached'],
            'tax' => ['consistency' => 'The check of what was charged against these settings'],
        ],
    ],
];
