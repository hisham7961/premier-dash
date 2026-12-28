# Goods on their way: what they cost once here, where they lie, who brings them

| What | Tables |
|---|---|
| What a company says of its supply: how a bill is shared out (in general, or for one consignment with a share for each article), the weights of a supplier's score, what a store may hold and costs. Each with its reason, who asked, who approved, from when to when | `enterprise_supply_rules` |
| That a person looked at a difference between the count and the books: the two numbers he saw, his words, his name | `enterprise_stock_looks` |

Everything else is read from what sources told (`freights`, `supplies`, `stock`, `parcels`, `returns`, `orders`) and from the books in Odoo. There is no second ledger of stock, no second reorder and no second register of recalls. Nothing here orders, books, declares, moves or recalls anything.

## What a consignment costs (`Intelligence\Supply\CostOfTheWay`)

Landed is the goods plus what was added on their way. A bill is divided by quantity, value, weight, volume or an approved share, and the last digit goes where the rest is largest, so that the parts are the whole. Held by `WhatAConsignmentComesToTest::a_thousand_pieces_at_four_with_three_bills_come_to_5350_and_535_each`.

- Whose word holds for a bill: the rule approved for this consignment, then what the bill itself says, then the rule of the company for this kind. Where nobody said it, the bill is in the whole and in no article.
- What the books hold already (`is_in_stock_value`) is shown apart and never added again. Tax that comes back is no cost. Tax of which nobody said it is named.
- An article without a price makes the whole unknown and not cheap. A duty is what a bill or V4 says, and is never worked out here.
- An amount in another currency needs a rate of its day. Without one it is named and not added.
- A late bill makes a new version of the cost. The page says what it was and since when it is another.
- A consignment is one of an article however many lines or purchases of it stand in it, and the time before is another consignment. One that was called off is listed with what was billed for it and is in no sum. Held by `WhatOneShipmentComesToTest`.

## The views (area `supply`)

| Key | Answers |
|---|---|
| `overview` | What is ordered, on its way, late; what is gone before the next ones come; which lots press |
| `landed` | What a consignment and a piece of it came to, step by step |
| `lots` | Which lot goes first, how many pieces will be left on its last day, whom a doubtful one went to |
| `suppliers` | A score of quality, price, fulfilment and reliability with its cases; days from order to receipt as a spread; how much hangs on one |
| `buying` | What became dearer, what was cheaper for the same quantity, what one asks a supplier about |
| `consignments` | Where each stands, days by route and forwarder, papers and duties of the customs |
| `stores` | What lies where, how full, what a store could give another, count against books |
| `delivery` | Carriers side by side over the parcels both had, places, failures, days in the own store, what is billed beside the way |
| `returns` | What came back and why, in which condition, what is broken by article and lot, claims, reports of harm in V4 |

## What each number rests on

- A store stands with its own last count of a finished reading, whoever else was counted later. One not counted on the last day of its source is named with its day, and one not counted for more than two weeks says nothing of today: nothing is told as running out, moved or compared because of it. Held by `WhatACountSaysTest`.
- What the last count of a store no longer has is gone there. With a pace it is told as gone, with the word that the last count is without it.
- Pieces are pieces. Another unit is turned over by what the books say it holds; where nobody says it, the goods stand apart under their unit and are in no sum.
- Free to sell is what is free, in date and not under doubt. What a count does not say is unknown and no nought. The room of a store is given once, first to the article that is gone there first.
- A lot can have gone to every order placed or sent from the last count without it to the first later count without it, or to today. Orders of the 30 days before that do not say when they were sent, and lines linked to no article, are named beside them.
- What of a lot ends unsold took no day from the next one.
- An overview calls nothing good unless orders to suppliers, consignments, stock and a pace are told.
- A lot is good on its last day. One that is over, or under a recall, is no goods to sell, and nobody is told to sell it cheaper. A lot without a day is unknown and not good for ever.
- A pace is of the last weeks. Without one nothing is said of what will be left.
- Two carriers are compared over the kinds of parcels both had (country, service, weight, cash), each kind counting alike, from 30 parcels of each. A promised day and an observed one are two columns.
- A supplier's score leaves out the part it does not know, says so, and says how many cases each part rests on.
- The cost of a delivered parcel is what the priced ones cost, their way back in it, over those of them that arrived. What came back without a price for its way makes it a least one. A parcel still on its way back has not come back.
- One parcel is one number at one carrier in a company, whoever tells of it: first the source believed for deliveries, then who told of it last.
- An order is one number at one supplier. The books count before a source, and of two sources the one that knows it to be further. A receipt that the books have closed brings nothing more, and a service is received by nobody.
- A consignment that two tell of has the prices of the one and the bills of the other. A kind of bill both tell is counted once and named. The share that the way added is over the goods that have a price. Held by `WhatSeveralTellTest`.
- An order and a stock told by the books and by a file are one where the ties say so. Where nothing could be compared the page says that, and how many were compared where nothing differs.
- The most parcels in one day is what a store managed. No source tells how many it could.
- Prices need `purchases.view_supplier_pricing` or `inventory.view_valuation`. Without them the closed part is named, and the page of consignments tells no cost and no share.

## Who may say what

| Act | Right | A second person |
|---|---|---|
| How a bill is shared out, the weights of the score | `enterprise.keep_terms` | yes, `enterprise.supply_rule.change`; a new rule ends the one before and changes no other |
| What a store holds, costs, how many days it keeps | `enterprise.keep_terms` | no: it opens proposals and moves nothing |
| A difference was looked at | `enterprise.reconcile` and `inventory.view` | no; it is asked about again once either number changes |

The desk is `/enterprise/supply/rules`, on the phone below the same area. A lot leads to a new recall case of V4 with its article, its batch and where its pieces lie. A person reads it and opens it there.

## Questions of a guardian (`Enterprise\Supply\Watch\Questions`)

`supply_lot_is_not_sold_in_time`, `supply_order_is_late`, `supply_runs_out_first`, `supply_hangs_on_one`, `supply_goods_cost_more_here`, `supply_carrier_does_worse`. Each uses the engine of its page, has limits that can be set, and says what else could explain it.
