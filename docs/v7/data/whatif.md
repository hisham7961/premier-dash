# What if, and what may come

Questions of the business on the what-if page of V3, forecasts on the pages of the areas, and what came of both. Nothing here changes a price, a budget or a plan: it answers, and a person may lay the answer before the board.

| What | Tables |
|---|---|
| The first word said about a week or a month, and what came | `enterprise_forecasts` |

A question as it was tried is kept in the `what_if_scenarios` of V3, which has new columns for it: the model and its version, the companies, the days, what was read, what somebody supposed, the answer with its digest, and what came of it.

## The models (`Intelligence\WhatIf\Models`, pure, listed in `ScenarioLibrary`)

| Key | Question |
|---|---|
| `marketing_budget` | What another budget brings, by channel, with an effect that was learned or is supposed |
| `commerce` | Another price, discount, fee or cost; the price from which something is left (`BreakEvenPrice`) |
| `treasury` | What is in the bank by the end when customers pay later, suppliers sooner or less comes in |
| `supply` | Ways of bringing the same goods in, by what is left in a day; the days of an empty store are among the days |
| `saas` | Subscribers, price and those who leave, month by month |
| `operations` | More cases or fewer hands: what is waiting |
| `group` | Kept scenarios of several areas together, each amount once |

Every model tells its levers with unit, least and most; every lever is told with its value now, the days it was read from and whether it was counted, estimated, supposed (and by whom) or not known. The answer has three cases, and which lever moves it most.

## The rules

- What is not known stays not known: a lever without a value and without a supposition is refused with its name (`422`, `details[].field`), never taken as nought.
- What somebody supposed is told as supposed, with the name given.
- A kept one holds what was read and what was supposed. Tried again it gives the same digits, also after the figures were corrected; the trigger of the table lets nobody write it over.
- The group counts each amount once: two areas that touch the same cost are told, and the amount is taken from one of them. The costs the books show to come again hold the bills of the services, so what the services cost is taken off them and told. Whether bills of advertising are among them no book says; the page says that.
- An outer case is asked what the middle one is asked: whoever moves a price or a reduction there says there what the demand does.
- Money of which nobody told whether it may be used is not known, and an answer that takes it as usable says so.
- What a reader has no right to is left out and said to be left out. Whoever lost the right to one part of a kept one sees its name and not its answer.
- An effect of advertising is told only after thirteen weeks, only if the spend ever changed, and only if it foretells better than "no effect" on weeks it has not seen (`Intelligence\Response`). What the other advertising of a week cost has its own part in it. One whose spend mostly moves with the others is told as not known apart, and all sales over all spend stand for it.
- All that was sold is shared out once (`MarketingGround`): what some were seen to bring, the rest over the spend of the others, and what is sold beside them (`anyway`), which takes stock too and stands in the group for its days.
- A budget is spoken of by the week, so its figures are of whole weeks, from the first day that was asked for.
- The advice goes neither far above the most nor far below the least that was ever spent in a week.
- A forecast is offered only if it was better than the simple method on weeks it had not seen; `Ahead` hands a method nothing but the days before the one it speaks of.
- The rolling outlook of budgets is asked through `TellsTheOutlookOfBudgets`; the approved budgets answer it (`WhatIsSpentBeside`), less those of advertising and services. What cannot be told apart is not known.

## What came

`premier:whatif-look` (05:50) keeps the first forecast of each figure for the next week or month, writes beside it what came once the days are over, and looks at kept scenarios whose days have passed. How often a word was right goes to `Strategy\Board\Calibrations` under `forecast:<figure>` and `whatif:<model>`, beside the kinds that stood there before. A figure that is only estimated is never taken as what came. A kept scenario is counted only if it was kept no later than its first day, by the model as it stands now, and if what somebody decides in it was done: as much spent, at that price, and each other value about where a person moved it. All others are told beside what came and count for nothing.

## Views

`marketing.ahead`, `marketing.scaling`, `commerce.ahead`, `supply.ahead`, `technology.ahead`, `excellence.ahead`, `tower.ahead`. Of money in the bank the view of the treasury speaks (`treasury.ahead`), and leads here.

## Addresses

Under `/api/v1/enterprise/views/what-if`: `GET` the questions and what was kept; `GET models/{model}`; `POST models/{model}/run`; `POST scenarios`; `GET`, `DELETE scenarios/{id}`; `GET scenarios/compare?ids[]=`; `POST scenarios/{id}/again`; `POST scenarios/{id}/board`. All need `enterprise.simulate`. On the web and the phone `/what-if?model=&companies=` opens a question and `/what-if?scenario=&companies=` a kept one.

## Whose it is

`enterprise_forecasts` belongs to one legal entity and is read through its scope; `what_if_scenarios` is opened only to who may read every company in it. 

## Which test holds it

- One company apart from the other, and who may open a kept one: `LegalEntityIsolationTest::what_belongs_to_somebody_else_changes_nothing_a_reader_is_told`, `AQuestionIsTriedAndKeptTest::it_is_there_only_for_who_reaches_every_company_in_it_and_never_in_the_older_list`, `AQuestionIsTriedAndKeptTest::a_reader_without_the_right_to_a_part_of_the_ground_reads_only_that_it_is_there`.
- A kept one never changes: `AQuestionIsTriedAndKeptTest::the_database_itself_lets_nobody_change_one_that_was_kept`.
- Nothing real is changed, and no amount is counted twice: `EveryQuestionStandsOnItsGroundTest::trying_and_keeping_writes_nowhere_else`, `EveryQuestionStandsOnItsGroundTest::two_areas_that_speak_of_the_same_money_are_counted_once_in_the_group`.
- A trial with nothing changed comes to what was, also where prices bear a tax and where some came back: `ATrialWithNothingChangedTest`.
- Each sale once, over campaigns, weeks and areas, and what counts afterwards: `EachSaleIsCountedOnceTest`; the bills of the services once: `FromAreasTest::the_bills_of_the_services_are_in_the_costs_of_the_books_and_count_once`.
- What was foretold and what came: `WhatMayComeIsToldAndLookedAtTest::the_first_word_of_a_week_stands_and_what_came_is_put_beside_it`.
