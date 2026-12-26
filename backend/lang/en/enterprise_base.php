<?php

declare(strict_types=1);

/** Why the connectivity center is closed, what stood in the way of turning it, and its nine areas. Each piece keeps its own sentences in `enterprise_<piece>.php`. */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    'closed' => [
        'off' => 'The connectivity center is not turned on for this company. What was recorded is kept, and somebody who administers the center can turn it on.',
        'part_of_the_books' => 'You hold only some of the books of this company. What the center tells rests on all of them, so it opens to whoever holds every one.',
        'not_permitted' => 'You may not view the connectivity center for this company.',
        'name_the_companies' => 'Name at least one company.',
    ],

    'problems' => [
        'not_permitted' => 'You may not turn the center on or off here.',
        'center_is_off' => 'The connectivity center is off for everybody. Turn it on first, and then for each company.',
    ],

    'areas' => [
        'tower' => ['title' => 'Enterprise Control Tower', 'about' => 'What needs to be looked at now, and how well it is known.'],
        'integrations' => ['title' => 'Enterprise Integration Center', 'about' => 'Which systems are read, for which company, and how each of them is doing.'],
        'data' => ['title' => 'Data Intelligence and Trust', 'about' => 'Which source is believed, where two disagree, and where a figure comes from.'],
        'marketing' => ['title' => 'Marketing Intelligence', 'about' => 'What was spent on advertising and what came of it.'],
        'commerce' => ['title' => 'Commerce Intelligence', 'about' => 'What the stores sell and what is left of it.'],
        'treasury' => ['title' => 'Payment and Treasury Intelligence', 'about' => 'What was captured, what was paid out and what reached the bank.'],
        'supply' => ['title' => 'Supply Chain and Logistics Intelligence', 'about' => 'What is on its way, what it cost to bring in and what will run out.'],
        'technology' => ['title' => 'SaaS and Technology Intelligence', 'about' => 'Which services are used, whether they work and what they cost.'],
        'excellence' => ['title' => 'Operational Excellence', 'about' => 'How work goes from step to step, and where it waits.'],
    ],
];
