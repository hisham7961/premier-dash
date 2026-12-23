<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| What one form or question says of a value, where the general sentence would not be enough
|--------------------------------------------------------------------------
*/

return [
    'plan_cadence' => 'A plan either repeats every month or sets a total for the year.',
    'plan_of_nothing' => 'A plan of nothing is not a plan. Delete it instead.',
    'budget_company' => 'That company is not one you can see.',
    'budget_measure' => 'A budget can only be set on a figure that is money and adds up over a period.',
    'budget_of_nothing' => 'A budget of nothing is not a budget. Delete it instead.',
    'simulation_needs_one' => 'A simulation needs at least one assumption.',
    'change_is_a_percentage' => 'A change is a percentage with at most four decimal places.',
    'change_too_large' => 'A single assumption may not move a figure by more than :limit per cent.',
    'selection_is_a_list' => 'Choose one company or more from the list.',
    'plan_company' => 'Name the company this plan is for.',
    'plan_direction' => 'A planned cash event is an inflow or an outflow.',
    'plan_amount' => 'The amount must be a plain positive number; the direction carries the sign.',
    'plan_for_no_money' => 'A plan for no money is not a plan.',
    'plan_currency' => 'Name the currency this amount is written in.',
    'currency_code' => 'A currency is a three-letter code.',
    'plan_day_to_come' => 'A plan is about a day that has not happened yet.',
    'plan_tax' => 'Choose a tax of this company from the statement. Only a payment can pay one.',
    'cash_flow_horizon' => 'A cash flow statement runs at most :days days forward.',
    'no_such_check' => 'That is not a check this platform runs, so there is no finding to decide about.',
    'company_outside_the_answer' => 'That company is not in the scope this answer was computed for.',
    'comparison_limit' => 'A comparison holds at most :count scenarios.',
    'comparison_needs_scenarios' => 'Name the scenarios to compare.',
    'log_company' => 'Name the company whose log you want to read.',
    'log_product' => 'Name the product whose log you want to read.',
    'plan_decision' => 'A plan is approved, rejected or withdrawn.',
    'weekly_needs_a_weekday' => 'A weekly report needs a day of the week.',
    'monthly_needs_a_day' => 'A report that repeats by the month, the quarter or the year needs a day of the month.',
    'day_every_month_has' => 'Choose a day from 1 to 28, so that every month has it.',
    'decision_company' => 'Name the company this decision is for.',
    'decision_product' => 'Name the product this decision is about.',
    'decision_status' => 'A decision is approved, rejected, ordered or cleared.',
    'decision_quantity' => 'The quantity you are deciding against must be a plain number.',
    'custom_needs_a_start' => 'A custom range needs a start date.',
    'custom_needs_an_end' => 'A custom range needs an end date.',
    'ends_before_it_starts' => 'The end date cannot be before the start date.',
];
