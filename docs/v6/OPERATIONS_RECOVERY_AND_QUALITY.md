# Operations, recovery and quality

How the work of an office comes by the clock, how it is woken, what happens when something goes wrong, and where it is
seen. The part on quality is written by the piece that keeps the reviews.

## What runs when

| Command | When | What it does here | If it did not run |
|---|---|---|---|
| `premier:workforce-turns` | every minute | Gives what a schedule asks for and what was heard and has settled, queues what is due once more, takes up runs whose worker is gone | The next look does all of it. A time that went by is made up while it still makes sense, else written down as missed with its cause and told once |
| `premier:workforce-orders` | every five minutes | Lets go on what waits for nothing any more, tells of what is late, looks for what employees are set to hear of, and raises alarms | The next look finds the same: a look goes back 26 hours and writes nothing twice |
| `premier:workforce-governance` | every minute | Confirms that what was stopped has come to rest, and tells of decisions that wait | A stop holds from the moment it is placed. Only its confirmation comes later |
| `premier:workforce-desks` | every minute | Brings the house in line with who works there | Nothing of the work waits for it |
| `premier:workforce-staff` | every hour | Suspends whose last day is over | Their work is refused at its next step in any case |
| `premier:workforce-skills` | once a day | Forgets old uses of skills, and what was heard long ago | They are forgotten a day later |

Every look says that it was made (`HealthOfRunning::looked`). The health of an office and of the platform show the last
time of the first two, and call a look late after 5 and 20 minutes. All of them run on one server and never twice at once.
A run itself begins the moment its work is queued, not at a look.

An office that goes on after a pause, or a hold that is lifted, sends `TakeUpAgain` at once. Were that lost, the look of
five minutes does the same.

## Schedules

- A schedule is a rhythm, an hour and a day on the clock of the company; in a group on that of the company named first.
  Eight o'clock stays eight o'clock when the clocks change (`Cadence`).
- Those named by the approved terms of an employee begin and end with that version (`ScheduleBook::follow`). Their hour may be
  moved by hand and stays moved while the version says the same. Others are set by a person, for themselves.
- `GET schedules/when` says the next three times a rhythm would have, by the clock, weekend and quiet hours of the office,
  before anything is kept. Beside each time ahead stands `there`, the hour as the clock of the place shows it, for a client that knows no zones.
- What an employee proposes with `schedule_work` waits for a person. `DayThatFits` proposes a day, a week, a month and a
  quarter from who works in the office, and writes nothing.
- At each time everything is asked again: the office, the person it is done for, the employee, its level and terms, its
  skills and whatever holds. Being due gives no right.
- A schedule and an event may begin a project instead of a piece of work, where the Chief of Staff is named for it. It is
  planned as if somebody had asked. It begins by itself only where every step is routine and waits for a yes otherwise.
  One hour or one change gives one project, which says what it came from (`BeginsAProject`).
- `work_turns` holds each time once, so two looks at once or one that was cut off give one piece of work. While the last one
  is not finished no second is begun.
- Five things can come of a time: begun, made up later, the one before was still open, missed, not permitted. The end of
  a day is told instead. A person who has lost the right stops the schedule; an employee who left ends it.

## Events

`TriggerCatalogue` is the closed list, with the version, the facts and the kinds of work each is a reason for. Facts are
codes and numbers and never words of a record. The older centers tell of law, public sources, facts and evidence; books
that were read, alerts, approvals, milestones and due days are looked for, and only where somebody is set to hear of them.

What an office hears is kept once by its key. What is alike is joined for ten minutes and becomes one piece of work for
each kind of work, with whoever has the least to do; the others read the same result. What comes while that work has not
begun joins it. What is critical waits for neither the ten minutes nor the quiet hours, and for nothing else is a rule
loosened: levels, holds and budgets are the same.

Of a critical alert the Chief of Staff makes a plan. While it rests or no room is left among the open projects, the plan
is waited for as long as the alert is news (two days), also where another employee has begun with a single piece of work.
A person is told that it waits, and told where no plan comes. A new alert joins a plan that has not begun only while that
plan is as fresh and whoever asked for it may still give work; the person is then told of the plan again.

## One admission

Whatever begins a run goes through `RunTurns::claim()`: the board, a condition that is met, a yes, a second try, a
schedule, an event. The order is: what was told to stop; the office with the fewest runs; critical work, though of one
office never twice in a row while others wait; whoever waited longest; what is due within a day; priority; day; age.
The places of the platform, of an office and of an employee hold, and the purse keeps the part of the budget that is for
critical work. While the queues of the pages, the notices and the reading of the books are long, one place is left to the
employees (`RoomOnTheMachine`).

## When something goes wrong

`WhatIsDone::TABLE` is this table in code, and each line has a test in `WhatIsDoneTest` against the runner as it is joined.

