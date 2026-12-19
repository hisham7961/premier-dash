# ABC Analysis

**V3 §32.** Ranked cumulative contribution: which few entities account for most of a figure, and
which many account for little between them.

`app/Domain/Intelligence/Abc/` — `AbcEngine`, `AbcThresholds`, `AbcClass`, `AbcEntry`,
`AbcRanking`, `AbcMovement`. Served at `GET|POST /api/v1/analytics/abc` with `GET /api/v1/analytics/abc/options`
beside it. Thirty-three tests across `tests/Feature/Intelligence/AbcAnalysisTest.php` and `AbcComparisonTest.php`.

## 1. The one rule the engine is built around

**It never invents a total.** It asks `QueryEngine` the same question ungrouped and refuses to
classify anything the engine was unwilling to total.

That is not deference for its own sake. Every honesty rule this platform has about adding figures
up lives in that total: quantities in units that do not convert come back unavailable there, and so
do amounts with no exchange rate on the transaction's own date and stock Odoo never valued. An ABC
module that summed the rows for itself would turn 500 kilograms of one product and 300 bottles of
another into 800 of nothing — and the Pareto curve drawn over that figure would look exactly as
convincing as a right one. The shares would still run to a hundred, the classes would still fill,
and nothing a reader could see would be wrong.

So `a_figure_the_engine_will_not_total_is_not_classified_either` is the test that matters most here,
and the reason the refusal carries is the figure's own reason rather than one this module wrote.

The same rule is why the figure a product is classified on is the figure the dashboard shows for it.
There is no second definition of revenue in this module, and no second company scope either: the
ranking is the engine's answer, re-read.

## 2. Which figures can be classified, and why the rest cannot

A cumulative share is a share of a total, so the parts have to add to the whole. That question is
already answered, once, by `Aggregation` — and reading it from there rather than listing eligible
metrics is what keeps `options` from offering a figure the ranking refuses.

| Class | ABC | Why |
|---|---|---|
| `additive` | yes | Revenue, quantity, profit, expenditure. The parts add to the whole in every direction. |
| `semi_additive` | yes | Inventory value, stock on hand, outstanding balance. |
| `non_additive` | no | A distinct count. One customer buying two products is one customer in the total and two in the rows, so the parts sum past the whole and every share would be understated by an overlap nothing on the screen could show. |
| `ratio` | no | A percentage has no parts. Two entities at 30% do not make 60% of anything. |

Semi-additive is accepted deliberately, and it is the reason this is not simply
`Aggregation::totalsBySum()`. Inventory value may not be added across *dates* — yesterday's balance
and today's are the same stock counted twice — but it adds perfectly well across products, which is
the only direction an ABC ranking adds in. §32 names inventory value as a classification metric in
its own right, and refusing it would have been a tidy rule answering a different question. The thing
that would make it wrong is a time grain, which is refused separately:

- **A time grain is refused** with its reason rather than ignored. "Which months account for most of
  the year" is a perfectly good question and the ordinary query answers it; a client that sent
  `grain=month` and got a ranking of products back would have no way to tell.
- **Two figures are refused** as two rankings. An entity that is class A by revenue may be class C by
  gross profit, and the useful thing is to see both letters rather than a blend of them.
- **The tax breakdown is refused** for the same reason: it shows a figure net, gross and as tax at
  once, which is three rankings of the same entities.

The count is taken off `resolvedMetrics()` and not `computedMetrics()`. A ratio is recomputed from
its components, so the computed list reports three ids for one requested ratio — and a count taken
off it refuses every ratio for being three figures, which is true of the arithmetic and useless to
the person who asked. The reason a ratio cannot be classified is that a percentage has no parts, and
that is what the message now says.

## 3. Boundary handling

§32 asks for this to be explained, and it is one sentence: **the entity that carries the cumulative
across a boundary is on the near side of it.**

The comparison is against the cumulative *before* the entity is added, never after. A reader asked
for the first 80% of contribution, and class A does not reach 80% unless the entity that takes it
there is inside it. On the catalogue the tests use:

| Product | Revenue | Share | Cumulative before | Class |
|---------|--------:|------:|------------------:|-------|
| Alpha   |     600 |   60% |                0% | A |
| Bravo   |     250 |   25% |               60% | A |
| Charlie |     100 |   10% |               85% | B |
| Delta   |      40 |    4% |               95% | C |
| Echo    |      10 |    1% |               99% | C |

