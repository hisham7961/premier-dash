# Money that is there, on its way, held back and owed

| What | Tables |
|---|---|
| An amount at a bank that may not be used: why, since when, until when, the paper it stands in, whether the bank leaves it out already, who recorded and who ended it and why | `enterprise_restrictions` |
| What a person says a movement was: a kind and never an entry. With a transfer between own accounts its other side | `enterprise_movement_words` |
| Which journal of the books an account is | `enterprise_account_journals` |

Held by the database: an amount is more than nought; a restriction that ended has its day, its person and its reason; one word stands for a movement and one journal for an account; only a transfer has an other side; all of it hangs on a source of the same company. What was said before is ended and never erased. A movement is known by the number the bank gives it, so that a statement read again keeps its word.

Everything else is read from what banks, payers and carriers told (`balances, movements, payouts, charges, refunds, disputes, parcels`), from ties and cases, and from the books in Odoo. There is no second ledger.

## What may be used (`Intelligence\Liquidity`)

Free is the smaller of what the bank calls available and of what is booked less everything held or restricted, by the bank or by a person. What the bank leaves out already (`is_left_out`) is taken off once. Credit is never in it. Where a bank tells only what is booked, free is estimated and says so; where nothing was told it is unknown and never nought. Each balance is of its day. What a payer holds is on its way and in no figure of a bank.

Several companies stand beside each other. A sum over them is a sum: beside it stands which of them cannot pay what it owes, and that money of one does not pay the debts of another.

A payout that is due and that a movement at the bank looks like, while nobody has said that it is the one, is neither late nor there: it is told as seen and not confirmed, stands in no age, and the forecast does not expect it a second time.

## The views (area `treasury`)

| Key | Answers |
|---|---|
| `position` | What is there at each bank, what of it may be used, why not the rest |
| `payouts` | What payers owe: due, short, late, held, failed, by age, with the case of each |
| `movements` | What came and went, what each settles, what stands out |
| `gateways` | Taken, only held on a card, failed and why, given back, the fee of a hundred |
| `cod` | Cash of carriers: to collect, collected, still with them, handed over, late |
| `refunds` | Refunds that wait, disputes by stage with the days left, lost and won back |
| `fees` | What it costs to be paid and to hold money, each cost once |
| `currencies` | What is held and owed in each currency, the rate of the bank beside that of the day |
| `working_capital` | Stock, customers, suppliers and their days, what cannot be known without books, where money rests |
| `ahead` | The forecast of cash of V3 with what it now hears of besides |

## The forecast of cash (V3)

`Intelligence\CashFlow\ToldMoneySource` tells it of payouts that are due, of cash with carriers and of subscriptions that renew (`ToldMoneySchedule`), as assumed money with its own line `told_inflow`. A sale that stands on an invoice in the books is counted by the books and left out here. What is restricted stands beside the cash and is taken off what may be used.

## What stands out (`Intelligence\MoneyAnomalies`)

Twice the same amount, day and other side; a fee that is new or higher than those before; a rate of a payer that rose; a movement nobody explained for seven days; two balances whose movements do not come to the step between them; an amount far from the usual. From twenty movements on, five fees, thirty payments. Each is a question that says what else explains it, and never "fraud". `Enterprise\Treasury\WhatStandsOut` asks it for companies; the guardian of the treasury can ask the same class.

## What a person does

`Enterprise\Treasury\SaidOfMoney` is the only writer of the three tables, behind the addresses of a company that `routes/enterprise/treasury.php` names. Reading takes `enterprise.view_treasury` and `finance.view_bank_balances`, saying takes `enterprise.reconcile` besides, the words of the bank `enterprise.view_bank_details`. Nothing is paid, moved, disputed or written in Odoo; there is no address for it. That an account agrees formally with its journal is said by the books alone: their two balances only stand beside each other.

## Held by

| What | Test |
|---|---|
| 300 taken less 6 are 294 to expect, and settled only when the bank shows them | `WhatPayersOweAndSentTest::three_hundred_taken_less_six_is_expected_as_two_hundred_and_ninety_four_until_the_bank_shows_it` |
| A sum of two companies hides no shortage | `WhatIsThereAndMayBeUsedTest::two_companies_stand_beside_each_other_and_their_sum_hides_nothing` |
| No bank, no nought | `WhatIsThereAndMayBeUsedTest::without_a_bank_there_is_no_nought_anywhere` |
| The account of another company is never seen | `WhatIsThereAndMayBeUsedTest::the_account_of_another_company_is_never_seen_and_whoever_may_not_see_balances_sees_none` |
| Nor can anything be said of it | `WhatAPersonSaysOfMoneyTest::what_belongs_to_another_company_is_not_there_whatever_is_done_to_it` |
| The same payout number in another company is another payout | `WhatPayersOweAndSentTest::the_same_number_of_a_payout_in_another_company_is_another_payout` |
| Cash of a carrier less its fee | `WhatMovedAndWhatItCostTest::cash_of_a_carrier_is_followed_from_the_door_to_the_bank_less_its_fee` |
| A fee told twice counts once | `WhatMovedAndWhatItCostTest::a_fee_told_with_the_payment_and_with_its_payout_is_counted_once` |
| An invoiced sale is in the forecast once | `WhatTheForecastIsToldTest::a_sale_that_is_invoiced_is_counted_by_the_books_and_not_again` |
| What only looks like a payout is not called late | `WhatPayersOweAndSentTest::a_payout_that_a_movement_looks_like_is_not_called_late_and_waits_for_a_person` |
