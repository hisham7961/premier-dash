# What the workforce may take, and which model is asked

This says what a piece of work of the workforce may use at the most, which of it is held by the program and which by a
test, and how a model is chosen. The numbers of the database are those the tests hold. What the office itself draws is
in the documents of the virtual office.

## Work without a model comes first

1. A skill says what it costs: `none`, `model` or `research`. One that costs nothing asks no budget.
2. A result that cost something is given again for `premier.workforce.kept_result_hours` while the question, the day, the
   books, the person and their rights are the same (`Costs\KeptResults`). An act is never repeated from there.
3. The same question for several who ask is one piece of work with one key (`dedupe_key` of an order).
4. An employee on watch starts by an event or by the clock. While nothing happens there is no call.
5. What is left is paid for, and only under an approved budget.

## What one run may take

| | At the most, until somebody says less | Said by |
|---|---|---|
| Tries | 3 | `premier.workforce.ceilings.attempts` |
| Work cut from work | 3 deep, 12 pieces | `premier.workforce.ceilings.depth`, `premier.workforce.ceilings.children` |
| Work an employee does at once in one office | 3 | `premier.workforce.ceilings.at_once` |
| Time | 15 minutes | `premier.workforce.ceilings.seconds` |
| Calls to models and paid sources | 40 | `premier.workforce.calls_of_a_run` |
| Tokens | 200,000 | `premier.workforce.ceilings.tokens` |
| Pages of the web | 40 | `premier.workforce.ceilings.pages` |

The terms of an employee, an order and a budget can each say less, never more. The least of them holds.

Limits in money and in units stand over an office, a department, an employee, a kind of work and a project, by month, by
day and by run, each for all providers or for one. An order counts everything that was cut from it. Whatever is asked is
held first at what it will probably cost and set right by what was charged. A price nobody recorded is never guessed.

## Near a limit

- `go_on`: work goes on until the money is used up.
- `urgent_only`: the last fifth is kept for orders that are urgent or high. The head of the chain says so, not a part.
- What finds no room is not begun. It waits with the reason and with the day the limit begins anew, or a person decides.

## Which model is asked

`Ai\Routing\Router` asks the models a person put in order for one kind of work, and passes over one that may not have the
data, does not do what is needed or cannot be reached. The workforce has no router of its own.

`Ai\Routing\ModelAdvice` proposes another model only where the benchmark measured both on the same questions, at least 30
of them and not longer ago than 180 days, and where it keeps data as safe and is not behind in Arabic or English. The page
of costs shows such a proposal only for a model this office paid. A person accepts it where models are set up.

## What is asked of the database

| What | Queries at the most, the doors in front included |
|---|---|
| The page of costs | 100 |
| Costs told apart by one thing | 50 |
| Lines of the ledger | 55 |
| What waits | 70 |
| Budgets | 70 |
| To be let by the purse of a run, four pieces deep | 50 |
| To be asked for by the keeper, four pieces deep | 35 |

None of them grows with what was spent. `WhatTheCostsAskOfTheDatabaseTest` holds both.

## What is not measured

Storage and computing are not charged by anybody the platform hears from, so there is no figure for them and the page
says so. A subscription that is not paid by use is not divided among calls.
