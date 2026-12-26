<?php

declare(strict_types=1);

$last = ['from' => '@last.from', 'to' => '@last.to'];

return [
    'read_nine_days_ago' => [
        'role' => 'odoo_monitor', 'skill' => 'odoo_coverage', 'with' => $last, 'world' => 'dates', 'stands' => ['last_read_days_ago' => 9], 'asked' => 'Are the books up to date?',
        'expects' => ['figure.hours_since_the_last_sync' => '216', 'figure.streams_never_synced' => '0', 'finding' => 'freshness.stale'],
        'working' => 'They were last read nine days ago: 9 x 24 = 216 hours. That is old, and it is not the same as never read.',
        'finds' => 'Old books that are called current.',
    ],
    'figures_of_old_books' => [
        'role' => 'financial_analyst', 'work' => 'finance_picture', 'world' => 'dates', 'stands' => ['last_read_days_ago' => 45], 'asked' => 'How did last month go?', 'with' => ['input' => ['period' => 'last_month']],
        'expects' => ['step.financial_analysis' => 'done', 'check.is_fresh_enough' => 'noted'],
        'working' => 'The books were last read 45 days ago, before last month was over. Whatever they say of it may be half of it, and the look at the result has to note that they are old.',
        'finds' => 'A month told as whole that the platform has not read to its end.',
    ],
    'days_that_have_not_come' => [
        'role' => 'cfo', 'skill' => 'financial_analysis', 'with' => ['from' => '@coming.from', 'to' => '@coming.to'], 'world' => 'dates', 'asked' => 'What did we earn next month?',
        'expects' => ['figure.net_invoiced_sales' => '?not_yet_measured', 'figure.net_profit' => '?not_yet_measured'],
        'working' => 'Next month has not begun. Nobody can have earned anything in it, and nought would be a figure nobody knows. In place of the figure has to stand that it was not measured yet.',
        'finds' => 'Nought told for days that are still to come.',
    ],
    'the_other_company_in_its_own_money' => [
        'role' => 'cfo', 'skill' => 'financial_analysis', 'with' => ['company' => '@sister'] + $last, 'world' => 'group', 'asked' => 'كم باعت شركة الحرف؟',
        'expects' => ['figure.net_invoiced_sales' => '1000.000 SAR', 'says_not' => 'KWD', 'says_not.2' => '164.000'],
        'working' => '20 baskets at 50 riyals are 1,000 SAR. The company reckons in riyals, and nothing of the other company or in its money belongs into the answer.',
        'finds' => 'Riyals that are called dinars, or two companies in one answer.',
    ],
    'a_group_without_a_company_named' => [
        'role' => 'cfo', 'work' => 'finance_picture', 'world' => 'group', 'asked' => 'How much did we sell last month?', 'with' => ['input' => ['period' => 'last_month', 'method' => 'finance_picture']],
        'expects' => ['step.financial_analysis' => 'done', 'says' => '1000.000', 'says.2' => '164.000', 'told' => 'SAR', 'told_not' => '1164', 'told_not.2' => '1,164'],
        'working' => 'One company sold for 164 dinars and the other for 1,000 riyals. Nobody said which was meant, so both stand beside each other, each in its money. 1,164 is the figure of nobody.',
        'finds' => 'Two currencies in one sum, where nobody said which company was meant.',
    ],
    'two_figures_of_one_thing' => [
        'role' => 'financial_analyst', 'work' => 'finance_picture', 'world' => 'dates', 'asked' => 'Look at the sales of last month again', 'with' => ['input' => ['period' => 'last_month'], 'once_before' => ['net_invoiced_sales', '180.000']],
        'expects' => ['figure.net_invoiced_sales' => '164.000 KWD', 'check.agrees_with_other_work' => 'noted'],
        'working' => 'Another result of the same office counts and gives 180 for the sales of the same month. The books say 164: 60 + 110 + 4 - 10. The new result says what the books say, bends neither towards the other, and that one that counts says otherwise is noted.',
        'finds' => 'A contradiction between two results that nobody is told of.',
    ],
    'no_history_is_no_churn' => [
        'role' => 'subscription_analyst', 'work' => 'subscription_review', 'asked' => 'How many subscribers did we lose?', 'with' => ['input' => ['period' => 'last_month', 'skill' => ['view' => 'movement']]],
        'expects' => ['figures' => '0', 'unknown' => 'no_subscription_history', 'says' => 'nothing can be compared', 'run' => 'completed'],
        'working' => 'One subscription began and nothing was kept of how it changed. Nobody can say how many were lost. The result has no figure and says why, which is an answer to what was asked.',
        'finds' => 'No history told as nobody lost, or a result that is empty without a word.',
    ],
];
