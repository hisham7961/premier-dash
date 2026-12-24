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
        'strategy' => ['accountability' => ['lessons' => 'Approving lessons'], 'decision' => ['acts' => 'What may be done with the decision'], 'warRoom' => ['calls' => 'Calling the board'], 'guardian' => ['settings' => 'How the guardian watches'], 'incident' => ['acts' => 'What may be done about it'], 'knowledge' => ['imports' => 'Tables and papers of the company'], 'sources' => ['sites' => 'The sites that were read'], 'rivals' => ['manage' => 'Naming competitors and choosing what is read', 'judge' => 'Judging what was found and adding to it'], 'rivalsCompare' => ['judge' => 'Judging what was found and adding to it'], 'rivalsChanges' => ['answer' => 'Answers and who does what'], 'rival' => ['manage' => 'Naming competitors and choosing what is read', 'judge' => 'Judging what was found and adding to it', 'answer' => 'Answers and who does what']],
        'legal' => [
            'thresholds' => ['forecast' => 'The forecast of when a limit is reached'],
            'tax' => ['consistency' => 'The check of what was charged against these settings'],
        ],
    ],
];
