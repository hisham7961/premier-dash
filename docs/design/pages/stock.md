# Stock and products

What runs out, what lies too long, what one product earns. General rules: `registers.md`.

| Page | What it answers now | What leads | What moved, and where to |
|---|---|---|---|
| `/inventory` | What the stock is worth, and what of it needs somebody | The value of the stock, with how many pieces and products it is | What waits stands beside it: batches past their day, products at their minimum, products without one. The days a batch has left are drawn in days from today. The low ones are drawn against their minimum where there are any. The products without a minimum are one act beside the lead and one line at the end, and their names open from it |
| `/stock` | Where a product is, and which batch is past its day | The count of the rows, and on the signal the batches past their day | Pressing the signal leads to the batches themselves. A product is four columns under one head: its name, its shelf as a bar with what orders hold cut out of the end, what it is worth, and how much there is of it. How many have no value in Odoo is said once under the count. The places of a product are opened under its row |
| `/products` | Which products are sold, and what each earned | The count, with the table under it | It stays a table: prices and costs are compared down a column. A brand or a unit that every product of the page shares is said once under the count and leaves the table |
| `/products/:id` | What this product sold, whether there is any left, what it earns and who buys it | The revenue on the columns of its days | What is available, by warehouse, stands beside it, and takes the signal where the product was ordered in these days and nothing is on hand. What it earns follows in the same column, so that the product is judged without scrolling. Who buys it and the catalogue stand under them; the catalogue was the first card and is the last |

## What holds for the next page

- A quantity that nobody measured is said in a word and never drawn as nought.
- Days from today are drawn in days: what is past its day lies on the other side of the line.
