# The phone's centres: treasury, legal and strategy

What each screen of these centres now answers in its first view, and where what it used to
say has gone. Its sibling, `phone-finance.md`, holds the registers of the finance centre and
settled the shape; this page holds what that shape became when it was carried into the
sixty-odd registers that are built on `CenterList`, and what each of those screens had to
give up to open on an answer.

The parts named in capitals are the kit's; `docs/design/PHONE.md` says what each is and
`lib/ui/kit/` holds them. Where this page and `docs/design/SYSTEM.md` differ, SYSTEM.md wins.

## One register, sixty-three screens

`lib/ui/screens/strategy/parts/listing.dart` holds `CenterList`. Treasury, legal, strategy
and the workforce all draw their registers through it, so what it opens with is what sixty-
three screens open with.

It used to open with three rows of controls before the first record: a search field standing
on its own, a row of chips naming what the register was narrowed by with a `Filters` button
after them, and the head of the card below, carrying the register's name again and a
`Show all` button. A reader on a 360-point handset with the text turned up by half reached
the first record after a third of the screen.

It now opens with **one line**, the `RegisterLine` of `phone-finance.md`:

1. what has to be known before the rows are read, folded into a `StateLine` that opens on a
   press — the server's own sentences about what is counted and what is left out, and what
   the page may do and never does;
2. the picks that narrow it, on a `ScopeLine` that scrolls. The search is the first of them,
   a `FindPick`. **Every pick that is set stands under its own name with its answer beside
   it**; the ones nobody has set fill the line up to three and the rest fold behind a single
   pick that carries the register's own word for narrowing. A pick nobody has set reads as
   its own name — two pills both reading `All` say which of them is which to nobody;
3. what is shown of how many: `4 of 545 movements`, in the register's own noun where the
   screen gives it one and in results where it does not.

A register is widened from the choice that narrowed it, by the press that choice carries,
and no longer from a `Show all` button at the head of the sheet below: that is where the
reader's eye and thumb already are.

The next page is reached by reading on. `MoreRows` draws it in the shape of what is coming;
the `Load more` button is gone. A register that is the whole of its page no longer says the
page's name a second time over its own rows.

## A panel, not ruled paper

The owner settled the direction again on 28 December: the Control Room alone. A register, a
statement and a legal paper are a **panel** — rows held apart by the room they stand in and
by the column their figures' points share, one hairline under the head, the naming column
keeping the start of the line, no box inside a box. The rule drawn between every pair of
rows is gone from `RowSheet` and from the registers of these centres.

What is not shown stands clear of the last row by the room of a row, and not behind a rule.

## A line breaks where a row breaks

A line of a `Statement` is laid out by the same rule as a row of a register: the figure
stands beside the name only where the name would read there in two lines, and under it,
whole, otherwise. On a 360-point handset at one and a half times the text, `Restricted` was
being broken after `Restricte`.

Both go through `NameAndFigure` in `lib/ui/kit/rows.dart`, and so does the old `RowTile`
that still carries the rows of the screens not yet converted — so every row of every centre
gives its name the room first, converted or not.

## A count is held to its word

`4` at the end of one line with `movements` at the start of the next is a count of nothing,
and in Arabic the eye carries the number across the page as well. Where a register's line is
drawn, every space in it that stands between digits and a word becomes the one space that
never breaks (`Strings.bound`). It is done where the sentence is drawn and not where it is
looked up, so that it binds a count a screen wrote itself as well as one the dictionary
filled in.

## The accounts at the banks — `enterprise/treasury/accounts_screen.dart`

**Asks:** what can be used at each bank, and what the bank moved that nobody has explained.

**Opens with** the account: its name, the free balance leading as a `Figure`, and under the
figure, as a reading, what that figure is — `Free to use, KWD`. A heading names the panel;
it is never a sentence and never carries a figure.

Then one `Statement` for each currency the account holds, with the day and the currency said
once at its head: booked, restricted, what is missing where anything is, and free to use as
the total. The journal of the books is a `Pairs`. Restrictions that stand are `EntryRow`s
under their own heading; ones that have ended are folded away.

**What moved:** the paragraph over the page saying what the screen may do and never does —
no money is moved, nothing at the bank or in Odoo changes — now stands with the acts it is
about, in the register of movements, and opens on a press. The sentence that the page was
opened from a link and shows one movement only moved onto the register's line.

**The movements** are a register of their own, counted in movements. Each row leads with
what it is or that nobody has said, the bank's own words and day on the quiet line, the
amount at the end in the colour of its direction, and the press that says what it was
beneath it.

## Where money does not agree — `enterprise/ties/cases_screen.dart`

**Asks:** by how much the two sides of the money do not agree, and over how many cases.

**Opens with** that: how many cases stand open and what they come to, as a panel of rows,
with how many are on their way at its foot. Then the register, which is the page.

**What moved:** the paragraph, the bar of buttons and the card of label-and-value rows that
used to stand above it. The paragraph is on the register's line; looking again is an act of
that register and stands on its line; the counts are the panel the page opens with. The two
links the page ends on are rows that open, not buttons on lines of their own.

**A case** wears a colour only where its state is news. **Open** is why the row is in the
register and says nothing. One that was settled and came back keeps its colour and its sign.
Explained and settled are marked quietly. The difference is the row's figure, and the two
sides it is the difference between read on the row's quiet line, where they were two rows
under it.

## What is still to carry

- The rows of the strategy centre's registers are still `RowTile`; they read by the new
  rule, through `NameAndFigure`, but they are not yet `EntryRow`s.
- The entry paper of the strategy markets still draws its months as a flow (`River`), which
  the direction of 28 December rules out. It wants the columns of the months with the
  running total stepped over them, which `Columns` cannot yet do.
- `lib/ui/screens/list_screens.dart`, the finance registers, still rules a line between
  every pair of rows.
