# The stories in the invented world

Each is planted once in a company, on days counted back from the last day of the world. Another world may have one a few days later: a payout is made on working days only, and cash is handed over on Sundays.
The figures are those of the book: seed `book`, two months that end on 20 December 2025, forty orders a day. Another size, seed or day has other figures, and the command that makes a world prints its own.
Written by `php tools/v7/world/Book.php`, and held to the business by `TheInventedBusinessAgreesWithItselfTest`. Do not change it by hand.

## The company that trades

| Story | Days | Where | What is seen | Its figures in the book | Asked for by |
|---|---|---|---|---|---|
| `one_sale` | the first day | `shop`, `orders` `ord-1001`, `chg-1001`, `par-1001` | The first order, number 1001, stands in the shop, in Odoo, at the payment company, in its payout and at the bank, and two advertising platforms claim it. It is one sale. The other company has a number 1001 and an article ABC too. | total 48.900, claimed by Dalil Ads, Majlis Social | Scenario A, D02.03, D03.05 |
| `payout_short` | 12 days before it | `pay`, `payouts` `po-pay-27`, `chg-2750`, `ord-2750` | A payout lacks one of the payments that name it, and nothing says why. | paid 704.719, missing 9.333 | D02.05, D05.04 |
| `payout_late` | 24 days before it to 15 days before it | `pay`, `payouts` `po-pay-19` | A payout was expected two days after it was made and reached the bank seven days later than that. | amount 259.735, days late 7 | D05.04, D05.02 |
| `fee_rose` | 19 days before it | `pay`, `charges` | The payment company takes 2.75 of a hundred instead of 2.40 from the first day of a month on. | before 2.40, after 2.75, of a hundred costs more 0.350 | D05.09, D04.12 |
| `below_cost` | 25 days before it to 19 days before it | `shop`, `order_lines` `var-12` | For a week an article is sold for a tenth less than it cost. | sold 325, price 2.340, cost 2.600, loss 84.500 | D04.06, D04.07 |
| `empty_shelf` | 17 days before it to 11 days before it | `search`, `ad_days` `s-one`, `INV-0206` | Water spoils everything of one article, and its own campaign goes on spending until new goods arrive. | spent 46.141 | Scenario B, D03.04, D06.06 |
| `budget_doubled` | 21 days before it | `social`, `campaigns` `m-new` | The daily budget of one campaign is doubled, and the orders it claims do not follow. | spent before 671.40, spent after 1354.45, claimed before 130, claimed after 125 | Scenario B, D03.03, D03.04 |
| `bad_lot` | 35 days before it to 12 days before it | `warehouse`, `defects` `LOT-15-BAD` | The pieces of one lot come back from customers as faulty. | came back 52 | D06.17, D04.08 |
| `freight_spread` | 28 days before it | `purchasing`, `freights` `frt-3` | The freight of a light article and a heavy one was spread by pieces, half to each, and not by what they weigh. | freight 68.880, light INV-0204, heavy INV-0217, told for each 34.440, light by weight 1.680, heavy by weight 67.200 | Scenario C, D06.05 |
| `cod_kept` | 45 days before it to 26 days before it | `carrier`, `payouts` `po-carrier-2` | A carrier hands cash over nineteen days after the first of it was collected, and usually within eleven. | kept 2107.115, handed over 2064.781, days 19 | Scenario C, D05.11 |
| `restricted` | the last day | `bank`, `balances` `bal-restricted-2025-12-20` | A part of what the bank account holds may not be used. | booked 69294.089, restricted 4458.000, free 64836.089 | Scenario C, D05.01 |
| `silent_store` | 6 days before it | `market`, `orders` | The marketplace has told nothing since a noon six days ago. Its payouts still reach the bank. | last told 2025-12-14T09:00:00Z | Scenario E, D01.13, D05.14 |
| `right_ends` | 9 days after it | `social`, its account | The right to read the social platform ends in nine days. | days left 9 | Scenario E, D01.08 |
| `no_rate` | 16 days before it | `cloud`, `cost_lines` `2025-12-04\|dom-abroad` | One bill is in Swedish crowns, for which there is no rate. What it is in dinars is not known, and not nought. | amount 240.00, currency SEK | D05.06 |
| `dispute` | 4 days before it to 3 days after it | `pay`, `disputes` `dsp-2304` | A customer disputes a payment, and the answer is due in three days. | disputed 5.989, fee 5.000 | D05.10 |
| `ads_corrected` | 9 days before it to 3 days before it | `social`, `ad_days` | The social platform told a week too well and corrects it: fewer orders and more money. | claimed first 354, claimed now 257, spent first 848.17, spent now 925.08 | D03.05, D02.09 |
| `table_contradicts` | 15 days before it | `table`, `orders` `ord-2662` | A table typed by hand says ten dinars more for one order than the shop does. | shop 46.900, table 56.900, apart 10.000 | D02.07 |
| `lot_ends` | the last day to 24 days after it | `warehouse`, `stock` `LOT-04-OLD` | A lot ends in twenty-four days, and more of it lies there than is sold until then. | pieces 397, worth 754.300, days left 24 | Scenario C, D06.08 |
| `idle_server` | 30 days before it to the last day | `cloud`, `resources` `srv-old` | A server nobody uses costs the same each month. | a month 96.00, busy percent 1 | Scenario G, D07.19, D08.02 |
| `unused_seats` | the last day | `cloud`, `resources` `lic-design` | Of twenty-five seats of a tool nine are used. | unused 16, a month 192.00 | D07.16, D08.11 |
| `model_asked_thrice` | 13 days before it | `cloud`, `cost_lines` `ai` | From a day on a program asks the language model three times for each answer. | times 3 | D07.08 |
| `service_down` | 18 days before it | `watch`, `incidents` `out-2025-12-02-checkout` | The checkout did not answer for 47 minutes. | minutes 47 | D07.09 |
| `not_watched` | 8 days before it | `watch`, `service_checks` `2025-12-12\|api` | For seven hours nobody watched the interface. It was not down: it is not known. | hours unseen 7, minutes down 0 | Scenario E, D07.09 |

