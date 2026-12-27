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
- **Goods, reduction, tax.** `goods` is before any reduction; `is_tax_inside` says whether tax is in it. `total` is what the customer owes with tax.
- **One order, one row.** Trendyol sends an order in packages and makes new ones when a part is cancelled: a row is a package, `number` holds them together, and the package that was taken apart is cancelled. At noon each piece has a state and a price, and the order gets both from its pieces. Magento writes a product with sizes twice; only the line of the whole is kept.
- **Currencies.** That in which the customer pays, not that in which the price was shown. BigCommerce does not name the currency of a refund: it comes from its order. Trendyol does not name that of a payout: only Turkey is documented, so others are not taken, and the connection says so.
- **What a marketplace keeps.** Amazon and Trendyol are read by payout and taken apart into what was sold, given back, kept and withheld, with corrections of earlier periods where they were paid. A further question that brings fewer parts than were told ends the reading; it is not cut short.
- **Clocks.** Trendyol counts the day of an order by the clock in Istanbul and everything else by UTC.
- **Data of the buyer.** Amazon's restricted data is not asked for. Magento is asked for named fields only. Wherever an address or a number of a customer comes, only its digest is kept.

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
