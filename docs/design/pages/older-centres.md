# The older centres: marketing, legal, strategy

These three are of V2 to V6 and had never been touched by the redesign, so they were the old design
entire. This note says what has been done to them, what each page now answers, and — plainly — what
has not been reached, so that whoever takes them next starts from the truth rather than from a
heading.

Everything here is built in the Control Room alone, as the owner settled it on 28 December: no ruled
paper of a ledger, no drawing of a flow, no heading that states a finding. `docs/design/SYSTEM.md`
binds; where `registers.md` was written earlier and says otherwise, SYSTEM.md stands.

## The four rules these centres needed most

1. **Lead with the finding, not with a grid of equal cards.** The count the page is of, and on the
   signal the one thing in it that wants somebody — and nothing else in the first screen.
2. **The usual state carries no word and no colour.** A state printed on row after row hides the row
   that differs. It is said once under the count (`enterprise.ground.usualRow`), and a row carries a
   word only where it is not the usual one. `lib/sameForAll`'s `theUsual` answers "which is usual" by
   counting; where a state is ordinary *by what it means* rather than by how often it turns up, the
   page names it (see `/reorder`'s *adequate*).
3. **A column every row agrees on is said once** (`lib/sameForAll`), and the grid keeps its width for
   what tells the rows apart.
4. **A column of readings becomes the note under its row's name.** Sentences do not belong in a grid.

## Marketing — done

| Page | What it answers now | What moved where |
|---|---|---|
| `/enterprise/marketing/experiments` | Of everything tried, which of it wants me | A table of five columns with a coloured chip on every row becomes a register: the count leads, and on the signal the ones that have ended and nobody has read — a second ask of the same list under `state=ended`, so the count is the server's own. The days and how it was compared are sentences, and they move under the name. The state is said once under the count where the rows agree on it, and only `ended` keeps a colour, because it is the one that wants somebody. "Chance alone can move a figure" moves above the rows, where a reader meets it first. |
| `/enterprise/marketing/experiments/:id` | What was planned, and what was seen | The verdict already led in `type-4`; it stays, now as a reading and not a heading. The sections become a sheet of parts. Of the four states only *ended, not read* keeps a colour. |
| `/enterprise/marketing/themes` | Of every creative that ran, which of them nobody has said anything about | The count leads with the ones carrying no word yet on the signal (`without`, a filter the endpoint takes); the select that held that narrowing becomes a lens. A table still holds the rows, because creatives are compared rather than worked through, but a column every row agrees on — one account, one format — leaves the grid and is said once under the count. |

`lib/enterprise/experiments.js` still exports `STATE_TONES`; no page reads it now, and it is left for
whoever owns that file to remove.

## Legal — not reached

`/legal` is about 115 routes over 175 files in `pages/legal`, with its own list, paper, calendar and
filing parts under `components/legal`. It was not redesigned in this round. What it needs, in the
order that would pay:

- `components/legal/RowList.vue` is the row of every legal list; its rule between rows has gone
  already (SYSTEM.md's panel), and it is the one place to carry the rest of the rules into the centre.
- The papers are where the ruled ledger stood hardest. A legal paper is a panel: one hairline under
  the head, space between the rows, figures at the point.
- The lists lead with a grid of equal cards or a headed list per state; each wants a count, an
  exception on the signal, and lenses in place of the headings.
- The state chip stands on every row of most of them. `theUsual` is the mend, as in the rules pages.

## Strategy — not reached

75 `.vue` files over 14 folders under `pages/strategy`, with its own parts in
`components/strategy/*`. Not redesigned. SYSTEM.md's character table asks it to lead with "options
side by side, ranges — wide tiles, few words", which is a different shape from a register and should
be settled on paper before any page is drawn. `components/strategy/markets/MarketEntryList.vue` holds
a `.paper` class and a state chip on every row, and is the first thing to look at.