| What | What is done | Who has the next word |
|---|---|---|
| A model does not answer | Only a model approved for this work is asked in its place. Else the result comes from the records and says that no words were written | Nobody |
| Data missing or old | How far the books are read stands with the result; what cannot be known is asked, never made up | Whoever answers for the work |
| Work fails | Tried again after a pause that grows, so often as set, and not before what did not answer has had its rest | Whoever answers for the work: again, to another, or closed |
| Results disagree | Both stand beside each other | The reviewer |
| Late, or held up by another | Told on the day, and a day later to the manager. Who else could do it is named; what was done goes with it | The manager |
| The budget is used up | Nothing that costs begins; what costs nothing goes on | Whoever sets budgets |
| Results are sent back again and again | A pause and a new test are proposed. No level is changed by itself | Whoever may stop the office |
| A worker or the server stopped | The next worker goes on behind the last finished step, after asking again for rights, budget, holds and approvals | Nobody |

Alarms (`Alarm`) come from the records of a day: failures, loops, cost, refused scope, work nobody takes up, a model that is
left in peace, results that come back. They go to whoever may stop the office, once a day for each cause, and change
nothing.

## Whether a result is right

A result passes three gates, and each may stop it.

| Gate | What happens there |
|---|---|
| Before the work | What the work rests on is there, new enough and open to whoever it is done for (`Gates`, `Beforehand`) |
| Before it counts | Every check of `CheckBook` for its kind of work. No check asks a model. A figure is right only if its engine says the same amount, currency and day |
| Afterwards | Some of the finished work is drawn and looked at again, and two results that contradict are laid side by side (`Auditing`, `Contradictions`) |

- The risk of the work and the rules of the office say who looks: nobody, an AI colleague or a person. An office may ask
  for more than the platform and never for less (`QualityRules`).
- Nobody looks at what they made, asked for, lead or work under. The database refuses it as well. An AI that looked is
  called that, and it gives no word a person was asked for.
- What is sent back goes back once and then to a person. Checks that guard a company, a right, the law or a figure are
  never put aside, by nobody.
- What an audit finds later is work on the one board, not a note beside it.
- Performance is counted from the reviews, the checks and the work, with its sample. Too little gives no share. What
  comes to each measure and by which method stands in `MeasureCatalogue`.
- Work goes to a model that was good enough on cases with a known answer. That two models agree proves nothing, and the
  law and money never go to one that answered worse (`ModelFit`).

An advice on the staff (`Advice`) says what speaks for training, a narrower task, joining two employees, moving work,
sharing, a pause or retiring. It changes nothing. It opens the form it means with what it says filled in and its reasons
beside it, under the rights of that form. Once the form was sent, the server looks in its own records for what was
done and keeps it with the advice, so each leads to the other (`AdviceTaken`).

## Where it is seen

Every number of the tower is the length of the list behind it, by the same query (`Tower::counts`). What nobody counts
yet is named with its reason. The end of a day is counted from the records and written without a model. The health of the
platform holds numbers alone.

| Page | What it answers |
|---|---|
| `/workforce/tower` | Whether anything is wrong, what waits for its reader, what was finished today; beneath it what is so now, what comes next and what the page rests on |
| `/workforce/tower?view=all` | The same of every office its reader may open, beside each other, twelve to a page: what is wrong and what waits first, then what is so now and what today cost. For whoever has more than one |
| `/workforce/tower/{count}` | The list behind one number, how it is worked out and as of when |
| `/workforce/day?on=` | One day in a sentence, then what was finished, failed, is open and comes the day after. A month back |
| `/workforce/schedules` | Each schedule as a sentence with its next time and what came of the last; the days ahead; events and what came of each |
| `/workforce/schedules/{schedule}` | One schedule, whose rights it uses and each of its last times, with the reason where one was missed or refused |
| `/workforce/quality` | How the results stand, what waits for a look, the rules and their reasons |
| `/workforce/performance`, `/workforce/performance/advice` | How the work turns out, with the sample; what speaks for a change of the staff and what was carried out |
| `/workforce/health` | Whether the running is well, first in a sentence. For `workforce.administer` also over the whole installation, without the name of any company |

The offices beside each other (`OfficesBesideEachOther`, `GET workforce/mine/tower`) are counted one by one, each inside
its own office and by `Tower::counts` for the keys the view shows, so a number there is the number of that tower. There is no
sum over offices: each ends its day by its own clock, and a combined report takes a right of its own. An office that is off or
could not be counted has a reason in the place of numbers, costs that are not open to the reader are said to be withheld, and
an office that is closed to the reader is not told of.

A number of nought that is good news is left out and the block says so in words. Numbers are read again each minute while
the page is looked at.

A phone without a connection shows the last answer it had of the tower, a list behind a number, the day, the schedules
and the health, with the time it came and how long ago that is by the clock of the phone (`LastAnswers`,
`mobile/lib/data/workforce/last_answers.dart`). It is kept in memory only, forgotten when somebody else signs in or the
server refuses it, and no act is offered on it. The web keeps no answer: it says that it could not read.
