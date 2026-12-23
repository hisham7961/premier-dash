# taxes: the arithmetic the simulator can do and the tax centre cannot

Gaps: `gaps.py --list taxes` (S6.1, S6.3, S6.4, S6.14, S6.18, S11.8, S31.14). Prefix `2027_03_21_`.

- **Bands (S6.1)** first: today an upper band's percentage is charged on the whole profit. One reader of bands for simulator and tax centre. Bands that leave a hole or overlap give no figure and say which part has no approved rule.
- **A second country (S6.3).** An estimate, a return's figures, a balance and the cash forecast for each place where the entity is registered, by that place's own approved rules and in its currency. Which sales fall under it is said by an approved rule or by the record; where neither says it, the sale is counted as undecided with its number, never given to either place. No tax is added up across currencies. The home place is read exactly as before.
- **What a change costs (S6.4).** Every tax whose rate moves gets its difference from the engine that owns it. A changed limit, penalty or relief says that no amount is worked out. Never "nought, complete".
- **Currencies of the law (S6.14).** Rates an authority publishes are recorded with their day, text and approval, apart from Odoo's; a limit says at which day's rate it is compared.
- **Profit taxable in two places (S6.18)** and **relief (S11.8)**: a kind of rule that says how profit is divided, and one for how a credit or exemption is worked out. Both are arithmetic on approved rules and recorded facts. Without the rule or the fact the answer stays the refusal it is today. Tax withheld abroad on money received is proposed for the register of credits and counts once somebody confirmed it with its paper.
- **A check in the data quality centre (S31.14)** when tax in the books, worked out and in the ledger disagree, one line per entity and tax, seen only by who may see tax.
Exact decimals throughout, `Metric` with its reasons, d3's permissions (`TaxDisclosure`) on every new figure, d4's liabilities not counted twice. Invented examples in tests are plainly invented.
