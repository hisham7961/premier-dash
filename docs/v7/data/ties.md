# What follows from what, and where it does not agree

| What | Tables |
|---|---|
| That one fact follows from another: which two, over how much of each side, by which rule and version or which person, what speaks for and against it, from when to when. A question and a "no" are rows of it too | `fabric_ties` |
| Up to when what came in was tied and compared | `fabric_tie_looks` |
| What difference a company lets pass by kind of case, and up to where one person decides alone (`by_hand`), in versions, each proposed by one and approved by another | `fabric_case_rules` |
| Where two sides do not agree: one case for one thing, or for one day of a source whose facts wait for the same, with what was expected and seen, the tolerance and its version, the reason and the state | `fabric_cases` |
| Every step of a case: what moved, by whom and why | `fabric_case_steps` |

Held by the database: a pair stands once; an equal amount is never tied without a person; a person says why; a closed case has its moment; an accepted one has its person; the difference is what was expected less what was seen.

## What is tied (`Fabric\Reconcile\WhatFollows`, each rule version 1)

| From | To | By |
|---|---|---|
| order | payment, refund, parcel, return | its key, its number in the same source first, a number another source names. A number that several orders carry ties nothing and is asked only where amount, currency and days fit one of them |
| order | invoice of a source or of the books | the number of the invoice, the order it was raised for, the same sale in the books |
| invoice | payment, credit note | its number, the match in the books |
| payment | refund, dispute | its key |
| payment, refund, dispute, parcel, order | payout | a line of the payout, or the payout a payment names |
| payout | bank movement | its reference in the reference or the words of the bank; a reference that is part of another needs amount and days |
| purchase order | arrival, invoice | its key or number |

An equal amount within ten days is asked and never tied, and only where there is exactly one on each side. `work` of `Fabric\Reconcile\Tying` is the only writer; it writes what differs, so that a page told twice, in another order or by two workers comes to the same. What a person decided about a pair is never changed by a rule; the amounts of it follow the facts (`Shares`).

A number that another source names ties only where currency, amount and days go with it, and is asked otherwise. A movement that names several payouts gives each its amount where it is their sum, and otherwise none of them. What comes in another currency is worth the rate of the day in the books, or that rate within 3% (`RateOfTheDay`); without one it settles nothing. A payment, a refund or a line of the bank that two sources tell of is one, and the source with the first word for it is heard (`FirstHand`). A payout is at the bank once all of it is there (`AtTheBank`).

## Cases

`expected` less `observed` is `difference`. What is known to account for it stands in `parts`. The reason follows in this order: one side says too little (`not_enough_evidence`); within the tolerance (`agreed`, no case); accounted for by its parts (`fee`, `fx`, `reserve`, `split`); not later than this payer usually is (`timing`, or `split` where a part has come); the other side not read up to the day it was due (`not_enough_evidence`); otherwise `discrepancy`. Usual is the day by which nine of ten of the last 180 days had come, once five are known, or the day the source told.

Without an approved tolerance the smallest coin passes and nothing more, and for goods nothing. Cases of a day (`day:2026-05-10`) hold what waits for the same, so that a month of open payments is thirty lines and not thousands.

Tied and compared every ten minutes for the days something came in for, and every night for the last 120 days. Two that turn out to be one order are gone over at once.

## Who asks

| Class | Answers |
|---|---|
| `Fabric\Reconcile\OneSale`, `of(company, order): ?Sale` | one sale with six words: ordered, invoiced, paid, given back, paid out (expected or seen at the bank), claimed. None is added to another |
| `Fabric\Reconcile\SameSale` | which orders are one sale and which of them is counted; the figures leave out by it as well |
| `Fabric\Reconcile\Agreed`, `of(company, dataset, Span)` | how much is tied by number and amount in each currency, and what cannot be |
| `Fabric\Reconcile\ByHand` | tie, untie, accept. Above the limit of `by_hand`, or without one, a second person over the gate: `enterprise.tie.decide`, `enterprise.case.accept`, `enterprise.tolerance.change` |
| `Fabric\Reconcile\CaseMoved` | the event `case.opened` and `case.settled` with the numbers of the cases |
| `Fabric\Events\FromCases` | in the same transaction, what the center tells of a case: `case.opened`, and where money came with less or did not come in time `payout.short`, `payout.late`, `cod.late`. Once, however often it is looked at, and again where it was settled and comes back |

A claim of a platform is told of the whole campaign on that day. It is never money and never part of an amount.

## Held by

| What | Test |
|---|---|
| No money settles twice | `WhatArrivedIsCountedOnceTest::one_movement_for_two_payouts_pays_each_its_amount_where_it_is_their_sum_and_settles_neither_where_it_is_not` |
| What is spent pays nobody else by hand | `WhatArrivedIsCountedOnceTest::a_movement_that_is_spent_pays_nobody_else_by_hand_and_one_that_brings_both_is_shared_between_them` |
| A number that two companies have ties nothing across them | `WhatFollowsFromWhatTest::an_order_number_that_two_stores_have_ties_nothing_and_one_of_another_company_is_never_seen` |
| The work goes company by company, and only where the center is on | `ManyAtOnceTest::the_work_goes_company_by_company_and_only_where_the_center_is_on` |
| How much agrees is told for each company by itself | `WhatIsTiedIsToldTest::how_much_agrees_is_told_once_somebody_looked_and_for_each_company_by_itself` |
| A case that moves makes old the answers of its own company alone | `WhatRestsOnATieTest::an_answer_that_rests_on_the_cases_is_old_once_one_of_them_moves_and_that_of_another_company_is_not` |
| Nobody approves the difference they proposed | `APersonDecidesTest::what_difference_may_pass_is_approved_by_another_and_an_earlier_version_ends` |
