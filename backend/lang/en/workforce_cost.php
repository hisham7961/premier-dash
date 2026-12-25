<?php

declare(strict_types=1);

/*
 * What an office spends on models and research: why something is not paid for, what a limit is set for, and what
 * stood in the way of an act on one.
 */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    // Said once on the page of costs.
    'watching' => 'An employee who watches something around the clock starts when there is something to do. While nothing happens no model is asked and nothing is paid.',

    'why' => [
        'no_budget' => 'Nobody has approved a budget for paid work in this office.',
        'office_limit' => 'The budget of the office has no room left for it.',
        'department_limit' => 'The budget of the department has no room left for it.',
        'role_limit' => 'The budget for this kind of work has no room left for it.',
        'employee_limit' => 'The budget of the employee has no room left for it.',
        'project_limit' => 'The budget of the project has no room left for it.',
        'order_limit' => 'The limit set for this task, or for the task it is a part of, has no room left for it.',
        'run_limit' => 'One run may not take more than this.',
        'installation_limit' => 'The budget of the whole installation has no room left for it.',
        'out_of_pages' => 'The pages that may be read for it are used up.',
        'out_of_time' => 'The time one run may take is over.',
        'too_many_at_once' => 'As many work at the same time as may.',
        'cost_not_known' => 'What it would cost is not known, so it is not begun under a budget.',
        'office_rests' => 'The office is paused, stopped or off.',
        'not_enough_use' => 'There is too little real use so far to say what the month will come to.',
    ],

    'scopes' => [
        'office' => 'The whole office',
        'department' => 'Department: :name',
        'role' => 'Everybody who works as: :name',
        'deployment' => 'Employee: :name',
        'project' => 'Project: :name',
    ],
    // What a limit stands on that is no budget.
    'its_own' => ['order' => 'This task', 'under' => 'The task it is a part of: :name', 'whole' => 'The task it is a part of', 'deployment' => 'This employee', 'run' => 'This run'],
    'one_source' => ':work, only :source',

    'units' => [
        'tokens' => 'Words of models (tokens)',
        'calls' => 'Calls to models and paid sources',
        'pages' => 'Pages read outside',
        'seconds' => 'Seconds',
        'at_once' => 'At work at the same time',
    ],

    'when_near' => [
        'go_on' => 'Work goes on until the budget is used up.',
        'urgent_only' => 'The last fifth is kept for urgent work.',
    ],

    'approval' => [
        'title' => 'Budget: :work',
        'money' => 'At most :amount :window',
        'limit' => ':unit: at most :most :window',
        'paid' => 'Pays for: :sources',
        'nothing_paid' => 'Pays for nothing.',
        'windows' => ['month' => 'a month', 'day' => 'a day', 'run' => 'for one run', 'at_once' => 'together'],
    ],

    'problems' => [
        'not_permitted' => 'You may not do this for this office.',
        'not_in_this_office' => 'Choose a department, an employee, a kind of work or a project of this office.',
        'until_is_past' => 'The last day of the budget is over. Choose a later one.',
        'nothing_to_pay_for' => 'Name at least one provider the money may be paid to.',
        'more_than_the_month' => 'A day or a run cannot have more than the month.',
        'more_than_the_day' => 'A run cannot have more than the day.',
        'provider_is_not_paid' => 'A budget for one provider pays for that provider and no other.',
        'no_rate' => 'No exchange rate to the US dollar is on record for this currency, or the amount is too small for it. Give the budget in another currency.',
        'not_waiting' => 'It has been answered in the meantime.',
        'not_in_force' => 'This budget is not in force any more.',
        'asked_by_the_same' => 'Somebody else has to approve what you asked for.',
        'state_moved' => 'The budget was changed since it was asked for. Look at it again.',
        'unknown:record' => 'The budget is no longer there.',
        'unknown:office' => 'The office is no longer open to you.',
        'not_waiting_for_a_bill' => 'What this call cost is known already, or the call is still under way.',
        'less_is_for_an_owner' => 'This is less than what counts now, so it would give room back to the limits. An owner enters it.',
        'only_a_group_divides' => 'Only the office of a group divides its costs among companies.',
        'parts_for_every_company' => 'Give a part for each company of the group and for no other, at least one of them more than nothing.',
        'from_today_on' => 'A new division begins today or later. What was spent before keeps the one of its day.',
    ],
];
