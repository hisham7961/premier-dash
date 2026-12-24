# How opportunities and feasibility papers are worked out

What is written here follows the code in `app/Domain/Strategy/Chances`. An opportunity is a priority with a reason.
It is never a promise, and no figure here is a probability.

## Where opportunities come from

Once a day, from six in the morning by the clock of the company, and whenever somebody asks for it.

| Finder | Asks | Looks at |
|---|---|---|
| `InOurFigures` | growing products, categories and countries; products bought together; renewals ahead; customers who stopped or buy less; stock that does not move; a single supplier; prices of suppliers that rise or creep; late supply; rising direct costs | the detectors of the product, over the days each of them asks for |
| `WhereWePlanToBe` | markets the profile plans and is not yet in | the profile of the company |
| `AmongTheParties` | parties that could supply, distribute or be partners | the book of parties |
| `WhatThePartsFound` | what the other parts of the center found since the last answered look | what each part says for a brief |

Each question ends in one of these: found, nothing, does not apply, held (the books of its days were not read, or
not far enough back), unavailable (too little to work with), failed. Only the first two are answers. A question
that was not answered is asked again over the days since the last answer, so nothing is skipped. A part of the center that
could not speak of a day is asked for that day again, as far back as 30 days.

An opportunity is one row for one idea about one subject. What is seen again changes only the day it was last
seen. A sign is written down when it is new to its opportunity.

A product, a category or a country counts as growing only when it would have grown as much without its largest order.

**Material.** A sign is material when it is the first of its question, when its size is at least 1.5 times the
largest seen so far, or when it is stronger than every earlier one. Only a material sign reopens an opportunity
that was turned down, put off, given up or finished. It begins another round, and the step names the sign.
What was seen of an opportunity counts as seen of the one it was joined to.

What the profile leaves out (a market, a party, an activity) is not brought up, neither by a finder nor by a person, and one that is settled
is not opened again. A new sign of it is kept.

## The score

Between 0 and 100: the sum of value times weight over the parts that are known, divided by the weight of those
parts. Coverage is the weight that is known as a share of all of it. Below a coverage of 50% there is no number,
and the parts that are missing are named. The usual weights can be changed by a company with an approval, and
the earlier version stays beside every score that was worked out with it. A part that rests on something a
reader may not see counts as not known for that reader, so two readers can see two scores.

| Part | Weight | How it is worked out |
|---|---|---|
| Demand | 15 | What somebody said (none 0, low 33, medium 67, high 100), otherwise the strongest sign of buyers (faint 33, fair 67, strong 100) |
| Fit | 15 | 50 for the first reason in the profile or the assets, 25 for each further one, up to 100 |
| Return | 15 | The expected return in the newest paper, in per cent, held between 0 and 100. Without a paper: the least it may bring less the most it may cost, divided by the most it may cost |
| Ability | 10 | None 0, partly 50, enough 100 |
| Means | 10 | What is needed against the budget in the profile: above it 0, more than half of it 50, otherwise 100 |
| Law | 10 | Clear 100, partly known 50, blocked 0. A law nobody looked into is not known |
| Competition | 5 | 100 less the strength somebody gave it |
| Timing | 5 | Open now 100, opens within 90 days 50, later 25, over 0 |
| Risk | 5 | 100 less 33 for each step of the gravest risk; an answer to a risk makes it one step less grave |
| Evidence | 10 | 25, and 25 for each kind of sign, 10 more where it was reviewed, 25 less where something under it is out of date or corrected |

Two currencies are never set against each other, and neither are a worth and a cost told over different numbers of months; the part is then not
known. A cost that is above the budget already stays above it. A customer who stopped, or buys less, shows no demand.

Blockers stand beside the score and are not weighed into it: left out by the profile, blocked by the law, above
the budget, no ability at all, the window is over, evidence that was corrected.

## Stages

Discover, qualify, research, evaluate, simulate, plan, awaiting approval, approved, in progress, completed,
outcome review, learned. Each goes on to the next. Going back, turning down, putting off and giving up take a reason.

| Before | What has to stand |
|---|---|
| Qualify | somebody holds it; something shows it |
| Research | why it fits; a day to look at it again; the profile does not leave it out |
| Evaluate | demand and competition, each as known or as not known with the reason |
| Simulate | ability and effort, worth and cost, risks; the law was looked into |
| Plan | alternatives; a paper with figures |
| Awaiting approval | the newest paper lacks nothing, names a budget, and its evidence holds |
| In progress | the yes was given to the paper that is still the newest one, and its last day is not over; the law does not block it and reads as in the paper; no evidence was corrected; the profile does not leave it out. Where beginning takes a yes of its own, all of it is asked again when that yes is given |
| Completed | what shows that it was done |
| Outcome review | every measure was read, or is said not to be known |
| Learned | an outcome with its lesson |

Money or an outside act during preparation takes a yes of its own and moves no stage. A yes is refused when the
law blocks it or reads otherwise than in the paper, when evidence was corrected, when the profile leaves it out,
when a newer version was written, and when its last day is over. Nothing is done outside by the center: it opens
tasks here, and a person marks what was done and shows it.

## A feasibility paper

Its figures come from the project engine: income and margin, cash by month, the lowest cash, break-even,
payback, return, value today and the yearly return, each for the expected, the better and the worse case. What is
needed is the lowest cash of whichever case goes lowest, with its sign turned, and is not known where one of them is not.

**Gaps.** A paper with a gap is a draft and recommends nothing. Gaps are: nothing chosen, no figures, an amount
nobody filled in, a way whose cash is not known (the lines are named), ways that differ in currency, first month, length or discount rate, a worse
case that is no worse than the plan or a better one that is no better, no worse case, nothing but assumptions, no evidence, capacity not known, tax not settled, no
conditions, a condition without a figure, no risks, no word on when to stop, no steps, no measures, nobody who answers for it,
no budget, a budget below what is needed or in another currency, no last day, a law that was not looked into.

**Outcome.** Without a gap, a paper says go when every condition is met, the law does not block it, the profile does
not leave it out and there is enough capacity. Otherwise it says no and names each reason. A way that was not chosen and brings more
(value today, otherwise cash at the end) is named beside the outcome and does not change it.

A condition on the months until the money is back is met where no money was ever out. A yearly return counts as no figure where the money
changes direction more than once or comes in before it goes out: several rates can then be right, or it is what the money costs.

Whoever may not read the law is told of a paper what follows without it. Where nothing else speaks against it they
see no outcome, whether the law allows it, forbids it or was never read, so that the paper says nothing of it. What does speak against
it without the law is told in all three cases. A paper
written by somebody who may not read the law is a draft that says so. The part of the score on the law is read with
nobody in between, and stays as it was when somebody without that right changes an opportunity.

A paper whose last day is over, by the clock of the company, is out of date: it comes to nothing any more, no yes is
asked for on it, work does not begin on it, and after a yes no sum or outside act is asked for on it. A yes is asked
for only while the law does not forbid it and reads as it did in the paper.

Writing again makes a new version. The digest covers its number, language, content, figures, gaps, outcome, law
and the version of the engine, and is what a yes is given to.

## What came of it

Each measure has days with a lowest, an expected and a highest value. A figure of the books is read only when
the last of its days is over and the books were read after it; until then the reading says that it is not known
and why, and it is asked again. A figure that is counted by hand is written by a person who says how.

A reading is as agreed between the lowest and the highest value. Beyond them it is better or worse, by whether more or less is better.
The variance is what came in less what was expected, also in per cent of what was expected.
