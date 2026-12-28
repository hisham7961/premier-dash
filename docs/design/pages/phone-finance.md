# The phone's registers and records

What each screen of these centres now answers in its first view, and where what it used to
say has gone. The parts named in capitals are the kit's; `docs/design/PHONE.md` says what
each is and `lib/ui/kit/` holds them.

## The shape every register now has

A register opens with **one line**, `RegisterLine`, and then its rows. The line carries, in
this order and only where there is something to carry:

1. whatever has to be known before the rows are read, folded into a `StateLine` the reader
   presses to open — the server's own sentence about what is counted, what the figures are,
   what is withheld, and the notice that the answer was not refreshed;
2. the picks that narrow it, on a `ScopeLine` that scrolls: a view pick, a search
   (`FindPick`), the toggles, the warehouse, the sort;
3. **what is shown of how many**: `15 of 545 orders`, said in the reader's language with
   the register's own noun, and falling back to the plain count once everything is shown.

The line stands in **every** state of the register, loading and empty included, because the
reader who narrowed a register down to nothing is the reader who most needs the press that
widens it again.

Under the rows, `MoreRows` draws the next page in the shape of what is coming — two blank
rows, not a spinner — and on a failure says what happened with a `Try again` beneath it.
Past about twelve hundred points of scrolling a `ToTop` rises in the corner; the last sliver
reserves room for it so it never covers the retry.

A row is an `EntryRow`: the name in the reader's weight, the facts on a quiet line under it,
the figure at the end, and **a state only where the state is news**. The usual state — an
order confirmed, a delivery done, a payment posted, a product in the catalogue — is said in
plain words or not at all. This is the rule `SYSTEM.md` states and it is why a register no
longer reads as a wall of green.

## The registers

| Screen | What it answers first | What moved |
| --- | --- | --- |
| Orders | Whose order, when, how much | The order number left the lead for the quiet line; the customer took its place. The green `sale` chip is gone; cancelled and draft keep a mark. |
| Invoices | Who owes, how much, how late | The overdue clock became a named pick. A credit note, an overdue day count and an unsettled payment state are one mark, in that order of precedence; a paid invoice wears nothing. The residual stands quietly under the total. |
| Products | What it is, what it costs | The standing search box became a `FindPick`, so the register opens on products instead of on an empty field. |
| Customers | Who, where, what they are worth | Two rails of chips and a search box became three picks. Each view's explanation now stands beside the choice it explains, inside the sheet, instead of as a grey paragraph over the rows. The open balance stands under the revenue where the reader may see it. |
| Suppliers | Who, what is committed, what is owed | Two explanatory paragraphs became cautions folded into the line. The company chips moved under the row. |
| Purchase orders | Which supplier, how much, where it stands | The lorry icon became a named toggle. Receipt and billing are two marks under the row, each shown only when it is news. |
| Payments | Who, in or out, how much | Three server sentences folded into the line. The direction is a word among the facts and the colour of the figure — in and out, as the system keeps them. An internal transfer, and one nobody has classified, are marks. |
| Deliveries | Who, what kind, due or done | The kind rail became a pick. Days late is a mark; a done transfer says nothing. |
| Stock | What is on the shelf, where, how much | Six rows of chrome became one line of five picks shared by all three views. Value and what is spoken for moved under the row, so four figures stopped competing for one line. |
| Batches | What goes out of date first | The expiry is a mark: critical past the day, watch within a fortnight, nothing beyond. |

## The records

An order, an invoice, a payment and a delivery each open with a `SubjectHead`: the kind, the
counterparty in the reader's weight, the day, the states that are news, and **the figure**.
The total used to be the third card down, under nine facts, so the question a reader opens a
record to answer was a scroll away.

The facts are `Pairs`: small names over their answers, two beside each other where both are
short. They were a label on one side of the line and a value jammed against the far edge,
which gave the label three sevenths of a phone and lined nothing up with anything.

The money at the foot of a document is a `Statement`: the parts, a rule, and what they come
to, with the points under one another and the currency said once at the head. Where the
company's books are in another currency, that figure and its sentence stand at the foot of
the statement, in that currency's own precision.

A payment's figure is drawn in the colour the system keeps for money in and money out. A
delivery carries no money, so what leads it is the day it is due or was done.

The head bar keeps the record's number at all times, so the subject line names the kind
alone and does not repeat it.

## Finance, treasury and supply

The finance page, the cash plan, the budgets, the what-if and the reorder list were already
built on the shared parts. What changed is the colour: **what is going to plan is said in
words**. No shortfall, a budget on track, enough on the shelf, a dated movement and an
approved plan were each a green chip, so every row carried a colour and none of them meant
anything. A week that closes under nothing, a budget past its plan, an item out of stock, an
undated movement and a rejected plan keep their colour and their sign, and are now the only
things on those screens that have one. A budget's bar keeps its colour, because a bar is
read by its length and its colour and has no plain way to say *over*.

A target's metric and its period were two brand-coloured chips on every row; they are facts
about the target, so they read as facts.

The treasury accounts screen and the movements under it are built on `CenterList`, which is
shared with the strategy and legal centres and is not part of this round.

## Where a row stacks

A name stands beside its figure only where it would read there in two lines. Otherwise the
figure takes a line of its own underneath. On the narrowest handset still sold, with the
text turned up by half, the earlier rule left a customer ninety points of a three-hundred-
and-sixty-point screen and sent the name down the side of the row one word at a time.

## The Control Room alone, mended

The order of 28 December (`SYSTEM.md`) reached these screens in three places, none of them in a
screen's own file:

- **The ruling inside a sheet.** `kit/rows.dart`'s `RowSheet` drew a `Divider` between every two
  rows, so every register and every list of names and figures on the phone stood on ruled paper.
  The rules are gone; the room between two rows is now plainly greater than the room between a
  row's own two lines, and the one width the figures share holds them under one another. The one
  line a sheet keeps is the one over its `foot`, where the way out of it stands. `RowLine` stays
  for closing a part off from what follows, which is not a row rule.
- **The flow.** `kit/draw/river.dart` is `kit/draw/balance.dart` and its widget is `Balance`: what
  it draws was already the sanctioned picture — the columns of the days with the running balance
  stepped over them — and only its name said river. `FlowDown` and `Band`, which do draw bands as
  thick as what they carry, were used by no screen and are used by none now; the kit's picture
  sheet no longer draws them either.
- **The heading that states the finding.** `LeadFinding` put the sentence in a header, which is the
  shape the owner struck out. It is `LeadWords` now: the tile is named for what it holds and the
  answer stands under that name, in the figure's place. No screen used it, so nothing moved.

The screens themselves were already right: `finance_page.dart` leads with a figure and says the
shortfall under the drawing as a `NewsMark`, and `kit/page/statement.dart` never ruled between its
lines. What was changed was only the kit under them, so every screen of the phone was re-shot.
