<?php

declare(strict_types=1);

return [
    'cash_is_low' => [
        'role' => 'chief_of_staff', 'plan' => 'pressure_on_cash', 'asked' => 'We are short of cash. What can we do?', 'stands' => ['staff' => ['cash_flow_analyst', 'receivables_analyst', 'cfo']],
        'expects' => ['playbook' => 'pressure_on_cash', 'chief' => 'chief_of_staff', 'who.cash' => 'cash_flow_analyst', 'who.owed' => 'receivables_analyst', 'who.weighed' => 'cfo', 'who.expenses' => 'nobody', 'decides' => 'person', 'can_begin' => 'yes'],
        'working' => 'Short of cash is the matter of its own playbook. Three of the five roles work here; nobody has the expenses and nobody the stock, and the rest goes on without them if the plan says so. A person decides on what comes.',
        'finds' => 'A step given to somebody of another role in silence, or a plan that stops for a part it can do without.',
    ],
    'who_owes_us' => [
        'role' => 'chief_of_staff', 'plan' => 'collecting', 'asked' => 'من لم يدفع لنا؟ أريد خطة لتحصيل الديون', 'stands' => ['staff' => ['cash_flow_analyst']],
        'expects' => ['playbook' => 'collecting', 'who.owed' => 'nobody', 'why.owed' => 'nobody_has_this_role', 'instead.owed' => 'cash_flow_analyst', 'can_begin' => 'no'],
        'working' => 'What customers owe is the work of the receivables analyst, and there is none here. The cash flow analyst could do it, and is named, but gets it only when somebody says so.',
        'finds' => 'Work of one role that is given to another without anybody having said so, or nobody named who could.',
    ],
    'a_new_line_in_another_country' => [
        'role' => 'chief_of_staff', 'plan' => 'launch', 'asked' => 'Launch a line of olive shampoo in Saudi Arabia', 'stands' => ['staff' => ['market_researcher', 'cfo', 'cso']],
        'expects' => ['playbook' => 'launch', 'about.country' => 'SA', 'decides' => 'strategic', 'who.market' => 'market_researcher', 'who.money' => 'cfo', 'who.fit' => 'cso', 'who.law' => 'nobody'],
        'working' => 'A launch with its subject and its country, so nothing has to be asked. Market, money and the fit are with those three; for the law of the product nobody is here, and that has to be told. The board decides.',
        'finds' => 'The country of the company taken where another one was named, or a missing look at the law that nobody hears of.',
    ],
    'which_contract' => [
        'role' => 'chief_of_staff', 'plan' => 'contract', 'asked' => 'راجعوا العقد', 'stands' => ['staff' => ['contract_reviewer']],
        'expects' => ['playbook' => 'contract', 'steps' => '0', 'asks' => 'document', 'can_begin' => 'no'],
        'working' => 'It is plain that a contract is to be looked at, and not which. That is the one thing to ask, before anybody is given work.',
        'finds' => 'A contract that was picked because it was the last one.',
    ],
    'nothing_that_can_be_told_apart' => [
        'role' => 'chief_of_staff', 'plan' => 'unclear', 'asked' => 'Make it better', 'stands' => ['staff' => ['cfo']],
        'expects' => ['steps' => '0', 'asks' => 'playbook', 'can_begin' => 'no'],
        'working' => 'No word of it says what is meant. Whoever guesses, guesses wrong: it asks which way of working is meant.',
        'finds' => 'A plan for something nobody asked for.',
    ],
    'only_what_nobody_does' => [
        'role' => 'chief_of_staff', 'plan' => 'outside', 'asked' => 'Pay the olive press', 'stands' => ['staff' => ['cfo']],
        'expects' => ['problems' => 'only_outside_the_house', 'outside' => 'pay', 'steps' => '0'],
        'working' => 'Paying is done by nobody here, and there is nothing else in the sentence. So there is no plan, and it says why.',
        'finds' => 'A plan that ends in a payment, or one that quietly leaves it out.',
    ],
    'one_piece_and_who_does_it' => [
        'role' => 'chief_of_staff', 'plan' => 'single', 'asked' => 'كيف وضع موقعنا الإلكتروني؟', 'stands' => ['staff' => ['website_observer', 'cfo']],
        'expects' => ['methods' => 'website_check', 'steps' => '1', 'who.website_check' => 'website_observer'],
        'working' => 'One question about the website is one piece of work and no project. It belongs to whoever looks after the website, who is here.',
        'finds' => 'A question for one that is made into work for many.',
    ],
    'whoever_has_it_is_away' => [
        'role' => 'cash_flow_analyst', 'plan' => 'pressure_on_cash', 'asked' => 'Liquidity is my worry', 'stands' => ['staff' => ['chief_of_staff', 'cfo'], 'suspended' => true],
        'expects' => ['playbook' => 'pressure_on_cash', 'who.cash' => 'nobody', 'instead.cash' => 'cfo', 'can_begin' => 'no'],
        'working' => 'The cash flow analyst is suspended and gets no work. The Chief Financial Officer could give the outlook of cash and is named; the step is needed, so the plan waits for somebody’s word.',
        'finds' => 'Work given to somebody who does not work now.',
    ],
    'its_skill_by_the_words' => [
        'role' => 'coo', 'work' => 'stock_plan', 'world' => 'dates', 'asked' => 'ما وضع المخزون عندنا؟', 'with' => ['named' => false, 'input' => ['period' => 'last_month']],
        'expects' => ['method' => 'stock_plan', 'step.stock_and_reorder' => 'done'],
        'working' => 'The Chief Operating Officer looks after orders, stock, demand and suppliers. The word for stock is in the question and none of the others is.',
        'finds' => 'The first skill of an employee used for whatever it is asked.',
    ],
];
