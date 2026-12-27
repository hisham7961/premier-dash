<?php

declare(strict_types=1);

/** Which things are one: the views round one of them, the review, the rules and what speaks for and against. */
return [
    'odoo' => 'Odoo (:account)',
    'as_told' => ':what',
    'by_rule' => 'A rule',
    'not_told' => 'Not told',
    'not_shown' => 'Not shown: you do not have access to this side',
    'parcel' => 'Shipment: :state',

    'kinds' => [
        'product' => 'Products', 'customer' => 'Customers', 'supplier' => 'Suppliers', 'order' => 'Orders', 'campaign' => 'Campaigns', 'project' => 'Projects', 'place' => 'Places',
    ],
    'number' => [
        'product' => 'Product :number', 'customer' => 'Customer :number', 'supplier' => 'Supplier :number', 'order' => 'Order :number', 'campaign' => 'Campaign :number', 'project' => 'Project :number', 'place' => 'Place :number',
    ],
    'calls' => [
        'odoo' => 'Record :key', 'key' => 'Number :key', 'self' => 'The whole account',
        'v' => 'Variant :key', 'p' => 'Product :key', 'w' => 'Product and code :key', 's' => 'SKU :key', 'b' => 'Bar code :key', 'c' => 'Campaign :key', 'u' => 'Named ":key" on orders and visits', 'k' => 'Number :key', 'n' => 'Named ":key"',
        'person_e' => 'Known by an email address', 'person_t' => 'Known by a telephone number', 'person_a' => 'Known by an account number', 'person_x' => 'Forgotten at their request', 'person_s' => 'Known by a number of this source',
    ],
    'odoo_state' => ['draft' => 'Quotation', 'sent' => 'Quotation sent', 'sale' => 'Sales order', 'done' => 'Locked', 'cancel' => 'Cancelled', 'other' => 'Another state'],

    'sureness' => ['certain' => 'Certain', 'likely' => 'Likely', 'weak' => 'Only a hint'],
    'states' => ['proposed' => 'Waiting for an answer', 'linked' => 'Linked', 'rejected' => 'Refused', 'undone' => 'Undone'],
    'ways' => [
        'thing' => 'What it is made of, and correcting it',
        'open' => '{1} One question about it is open.|[2,*] :count questions about it are open.',
    ],
    'rules' => [
        'first_told' => 'First seen here', 'by_hand' => 'Decided by a person',
        'own_article' => 'The line names a product of the same store', 'own_sku' => 'The SKU on a line is that of a product of the same store', 'same_gtin' => 'The same bar code', 'same_sku' => 'The same SKU', 'like_name' => 'A similar name',
        'same_person' => 'The same address or telephone number', 'same_record' => 'Both lead to one customer in Odoo',
        'named_order' => 'Odoo names the number of the order', 'marketplace_number' => 'The store names the number of the marketplace',
        'named_campaign' => 'The link of the ad names the campaign', 'campaign_words' => 'Orders and visits name the campaign', 'same_campaign_name' => 'Two campaigns of one name',
        'same_project_name' => 'The same project name', 'same_tax_number' => 'The same tax number', 'same_name' => 'The same name', 'same_place_code' => 'The same code',
    ],
    // What speaks for it and what against, with what both sides say where they say something.
    'evidence' => [
        'same_sku' => 'Same SKU', 'same_bar_code' => 'Same bar code', 'like_name' => 'Similar name', 'same_name' => 'Same name', 'same_address' => 'Same email address', 'same_telephone' => 'Same telephone number',
        'same_record' => 'One record in Odoo carries what both are known by', 'names_the_number' => 'One names the number of the other', 'same_tax_number' => 'Same tax number', 'same_code' => 'Same code',
        'stands_more_than_once' => 'Stands more than once on one side', 'bar_code_differs' => 'Different bar codes', 'sku_differs' => 'Different SKUs', 'size_differs' => 'Different sizes or numbers in the name', 'price_differs' => 'Prices far apart',
        'made_in_house' => 'A bar code printed in house, which another shop may use too', 'too_short' => 'Too short a code to rely on', 'shared_by_several' => 'Several customers share it',
        'currency_differs' => 'Different currencies', 'amount_differs' => 'Different amounts', 'day_differs' => 'Days far apart', 'name_differs' => 'Different names', 'tax_number_differs' => 'Different tax numbers',
        'refused_before' => 'Somebody said no to this before', 'two_in_one_origin' => 'Two records of one origin would become one',
    ],
    'acts' => ['link' => 'Linked', 'reject' => 'Refused', 'split' => 'Split', 'join' => 'Joined', 'undo' => 'Undone'],

    'not_saved' => 'It was not done.',
    'problems' => [
        'side_not_shown' => 'You do not have access to one of the two sides, so you cannot decide about it.',
        'without_a_reason' => 'Say why. The reason stays with the decision.',
        'answered_already' => 'Somebody has answered this question already.',
        'changed_meanwhile' => 'It changed while you were looking at it. Look at it again, then decide.',
        'being_looked_at' => 'The rules are looking at these things at this moment. Try again in a minute.',
        'not_alike' => 'These questions do not rest on the same rule and the same evidence. Answer them one at a time.',
        'is_the_same' => 'It is this one already.',
        'not_these_links' => 'Choose at least one part of it, and leave at least one.',
        'undone_already' => 'This decision has been undone already.',
        'decided_on_since' => 'Something was decided on top of this since. Undo the later decision first.',
    ],

    'rests' => [
        'figure' => '{1} One figure is counted again.|[2,*] :count figures are counted again.', 'case' => '{1} One case is about it.|[2,*] :count cases are about it.', 'page' => '{1} One page shows it.|[2,*] :count pages show it.',
    ],

    'choose' => [
        'product' => 'Choose a product', 'customer' => 'Choose a customer', 'order' => 'Choose an order', 'payment' => 'Choose a payment', 'how' => 'Search by name, by number or by code, then open one.',
    ],
    'columns' => [
        'product' => 'Product', 'customer' => 'Customer', 'order' => 'Order', 'payment' => 'Payment', 'origins' => 'Known in', 'origin' => 'Told by', 'calls' => 'Known there as', 'there' => 'Still there', 'seen' => 'Last read',
        'rule' => 'Why', 'sure' => 'How sure', 'who' => 'Decided by', 'since' => 'Since', 'orders' => 'Orders', 'quantity' => 'Quantity', 'ordered' => 'Ordered', 'back' => 'Returned', 'place' => 'Place', 'on_hand' => 'On hand', 'free' => 'Free to sell',
        'lot' => 'Lot', 'ends' => 'Expires', 'counted' => 'Counted', 'day' => 'Day', 'plan' => 'Plan', 'ended' => 'Ended', 'first' => 'First order', 'last' => 'Last order', 'fell_through' => 'Cancelled, failed or returned', 'what' => 'What', 'reason' => 'Reason',
    ],
    'fields' => [
        'name' => 'Name', 'sku' => 'SKU', 'barcode' => 'Bar code', 'price' => 'Price', 'state' => 'State', 'stock' => 'Stock', 'number' => 'Number', 'payment_state' => 'Payment', 'total' => 'Total', 'channel' => 'Channel', 'placed_at' => 'Placed',
        'budget_day' => 'Budget a day', 'starts_on' => 'Starts', 'ends_on' => 'Ends', 'supplier_name' => 'Name', 'ordered_on' => 'Last ordered', 'place_name' => 'Name', 'place_code' => 'Code', 'on_day' => 'Last counted',
        'amount' => 'Amount', 'captured' => 'Captured', 'refunded' => 'Refunded', 'fee' => 'Fee', 'net' => 'Net',
    ],
    'there' => ['yes' => 'Yes', 'no' => 'No longer'],
    'blocks' => [
        'says' => 'What each one says', 'says_how' => 'Each line is what one origin says, as it was last read there. Nothing is mixed.',
        'differs' => 'What does not agree', 'linked' => 'How it is known to be one', 'ways' => 'Correct it',
        'sold' => 'Sold, by origin', 'sold_how' => 'Each origin in its own currency. An order can stand in two of them, so nothing is added up.', 'lies' => 'Where it is stocked',
        'bought' => 'Bought, by origin and channel', 'bought_how' => 'Each origin in its own currency. An order can stand in two of them, so nothing is added up.', 'orders' => 'Orders', 'subscriptions' => 'Subscriptions',
        'lines' => 'What was ordered', 'paid' => 'Payments', 'paid_how' => 'Payments that carry a number only this order has.', 'happened' => 'What happened',
        'amounts' => 'Amounts', 'stands' => 'Where it stands', 'back' => 'Refunds and disputes', 'of_order' => 'The order', 'of_order_shared' => 'More than one order carries this number, so it is not known which one was paid.',
    ],
    'differs' => [
        'sku' => 'SKU: :one says :a, :other says :b.', 'barcode' => 'Bar code: :one says :a, :other says :b.', 'price' => 'Price: :one says :a, :other says :b.', 'total' => 'Total: :one says :a, :other says :b.',
    ],
    'missing' => [
        'not_in_odoo' => 'No record in Odoo is known to be this one.', 'no_source' => 'Only Odoo has it. No connected source tells of it.', 'number_shared' => 'Another order of this company carries the same number. Payments and shipments that name only this number are not shown here.',
        'fee' => 'The payment provider has not told its fee.', 'names_no_order' => 'The payment does not say which order it is for.',
    ],
    'stands' => [
        'state' => ':source says: :state.', 'authorised' => 'The money is reserved on the card and has not been taken yet.', 'paid_out' => 'Part of payout :payout, which the provider says was sent on :day.', 'payout_stuck' => 'Part of payout :payout, which has not been sent: :state.',
        'expected' => 'The payout is expected on :day. It has not been sent yet.', 'no_payout' => 'It is not in any payout that is known here.', 'bank_not_seen' => 'Whether the money arrived at the bank is not known: no movement there has been matched with it.', 'not_all_at_the_bank' => 'The bank shows a movement for the payout on :day, but not that all of it arrived.', 'at_the_bank' => 'The statement of the bank shows the payout on :day.', 'net_differs' => 'The net amount is not what remains after fee and refunds.',
    ],
    'back' => ['refund' => 'Refund', 'dispute' => 'Dispute'],
    'coverage' => [
        'none' => 'No source', 'nothing_connected' => 'No source that tells of this is connected to this company.', 'never' => 'It has not answered yet.', 'stands_still' => 'The connection is not working.', 'old' => 'It has not answered for more than a day.',
    ],

    'product_360' => ['title' => 'One product', 'about' => 'What every channel and Odoo say of one product, what each sold of it, where it is stocked and what does not agree.', 'method' => 'What belongs together was found by its codes or decided by a person. Quantities and amounts are those of the chosen days, for each origin by itself.'],
    'customer_360' => ['title' => 'One customer', 'about' => 'One customer over all channels: orders, amounts and days, without a name or an address.', 'method' => 'Names, addresses and telephone numbers are not kept here. Whoever may see them opens the customer in Odoo.'],
    'order_360' => ['title' => 'One order', 'about' => 'One order as the store, the payment provider, the carrier and Odoo tell of it.', 'method' => 'A payment or a shipment is shown here only where it names a number that no other order of the company carries.'],
    'payment_360' => ['title' => 'One payment', 'about' => 'One payment: what was captured, what it cost, what went back, its payout and its order.', 'method' => 'As :source tells it. An expected payout is not money at the bank.'],
];
