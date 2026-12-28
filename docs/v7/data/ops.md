# How work runs, what was agreed on it and what it comes to

| What | Tables |
|---|---|
| How a process is meant to go and how long it may take: its versions, each with who proposed it, why, and who else approved it | `enterprise_processes` |
| What a process should come to: the measure, the value, what it was before, who answers for it and for which days | `enterprise_targets` |
| Days on which a target is not asked, and why | `enterprise_target_exceptions` |
| What somebody thinks is behind something, what speaks for and against it, how it is tried and what that showed | `enterprise_hypotheses` |
| What the steps of a process came to over some days, kept so that a long log is read once. It is thrown away and made again | `enterprise_process_looks` |

Held by the database: who approves is not who proposed; one version and one target of a measure is in force and one waits; a cost has a currency and nothing else has one; a hypothesis that was tried has its result and its day.

Steps are not copied. They are read from `fabric_case_events` where a system tells them, and else from the records that show them: orders, payments, parcels and their tries, orders to suppliers, shipments, changes of code, sales, purchases, invoices and reconciliations of Odoo, approvals and closings.

## A step nobody recorded is not one (`Intelligence\Process`)

`Mining` goes through the steps of each case in the order of their moments and counts. It invents nothing:

- a step told twice is one, and what came in late is put where it belongs; both are counted and told
- moments of several zones are one clock; that a log has several is told
- a case that began before the first day on record has no length; one whose end nobody can know is neither open nor finished
- a step of which only the day is known makes a time that is told as about right
- a step nobody records (`unseen`) is named, and no case is told to have left it out. It is one only where others went past it without a word, or no source of the company tells of it: a step that happened to nobody yet is not, and the cases that wait for it are open
- whether something was done again is told only of cases whose source would have said so. A process that cannot show it says that it is not known
- one finished case costs what the finished ones cost: neither what those under way have cost so far nor a cancelled one is in it
- each log begins on its own first day
- the ways add up to all cases: what is rare is one line with its number
- waiting is what somebody said is waiting; else it is the time between two steps
- working days are used only where every day of the span is known by the calendar of the country
- what long cases have in common stands beside them as something that goes with them, never as the cause

## Where the cases come from (`Enterprise\Operations\Cases`)

| Process | Case | Right beside `enterprise.view_operations` |
|---|---|---|
| `order_to_cash` | an order of a shop, by its ties to the payment, the parcel, the invoice and the payout | `enterprise.view_commerce` |
| `order_in_the_books` | a sale in Odoo that no shop tells | sales and finance |
| `fulfilment` | a parcel to a customer, once where shop and carrier both tell it: by its order and carrier (`OneParcel`), never by its number. Two of one number that no order tells apart both stand, and that is said | `enterprise.view_supply` |
| `procure_to_pay` | a purchase in Odoo | purchases and payables |
| `supplier_orders`, `import_to_stock` | an order to a supplier, a shipment | `enterprise.view_supply` |
| `close_of_month` | a month of the closings | `legal.view` |
| `software_delivery` | a change or an issue | `enterprise.view_technology` |
| `approval` | a request | none: what was asked and by whom is not told |
| `told:<name>` | whatever a log tells | none |

An order is paid with the part that completes its total and delivered with its last parcel; an order in Odoo is through once nothing of it is to come or to be billed.

Where only the end of a case is told and nobody says what one begins with, it is done and nobody knows how long it took. It is in no time, and the page says how many there are.

A company has the processes its records show. A process of whose records the reader may not see is counted as closed and not named.

## How it is read

`Looks` reads the 90 days before a span as well, to find where cases began, and with them what is older and still open or moved since. Of more than 5,000 such old ones only the number is told. A log is not looked through for what fell silent before those days, which is said on the page. Up to 4,000 records a page are read while somebody waits. More go to the job `LookAtAProcess` (queue `strategy`), and the last answer is shown with its day meanwhile. An answer is kept until something it rests on moves; a long log is read again at most every half hour.

## What is agreed

| State | Of a version or a target | |
|---|---|---|
| `proposed` | waits for a second person | `WhatWasAgreedOnWorkTest::test_a_time_counts_only_once_somebody_else_approved_it` |
| `approved` | in force; the one before it is `ended` | |
| `refused`, `ended` | over, and still told | |

The operation is `enterprise.process.agree` (`ofTwoPeople(enterprise.improve)`). A hypothesis is `open`, then `held_up` or `refuted` with a result and a day, or `dropped`. A look is `waiting`, `ready` or `failed`.

Of a process known from records only the times, the teams, what is waiting, what may be left out and a fixed cost can be said: its steps are those the records show.

## The score (`OperationalScore`)

Four models of `Strategy\Scoring` by kind of business: `operations.goods`, `operations.software`, `operations.services`, `operations.mixed`. Parts: in the agreed time, without doing it again, as agreed, targets met, delivered at the first try, service up. What does not fit a kind is no part of it. An unknown part takes its weight out of what is covered; under half there is no score. A part made of several processes is not known to a reader to whom one of them is closed, or while one is being read. Weights change through the score models of the center. It is kept of no person, and companies stand in the order they were asked for.

## The views (area `excellence`)

| Key | Answers |
|---|---|
| `excellence.today` | What goes through each process, how long, in time, done again, the cost of one |
| `excellence.process` | One process: its ways, where time passes, what was agreed, what long cases share, teams, cost, what is not known |
| `excellence.holdups` | Where most time passes and what waits now, over all processes |
| `excellence.unused` | What is paid and not seen used, from guardians and tools, each once |
| `excellence.recurring` | What renews and when, its price, its use, who connected it; bills by month; what comes again in the books |
| `excellence.twice` | Tools, suppliers, steps and payments that seem to be there twice |
| `excellence.capacity` | Seats, limits of plans, teams, and room elsewhere |
| `excellence.beside` | Companies of one kind in a process they share |
| `excellence.targets` | Targets, how they stand, who answers, exceptions |
| `excellence.score` | The score with its parts and weights |

## For other pieces

- `Operations\WhatStandsOut->in(LegalEntity, DateRange, User): list<Standing>`: a target missed, an agreed time passed, what waits, what is done again, what goes another way. `key` of a `Standing` is one for one thing; `$besides` says what else explains it. The guardians and the ledger of improvements take it from here.
- `of(companies, User)` of `PaidWithoutUse`, `of(companies)` of `Rented`, and `ThereTwice`: the same for money and things.
- `Looks->one(LegalEntity, process, DateRange): LookedAt`; whose records a process is made of is asked by `Processes->openTo(User, LegalEntity)`.

A target is judged on the days on which it counts and that are not excepted, each stretch by itself; the page names them. It is excepted only where no day is left.

A month of costs is compared with another only where both were read whole. What two sources tell of under one name is a range in what is paid and not used.

Teams under five people, or of unknown size, are not shown and only counted. The others are not shown either while those left out have fewer than five people together, and no team stands among what goes with a long time. Nothing is told by person.
