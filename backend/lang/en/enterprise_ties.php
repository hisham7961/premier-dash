<?php

declare(strict_types=1);

/** What belongs together, where it does not agree, and what a person decides about it. */
return [
    'kinds' => [
        'by_hand' => 'What one person may decide alone', 'order_invoice' => 'Order and invoice', 'invoice_payment' => 'Order or invoice and payment', 'payment_payout' => 'Payment and payout', 'payout_bank' => 'Payout and bank',
        'refund' => 'Return and refund', 'cod' => 'Cash on delivery', 'stock' => 'Purchase and arrival', 'fee' => 'Fee told and fee kept',
    ],
    'states' => ['unsettled' => 'Not settled', 'open' => 'Open', 'explained' => 'Explained', 'settled' => 'Settled', 'accepted' => 'Accepted by a person', 'reopened' => 'Open again'],
    'reasons' => [
        'timing' => 'On its way, not later than usual', 'fee' => 'A fee accounts for it', 'fx' => 'The exchange rate accounts for it', 'split' => 'A part has come, the rest is on its way', 'reserve' => 'The payer holds it back',
        'discrepancy' => 'It does not agree', 'not_enough_evidence' => 'It cannot be told yet', 'agreed' => 'Both sides agree', 'gone' => 'There is nothing left to compare',
    ],
    'sides' => [
        'order' => 'Order', 'invoice' => 'Invoice', 'charge' => 'Payment', 'refund' => 'Refund', 'dispute' => 'Dispute', 'payout' => 'Payout', 'movement' => 'Bank movement', 'parcel' => 'Parcel', 'return' => 'Return', 'supply' => 'Purchase order', 'freight' => 'Shipment from a supplier',
    ],
    'parts' => ['fee' => 'Fees', 'fx' => 'Exchange rate', 'given_back' => 'Given back and disputed', 'reserve' => 'Held back', 'other' => 'Other charges', 'not_here' => 'Payments not known here', 'split' => 'Still to come'],
    'words' => ['ordered' => 'Ordered', 'invoiced' => 'Invoiced', 'paid' => 'Paid by the customer', 'given_back' => 'Given back', 'paid_out' => 'Comes to the company', 'claimed' => 'Claimed by ads'],
    'word_states' => ['told' => 'As its source tells it', 'expected' => 'Expected, not yet seen at the bank', 'seen' => 'Seen at the bank', 'claimed' => 'A claim for the whole campaign on that day, never money', 'none' => 'None is known', 'unknown' => 'The amount is not known'],
    'tie_states' => ['proposed' => 'Asked', 'tied' => 'Tied', 'refused' => 'Said not to belong together', 'undone' => 'Undone'],
    'how' => ['reference' => 'One names the other', 'batch' => 'Listed in one payout', 'amount_and_day' => 'Only the amount and the days fit', 'person' => 'A person said so'],
    'rules' => [
        'names_it' => 'It names the other by its key', 'named_by_it' => 'It is named by the other', 'carries_its_number' => 'It carries the number of the other', 'one_of_several' => 'Several carry this number', 'same_sale_in_the_books' => 'The same sale in the books',
        'credits_the_invoice' => 'It credits the invoice', 'matched_in_the_books' => 'Matched in the books', 'payout_lists_it' => 'The payout lists it', 'names_the_payout' => 'It names the payout', 'reference_in_the_bank' => 'The bank shows its reference',
        'reference_amount_and_day' => 'Reference, amount and days fit', 'same_amount_and_day' => 'Only the amount and the days fit', 'by_hand' => 'Tied by a person',
    ],
    'evidence' => [
        'names_it' => 'Names the other by its key', 'named_by_it' => 'Is named by the other', 'carries_its_number' => 'Carries its number', 'one_of_several' => 'One of several with this number', 'same_sale_in_the_books' => 'The same sale in the books',
        'credits_the_invoice' => 'Credits the invoice', 'matched_in_the_books' => 'Matched in the books', 'payout_lists_it' => 'Listed in the payout', 'names_the_payout' => 'Names the payout', 'reference_in_the_bank' => 'The bank shows the reference',
        'reference_amount_and_day' => 'Reference, amount and days fit', 'same_amount_and_day' => 'Same amount within a few days', 'by_hand' => 'Tied by a person', 'same_amount' => 'Same amount', 'same_days' => 'Days close to each other', 'same_customer' => 'Same customer',
        'brings_several' => 'One movement brings several payouts', 'invoice_of_several' => 'One invoice for several orders', 'stands_more_than_once' => 'The number stands more than once', 'currency_differs' => 'Another currency', 'part_not_known' => 'How much of it belongs here is not known',
        'another_currency' => 'Another currency', 'another_amount' => 'Another amount', 'earlier_than_it' => 'Earlier than what it should follow',
        'far_away' => 'Too many days apart', 'also_told_by' => 'Another source tells of the same line', 'near_the_rate' => 'Close to the exchange rate of the day', 'far_from_the_rate' => 'Far from the exchange rate of the day', 'rate_not_confirmed' => 'Nobody confirms this exchange rate',
    ],
    'limits' => [
        'one_side_says_too_little' => 'One side does not say how much of it belongs here.', 'usual_days_unknown' => 'How long this one usually takes is not known yet.', 'not_read_that_far' => 'The other side has not been read up to the day it was due.', 'no_bank_is_connected' => 'No bank account of this company is connected.',
    ],
    'notes' => [
        'usual_days' => '{1} It usually takes up to one day.|[2,*] It usually takes up to :count days.', 'pending' => '{1} One movement is announced and not booked.|[2,*] :count movements are announced and not booked.', 'reversed' => '{1} One movement was taken back.|[2,*] :count movements were taken back.',
        'asked' => '{1} One movement could be it.|[2,*] :count movements could be it.', 'not_here' => '{1} The payout names one payment that is not known here.|[2,*] The payout names :count payments that are not known here.', 'payments' => '{1} One payment is tied to it.|[2,*] :count payments are tied to it.', 'movements' => '{1} One movement is tied to it.|[2,*] :count movements are tied to it.',
    ],
    'closes' => [
        'not_read_that_far' => 'It is judged again once the other side has been read up to the day it was due.', 'no_bank_is_connected' => 'Connect the bank account, or bring its statement as a file.', 'asked' => 'Say whether the movement that fits is the one.',
        'order_invoice' => 'An invoice over the same amount, or a corrected one.', 'invoice_payment' => 'The missing payment, or the invoice marked as paid in the books.', 'payment_payout' => 'A payout that lists the payments, with what was kept back.', 'payout_bank' => 'A booked bank movement over this amount that carries the reference of the payout.',
        'refund' => 'The refund for what was returned.', 'cod' => 'What the carrier hands over for these parcels.', 'stock' => 'The arrival of the missing pieces.', 'fee' => 'The payer correcting the fee, or a person who accepts it.',
    ],
    'rests' => [
        'order' => '{1} One order rests on it.|[2,*] :count orders rest on it.', 'charge' => '{1} One payment rests on it.|[2,*] :count payments rest on it.', 'payout' => '{1} One payout rests on it.|[2,*] :count payouts rest on it.', 'parcel' => '{1} One parcel rests on it.|[2,*] :count parcels rest on it.', 'facts' => '{1} One record of this day is in it.|[2,*] :count records of this day are in it.',
    ],
    'steps' => ['opened' => 'Opened', 'moved' => 'The amounts moved', 'explained' => 'Explained', 'settled' => 'Settled by itself', 'reopened' => 'Opened again', 'accepted' => 'Accepted', 'asked' => 'A second person was asked', 'refused' => 'The second person said no', 'tied' => 'Tied by a person', 'untied' => 'Taken apart by a person'],
    'asks' => ['case_accept' => 'Accept the difference', 'tie_decide' => 'Decide whether two belong together', 'tolerance_change' => 'Change what difference may pass'],
    'pairs' => [
        'order_charge' => 'Order and payment', 'order_invoice' => 'Order and invoice', 'order_payout' => 'Order and payout', 'order_refund' => 'Order and refund', 'order_parcel' => 'Order and parcel', 'order_return' => 'Order and return', 'invoice_charge' => 'Invoice and payment', 'invoice_invoice' => 'Invoice and credit note', 'charge_payout' => 'Payment and payout', 'charge_refund' => 'Payment and refund', 'charge_dispute' => 'Payment and dispute',
        'refund_payout' => 'Refund and payout', 'dispute_payout' => 'Dispute and payout', 'parcel_payout' => 'Parcel and payout', 'payout_movement' => 'Payout and bank movement', 'supply_freight' => 'Purchase order and shipment', 'supply_invoice' => 'Purchase order and invoice',
    ],
    'cannot' => ['no_payments_are_told' => 'No connected source tells of payments for them.', 'source_tells_no_payouts' => 'Their source tells of no payouts.', 'names_nothing' => 'They name no payment and no order.', 'no_bank_is_connected' => 'No bank account is connected.', 'no_payouts_are_told' => 'No connected source tells of payouts.'],
    'not_saved' => 'It was not done.',
    'no_such_fact' => 'There is no such record in this company.',
    'no_such_request' => 'There is no such request in this company.',
    'problems' => [
        'pays_another_already' => 'All of it belongs to another record already. Untie that one first if this is the right one.',
        'without_a_reason' => 'Say why.', 'no_such_way' => 'These two kinds do not follow from one another.', 'one_side_is_not_there' => 'One of the two is not there any more.', 'tied_already' => 'They are tied already.', 'decided_since' => 'Somebody has decided this in the meantime. Read it again.',
        'changed_since' => 'The case has moved since you read it. Read it again.', 'closed_already' => 'The case is closed already.', 'waits_for_a_second_person' => 'It already waits for a second person.', 'state_moved' => 'It has moved since it was asked. Ask again with the amounts of now.', 'not_asked' => 'The second person could not be asked.',
    ],
];