Bravo is the case the rule exists for: it carries the cumulative from 60% straight past 80 to 85.
Excluding it would leave class A standing at 60% against a threshold of 80 — on a catalogue of five,
a long way short of the share the reader asked for, and on a catalogue of two it would leave class A
empty. So class A here is 85% and the payload says so, beside the 80 that was configured.

Thresholds are stored as the cumulative ceilings A and B rather than as three widths, because a
ceiling is what the walk compares against. C needs no threshold of its own: it is everything the
first two did not reach, and it is reported rather than configured.

## 4. Ties

A tie is the case §32 asks about that has no neutral answer. Five customers at exactly 20% each,
against a threshold of 80, land four in A and the fifth in B purely because the walk reached it last
— and which one that is comes down to the alphabet. Two identical customers in different classes is
indefensible to the person reading it, and it would flip the day one of them is renamed.

So **a run of equal contributions is never split: every member takes the class its first member
reached.** Class A then came to 100% where 80 was asked for, which is why the realised share of each
class is reported beside the configured threshold rather than only the threshold.

Each entry carries `tied` so a reader checking why three identical products share a class can see
that they were tied rather than ordered. The head of a run is marked as well as the rest of it: the
walk only sees a tie on reaching the second member, by which time the first is already recorded, and
without `markTieHeads` a run of three reports one untied entity and two tied ones.

The sort breaks a tie on the entity's label so the same data gives the same order twice. That order
decides nothing, which is the point of the rule above.

## 5. The three answers that are not a letter

§32 asks that ties, zero values, negative contributions and missing costs be handled correctly
rather than forced. Three of those are different facts about an entity that a letter cannot carry, so
each is a class of its own with its own sentence in both languages.

**No contribution.** Measured, and contributed exactly nothing. Nought contributes no part of a
cumulative share, so there is no place on the curve for it — and reporting it as the last of class C
would say something about it the ranking did not measure. In a revenue ranking it did not sell; in an
inventory ranking it holds no stock.

**Negative contribution.** Measured, and took value out: a customer whose credit notes outran their
invoices, a product sold below cost in a gross-profit ranking. Filing it as C says "barely matters"
about the one row on the screen most worth looking at, and it is the opposite of a small positive
rather than a smaller one.

It is also what would break the arithmetic. With a negative in the denominator the cumulative share
runs past 100 and comes back down, and "the first 80% of contribution" stops meaning anything. So
**every share is a share of the positive contribution**, and the positive, negative and net totals
are reported together — an owner reading "class A is 80% of 1,000" beside a book that says 950 is
owed the difference in the same breath, not on another screen.

**Not measured.** §58 forbids reading a gap as a zero, and this is where it would most plausibly
creep in: a product Odoo never priced has no recorded cost, so its gross profit is unknown, and an
unknown ranked last reads as a product that earns nothing. The row carries the engine's own reason —
`no_cost_basis` for that case — rather than a letter.

A subtotal built from estimated figures is itself estimated. A ranking by gross profit where some
lines carry no cost is computed over the lines that do, and reporting the positive total as clean
would launder that caveat out of exactly the figure every share is divided by.

**A class subtotal is shaped and badged from its own rows**, and the caveat travels no further than
the class that holds the estimated row. One sample taken over the whole entry list stood in for
both the shape and the state of every class, so it was wrong in both directions at once: a class C
holding the only estimated row was published clean, and where the first ranked row was the
estimated one every class came back estimated — class B and class C among them, each carrying a
basis sentence describing a row that is not in it. For a platform whose contract is that an
estimate is never shown without saying so, a false caveat is as damaging as a missing one.

## 6. Classification before paging

The classes are taken over the whole filtered set and the page is taken afterwards — the same order
`ComparisonEngine` takes it in, and for a related reason. Classify a page and the first page of any
catalogue is class A, whatever the catalogue says. `the_classes_are_taken_over_the_whole_set_and_
not_over_the_page` asks for two rows of five and asserts that all three classes are still counted.

The ceiling is the engine's own `MAX_GROUPS`, so nothing is silently truncated that the engine would
not already have refused.

## 7. What the eleven mutations showed

Each of these was applied, the suite run, and the mutation reverted. Ten were caught at once; M9 needed a test first.

