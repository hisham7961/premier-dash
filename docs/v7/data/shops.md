# Shops and marketplaces

Nine connectors and a contract for a shop that has none. Each is a manifest in `backend/resources/connect/`, with invented answers in `backend/tests/Fixtures/connect/` and a proof beside it; no provider was ever asked. All of them only read.

| Provider | Orders | Returns | Listings | Promotions | Payouts |
|---|---|---|---|---|---|
| Zid | with lines | refunds of orders | with stock | coupons | - |
| Salla | with lines | - | with stock | coupons | - |
| Shopify | with lines | refunds | variants with stock | discounts | with items (Shopify Payments) |
| WooCommerce | with lines | refunds | with stock | coupons | - |
| Magento, Adobe Commerce | with lines | credit memos | with stock | cart rules | - |
| BigCommerce | with lines | refunds | variants with stock | name and days | - |
| Amazon (Egypt, Emirates, Saudi Arabia) | with lines, without the buyer | refunds | up to 1,000 with stock | - | with items |
| noon | those the seller sends himself | - | - | - | - |
| Trendyol | packages with lines | by piece | variants with stock | - | with items |
| A shop of one's own | with lines | with lines | with stock | - | - |

What a provider does not tell stands in its manifest under `gaps` and is shown at the connection. It is never filled with a guess.

## What each says in its own way

- **An order is not paid because it is sent.** `payment_state` comes from what was paid (Magento, WooCommerce) or is left out with its reason (noon, Trendyol, Amazon); Salla only tells that a payment is awaited. Paid at the door, in parts and later are ways to pay, not states.
- **Goods, reduction, tax.** `goods` and the price of a piece are before any reduction; `is_tax_inside` says whether tax is in it. `total` is what the customer owes with tax.
- **One order, one row.** Trendyol sends an order in packages and makes new ones when a part is cancelled: a row is a package, `number` holds them together, and the package that was taken apart is cancelled. At noon each piece has a state and a price, and the order gets both from its pieces. Magento writes a product with sizes twice; only the line of the whole is kept.
- **Currencies.** That in which the customer pays, not that in which the price was shown. BigCommerce does not name the currency of a refund: it comes from its order. Trendyol does not name that of a payout: only Turkey is documented, so others are not taken, and the connection says so.
- **What a marketplace keeps.** Amazon and Trendyol are read by payout and taken apart into what was sold, given back, kept and withheld, with corrections of earlier periods where they were paid. What the parts do not explain of a payout is a part of its own, `other`, and is told as a word nobody knows, so a new kind of movement is seen (Shopify as well). What Amazon holds back is in no payout; a refund it lets go is told twice under two numbers and is one row, `approved` and then `refunded`. A further question that brings fewer parts than were told ends the reading; it is not cut short.
- **What is an order.** A checkout that was left is none: a draft of WooCommerce, Incomplete and Pending of BigCommerce.
- **Direction.** Shopify names beside a payout whether it went to the bank or was taken from it; what was taken is below nought.
- **Clocks.** Trendyol counts the day of an order by the clock in Istanbul and everything else by UTC.
- **Data of the buyer.** Amazon's restricted data is not asked for. Magento is asked for named fields only. Wherever an address or a number of a customer comes, only its digest is kept. What somebody typed as the reason of a refund (WooCommerce, BigCommerce, Shopify) is not taken in; a shop of one's own gives one of the agreed words.

## Where a second person is needed

WooCommerce, Magento and a shop of one's own stand on a host of the owner. That name is asked only once somebody else has approved it.
At Trendyol, noon, and in part Magento and Amazon the right that reads could also write; the connection says so (`wide`).
The secret of an application at Amazon ends after 180 days, a right at Salla after a month without use.

## Adding one

`MANIFEST.md` says how. Take the nearest of these as a pattern, write `expected.json` by hand from the documentation and not from the output, then `CONNECT_PROOF=write`. An adapter (`Connect\Adapters`, bound in `ShopsProvider`) is only for what no word of the manifest can put together. A shop without a connector gets `OWN_SHOP.md`.

## What is held, and by which test

These connectors add no table and no address: who may see a source or its facts is held where those are described.

| What is held | Test |
|---|---|
| What must come out of each comes out; what is no answer is never data | `EveryConnectorKeepsTheContractTest::it_is_a_manifest_and_what_must_come_out_comes_out`, `EveryConnectorKeepsTheContractTest::what_is_no_answer_is_never_data` |
| A payout in an unknown currency is not taken for lira | `WhatAStoreSaysTest::a_payout_whose_currency_nobody_told_is_not_taken_for_lira` |
| Half of what went into a payout is not taken for the whole | `WhatAStoreSaysTest::a_further_question_that_does_not_come_to_its_end_is_refused_and_not_cut` |
| The page for a shop of one's own shows what is really read | `WhatAStoreSaysTest::the_page_about_a_shop_of_ones_own_shows_what_is_read` |
| A session given as cookies goes back as nothing else | `TheRightToReadTest::a_session_is_carried_by_its_cookies_and_by_nothing_else_that_was_set_with_them` |
| Two years at Amazon are asked in parts it answers | `WhatAStoreSaysTest::two_years_at_amazon_are_asked_in_parts_that_it_answers` |
| A refund held back and let go is one refund | `WhatAStoreSaysTest::a_refund_amazon_held_back_and_let_go_is_one_refund` |
| Every kind of movement Trendyol describes is asked for, and what is not explained is seen | `WhatAStoreSaysTest::every_kind_of_movement_trendyol_describes_is_asked_for`, `WhatAStoreMeansTest::the_parts_of_a_payout_come_to_what_was_paid` |
| A checkout that was left is no order; an order has all its lines | `WhatAStoreSaysTest::a_checkout_that_was_left_is_no_order`, `WhatAStoreSaysTest::an_order_comes_with_all_of_its_lines` |
| What was typed about a customer is not taken in | `WhatAStoreSaysTest::what_was_typed_about_a_customer_is_not_taken_in` |
| Every order comes in while another one changes, and none is taken for gone | `WhileThePagesAreTurnedTest::every_order_comes_in_while_another_one_changes`, `WhileThePagesAreTurnedTest::a_comparison_takes_no_order_for_gone_because_another_one_changed` |
