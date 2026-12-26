# How an area is made (for `marketing`, `commerce`, `treasury`, `supply`, `tech`, `ops` and whoever adds a view)

What stands: datasets and their coverage (`facts`, `runs`), who is believed and how good it is (`trust`), what belongs together (`links`, `ties`), figures and their doors (`metrics`), views and blocks on web and phone (`ground`, `phone`). An area is what it *means*, and nothing of the rest again.

1. **Take a row, read its paragraph, say in one line what question of the owner it answers.** Two rows that answer the same question are one view with two parts. An area has five to nine views, not one for each row, and one that opens first: what is going well, what is not, what to look at, in what order.
2. **Look what answers it already** (§11 of the architecture and the sheets under `docs/v5/handoff/reuse/`): ABC, demand, reorder, cash, receivables, subscriptions, segments, feasibility, contracts, deadlines, incidents. If an engine exists, it gets the new facts and no brother.
3. **Figures**: a metric over a fact source in `Intelligence\Metrics\Of<Area>`; what needs an engine, pure and in `Intelligence\<Engine>`, amounts in, `Metric` out, with a table worked out by hand beside its test. No figure in a view, a client or a sentence.
4. **The view** `Enterprise\<Area>\Views\…`: definition (permission, filters, datasets, kinds of business it fits), blocks, what opens from a row. Each says from which sources, since when, what is missing and what it would take to know it. Without a source it says how to connect one, and does not draw an empty chart.
5. **What is found**: a question for the guardian of the area (`strategy.guard.questions`, detector over the facts), handed to `guard` with its evidence, its least sample, what else could explain it, and what would close it. A finding is not a cause: two things that moved together are told as that.
6. **What to do**: a recommendation names what it rests on, what it costs, what could go wrong, how sure it is and who carries it out *outside*. No act here changes anything at a provider. What was done is recorded by a person and measured by `assure`.
7. **Words**: `lang/{en,ar}/enterprise_<piece>.php`, short, in the words an owner uses. No term of a platform without its explanation.
8. **Tests**: the numbers of the master for your area; two companies with the same keys; a reader without the permission of a block; a source that is stale, partial, of another currency, without a day; noughts below the line; the edge of a month in Kuwait; a month with 300,000 rows under the budget of a view (2 s, kept 700 ms).

A page of its own only where somebody *acts* (records an experiment, a cause, an exercise). Everything else is a view, and so it is on the phone by itself.
