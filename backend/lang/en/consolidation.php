<?php

declare(strict_types=1);

/*
 * Everything said about adding the books of several companies together: the choices, the lines of a
 * report, why a figure is missing, and why something was refused.
 *
 * The two kinds of report never share a name. A combined view is for running the business. A formal
 * consolidation is of the whole group, under what the group has approved.
 */
return [
    'not_found' => 'There is no such record, or not every company in it is yours to see.',
    'not_saved' => 'Nothing was changed. Put these right first.',

    'problems' => [
        // Asking for a report.
        'choose_one' => 'Choose one company or one Odoo account.',
        'choose_more_than_one' => 'Choose at least two.',
        'the_group_names_nothing_else' => 'A report on the whole group takes every company in it, so do not pick any out.',
        'account_holds_none_of_the_group' => 'None of the companies of this group are kept in that Odoo account.',
        'formal_is_of_the_whole_group' => 'A formal consolidation is of the whole group. For part of it, ask for a combined view.',
        'ends_after_today' => 'The last day has not come yet.',
        'unknown:connection' => 'There is no such Odoo account, or none of its companies is yours to see.',

        // The group and its companies.
        'unknown:company' => 'There is no such company, or it is not yours to see.',
        'unknown:consolidation_group' => 'There is no such group, or not every company in it is yours to act for.',
        'one_company_is_no_group' => 'A group needs at least two companies.',
        'head_has_a_group' => 'That company is already at the head of a group.',
        'already_in_the_group' => 'That company is already in the group.',
        'head_stays' => 'The company at the head stays in the group.',
        'company_is_named_already' => 'That company is named in something the group already has, so it stays on the list. Leave it out in the next version of the structure.',
        'group_is_put_away' => 'This group has been put away. Nothing is added to it.',

        // Drafting and deciding.
        'unknown:paper' => 'There is no such draft.',
        'unknown:version' => 'Choose which earlier version to start from.',
        'one_is_in_hand' => 'A version is already being prepared. Finish it or drop it first.',
        'it_is_waiting' => 'This is waiting for a decision. Take the request back to change it.',
        'it_is_decided' => 'This has been decided, so it is not changed any more.',
        'you_prepared_it' => 'You wrote this yourself. Somebody else has to approve it.',
        'state_moved' => 'This changed after it was put up for approval. Put it up again.',

        // Who belongs and how.
        'company_not_of_the_group' => 'That company is not in the group.',
        'head_is_the_company_of_the_group' => 'The head of the group is the company the group is reported for, and only that one.',
        'head_is_owned_whole' => 'The company at the head is owned in full.',
        'method_does_not_follow_control' => 'A company is taken in by how far it is controlled: in full where the group controls it, by the share where control is shared, and as one line where the group only has influence.',
        'left_before_it_joined' => 'A company cannot leave before it joined.',
        'company_stated_twice' => 'A company is stated twice.',
        'company_not_stated' => 'Say how each company of the group is taken in.',
        'left_out_without_a_reason' => 'Give a reason for each company that is left out.',
        'no_share_to_take_in' => 'State what share the group has of each company taken in by its share.',
        'say_which_one_counts' => 'Say which of the two companies counts.',
        'pair_stated_twice' => 'The same two companies are stated twice.',
        'kept_twice_and_nobody_said' => 'Two companies look like one business kept in two Odoo accounts. Say whether they are one, and which of them counts.',
        'the_copy_is_left_out' => 'Of two companies that are one, leave out the one that does not count.',

        // The policy.
        'say_whose_rates' => 'Say whose exchange rates are used.',

        // The accounts of the group.
        'account_code_twice' => 'Two accounts of the group have the same code.',
        'no_account_of_the_group' => 'The group has no accounts yet.',
        'unknown:account' => 'The group has no account with that code.',
        'unknown:account_of_a_company' => 'No company of the group has that account.',
        'it_is_kept_beside_the_books' => 'Odoo keeps this account outside the balance sheet, so it is not placed.',
        'placed_where_it_does_not_belong' => 'An account goes among its own: balances with balances, equity with equity, and income and expenses with each other.',

        // Matching documents.
        'unknown:document' => 'There is no such document in the companies you hold.',
        'one_sold_and_one_bought' => 'Choose an invoice on one side and a bill on the other.',
        'one_reverses_and_one_does_not' => 'One of the two is a credit note and the other is not.',
        'both_of_one_company' => 'Both documents belong to one company.',
        'a_document_is_not_posted' => 'One of the two documents is not posted, or Odoo no longer has it.',
        'document_is_matched_already' => 'One of the two documents is already matched with another.',

        // Entries of the group.
        'no_policy_in_force' => 'The group has no approved policy yet, so there is no currency to enter this in.',
        'no_accounts_in_force' => 'The group has no approved accounts yet to enter this on.',
        'a_line_has_one_side' => 'Each line is either debit or credit, and not nought.',
        'entry_does_not_balance' => 'Debit and credit do not come to the same.',
        'say_whose_net_worth' => 'Name the company whose net worth this takes out.',
        'entry_is_in_another_currency' => 'The currency of the group has changed since this was drafted. Save it again.',
        'only_an_approved_entry_is_reversed' => 'Only an approved entry can be reversed.',
        'a_reversal_is_not_reversed' => 'This entry reverses another. Enter a new one instead.',
        'it_is_reversed_already' => 'This entry has been reversed, or its reversal is being prepared.',
        'reversed_before_its_day' => 'A reversal cannot be dated before the entry it reverses.',
        'what_it_reverses_is_not_in_force' => 'The entry this reverses is not in force.',
        'it_does_not_turn_it_round' => 'The lines no longer mirror the entry this reverses. Drop it and start again.',
    ],

    // Why there is no figure, why a report is not complete, and what else to know about it.
    'reasons' => [
        'no_structure' => 'Nobody has approved which companies belong to the group and how each is taken in.',
        'no_policy' => 'Nobody has approved a policy, so there is no currency and no exchange rates to use.',
        'no_accounts' => 'Nobody has approved the accounts of the group.',
        'no_way_to_measure_other_owners' => 'The policy does not say how the share of other owners is measured, and at least one company has some.',
        'kept_twice' => ':company and :other look like one business kept in two Odoo accounts. Somebody has to say whether they are one, and which counts.',
        'not_in_the_structure' => 'The approved structure does not say how :company is taken in.',
        'entry_in_another_currency' => 'Group entry :number is in :currency, which is not the currency of the policy.',
        'year_end_not_known' => 'Nobody has recorded when the financial year of :company ends.',
        'year_ends_apart' => 'The financial year of :company ends on :on, and that of :other on :other_on.',

        'left_out_by_the_structure' => ':company is left out by the approved structure.',
        'joins_later' => ':company joins the group on :on, after this period.',
        'left_the_group' => ':company left the group on :on.',
        'counted_through_the_other' => ':company is the same business as :other, and the books of :other are the ones that count.',
        'nothing_to_add' => 'None of the companies has books that can be read.',

        'books_never_read' => 'The books of :company have never been read from Odoo.',
        'books_begin_late' => 'The books of :company were only read back to :on, so its balances are not known.',
        'books_in_several_currencies' => 'The books of :company are kept in more than one currency.',
        'books_read_before_the_end' => 'The books of :company were last read on :read_on, before this period was over.',
        'nobody_knows_when_read' => 'There is no record of when the books of :company were last read.',
        'accounts_not_placed' => 'Accounts of :company with no place among the accounts of the group: :count.',
        'accounts_without_a_type' => 'Accounts of :company that Odoo gives no type: :count. Their amounts are in no total.',
        'account_without_a_type' => 'Odoo gives account :account no type, so it cannot be placed.',
        'rate_missing' => 'There is no rate to turn :currency into :into on :on.',
        'dealings_changed' => 'Documents of :company that changed after somebody verified their match: :count.',
        'dealings_left_in' => 'Documents of :company with other companies of the group that nobody has verified: :count. They are still in the figures.',
        'investment_not_said' => 'Nobody has said whether another company of the group carries what was paid for :company.',
        'investment_not_taken_out' => 'What was paid for :company is still among the assets. It takes a group entry to remove it.',
        'result_until_it_left' => ':company left the group on :on. What it earned up to that day is not in this report.',
        'parts_without_a_figure' => 'Something under :section has no figure.',

        'it_is_no_consolidation' => 'This is a combined view for running the business. It is not a consolidated financial statement.',
        'by_types_and_not_accounts' => 'The group has no approved accounts, so the lines follow the types Odoo gives each account.',
        'years_end_apart' => 'The financial years of these companies end on different days. Every company is shown over the same dates.',
        'stock_may_hold_a_profit' => 'Some of what was bought inside the group was for stock. If it is still there, the profit made on it is still in the figures until a group entry removes it.',
    ],

    'lines' => [
        'earlier_results' => 'Results of earlier periods',
        'translation' => 'Translation differences',
        'share_of_net_worth' => 'Companies taken in by share of net worth',
        'share_of_equity' => 'Share of equity of companies taken in as one line',
        'share_of_result' => 'Share of the result of companies taken in as one line',
        'goods_bought_inside' => 'Goods bought from companies of the group',
        'difference_in_dealings' => 'Differences between the two sides of matched dealings',
        'difference_in_balances' => 'Differences in what companies of the group owe each other',
        'outside_owners_net_worth' => 'Net worth that belongs to other owners',
        'outside_owners_result' => 'Result that belongs to other owners',
        'not_placed' => 'Accounts not placed yet',
        'without_a_type' => 'Accounts with no type',
    ],

    // Types Odoo gives an account of income or expense. Those of the balance sheet are named with the statements.
    'types' => [
        'income' => 'Income',
        'income_other' => 'Other income',
        'expense' => 'Expenses',
        'expense_depreciation' => 'Depreciation',
        'expense_direct_cost' => 'Cost of revenue',
    ],

    'words' => [
        'kind' => ['combined' => 'Combined view', 'formal' => 'Formal consolidation'],
        'reach' => [
            'company' => 'One company',
            'companies' => 'Several companies',
            'connection' => 'One Odoo account',
            'connections' => 'Several Odoo accounts',
            'group' => 'The whole group',
        ],
        'state' => ['queued' => 'Waiting to start', 'running' => 'Being worked out', 'completed' => 'Ready', 'withheld' => 'No figures', 'failed' => 'Stopped'],
        'status' => ['draft' => 'Draft', 'waiting' => 'Waiting for approval', 'approved' => 'Approved', 'refused' => 'Refused', 'discarded' => 'Dropped'],
        'paper' => ['structure' => 'Structure', 'policy' => 'Policy', 'chart' => 'Group accounts', 'entry' => 'Group entry'],
        'control' => [
            'head' => 'head of the group',
            'controlled' => 'controlled by the group',
            'joint' => 'control shared with others',
            'influence' => 'significant influence',
            'none' => 'no control or influence',
        ],
        'method' => [
            'full' => 'taken in full',
            'proportionate' => 'taken by the share owned',
            'equity' => 'taken as one line',
            'excluded' => 'left out',
        ],
        'investment' => ['carried' => 'Another company of the group carries what was paid for it', 'not_carried' => 'Nothing was paid for it that is still in the books'],
        'verdict' => ['same' => 'One business', 'different' => 'Two businesses'],
        'sign' => ['same_tax_number' => 'Same tax number', 'same_name' => 'Same name', 'one_legal_person' => 'Linked to one legal entity'],
        'balances_rate' => ['closing' => 'the rate of the last day'],
        'flows_rate' => ['monthly_average' => 'the average of each month', 'transaction_date' => 'the rate of each day'],
        'equity_rate' => ['transaction_date' => 'the rate of the day it was entered', 'closing' => 'the rate of the last day'],
        'rate_source' => ['own' => 'each company\'s own Odoo account', 'company' => 'one company\'s Odoo account, for all of them'],
        'period_alignment' => ['same_dates' => 'every company over the same dates, whenever its year ends', 'same_year_end' => 'only companies whose years end on the same day'],
        'minority_method' => ['share_of_net_assets' => 'their share of the company\'s own net worth', 'none' => 'not stated'],
        'entry_kind' => [
            'investment_elimination' => 'What was paid for a company against its net worth',
            'unrealised_profit' => 'Profit on goods still held inside the group',
            'fair_value' => 'Fair value',
            'reclassification' => 'Moving an amount to another line',
            'other' => 'Other',
        ],
        'class' => [
            'asset' => 'Assets',
            'liability' => 'Liabilities',
            'equity' => 'Equity',
            'income' => 'Income',
            'cost_of_sales' => 'Cost of sales',
            'expense' => 'Expenses',
        ],
        'start' => ['empty' => 'With nothing on it', 'version' => 'From an earlier version', 'types' => 'One account for each type in Odoo'],
        'section' => [
            'assets' => 'Assets',
            'liabilities' => 'Liabilities',
            'equity' => 'Equity',
            'income' => 'Income',
            'cost_of_sales' => 'Cost of sales',
            'expenses' => 'Expenses',
            'differences' => 'Differences between companies of the group',
            'unplaced' => 'In no total',
            'owners' => 'Whose it is',
        ],
        'measure' => [
            'assets' => 'Assets',
            'liabilities' => 'Liabilities',
            'equity' => 'Equity',
            'net_worth' => 'Net worth',
            'income' => 'Income',
            'gross_profit' => 'Gross profit',
            'expenses' => 'Expenses',
            'result' => 'Result',
        ],
        'side' => ['companies' => 'Companies', 'eliminations' => 'Dealings taken out', 'adjustments' => 'Group entries', 'all' => 'Total'],
        'part' => [
            'account' => 'An account',
            'earlier_result' => 'Result before this period',
            'translation' => 'Translation difference',
            'share_of_net_worth' => 'Share of the company',
            'sold_inside' => 'Sold inside the group',
            'bought_inside' => 'Bought inside the group',
            'open_inside' => 'Still owed inside the group',
            'difference_inside' => 'Difference between the two sides',
            'entry' => 'Group entry',
            'outside_owners' => 'Share of other owners',
        ],
        'basis' => ['closing' => 'Rate of the last day', 'monthly_average' => 'Average of the month', 'transaction_date' => 'Rate of the day'],
        'match_state' => ['candidate' => 'To check', 'verified' => 'Verified', 'refused' => 'Not one dealing'],
        'match_basis' => [
            'linked_by_a_person' => 'Somebody linked them on the intercompany register',
            'same_reference' => 'Same reference',
            'same_amount_and_near_date' => 'Same amount within a few days',
            'chosen_by_a_person' => 'Somebody put them together here',
        ],
        'match_remark' => [
            'the_currencies_differ' => 'The two are in different currencies.',
            'only_the_tax_differs' => 'Only the tax differs.',
            'the_amounts_differ' => 'The amounts differ.',
            'it_is_not_posted_on_this_side' => 'The invoice is not posted.',
            'it_is_not_posted_on_the_other_side' => 'The bill is not posted.',
            'it_was_cancelled_on_this_side' => 'The invoice was cancelled.',
            'it_was_cancelled_on_the_other_side' => 'The bill was cancelled.',
            'the_two_are_dated_in_different_periods' => 'The two are dated in different periods.',
            'changed_since' => 'One of the two changed after this was verified, so it no longer counts. Check it again.',
        ],
        'document' => ['out_invoice' => 'Invoice', 'out_refund' => 'Credit note', 'in_invoice' => 'Bill', 'in_refund' => 'Supplier credit note'],
        'check' => ['agrees' => 'Agrees', 'differs' => 'Does not agree', 'not_possible' => 'Cannot be checked'],
        'failure' => ['it_was_cut_off' => 'It was stopped before it finished. Ask for it again.'],
    ],

    'export' => [
        'title_combined' => ':group, combined view',
        'title_formal' => ':group, formal consolidation',
        'columns' => [
            'section' => 'Section', 'code' => 'Code', 'line' => 'Line', 'companies' => 'Companies', 'eliminations' => 'Dealings taken out',
            'adjustments' => 'Group entries', 'total' => 'Total', 'currency' => 'Currency', 'note' => 'Note',
        ],
        'total_of' => 'Total: :what',
        'incomplete' => 'This report is incomplete.',
        'complete' => 'Nothing is missing from this report.',
        'reconciled' => 'The parts of this report agree with its totals.',
        'not_reconciled' => 'This report does not reconcile. The differences are on its page.',
        'versions' => 'Worked out with structure version :structure, policy version :policy and group accounts version :chart.',
        'none' => 'none',
    ],
];
