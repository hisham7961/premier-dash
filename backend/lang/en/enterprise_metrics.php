<?php

declare(strict_types=1);

return [
    // Why a figure is an estimate. Each is a whole sentence, because it stands beside the figure alone.
    'doubt' => [
        'days' => 'Known from :from to :to only. What was outside of these days is not in it.',
        'days_until' => 'Known until :to only. What came later is not in it.',
        'companies' => ':without of the :of companies asked about have no source that tells it, so they are not in it.',
        'also' => 'Also told by :names, which is not counted, because nobody has decided which of them is believed.',
        'later' => 'Also told by :names. It came after these days were decided or closed, so what it tells of them is not counted.',
        'some_days' => 'Not known for all of these days: :names. What they had outside of the days in brackets is not in it.',
        'unread' => 'Not read to its end yet and not in it: :names.',
        'parts' => 'Not in it, because they tell the whole and not its parts: :names.',
    ],

    // The days of one source whose first day nobody knows, in brackets behind its name.
    'until' => 'until :to',

    // What some of the rows behind a figure do not say.
    'untold' => [
        'tax' => 'The tax is not told for :n of :of orders.',
        'tax_shared' => 'For :n of :of lines the tax is told on the order alone, and its part of it was taken off.',
        'reduction' => 'What was taken off is not told for :n of :of orders.',
        'shipping' => 'What was charged for delivery is not told for :n of :of orders.',
        'payment' => 'Whether it was paid is not told for :n of :of orders.',
        'customer' => 'Whose it is, is not told for :n of :of orders.',
        'first' => 'Whether it is the first of a customer is not told for :n of :of orders.',
        'line' => 'What it comes to is not told for :n of :of lines.',
        'cost' => 'The cost of the goods is not told for :n of :of lines.',
        'amount' => 'The amount is not told for :n of :of.',
        'fee' => 'The fee is not told for :n of :of payments.',
        'settled' => 'Whether it was paid out already is not told for :n of :of payments, and those are left out.',
        'given_back' => 'Whether something was given back is not told for :n of :of payments.',
        'recovered' => 'What came back is not told for :n of :of disputes.',
        'claim' => 'What the purchase came to is not told for :n of :of claims.',
        'price' => 'The price is not told for :n of :of.',
        'free' => 'What is free to sell is not told for :n of :of.',
        'value' => 'What a piece is worth is not told for :n of :of.',
        'spend' => 'What was spent is not told for :n of :of days.',
        'reached' => 'How many people were reached is not told for :n of :of days.',
        'shown' => 'How often it was shown is not told for :n of :of days.',
        'clicks' => 'The clicks are not told for :n of :of days.',
        'number' => 'How many purchases it was is not told for :n of :of claims.',
        'on_hand' => 'What is on hand is not told for :n of :of.',
        'damaged' => 'What is damaged is not told for :n of :of.',
        'watched' => 'How long it was watched is not told for :n of :of days.',
        'up' => 'How long it answered is not told for :n of :of days.',
        'calls' => 'The calls are not told for :n of :of days.',
        'errors' => 'The errors are not told for :n of :of days.',
        'side_of_tax' => 'What is needed to take the tax out is not told for :n of :of, so it may still be in them.',
        'apart' => 'It is told for several days or things and does not add up. Ask it of one project, platform or day.',
        'estimate' => 'The service itself calls :n of :of lines an estimate.',
        'goods' => 'The cost of the goods is not known for :n of :of orders.',
        'goods_assumed' => 'For :n of :of orders the cost is taken from the books of today, or the goods never reached the customer and count as back in stock.',
        'cost_of_books' => 'For :n of :of lines the cost is taken from the books of today, or the goods never reached the customer.',
        'payment_fee' => 'What taking the payment cost is not told for :n of :of orders.',
        'marketplace_fee' => 'For :n of :of marketplace orders it is not told yet what was kept.',
        'delivery' => 'For :n of :of orders it is not known what sending them cost.',
        'way_back' => 'For :n of :of orders that came back the cost of the way is not known.',
        'dispute' => 'What is lost is not told yet for :n of :of disputed orders.',
        'returned' => 'For :n of :of orders it is not told how much was given back.',
    ],

    'as_told' => ':words',
    'no_such_figure' => 'There is no such figure for you.',
    'of_its_parts' => 'As of the figures it is worked out of.',

    // The date a figure counts by, and the side of tax it is on.
    'date' => [
        'order_date' => 'By the day of the order.', 'payment_date' => 'By the day of the payment.', 'invoice_date' => 'By the date of the invoice.', 'accounting_date' => 'By the accounting date.',
        'movement_date' => 'By the day the goods moved.', 'scheduled_date' => 'By the day it was promised for.', 'as_of_last_sync' => 'How it stood when Odoo was last read.',
        'day_told' => 'By the day the source gives it.', 'as_of_last_told' => 'How it stood when the source was last read.',
    ],
    'tax' => ['none' => 'Tax has no part in it.', 'net' => 'Without tax.', 'gross' => 'With tax.', 'tax' => 'The tax alone.', 'as_told' => 'As the source gives it, with or without tax.'],

    'formula' => [
        'read' => 'Added up out of: :set',
        'over' => ':one, divided by :other',
        'of_a_hundred' => ':one, divided by :other, out of a hundred',
        'of_a_thousand' => ':one, divided by :other, for each thousand',
        'over_the_days' => ':one, divided by :other, times the days asked about',
        'less' => ':one, less :other',
    ],

    'groups' => [
        'sales' => 'Sales', 'finance' => 'Finance', 'profit' => 'Profit', 'inventory' => 'Stock', 'tax' => 'Tax', 'subscriptions' => 'Subscriptions in Odoo', 'stores' => 'Stores', 'gateways' => 'Payments taken',
        'bank' => 'Payouts and bank', 'advertising' => 'Advertising', 'parcels' => 'Parcels and stock elsewhere', 'services' => 'Services and their cost', 'subscribers' => 'Subscribers', 'worked_out' => 'Worked out of several',
    ],

    'page' => [
        'title' => 'What the figures mean', 'about' => 'Every figure of the center: what it is called, how it is worked out and what it rests on.',
        'name' => 'Figure', 'what' => 'What it is, and is not', 'formula' => 'How it is worked out', 'basis' => 'Counted by', 'group' => 'Of', 'by_rule' => ':formula (rule :version)',
        'method' => 'Read out of the rules the figures are worked out by. A version changes when a rule does.',
    ],

    'engines' => [
        'contribution' => ['name' => 'Left after its own costs', 'about' => 'What a sale leaves once the goods, fees, delivery and advertising of it are paid. It is no accounting profit: what the company spends anyway is not in it.', 'formula' => 'Net sale, less goods, fees, delivery, returns and its share of advertising'],
        'contribution_share' => ['name' => 'Left out of a hundred', 'about' => 'What stays of every hundred of a sale after its own costs.', 'formula' => 'Left after its own costs, divided by the net sale, out of a hundred'],
        'break_even_return' => ['name' => 'Return at which advertising pays for itself', 'about' => 'Below it an advertised sale costs more than it leaves.', 'formula' => 'One, divided by the share left before advertising'],
        'claims_overlap' => ['name' => 'Claimed more than once', 'about' => 'Sales that more than one platform claims. Where the platforms do not name the orders it is a range.', 'formula' => 'All claims together, less what the claimed orders really came to'],
        'expected_payout' => ['name' => 'To be expected of a payout', 'about' => 'What should come for what was taken. That it came is known from the bank alone.', 'formula' => 'Taken from customers, less refunds, fees and what is held back'],
        'payout_difference' => ['name' => 'Difference at the bank', 'about' => 'What came less what was to be expected. There is none before a movement at the bank is tied to the payout.', 'formula' => 'Received for a payout, less what was to be expected of it'],
        'landed_cost' => ['name' => 'Cost once it stands here', 'about' => 'What goods cost with their share of freight, duty and the rest. A cost without an approved way to divide it stays outside and is named.', 'formula' => 'Paid for the goods, and their share of each cost of the way'],
        'shared_cost' => ['name' => 'Share of a common cost', 'about' => 'The part of a cost that several projects bear together. Without an approved driver nobody bears it.', 'formula' => 'The whole cost, divided by the approved driver, to the last digit'],
    ],
];
