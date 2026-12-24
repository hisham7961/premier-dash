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
            'opportunities' => ['acts' => 'Writing and changing opportunities'],
            'opportunity' => ['acts' => 'What may be done about it', 'money' => 'Money and feasibility papers'],
            'paper' => ['acts' => 'Writing a new version', 'files' => 'Taking it as a file'],
            'capitalOption' => ['write' => 'Writing and asking for it'],
            'capitalOptions' => ['write' => 'Writing down what capital would be used for'],
            'portfolio' => ['export' => 'Taking it out as a file'],
            'portfolioCapital' => ['write' => 'Saying how options depend on each other'],
            'portfolioCompare' => ['reports' => 'Finished reports of a group'],
            'portfolioRecord' => ['write' => 'Changing it'],
            'portfolioRecords' => ['write' => 'Writing a new one'],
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
            'rivals' => ['manage' => 'Naming competitors and choosing what is read', 'judge' => 'Judging what was found and adding to it'],
            'rivalsCompare' => ['judge' => 'Judging what was found and adding to it'],
            'rivalsChanges' => ['answer' => 'Answers and who does what'],
            'rival' => ['manage' => 'Naming competitors and choosing what is read', 'judge' => 'Judging what was found and adding to it', 'answer' => 'Answers and who does what'],
            'presence' => ['look' => 'Having a site or channel looked at now'],
            'presenceSite' => ['look' => 'Having a site or channel looked at now', 'judge' => 'Judging what was found'],
            'channels' => ['look' => 'Having a site or channel looked at now', 'bring' => 'Bringing statistics of a channel'],
            'reputation' => ['name' => 'Naming a page by hand', 'judge' => 'Judging what was found'],
            'presenceAdvice' => ['decide' => 'Taking up advice, drafts and tasks', 'word' => 'Having a draft worded by the assistant'],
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
