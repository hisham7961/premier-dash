<?php

declare(strict_types=1);

/*
 * What a study about going somewhere new asks, and what follows for the places it compares.
 *
 * A remark says what to find out or to do next. It never says that a place is allowed, safe or
 * better than another, and it names no law, rate or day that is not on file.
 */
return [
    // The question, part by part, as it stands beside a remark that rests on it.
    'asked' => [
        'activities' => 'What the company would do',
        'target_markets' => 'Markets it would sell to',
        'owner_nationalities' => 'Nationalities of the owners',
        'intended_ownership_percent' => 'Share they want to hold',
        'residence_needed' => 'Residence needed',
        'premises_needed' => 'Premises needed',
        'warehousing_needed' => 'Warehouse needed',
        'headcount' => 'Employees expected',
        'turnover_band' => 'Expected turnover',
        'reporting_currency' => 'Costs compared in',
    ],
    'yes' => 'Yes',
    'between' => 'From :low to :high',

    // About the company's own file.
    'markets_not_on_file' => 'This study names markets that are not on the company\'s file as checked: :markets. Record them there, so that the duties of those countries can be answered.',

    // Beside what follows for the places.
    'about_the_places' => 'Each of these follows from what is on file about the place, and names what it rests on. None of them says that a place is allowed, or better than another.',

    // About the places.
    'remark' => [
        'have_the_rules_reviewed' => 'Nobody has reviewed what is on file for :place, so the comparison says nothing about it. Have somebody who knows the law there review it before you decide.',
        'have_the_tax_rules_written' => 'No approved rule of :place is in force on :day, so what is taxed there is not known. Have the rules written down from their texts and approved.',
        'have_the_tax_rates_looked_up' => 'The approved rules of :place state no tax rate on :day, and that is not a rate of nought. Have the rates looked up and approved.',
        'have_the_tax_rates_looked_up_some' => 'The approved rules of :place say nothing on :day about: :taxes. That does not mean nothing is charged. Have it looked up and approved.',
        'say_which_version_holds' => 'In :place, two approved versions claim :day for: :rules. Have it settled which one holds, because neither is quoted until then.',
        'ask_who_may_own_it' => 'What is on file for :place lets no foreigner own a company there. Before you plan anything else, ask an adviser there whether that reaches these owners.',
        'ask_how_to_hold_the_share' => 'The owners want to hold :share, and what is on file for :place stops at :limit. Ask an adviser there who could hold the rest, or which kind of company has another limit.',
        'confirm_the_limit_is_for_others' => 'A limit on foreign owners is on file for :place, and every owner of this study is from there. Ask an adviser there to confirm that it is not about them.',
        'say_what_each_owner_would_hold' => 'Some owners are from :place and some are not, and a limit on foreign owners counts only the share of those who are not. Settle what each would hold and have it read against the limit.',
        'choose_a_form_that_fits' => 'By the approved rules of :place, :share held from abroad fits this: :fits. It does not fit this: :above. Ask an adviser there what a company that fits would mean for this business.',
        'choose_a_form_that_fits_beside_a_limit' => 'What was found for :place stops at :limit. By its approved rules, :share held from abroad fits this: :fits. Ask an adviser there what a company that fits would mean for this business.',
        'ask_about_another_form' => 'By the approved rules of :place, :share held from abroad does not fit this: :above. They name no kind of company that it fits. Ask an adviser there whether there is one, or who could hold the rest.',
        'ask_about_a_closed_activity' => 'What is on file for :place closes this to a new company: :activities. Ask an adviser there whether another licence covers it, or leave it out of what the company would do there.',
        'find_out_what_the_activity_takes' => 'This is open in :place under a condition: :activities. Ask there what the condition asks for, and whether the company can meet it.',
        'find_out_what_the_activity_takes_above' => 'This is open in :place with at most :limit held from abroad: :activities. The owners want to hold :share, so ask an adviser there who could hold the rest.',
        'find_out_what_the_activity_takes_within' => 'This is open in :place with at most :limit held from abroad: :activities. The :share the owners want is within that, so ask there what else the licence asks for.',
        'look_up_the_activity' => 'Nobody has looked up whether this can be done in :place: :activities. That does not mean it is prohibited. Find out which licence it needs there.',
        'find_another_way_to_reside' => 'This study needs residence, and what is on file says that a company in :place does not give it. Ask an adviser there whether it can be had another way.',
        'find_out_what_residence_takes' => 'This study needs residence, which a company in :place gives under a condition. Find out what the condition asks for.',
        'find_out_what_residence_takes_below' => 'This study needs residence, which a company in :place gives from a share of :limit. The owners want to hold :share, so ask an adviser there whether that can be enough.',
        'find_out_what_residence_takes_reached' => 'This study needs residence, which a company in :place gives from a share of :limit. The :share the owners want reaches it, so find out what else is asked for.',
        'count_on_an_audit' => 'By what is on file, this company would have to be audited in :place. Ask an auditor there what that costs, and count it with the costs of running it.',
        'narrow_the_turnover' => 'Whether an audit is required in :place depends on how much the company sells. Narrow the turnover you expect, or ask an auditor there what an audit costs.',
        'say_the_turnover' => 'An audit in :place starts at a turnover that is on file, and this study does not say what turnover is expected. Add it to the question.',
        'look_up_what_is_missing' => 'Nobody has looked these up for :place, and this study asks about them: :subjects. Find them out, and write down where you read them.',
        'settle_what_was_left_open' => 'What is on file for :place does not settle this: :subjects. Ask an adviser there, and write down the answer with its source.',
        'answer_what_the_tax_turns_on' => 'What is taxed in :place turns on: :questions. Settle the answers for this company, then ask an adviser there which rates reach it.',
        'ask_whether_a_relief_holds' => 'The approved rules of :place give a relief: :reliefs. Ask an adviser there whether this company would have it before anybody counts on it.',
        'ask_whether_a_relief_holds_turning' => 'The approved rules of :place give a relief: :reliefs. It turns on: :questions. Ask an adviser there whether this company would have it before anybody counts on it.',
        'find_out_what_the_markets_ask' => 'What is on file for selling from :place to :markets asks for something, under: :subjects. Find out who would see to each requirement, what it costs and how long it takes.',
        'record_an_exchange_rate' => 'What is on file for :place is in :currencies, and no exchange rate to :to is on file for that day: :subjects. Have the rate recorded, so that it can be read in the currency of this study.',
        'ask_how_a_risk_is_avoided' => 'A serious risk is on file for :place, about: :risks. Ask an adviser there how it is avoided, and settle who in the company would see to it.',
        'have_it_checked' => 'No expert has checked this for :place, or the text it was read in is not accepted: :subjects. Have it checked before anybody acts on it.',
        'look_up_under_the_same_conditions' => 'What is on file for :places does not hold under the same conditions: :subjects. Look it up for the same part of the country and the same kind of company before you set the answers side by side.',
    ],
];
