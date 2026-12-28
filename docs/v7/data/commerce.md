# What selling comes to

| What | Tables |
|---|---|
| Below what an article is not sold (`floor`), and why a store has another price (`differs`): in versions, each proposed by one person and approved by another, with its reason and until when | `enterprise_price_rules` |

Everything else of commerce is worked out from the facts when it is asked for, and kept nowhere a second time. What an order left is no fact and no column.

Held by the database: a rule is one of the two kinds, has what its kind needs, and one version of it holds at a time. It bears its company and stands behind the isolation of the companies: `WhatEachOrderLeftTest::another_company_with_the_same_keys_changes_nothing_here`.

## Where each figure comes from

| Asked | Worked out by | Out of |
|---|---|---|
| What an order left, step by step | `Intelligence\Commerce\LeftOfOrders` | orders, their lines, fees, parcels and returns; what is not known is named and the order is in no sum |
| What an article or a store left | the figures `store_*` of the registry | the same, by article, store, country, state and day |
| The price at which nothing is left | `BreakEvenPrice`, `SellingFee` | cost, ways and the fees of that contract, with their steps, least and most |
| Prices beside each other | `PriceBoard`, `PricesSeen` | what a store shows and what was paid, with and without tax, in the currency of each |
| What does not look right | `CommercialAudit` | all of the above, with the rules a company approved |
| Who comes back, and what a customer comes to | `ReturningCustomers` | orders by the customer of that one source or, where `links` says so, of that company |
| What is bought together | `Basket` | orders with more than one article, gifts left out |
| What an article lacks | `CatalogueGaps` | the articles of a store, and only what that store speaks of |
| What could be sold elsewhere | `SoldElsewhere`, `Enterprise\Commerce\Elsewhere` | orders by country and store; it goes into the opportunities of the company |

## What is told as what

A finding of the audit is one of five: `wrong`, `asked`, `unknown`, `tax` (the tax alone makes the difference) and `meant` (two people of the company said so). It goes to finance or to commerce, and nobody sees one whose figures they may not see.

What is left of an order (contribution), gross profit and operating profit are three figures. Advertising is not in the first of them for one order; it stands beside it for a store or a company.

A discount that is already out of the total of an order is told once. What came back is taken off its order, and stands in its own month too.

What was given back of a payment is one answer, `Money\GivenBack`: what the payment says, and where it says nothing the refunds that name it. A payment for several orders is shared by what each has of it, and so are its fee, what was given back and what a dispute took; the parts come to the whole, and where nobody knows the parts nothing is told of them.

What a lost dispute took, less what was won back, stands with its fee as a cost of its own (`store_lost_to_disputes`). It is no return. A dispute that is not over is named as not known.

## Of which days a store tells

A store that ended here carries the days until then as before: a page about May is as ready after the store was left in June as it was in May, and says from the day of its end on until when it was read. Bank accounts that ended keep their movements in the list of money in the same way; what is on them now is no longer said, and nobody is asked about them.

What a store told of the days before it came to a company counts with the company that had it. A page of the new company about such days is told as in part, with the day it came, and never as a ready nought (`Enterprise\Views\HeldElsewhere`, for every page about days).

Held by `WhatWasSoldStaysWhereItWasSoldTest`.
