# `pay` — gateways, wallets, banks, settlements

Paragraphs: §4.1 (Treasury), §4.2, §8.1, T04, T10, scenario C. First `connectors.md`. Datasets: `charges`, `refunds`, `disputes`, `payouts` with items, `balances`, `movements`.

In this order: Stripe, PayPal, MyFatoorah, Tabby, Tamara, Wise, Mercury, Payoneer, Relay, Mashreq, Wio, local banks; settlement reports of marketplaces and cash on delivery of carriers as shapes of files together with `files` and `ship`.

**Where money goes wrong**: the smallest unit: two places, none (JPY) and three (KWD, BHD, OMR), and gateways that ask three-decimal amounts to be rounded; an authorisation is no money; captured in part; the fee on its own line, inside the payout or on a monthly invoice, with tax or without; a reversal, a refund and a dispute each take back something else; a payout covers many days and a planned one is not paid; reserves held and released; "available" is not "booked"; the customer pays in instalments (Tabby, Tamara) and the shop is paid at once less a commission; paid in one currency, settled in another, with the rate of the provider; the words of PayPal's transaction codes; statements that repeat. Never taken in: a number of a card, a code, a name, an address, the whole number of an account.
A bank that offers no interface to its customers without a contract is `blocked_external`, and its statement comes by file.