## The company that sells a service

| Story | Days | Where | What is seen | Its figures in the book | Asked for by |
|---|---|---|---|---|---|
| `billed_twice` | 14 days before it | `billing`, `bills` `bil-320`, `bil-321`, `sub-29` | A subscriber was billed twice for one month, and paid both. | too much 29.00 | Scenario D, D07.01, D11.01 |
| `idle_server` | 30 days before it to the last day | `cloud`, `resources` `srv-old` | A server nobody uses costs the same each month. | a month 96.00, busy percent 1 | Scenario G, D07.19, D08.02 |
| `unused_seats` | the last day | `cloud`, `resources` `lic-design` | Of twenty-five seats of a tool nine are used. | unused 16, a month 192.00 | D07.16, D08.11 |
| `model_asked_thrice` | 13 days before it | `cloud`, `cost_lines` `ai` | From a day on a program asks the language model three times for each answer. | times 3 | D07.08 |
| `service_down` | 18 days before it | `watch`, `incidents` `out-2025-12-02-checkout` | The checkout did not answer for 47 minutes. | minutes 47 | D07.09 |
| `not_watched` | 8 days before it | `watch`, `service_checks` `2025-12-12\|api` | For seven hours nobody watched the interface. It was not down: it is not known. | hours unseen 7, minutes down 0 | Scenario E, D07.09 |

## Where Odoo holds orders of the shop as well

Told by the command, for only it knows the mirror.

| Story | What is seen | Asked for by |
|---|---|---|
| `in_odoo_twice` | Three orders of the shop stand in Odoo twice under one number, the second time with another amount. | D02.03, D02.05 |
| `not_in_odoo` | Most orders of the shop do not stand in Odoo. | D02.05, D11.01 |
