# Payment providers, wallets, banks and settlements (`pay`)

Read on 2026-12-26 from official pages only. Nothing was called: every connector stands on invented answers (`fixture`). "What is not told" stands in `gaps` of each manifest and on the page of the connector.

| Provider | State | Reads | Key | What only the owner can do |
|---|---|---|---|---|
| Stripe | built | charges, refunds, disputes, payouts with their items, balances | restricted key, `*_write` refused | make the key |
| PayPal | built | the same, from reports of transactions and balances | application with reporting alone; `payments`, `payouts`, `invoicing` refused | make the application; whether PayPal lets one be made without the other features could not be read |
| MyFatoorah | built | charges, refunds, chargebacks, deposits with their invoices, balance | API key with the four rights for reports; how far it reaches is not told | make the key, one for each country |
| Tabby | built | charges, refunds, disputes | one secret key that could also write (`wide`) | decide whether to give it; bring in the settlement report |
| Tamara | built, in part | claims | token that could also write (`wide`) | the same; there is no list of payments |
| Wise | built | statement and balances of each currency | personal token that could also prepare a transfer (`wide`) | only where the business is registered in US, CA, AU, NZ, SG, MY; elsewhere by file |
| Mercury | built | movements and balances of each account | token of the kind Read Only | make the token |
| Payoneer | blocked | by file | application given by Payoneer; its documentation refuses to be read | ask the account manager for a reading application |
| Relay | blocked | by file | none: no public interface (help page of 2026-08-11) | export; ask Relay |
| Mashreq | blocked | by file, best MT940 | client ID and address by contract | ask for Account Statement and Account Balance, without payments |
| Wio | blocked | by file | no documentation published | ask the support |
| Another bank | blocked | MT940, CAMT.053, OFX, Excel, CSV | by contract | ask for a daily file |

## Rules all of them keep
- Money is in the currency the customer was charged in. What the provider paid out in another stands in `paid_currency`, `paid_amount`, `rate`; a fee in another currency than the payment is left out of the payment and stands in the item of the payout.
- An amount in the smallest unit is read by the currency (`Shapes\Amounts`), by the provider's own count where that differs from ISO 4217 (Stripe: ISK, UGX and others). A sum with a part missing is no sum.
- Authorised is no money, `voided` is an authorisation that was given up, `partly_captured` says how much. A test payment is `is_test`.
- `payouts.fees`, `refunds`, `held_back`, `released` are positive, `other` has a sign; the items keep the sign of the payer. `Shapes\PayoutSums` makes the sums only where all of a payout is told in one currency.
- What went into a payout is read to its end or the payout is not taken (`then` with `pages`).
- A payment is settled where it names its payout or where an item of a payout of the same source that did not fail names it (`payments_not_settled`).
- A balance has its day in the key, so each day leaves one.
- Of a bank account the last four digits are kept, never more. The other side of a movement is a digest.

## Files
| Kind | For | Whole and lines |
|---|---|---|
| `gateway_settlement` | Tabby, Tamara and every payment provider | payout; each line a payment, refund, chargeback or a fee of the whole payout. The last line without a name is the total: it has to fit, else nothing is taken |
| `marketplace_settlement` | noon, Amazon, others | payout; each order's sales, refunds, commission, fulfilment, shipping, storage, advertising, tax |
| `cod_statement` | carriers | payout; each parcel's cash, fee and net |
| `bank` and MT940, CAMT.053, OFX | every bank | movements and balances |

A file is brought to a source of its own beside the connector. A payment read from Tabby and its line in the settlement file meet by the number of the order, which is the work of the ties, not of this piece.

## Words added to the contract
`{region}` as a whole host chosen from the manifest (Tabby) · `{currency}` of the source in a question (Wise) · `then.pages` and `then.size` (Stripe, MyFatoorah) · `a[-1].b`, the last of a list (Stripe) · `@read_at`, `@read_on` (every balance). In `files.php`: `words` and `or` of a column of a child.

## Tests
| What | Test |
|---|---|
| Every connector against its answers, page for page, and its proof | `EveryConnectorKeepsTheContractTest::it_is_a_manifest_and_what_must_come_out_comes_out` |
| Too wide a key is refused or told, items of a payout to their end, yesterday's balance stays, authorised is no money, nothing in another company | `MoneyProvidersTest::an_application_that_may_also_send_money_is_too_wide`, `MoneyProvidersTest::what_went_into_a_payout_is_read_to_its_end_or_the_payout_is_not_taken_at_all`, `MoneyProvidersTest::the_balance_of_yesterday_stays_when_that_of_today_is_read`, `MoneyProvidersTest::an_order_that_was_only_authorised_is_no_money` |
| Smallest units, sums with a missing part, invoices nobody paid, claims settled in part | `ShapesOfMoneyTest::a_sum_with_one_part_missing_is_no_sum` |
| The host of a region, the currency of the source | `WhatAManifestMaySayTest::a_provider_with_a_name_in_each_region_is_asked_at_one_of_those_the_manifest_holds` |
| Settlements of providers, marketplaces and carriers as files, the total that has to fit | `TablesAreReadByTheirShapeTest::a_settlement_whose_total_does_not_fit_its_lines_is_not_taken` |
| A payment only its payout names is settled | `WhatWasSoldIsCountedOnceTest::a_payment_is_settled_too_where_only_the_payout_names_it` |
