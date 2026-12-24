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
            'plan' => ['prepare' => 'Writing plans and saying how they go', 'approve' => 'Deciding on a plan', 'words' => 'Plans told in words by a model'],
            'plans' => ['prepare' => 'Writing plans and saying how they go'],
            'objectives' => ['prepare' => 'Writing plans and saying how they go'],
            'initiatives' => ['prepare' => 'Writing plans and saying how they go'],
            'analyses' => ['prepare' => 'Writing plans and saying how they go'],
            'analysis' => ['prepare' => 'Writing plans and saying how they go'],
        ],
        'legal' => [
            'thresholds' => ['forecast' => 'The forecast of when a limit is reached'],
            'tax' => ['consistency' => 'The check of what was charged against these settings'],
        ],
    ],
];