| | Mutation | Caught by |
|---|---|---|
| M1 | The class taken from the cumulative *after* the entity rather than before | 4 tests, boundary and shares |
| M2 | Ties split — the class recomputed per entity | `a_run_of_equal_contributions_is_never_split` |
| M3 | The net total as the denominator instead of the positive sum | `an_entity_that_took_value_out_is_not_filed_in_the_tail` |
| M4 | Classify the page instead of the whole set | `the_classes_are_taken_over_the_whole_set...` |
| M5 | No aggregation check — distinct counts and ratios accepted | the distinct-count and ratio refusals |
| M6 | An unmeasured figure filed as a zero | `a_figure_that_could_not_be_measured_is_not_a_figure_of_nothing` |
| M7 | Classify without asking the engine for a total | `a_figure_the_engine_will_not_total_is_not_classified_either` |
| M8 | The comparison range not applied to the earlier period | 6 tests |
| M9 | Entities present only in the earlier period dropped | **survived**, then caught — see below |
| M10 | `improved` and `declined` swapped | the declined and improved rows |
| M11 | A snapshot compared against itself | `a_balance_has_no_second_period...` |

M9 survived its first run, and the reason was a weak fixture rather than a safe mutation. The
product that "sold nothing this period" had a line recording that nothing, so the engine returned a
row for it and it came through the current period's own list; the walk over what remains of the
earlier period — the one that keeps an entity with no row at all this period — was never exercised.
A product with no line in the second month at all now pins it. Dropping that walk is exactly what a
join of the two answers would do, and it loses the row most worth reading: a product that sold last
quarter and has not been sold since announces itself nowhere else on this screen.

## 8. Comparison between periods

§32 asks for it, and the reason it is the most useful thing on this screen is one row: a product
that was class A and is now class C. The contribution figures beside it can both look unremarkable —
a fall from 30% of a catalogue to 3% of a smaller one is two ordinary-looking numbers — and the
letters are what make it obvious.

**Each period is classified against its own contribution.** A class says where an entity stood among
its contemporaries, so a catalogue that halved has the same class A as one that doubled. Measuring
this period's entities against the earlier period's total would report every one of them as having
declined in a quiet month and as having improved in a busy one, which is a statement about the month
and not about them — a screen full of red in a month where nothing changed about the standing of
anything.

That is also what makes the most instructive row in the tests possible. Charlie sells exactly 100 in
both months and moves from B to A: nothing about Charlie changed, the catalogue around it did, and
that is precisely what a class is a statement about.

The letter is not the whole answer, which is why both shares travel beside it. Bravo goes from a
quarter of May to three quarters of June without changing class, both months putting it in the first
80%. The letter is right and says nothing; the share carries that story.

| Movement | Meaning |
|---|---|
| `improved` | Into a better letter — C to B, B to A. |
| `declined` | Into a worse one. |
| `unchanged` | The same letter in both periods. |
| `entered` | Classified now and not in a letter before — new, or back after a quiet period. |
| `left` | Classified before and not in a letter now. |
| `null` | Neither period put the entity in a letter. |

The null is deliberate. An entity dormant in one period and negative in the next has genuinely moved,
and not between classes a threshold put it in; calling that a decline would invite a reader to look
for a fall in contribution the letters never measured. Both classes are reported as they are, and
the letters answer what the letters can answer.

**A balance is refused a comparison**, the same refusal `ComparisonEngine` makes and for the same
reason — a snapshot source takes no date filter, so the second period reads today's rows again. It
matters more in a ranking than in a figure: every entity would report `unchanged`, which is exactly
what a reader checking for movement is looking to be told.

## 9. What is not built

- **The Pareto chart.** The payload a Pareto chart needs is what the engine returns — ranked entity,
  share, cumulative share, class, and each class's realised share — so the server side is done and
  the chart itself is client work, M8's, under `docs/v3/` design standards.
- **XYZ demand variability.** §32 offers it as optional "where historical data supports it", and the
  support it needs is the demand series §33 builds. It belongs after that, not before, and §32's own
  prohibition — never classify missing historical data as stable or low demand — is a statement
  about that series rather than about this ranking.
- **Smart Reorder integration.** §32 asks that ABC results feed §34. The class is computed on demand
  rather than stored, so §34 will read this engine rather than a column; nothing here presumes
  otherwise.
