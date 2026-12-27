# What contracts promise in numbers

| What | Tables |
|---|---|
| One clause as numbers: its kind, with whom, which side owes, its body, its days, who read it and who verified it, and the place of its passage in the reading of the contract | `enterprise_terms` |
| The prices of a price list as they stood when the list was taken in, each with its currency | `enterprise_term_prices` |
| What the other side credited or paid for a term, from the paper that shows it, with whether the amount is before tax or with it; taken back and never deleted | `enterprise_term_credits` |

The contract, its versions and its words stay with the legal center. A term keeps the place and the digest of its passage and not the passage. What a term came to is worked out when it is asked for and kept nowhere.

Held by the database: a term that counts has its days, a side that owes, somebody it is with, and a second person who wrote none of it. What was verified is never written again; only its last day can come earlier. One clause of one version is one term. One credit note pays one term, also where its number was only typed (`ARebateIsAsSureAsWhatIsKnownTest`). Every row bears its company: `FromAPassageToATermTest::nobody_reads_or_moves_a_term_of_another_company`.

## States

`draft` (counts nowhere, told only to whoever keeps the terms), `dropped`, `verified`, `replaced` (speaks for its own days), `ended`. A draft that waits for the second person is a draft with an open approval, so a copy put back brings it back as a draft with its request withdrawn.

## Kinds and what each is held against

| Kind | Reckoned | Held against |
|---|---|---|
| `rebate`, `bonus` | orders or bills by month, quarter, year or term | what was credited, once the days are over |
| `least_quantity` | the same | the least, once the days are over |
| `price_list` | | the price of every line of an order on its day |
| `payment` | | the day each bill of the supplier is due |
| `delivery` | | the day goods came, or today where they did not |
| `credit` | | names what follows from a late delivery or a service that was down |
| `fee`, `commission` | | what a payment company, a store or a carrier took; the audit of selling holds against it too |
| `service_level` | | the minutes a service was down, windows of upkeep left out |
| `exclusive` | | the countries our orders went to |

## What is never done

A number that is not in the passage is named to whoever verifies. Between two versions nothing is guessed: days without a verified term have no answer. Two currencies are never added. What a contract leaves open (whole or only above, with or without tax, less what came back) is told as open. `worked_out` and `credited` are two figures everywhere. Nothing says what follows in law, and nobody is written to. No word of a contract goes to a model: `ProposesTerms` is a door without anybody behind it.

A contract the reader may not open is not there for them: not its terms, not their number, not its promise on the page of services, and not that one of its terms took the place of another.

## Who reads what

| What | Right beside that of the contract |
|---|---|
| A term, its passage and what follows from it | `legal.view_financial_exposure` |
| All of the text of a contract, sentence by sentence | what taking its file away costs; it is written down as a download |
| What a credit note of the books takes off | `finance.view_payables`; without it the result says that they are not in it |

## When a result is not sure

What went back is taken off the order or the bill it was bought with. The result says so where a credit note names none, where nobody told of purchases on all of its days, where notes stand beside what was received, and where a price, a count or an article is not known. Of days nobody told of it is not said that too little was bought.
