<?php

declare(strict_types=1);

/** The pages about technology: what software brings, what it costs, whether it runs and how far it is. */
return [
    'as_told' => ':what',
    'side_by_side' => 'Each company in its own currency. They are not added up.',
    'of_no_project' => 'No project named',
    'nobody_at_first' => 'Nobody subscribed at the beginning of these days, so no share of them can be told.',
    'told_by' => ':what, told by :source',
    'datasets' => ['subscriptions' => 'Subscriptions', 'bills' => 'Bills to subscribers', 'plans' => 'Plans', 'cost_lines' => 'Costs of services', 'usage_days' => 'Use of services', 'service_checks' => 'Watching of services', 'incidents' => 'Incidents', 'resources' => 'What is rented', 'work_items' => 'Software work'],
    'coverage' => [
        'old' => 'Not read for some days. What happened since is not known.',
        'never' => 'Never read to its end so far.',
        'none' => [
            'subscriptions' => 'No billing service is connected, so nobody tells who subscribes.', 'cost_lines' => 'No cloud, model or tool that charges is connected.', 'usage_days' => 'Nobody counts how services are used.',
            'service_checks' => 'No monitoring is connected. Whether a service was up is not known.', 'work_items' => 'No repository is connected.', 'incidents' => 'Nobody tells of incidents.', 'resources' => 'Nobody tells what is rented.',
        ],
    ],
    'untold' => [
        'without_a_price' => 'Subscriptions without a price that is told, which are not in it: :n.',
        'without_a_name' => 'Subscriptions that do not say who subscribes, each counted as one subscriber: :n.',
        'from_dates' => 'Subscriptions whose past is known from their dates only: :n.',
        'told_since' => 'Subscriptions are told since :day only.',
        'paid' => 'Bills of which nobody tells what was paid: :n of :of.',
        'estimate' => 'The provider calls a part of it an estimate.',
        'no_plan' => 'No approved plan. How much was worked on is no progress.',
    ],
    'begin' => ['connect' => 'Connect a service', 'file' => 'Bring a file', 'file_how' => 'An export of any billing or cloud service, as a table.'],
    'blocks' => [
        'at_a_glance' => 'At a glance', 'begin' => 'Begin here', 'look_at' => 'Look at these', 'ways' => 'Look closer', 'projects' => 'Projects',
        'movement' => 'How it moved', 'months' => 'Month by month', 'by_project' => 'By project', 'renewals' => 'Renewals ahead', 'apart' => 'Other words for money',
    ],
    'columns' => [
        'company' => 'Company', 'project' => 'Project', 'monthly' => 'Subscribed a month', 'yearly' => 'The same for a year', 'subscribers' => 'Subscribers', 'subscriptions' => 'Subscriptions', 'per_subscriber' => 'A month from each',
        'trials' => 'On trial', 'churn' => 'Subscribers lost', 'kept' => 'Kept of what was paid', 'kept_with_more' => 'Kept, with upgrades', 'cost' => 'Cost of services', 'uptime' => 'Up while watched', 'watched' => 'Time watched', 'service' => 'Service',
        'plan' => 'Of its plan done', 'merged' => 'Changes merged', 'within' => 'Due', 'due' => 'Worth', 'overdue' => 'Payment overdue', 'word' => 'What', 'amount' => 'Amount', 'means' => 'What it says',
    ],
    'hints' => [
        'monthly' => 'Agreed prices of running subscriptions, a yearly one by its twelfth',
        'yearly' => 'Twelve times that. A pace, not income of a year',
        'subscribers' => 'A person or company once, however many subscriptions',
        'trials' => 'Not in the amounts',
        'churn' => 'Of those who subscribed at the beginning. A pause or a failed card is no loss',
        'kept' => 'Of what the same subscribers paid at the beginning, without upgrades',
        'cost' => 'As charged in these days, with tax where it is told',
        'uptime' => 'Of the time somebody watched',
        'watched' => 'The rest is not known, neither up nor down',
    ],
    'movement' => [
        'opening' => 'At the beginning', 'closing' => 'At the end', 'new' => 'New', 'more' => 'Paying more', 'back' => 'Came back', 'moved_in' => 'Moved here', 'less' => 'Paying less', 'paused' => 'Paused', 'lost' => 'Lost', 'moved_out' => 'Moved away', 'unclear' => 'No longer told',
        'how' => 'A reduction that ends shows as paying more. Trials count from the day they pay.',
    ],
    'billed' => [
        'billed' => 'Billed', 'billed_means' => 'Bills written in these days, a yearly one whole', 'collected' => 'Collected', 'collected_means' => 'What was paid of them', 'unpaid' => 'Not paid', 'unpaid_means' => 'Still open or given up',
        'once' => 'Asked for once', 'once_means' => 'Bills without a subscription. Never in the monthly amount', 'credited' => 'Credited', 'credited_means' => 'Given back or let off on bills',
        'recognised' => 'Recognised in the books', 'recognised_means' => 'Income of these days as the books have it',
    ],
    'states' => ['up' => 'Up', 'was_down' => 'Was down', 'partly_watched' => 'Partly watched', 'not_watched' => 'Not watched'],
    'look' => [
        'down' => ':name was down for :minutes minutes.',
        'not_watched' => ':name was not watched for :hours hours. Whether it was up then is not known.',
        'cost_of_nobody' => ':amount of costs at :company name no project.',
        'subscriptions_of_nobody' => 'Paying subscriptions at :company that name no project: :n.',
    ],
    'projects' => [
        'title' => 'Projects at a glance', 'about' => 'What each project brings by the month, what it costs, whether it runs and how far its plan is.',
        'how' => 'Costs are those that name the project or carry its label. What names nobody is not spread over them.',
        'method' => 'Progress is told against an approved plan only. How many changes were made says nothing about it.',
    ],
    'recurring' => [
        'title' => 'Recurring revenue', 'about' => 'What is subscribed by the month, who came, who left, and what was billed beside it.',
        'method' => 'A yearly price counts by its twelfth and a week as a 52nd of a year. It is what was agreed, not income of the books.',
        'months_how' => 'What was subscribed at the end of each month, at the rate of that day.',
        'by_project_how' => 'A subscriber of two projects counts in both, so subscribers of projects are not added up.',
        'within' => 'Within :n days', 'renewals_how' => 'Worth is what a renewal asks at its price today. Each line holds the ones before it.',
        'apart_how' => 'Each says something else, and none is added to another or to the monthly amount.',
        'look' => [
            'overdue' => 'Subscriptions at :company with a late or failed payment: :n. They still count.',
            'ending' => 'Subscriptions at :company that were cancelled and run until their end: :n.',
            'unknown' => 'Subscriptions at :company of which nobody tells whether they run: :n.',
            'billed_twice' => 'Bills :one and :other ask :amount for the same days of one subscription.',
            'no_rate' => 'Subscriptions in a currency without a rate: :n. So no sum is told.',
        ],
    ],
];
