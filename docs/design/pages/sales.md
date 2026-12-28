# Sales

What was sold and to whom, and what of it needs somebody. Three pages; the general rules of a register and a record are in `registers.md`.

| Page | What it answers now | What leads | What moved, and where to |
|---|---|---|---|
| `/sales` | What was sold in these days, how it moved, who bought most of it, and what of it waits | The value of the orders on the columns of its days, with the tax basis beside the period and the change under it | The tiles of figures became the facts beside the one that leads. What waits (orders to invoice, goods that are late, open quotations) stands beside it on the signal, each with the way to its own list. What each day of the week carries stands under it, where the lead leaves room. The ranking and the calendar of days follow side by side; a long period gives the calendar the whole width |
| `/orders` | Which orders wait to be invoiced | The count of the orders, and on the signal those to invoice | The order of the rows is chosen in the bar over the list, by day, number, customer, value, state or time of the copy |
| `/orders/:id` | What this order is worth, and how far it is on its way to the money | The value beside the number, then the way from the quotation to the payment | The lines of the order come before who wrote it and when. The facts of the record stand in the margin, one under the other |

## What holds for the next page

- A register of papers is a list with a reading beside it, and its order is chosen in `SortField`. A register of parties or things stays a table, because it is compared down a column.
- An exception of another register is counted by `useCounted` with the filter that register already takes. Where the reader may not open that register nothing is asked and nothing is said.
