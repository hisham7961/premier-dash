# The pages of trade, read state by state (second hand)

**1 January, 07:47 to 08:00 UTC, by somebody who built none of it.** Read to their end, both sources beside each other: `orders`, `order`, `customers`, `customer`, `products`, `product`, `stock`, `suppliers`, `supplier`, `purchase-orders`, `purchase-order`, `deliveries`, `delivery`, `reorder`, `budgets`, `outlook`. Not begun: `what-if`, `decisions`, `dashboards`, `definitions`, `explorer`, `statistics`, `subscriptions`.

**What was lost and stands again**, each with its test in `reasonsSaid`, `askWithoutTheList` or `budgetsPage`:

- `customer`, `supplier`: what an estimate rests on, and why a figure of the period is not known, under the head (`unsaid`, drawn by `Untold`). That nothing is late is said only where every age of what is owed was counted for this reader.
- The second figure at the head of a register (`HeadFigure`) says what it rests on. In a `Register` the sentence goes among its notes (`register.rests`), for the corner has no room; elsewhere it stands under the figure.
- `orders`, `purchase-orders`, `deliveries`: a list that fails keeps the search and the lenses. `stock`: and the two other ways to look at it. `reorder`: and the way back from one kind to all.
- `purchase-order`: the columns of what came and what was billed stand as soon as a line differs from what was ordered, whatever the word of the whole order says; a standing Odoo did not send is named.
- `product`: without a course, the units sold and what they rest on; one warehouse alone, where its count is an estimate.
- `budgets`: the company of the only plan where several are chosen; "no budget is past its plan" only where every period was judged.

**Right as they are**: `customers`, `suppliers`, `products` (their table says its own failure under its filters), `outlook` (the question stays over an answer that fails).

**Open.** `InvoicesPage` and `PaymentsPage` still put one block in the place of the whole register when the list fails (`v-if="blocked"`), as `orders` did: the same four lines mend them.

**To look at a state the world does not hold**: open the page of `dev.sh` with playwright, `bypassCSP: true`, and change the answer in `page.route`.
