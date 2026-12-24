# Research budget and the evaluation of the models

What research may take and cost, how that is held to, and how the model for a kind of work is chosen. The second
half, on how answers are tested before somebody relies on them, is written with the strategy adviser.

## What is free and what is paid

Research reads public pages and free lists, and the company's own records. All of that costs nothing and is on
from the beginning, within limits an administrator changes: pages, bytes, seconds, pages opened in a browser and
searches, each for one run, a day and a month.

A paid search service and paid models are off for research until somebody approves a budget that names them. That
holds for each company by itself. A missing key or a missing budget stops the paid call and nothing else. The
platform subscribes to nothing, signs up for nothing and buys nothing: a person who wants a paid source has an
account with it and enters its key where the sources are set.

A budget for the assistant does not pay for research, and one of research does not pay for the assistant. That
holds for the personal limit of whoever approved a budget as well. A limit over the whole installation binds both.

The search for where a law is published, the drafts from a law, the wording of a clause and the translation of a
page are asked for no company. A paid model does them only under a limit of the installation or of the person who
pays, and the search and the translation not while all research on the web is paused.

## A budget

| What it says | How it is held to |
|---|---|
| For whom: one company, and in it all research, one kind of work, one watchlist or one provider | Every budget that fits a call binds it, and the narrowest one says which sources are paid. Where that one holds no money, nothing is paid |
| Money for a month, and at most in a day and in one run | In the currency it was given in, and in US dollars at the rate of that day, rounded down, because providers charge in dollars. Where none was published on that day, the last one before it holds, and its date is shown |
| Tokens, pages, searches and the other units, for a run, a day and a month | A unit it does not name keeps the common limit |
| Which sources are paid | Any other is refused, also where it is set up and has a key |
| How old a kept copy may be, the hours it may work in, its turn, its last day | The day and the hour are those of the company. Hours are for work nobody waits for: outside them it reads no further page and begins no paid call, and goes on when they begin again. A question to a model that has begun may end |
| What follows when it is used up | Stop, go on with free sources, leave the rest for the next day, or stop and ask. It is the same whether a search or a model used it up |

Whoever may manage research asks for it, and somebody else who may do so says yes to exactly what was asked, with
their password. An owner may do both in one step. Nothing in a budget is changed afterwards: another one is the
next version, and takes the place of the one before it once it is approved. Without a rate on record for the
currency there is no budget in it, because its size in dollars would be a guess.

**Several companies together.** A common ceiling bounds what several companies spend or read in a month. It is
set by whoever holds all of them, is told to nobody else, and gives no company the right to pay for anything.

## How money is held

All of it is one ledger, `ai_spend`, whether a model was paid or a search.

1. Before a paid call, what it may cost at most is held, behind a lock on every budget that binds it. Two calls
   that reach for the last cent settle it one after the other, and the second gets none.
2. After the call the row says what the provider reported. Where it reported nothing, the row keeps our estimate
   and says that it is one. A call nobody priced is not a free call.
3. A search is paid when it is asked for, whatever becomes of the work after it.
4. A model that answered counts although what followed failed. A hold for a call that never came back ends after
   a quarter of an hour.
5. Each call counts in the day and the month it began in, by the calendar of the company, from the first minute on. A run that goes on over midnight on
   the last day spends of the next month from there on.

6. Every further call of a question is held like the first: while the budget still holds and names the provider,
   and while nothing stands still.

Pages and searches are held in the same way: added up behind a lock of the company, then taken or refused.

**Never to another paid provider by itself.** When a source is used up, fails or does not answer, research goes on
with what is free or stops, as the budget says. Another paid one is asked only where a budget names it, and it
is then asked because it was approved and not because the first one failed.

## Pauses

Three things can stand still: the reading of public pages, all research on the web, or the work whose budget is
used up. The first two are set for one company by whoever manages its research, or for all of them by whoever
administers the center. Both say since when, by whom and why. The daily monitoring, the plans and the adviser go
on over the company's own records, and pay for models only where a budget allows it.

What a used up budget stops is the work it is for: all research, one kind of it, one watchlist, or the one paid
source it names, while free reading and the other sources go on. It stands still until somebody lets it go on,
approves the next version of that budget or ends it, and at most until the last day of the budget.

## What the page shows

"Research budget and use" is for one company, or for several side by side without a total.

- Money left this month, and beside it about how much that is in the company's own currency at today's rate.
- What the providers reported and what is our estimate, apart, and what is held for calls under way.
- Each unit with what was taken, what is left and the most of one run.
- The same by kind of work, by source and by day; how often a kept copy answered, how often something was tried
  again, refused or failed.
- What the month is expected to come to: what was used so far, and for each day left the average of the days
  behind, at most four weeks of them. Under seven days it says that it cannot tell.
- Sources that do not answer, and when they are asked again.
- Budgets that hold, those that wait, and those of before with who asked and who decided.

## Which model

The router asks the models of a kind of work in the order the owner gave, leaves out every one the data may not
go to, and never chooses by itself because of a price.

Beside it stands a proposal from the benchmark. Two models are compared on the answers they gave to the same
version of the questions, and only on questions that are like the work and that both of them were asked.

| Question | Rule |
|---|---|
| Were they asked in the same way? | Under the same instructions, in the same language, and as the model that answers under that name now |
| Is it recent? | Measured in the last 180 days. The day stands beside each |
| Are there enough answers? | At least 30 of each. Under that it proposes nothing and says so |
| Does it keep data as safe? | A model that is behind by a single answer is not proposed |
| Is it behind in Arabic, in English or in all? | More than two points of a hundred behind, and it is not proposed |
| Is it better? | Clearly more right answers than chance explains between so many, or as many for at least a tenth less money |
| May it be asked at all? | The router has to accept it for this data |

It says why it proposes a model: better answers, less money, quicker answers. Nothing changes until somebody who
manages the models accepts it. The models that were asked before stay behind it in the same order. Two kinds of
work, sorting and summing up, have no questions like them in the benchmark, and no proposal.

## What stays with the company

Budgets, use, prices paid, pauses and every row of the ledger belong to one company and are read through it. What
several companies share is only what anybody can read in public, and never who looked for it.

## Where it is held to

`WhatABudgetHoldsTest`, `PaidResearchOfACompanyTest`, `WhatResearchMayTakeTest`, `BudgetIsAskedForTest`, `CeilingOverSeveralTest`,
`BudgetPageTest`, `ModelAdviceTest`, and `BudgetKeeperTest` for the ledger itself.
