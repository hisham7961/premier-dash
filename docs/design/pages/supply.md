# Supply

What is late and at whom, what we owe a supplier, what came in. General rules: `registers.md`.

| Page | What it answers now | What leads | What moved, and where to |
|---|---|---|---|
| `/purchase-orders` | Which orders arrived only in part | The count, and on the signal those part arrived | The order of the rows is chosen in the bar, by day, the day they are expected, supplier or value |
| `/purchase-orders/:id` | What was ordered, what of it came, and when the rest is due | The value beside the number, then the way from the order to the bill | The lines come first with what arrived of each. The facts of the record stand in the margin |
| `/suppliers` | Whom we buy from, and what of it is late | The count, and on the signal how many incoming movements are late | The signal leads to the late movements. The table stays, because suppliers are compared down a column |
| `/suppliers/:id` | What we owe them and how old it is, and what was ordered and has not come | The open payable on the columns of its five ages | What waits stands beside it: orders waiting to arrive with how many they are, the oldest late amount, what arrived and was not billed. From order to payment is one drawing. The papers follow with who they are in the margin |
| `/deliveries` | What is late and at whom | The count, and on the signal the late ones | The order of the rows is chosen in the bar |
| `/deliveries/:id` | Whether it came in time, and with what in it | The state and how late it is, then what is in it | How late it is is said once. The source is named only where it is another paper than the order |

Somebody to whom payables are closed is led by what was ordered from the supplier since the first order, and nothing is said of bills.
