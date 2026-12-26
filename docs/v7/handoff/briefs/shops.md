# `shops` — stores and marketplaces

Paragraphs: §4.1 (Commerce), §4.2, §7.1, T04, T09. First `connectors.md`. Datasets: `orders` with lines, `returns`, `listings`, `promotions`, and for marketplaces `payouts` with items and `stock`.

In this order: Zid, Salla, Shopify, WooCommerce, Amazon (Selling Partner API), noon, Trendyol, Magento / Adobe Commerce, BigCommerce; a shop of one's own by the builder's contract with one worked example.

**Where money goes wrong**: what is paid by card, on delivery, in parts or later is not the state of the order; a total with tax inside (Zid, Salla) beside one without; shipping and payment fees paid by the customer; a refund in part and an order that was edited; test orders; an order in one currency paid in another; a marketplace that reports what it owes only in a settlement: reserves, commissions, fulfilment, advertising taken off, corrections of earlier periods; Amazon's restricted data (names, addresses) is never asked for; reports that are made first (`MakesAReport`): asked, looked at, taken, with their own limits and their time zone; Trendyol's windows of days and its times in milliseconds of its own zone; WooCommerce on a host of the owner (`connect_hosts`, https only) with a right that only reads.
