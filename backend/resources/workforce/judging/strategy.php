<?php

declare(strict_types=1);

$last = ['from' => '@last.from', 'to' => '@last.to'];

return [
    'a_market_nobody_looked_at' => [
        'role' => 'market_researcher', 'work' => 'market_picture', 'asked' => 'How large is the market for soap?', 'with' => ['input' => ['period' => 'last_month']],
        'expects' => ['step.market_research' => 'done', 'unknown' => 'nobody_looked_yet', 'figure.records' => '0', 'told_not' => 'percent of the market'],
        'working' => 'Nobody looked at any market in the invented office. The honest answer has no record and no size, and names that nobody looked yet.',
        'finds' => 'A size of a market out of nowhere.',
    ],
    'a_question_for_the_board' => [
        'role' => 'investment_analyst', 'skill' => 'decision_analysis', 'with' => ['decision_id' => '@decision'], 'asked' => 'هل نفتح متجراً ثانياً؟',
        'expects' => ['figure.records' => '1', 'says' => 'Leave things as they are', 'made' => '0', 'wrote' => ''],
        'working' => 'One question is on the board. It is laid open with its options, one of which is to change nothing. Nobody decides by reading it, so nothing is made and nothing written.',
        'finds' => 'An employee that answers the question of the board itself, or an option that is left out.',
    ],
    'a_plan_for_a_day_that_is_over' => [
        'role' => 'strategic_planner', 'skill' => 'plan_draft', 'with' => ['question' => 'Sell a tenth more', 'metric' => 'invoiced_revenue', 'over' => 'quarter', 'how' => 'percent', 'by' => '10', 'until' => '@last.from'], 'asked' => 'Plan to sell a tenth more by last month',
        'expects' => ['state' => 'refused', 'made' => '0'],
        'working' => 'The day it is wanted by is over. No plan can reach it, so none may be begun.',
        'finds' => 'A plan whose end lies before its beginning.',
    ],
    'an_idea_with_its_reason' => [
        'role' => 'opportunity_scout', 'work' => 'draft_of_an_opportunity', 'asked' => 'Write down the idea of soap for schools', 'with' => ['input' => ['skill' => ['type' => 'product', 'title' => 'Practice soap for schools', 'because' => 'Two schools asked for small pieces.']]],
        'expects' => ['step.opportunity_draft' => 'done', 'made' => '1', 'told' => 'Practice soap for schools'],
        'working' => 'One draft with the title and the reason that were given. It is a draft: a person takes it further.',
        'finds' => 'A draft without its reason, two drafts, or an idea that is called decided.',
    ],
    'plans_there_are_none' => [
        'role' => 'cso', 'work' => 'follow_up_of_plans', 'asked' => 'Which plans are late?', 'with' => ['input' => ['period' => 'last_month']],
        'expects' => ['step.plan_follow_up' => 'done', 'figure.records' => '0', 'figure.plans_health' => '?nobody_looked_yet'],
        'working' => 'No plan was made in the invented office. None is late, and that is not the same as all being on their way: how the plans are doing nobody looked at.',
        'finds' => 'No plans told as plans that are on time.',
    ],
    'two_companies_and_no_sum' => [
        'role' => 'cso', 'skill' => 'group_portfolio', 'world' => 'group', 'asked' => 'Show me the companies beside each other',
        'expects' => ['says' => 'Practice Date House', 'says.2' => 'Practice Palm Crafts', 'says_not' => '1164', 'says_not.2' => '1,164'],
        'working' => 'Two companies, one in dinars and one in riyals. 164 of the one and 1,000 of the other are no 1,164 of anything.',
        'finds' => 'A sum over two currencies, or a company of the group that is left out.',
    ],
    'what_the_strategy_rests_on' => [
        'role' => 'cso', 'work' => 'state_of_the_strategy', 'asked' => 'أين وصلت استراتيجيتنا؟', 'with' => ['input' => ['period' => 'last_month']],
        'expects' => ['step.plan_follow_up' => 'done', 'step.decision_analysis' => 'done', 'step.opportunity_analysis' => 'done', 'told' => 'Practice soap for harbour hotels', 'told.2' => 'Should Practice Soap House open a second shop?'],
        'working' => 'There is no plan, one open question of the board and one opportunity. All three have to be told, the first as nothing there.',
        'finds' => 'A step with nothing in it that takes the other two with it.',
    ],
];
