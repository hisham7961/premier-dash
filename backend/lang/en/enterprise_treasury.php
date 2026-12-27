<?php

declare(strict_types=1);

/** Money that is there, on its way, held back and owed. */
return [
    'as_told' => ':what',
    'no_paper' => 'No paper named',

    'position' => [
        'title' => 'Money that is there',
        'about' => 'What stands at each bank, what of it may be used, and why not the rest.',
        'method' => 'Free to use is the smaller of what the bank calls available and what is booked less everything held or restricted. A line of credit is never part of it. Each balance is of the day beside it.',
        'companies_say' => 'What each company may use beside everything it owes its suppliers in its books, due or not.',
        'accounts_say' => 'Each amount in the currency of its account, as the bank told it on that day.',
        'payers_say' => 'A payment company holds this money. It is not at a bank yet and is in no figure above.',
        'not_free_to_move' => 'Money of one company does not pay the debts of another. Moving it takes a legal ground, and often tax, and nothing here allows it.',
        'sum_hides' => 'Together the companies may use :sum, which covers what all of them owe. By itself this does not hold: :companies.',
    ],
    'payouts' => [
        'title' => 'Payouts',
        'about' => 'What payment companies, marketplaces and carriers owe, what they say they sent, and what arrived.',
        'method' => 'Expected is what was taken less fees, refunds and what the payer keeps back. It counts as arrived only once a movement at the bank is tied to it. Whether a payout is late follows from its own day, or from how long this payer usually takes.',
        'ageing_says' => 'Payouts of which nothing was seen at the bank, by how many days they are late.',
        'rows_say' => 'A row opens the case behind it, or the way of the money where there is none.',
    ],

    'blocks' => [
        'free' => 'Free to use', 'look_at' => 'Look at this first', 'from_booked' => 'From the booked balance to what may be used', 'companies' => 'Company by company', 'hidden' => 'What the sum does not say',
        'accounts' => 'Accounts', 'with_payers' => 'Held by payment companies', 'restrictions' => 'Restricted amounts', 'leads' => 'From here', 'at_a_glance' => 'At a glance', 'ageing' => 'Not arrived, by age', 'payouts' => 'Payouts',
    ],
    'columns' => [
        'account' => 'Account', 'company' => 'Company', 'bank' => 'Bank', 'free' => 'Free to use', 'booked' => 'Booked', 'restricted' => 'Restricted', 'held_back' => 'Held by the bank', 'pending' => 'Pending', 'credit' => 'Line of credit', 'day' => 'Day',
        'owed' => 'Owed to suppliers', 'enough' => 'Is it enough', 'payer' => 'Payer', 'coming' => 'To be paid out', 'reserve' => 'Kept in reserve', 'amount' => 'Amount', 'reason' => 'Reason', 'about' => 'About', 'paper' => 'Paper', 'until' => 'Until',
        'payout' => 'Payout', 'state' => 'State', 'expected' => 'Expected', 'told' => 'Told by the payer', 'arrived' => 'Arrived', 'difference' => 'Difference', 'due' => 'Due', 'late' => 'Days late', 'currency' => 'Currency',
    ],
    'tiles' => [
        'free' => 'Free to use, :currency', 'as_of' => 'As of :day', 'a_sum' => 'A sum of several companies as of :day. It does not move freely between them.', 'restricted' => 'Restricted', 'pending' => 'Pending at the bank',
        'payments_not_settled' => 'Expected for payments in no payout yet', 'payments_not_settled_says' => 'Taken in these days, less fees and refunds. It is expected and has not arrived.',
        'payouts_coming' => 'Payouts on their way', 'payouts_coming_says' => 'Planned or sent, as the payers say.',
        'settled' => 'Paid out, as the payers say', 'settled_says' => 'Whether it arrived is told by the bank below.',
        'payouts_held' => 'Held or failed', 'payouts_held_says' => 'The payer keeps it back or could not send it.',
    ],
    'steps' => ['booked' => 'Booked', 'held' => 'Held by the bank', 'restricted' => 'Restricted', 'other' => 'Not available, reason not told', 'free' => 'Free to use'],
    'enough' => ['yes' => 'Covers what is owed', 'no' => ':amount too little', 'not_known' => 'Cannot be told'],
    'kept' => ['fees' => 'Fees', 'refunds' => 'Refunds', 'held_back' => 'Kept in reserve', 'released' => 'Released from reserve', 'other' => 'Other'],

    'look_at' => [
        'below' => ':account of :company is :amount below nought.',
        'more_held' => 'On :account of :company :amount more is restricted than the account holds.',
        'never' => 'No balance of :account of :company was ever told. What it holds is not known.',
        'old' => 'The balance of :account of :company is of :day. What it holds today is not known.',
    ],
    'payout_look' => [
        'failed' => 'A payout of :amount from :payer to :company failed (:payout).',
        'short' => ':amount is missing from what :payer paid :company (:payout).',
        'late' => ':amount from :payer to :company is :days days late and not at the bank (:payout).',
        'held' => ':payer keeps back :amount of :company (:payout).',
        'more' => ':n more are in the table below.',
    ],
    'payout_states' => [
        'arrived' => 'Arrived', 'on_its_way' => 'On its way', 'late' => 'Late', 'short' => 'Less arrived', 'over' => 'More arrived', 'held' => 'Kept back', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'not_known' => 'Cannot be told yet', 'let_stand' => 'Difference accepted',
    ],
    'ageing' => ['not_due' => 'Not due yet', 'week' => 'Up to 7 days late', 'month' => '8 to 30 days late', 'longer' => 'More than 30 days late', 'no_day' => 'No day known'],
    'reasons' => [
        'pledge' => 'Pledged to a lender', 'guarantee' => 'Guarantee', 'deposit' => 'Deposit', 'court' => 'Court or authority', 'customers_money' => 'Belongs to customers', 'project' => 'Set aside for a project', 'tax' => 'Set aside for tax', 'other' => 'Another reason',
    ],

    'coverage' => [
        'old' => 'Nothing newer was told.', 'never' => 'It was never read whole.',
        'none' => [
            'balances' => 'No bank account is connected. Connect one, or bring in a statement as a file.',
            'payouts' => 'No payment company, marketplace or carrier tells of payouts. Connect one, or bring in its settlement report as a file.',
        ],
    ],
    'gaps' => ['too_many' => 'More than :n payouts are in these days. Choose fewer days to see all of them.'],

    'leads' => [
        'payouts' => 'Payouts', 'payouts_says' => 'What payers owe, what is late and what is short', 'ahead' => 'Cash ahead', 'ahead_says' => 'What comes in and goes out in the next weeks',
        'accounts' => 'Restrict an amount or connect a journal', 'accounts_says' => 'For each account of the company',
    ],
];
