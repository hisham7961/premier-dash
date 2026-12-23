<?php

declare(strict_types=1);

/*
 * What an approved rule states, in words made from its own fields. Nothing here is law: every figure
 * and every text comes from the version a person approved.
 */
return [
    'kind' => [
        'applicability' => 'When it applies',
        'registration_threshold' => 'Registration limit',
        'rate' => 'Rate',
        'exemption' => 'Exemption',
        'deductible_cost' => 'Deductible cost',
        'due_date' => 'Due date',
        'penalty' => 'Penalty',
        'filing_requirement' => 'Return to file',
        'record_keeping' => 'Keeping records',
        'product_requirement' => 'Product requirement',
        'cross_border_treatment' => 'Cross-border treatment',
        'loss_relief' => 'Relief for losses',
        'meeting_quorum' => 'Meeting quorum',
        'entity_form' => 'Form of company',
        'event_duty' => 'Duty that follows something happening',
        'renewal_cycle' => 'Renewal',
        'profit_division' => 'Division of the profit',
        'double_tax_relief' => 'Relief for a profit taxed in two countries',
    ],

    'over' => [
        'day' => 'a day',
        'month' => 'a month',
        'quarter' => 'a quarter',
        'half_year' => 'half a year',
        'year' => 'a year',
        'rolling_12_months' => 'any twelve months',
        'calendar_year' => 'a calendar year',
        'fiscal_year' => 'a financial year',
        'fiscal_half_year' => 'half of the financial year',
        'fiscal_quarter' => 'a quarter of the financial year',
        'since_inception' => 'the whole time since it began',
        'per_transaction' => 'one transaction',
    ],

    'says' => [
        'applicability' => 'Applies where its conditions are met',
        'threshold' => ':figure over :period',
        'threshold_ends_below' => ':figure over :period; falling back under it ends the duty',
        'rate' => ':figure',
        'rate_per' => ':figure for :period',
        'exempt_full' => ':scope, in full',
        'exempt_rate' => ':scope, at :figure',
        'exempt' => ':scope',
        'cost' => 'Wants to see: :evidence',
        'cost_limited' => 'Wants to see: :evidence Limited to: :restriction',
        'day_of_month' => 'day :n of the month',
        'last_day_of_month' => 'the last day of that month',
        'last_day_of_a_month' => 'the last day of month :month',
        'day_and_month' => 'day :day of month :month',
        'months' => '{1} one month|[2,*] :count months',
        'days' => '{1} one day|[2,*] :count days',
        'years' => '{1} one year|[2,*] :count years',
        'due' => ':offset, counted from: :anchor',
        'due_same' => ':anchor',
        'penalty_up_to' => ':figure, at most :cap',
        'filing' => ':form, once in :period',
        'keep' => 'Kept for :length',
        'keep_from' => 'Kept for :length, counted from: :anchor',
        'limit' => ':names, at most :figure',
        'cross' => ':answer',
        'cross_names' => ':answer (:names)',
        'loss_none' => 'A loss is not carried forward',
        'loss_years' => 'Carried forward for :length, against at most :cap of the profit',
        'loss_indefinite' => 'Carried forward without a time limit, against at most :cap of the profit',
        'quorum' => ':figure of the company',
        'quorum_notice' => ':figure of the company, with :length of notice',
    ],
];
