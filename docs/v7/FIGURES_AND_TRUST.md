# Figures, who is believed, what agrees, and what may come

For whoever answers for a figure. It says how the parts belong together and what to do when they do not agree. The parts themselves are described where they stand: [the figures](data/metrics.md), [who is believed and how far](data/trust.md), [what follows from what](data/ties.md), [what if and what may come](data/whatif.md).

## 1. The dictionary

Every figure stands once in the registry and has one definition for the web, the phone, reports, files, guardians and the assistant.

| Where | What it holds |
|---|---|
| `docs/v2/METRIC_REGISTRY.md` | every figure of the platform with formula, basis, unit, dimensions and permission. Written by `php artisan premier:metrics-doc` out of the registry, and a test fails when it is behind |
| The page of figures in the center (`data.figures`) | the same for this installation and this reader, with who speaks now and how far each source is read |
| The page where one figure comes from (`data.figure_origin`) | rule and version, sources, records and the mapping they were read with |
| `docs/v7/data/DATASETS.md` | the facts the figures of the center are counted from |

Six words are kept apart everywhere, and none is ever added to another: ordered, recognised, captured, claimed, settled, received. A figure that cannot be told is not a nought: it says which of the reasons holds (no source tells it, before the first day that was read, no rate, no right, a field that is gone).

## 2. Who is believed for money

Without a decision the usual one speaks, and the figure says "usual, not approved". A decision is proposed by one person with a reason, shows the figures of a month before and after, and is approved by another. A closed month is never touched by it.

| Fact | Believed first | Then |
|---|---|---|
| What was ordered, and what came back | shop, marketplace or app | nobody: the books tell what was invoiced |
| Revenue that is recognised, tax, profit | the books, always | nobody |
| Money a customer paid, gave back or disputes | the payment account, from its first day on | the shop, for the days before |
| What a payer takes and pays out | the payer: payment account, marketplace, carrier | nobody |
| What came into the bank | the bank account | a payment account that holds money |
| Where a parcel is | the carrier | the warehouse, then the shop |
| What lies in stock | the books, and beside them warehouse, carrier or marketplace | the shop |
| What a piece cost | the books, always | nobody |
| What advertising cost, and what it claims to have brought | the advertising account. A claim is told as a claim | nobody |
| Subscriptions, and what services cost | app, own system or payment account; the provider's bill | nobody |

The list the engine goes by is `Fabric\Authority\Facts`. Accounting, tax and compliance are never inferred from what a source tells.

## 3. When two do not agree

1. **Open the case**, not the figure. The page of what does not agree names what was expected, what was seen, the difference, what already accounts for it, and the reason the engine gives.
2. **Read the reason.**

| Reason | What it means | What to do |
|---|---|---|
| `fee`, `fx`, `reserve`, `split` | the difference is accounted for by its parts | nothing, unless a part is larger than the contract with the payer says: that is told as a leak |
| `timing` | this payer is not later than it usually is | wait. It becomes a question by itself once it is later |
| `not_enough_evidence` | one side is not read up to that day, or says too little | bring that source up to date, or bring its statement in as a file |
| `discrepancy` | none of these explains it | look for the pair by hand, ask the payer, or accept it with a reason. Above the limit a second person has to agree |

3. **Never mend a record.** Nothing here changes what a source told. If the source was wrong it is corrected there, and the next reading brings it. If our mapping was wrong, a new version of it is approved and the days are read again: figures, and what they were before, both stay.
4. **What two sources say of one thing** (a contradiction) is answered on the page of trust: the one that counts, the other, or neither. Until then the figures that use the field carry the mark for these days.
5. **A tolerance** is not a way to make a case disappear. It is approved like an authority, for a kind of case, from a day on. Without one the smallest coin passes and nothing more.

## 4. What the words beside a figure mean

From best to worst: verified, estimated, inferred, incomplete, stale, conflicting, unavailable. A figure is told as the worst that holds for any part of it. "Verified" is said only where the sources behind it were read over all its days, and never because nobody complained.

The five shares of the page of trust (completeness, validity, freshness, uniqueness, consistency) each name their whole. Where there is no whole, for example because nobody said since when a source has to be complete, there is no share. There is no single mark for the quality of the data on purpose: nobody could say what it is a share of.

## 5. How a forecast is made and judged

- **Which method** is not chosen by a person. Every method is tried on days it has not seen, one step after the other, and hears nothing but the days before the one it speaks of. The best one is used, and only if it was at least 5 % better than the simplest one ("as last time"). Otherwise none is offered, and the page says why.
- **How much past it needs**: 42 days, 12 weeks, 8 months or 8 quarters. With less there is no forecast.
- **How sure it is** is told as a range that comes from the errors it made on the unseen days, never as a feeling.
- **What came** is written beside the first word that was said, and that word cannot be changed. How often a figure was foretold rightly stands on the page of calibration beside the words of the guardians and advisers.
- A figure that is itself estimated never counts as what came.

## 6. How a scenario is worked out

- Every lever says its value now, from which days it was read, and whether it was counted, estimated, supposed by a named person, or is not known. What is not known is asked for and never taken as nought.
- Three answers are given, a careful, a middle and a hopeful one, with the lever that moves the result most.
- **What advertising brings** is only learned from at least 13 weeks in which the spend changed by more than 30 % of its average, and only if it foretells unseen weeks at least 10 % better than "it has no effect". Where two channels moved together their effects are told as not known apart. That two things moved together is never told as cause.
- **What is still left of the budgets** comes from the approved budgets. What cannot be parted from advertising or services is told as not known, so that no cost is counted twice.
- A scenario that was kept can be tried again and gives the same digits. Whether it was right is judged only if what somebody decided in it was really done.
- A scenario changes nothing. To act on one a person lays it before the board, and a decision is made there.

## 7. How the engines are held

| What | Tests |
|---|---|
| Every formula against hand-worked sums | `tests/Unit/Intelligence`, `FiguresAgainstATableTest` |
| Older figures stay to the digit what they were | `EveryOlderFigureIsWhatItWasTest` |
| One sale counts once, whoever tells it | `WhatWasSoldIsCountedOnceTest`, `EachSaleIsCountedOnceTest` |
| Nobody approves their own authority or tolerance | `WhoIsBelievedTest`, `APersonDecidesTest` |
| The first word of a forecast stands | `WhatMayComeIsToldAndLookedAtTest` |

All of these run on invented records. No forecast or scenario of V7 has been judged on the records of a real business, and nothing here says how good they will be there: the page of calibration will, after some months.
