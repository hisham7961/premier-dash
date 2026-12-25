<?php

declare(strict_types=1);

/* What the budget of research says: to whoever asks for one, to whoever approves it, and where something stands still. */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    'all_research' => 'All research',
    'one_watchlist' => ':work, one watchlist',
    'one_source' => ':work, only for :source',
    'paid_search' => 'Paid search service',
    'free_source' => 'Public pages and free lists',

    'modules' => [
        'discovery' => 'Company and brand discovery',
        'watchlists' => 'Watchlists',
        'presence' => 'Digital presence',
        'competitors' => 'Competitors',
        'markets' => 'Markets and expansion',
        'opportunities' => 'Opportunities',
        'law' => 'Laws and rules',
        'autopilot' => 'Daily monitoring of the business',
        'planning' => 'Plans and scenarios',
        'officer' => 'Strategy adviser',
    ],

    'units' => [
        'pages' => 'Pages read',
        'bytes' => 'Bytes loaded',
        'seconds' => 'Seconds of reading',
        'renders' => 'Pages opened in a browser',
        'searches' => 'Searches',
        'tokens' => 'Tokens of paid models',
    ],

    'when_used_up' => [
        'pause' => 'When it is used up, this research stops until somebody lets it go on.',
        'free' => 'When it is used up, research goes on with free sources only.',
        'queue' => 'When it is used up, the rest waits for the next day.',
        'ask' => 'When it is used up, this research stops and somebody is asked.',
    ],

    'problems' => [
        'not_permitted' => 'You may not do this for this company.',
        'until_is_past' => 'The last day of this budget has passed.',
        'nothing_to_pay_for' => 'Choose at least one paid source, or leave the amount out.',
        'money_is_missing' => 'Paid sources and tokens need an amount for the month.',
        'more_than_the_month' => 'The amount for a day or a run is more than the amount for the month.',
        'no_rate' => 'There is no exchange rate from this currency to the US dollar, which the providers charge in. Give the amount in US dollars.',
        'asked_by_the_same' => 'Whoever asked for this budget does not approve it, unless they are an owner.',
        'not_waiting' => 'This budget is not waiting for an answer any more.',
        'not_in_force' => 'This budget is not in force any more.',
        'state_moved' => 'What you were asked about has changed since. Read it again before you decide.',
        'strategy_is_off' => 'The strategic center is off for this company, so nothing is approved in it now.',
        'unknown' => 'What this was asked about is not there any more.',
        'two_companies_at_least' => 'Choose at least two companies, or all of them.',
        'bounds_nothing' => 'Give an amount or a number of pages for the month.',
        'pages_have_no_provider' => 'Pages are read without a provider. Leave the provider out, or the pages.',
        'unknown_company' => 'One of the companies was not found.',
        'advice_has_changed' => 'The proposal has changed since you read it. Look at it again.',
    ],

    'paid_sources' => ['search_service' => 'Web search service'],

    'approval' => [
        'title' => 'Research budget: :work',
        'money' => 'At most :amount :window',
        'limit' => ':unit: at most :most :window',
        'windows' => ['run' => 'in one run', 'day' => 'in one day', 'month' => 'in one month'],
        'nothing_paid' => 'No paid source',
        'paid' => 'Paid sources: :sources',
    ],

    'expected' => [
        'basis' => 'What was used so far, and for the :left days left the average of the last :days days.',
        'too_short' => 'It takes at least :days days of use to say what the month comes to.',
    ],
    'partly_estimated' => 'Of this, US$ :amount is our estimate from the price list. The provider reported the rest.',

    'tower' => [
        'title' => 'Research budget',
        'stands_still' => 'Research stands still. :taken of :most pages were read this month.',
        'used_up' => 'The :most pages of this month are read.',
        'nearly_used_up' => ':taken of :most pages were read this month, so little is left.',
        'enough_left' => ':taken of :most pages were read this month.',
    ],

    'waits' => [
        'budget' => 'A research budget waits for an answer: :work',
        'used_up' => 'Research stopped because its budget is used up: :work',
    ],

    'found' => ['spend.budget' => 'Research budgets', 'spend.used_up' => 'Research that stands still'],

    'advice' => [
        'proposes' => 'The benchmark knows a model that does this better.',
        'none_is_better' => 'No other model that was measured does this clearly better, or as well for clearly less.',
        'nothing_like_it' => 'The benchmark has no questions like this work, so it proposes nothing.',
        'no_model_first' => 'No model is set for this work yet.',
        'not_benchmarked' => 'The model asked first has not been through the benchmark, so there is nothing to compare with.',
        'too_few_answers' => 'The benchmark has :answers answers like this work and needs :least, so it proposes nothing.',
        'measured_long_ago' => 'The model asked first was last measured more than :days days ago, so it cannot be compared until it is measured again.',
        'nobody_to_compare' => 'No other model that may be used here has :least answers from the same questions, so nothing is proposed.',
    ],
];
