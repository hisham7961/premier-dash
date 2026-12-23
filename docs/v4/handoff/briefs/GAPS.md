# How the gap pieces work

On 23 December 2026 eight readers held the owner's text against the code, sentence by sentence, and found 133 things the product lacks. They stand in `docs/v4/handoff/gaps.json`, cut into pieces by area of code. Your brief names your piece.

1. `python3 tools/v4/gaps.py --list PIECE` prints your gaps in full: the owner's words, what is missing, where the reader looked, where it belongs. Read them all before you begin. The line numbers are those of commit `8d131f7d`.
2. **Look first whether a gap still stands.** The readers read and ran nothing, and a dozen engineers have landed work since. One that does not stand is `stood already`, with the file that proves it.
3. A gap is closed when a person can do it: on the server, on the web **and** on the phone, in both languages, with its refusals, its unknown states and its trail. Where a gap names one client only, look whether the other has it.
4. A gap marked `doubtful` is a question, not an order. Decide it sensibly, write the decision down, and build it if it serves the owner's sentence.
5. Reuse what stands. The readers' "belongs in" is a hint. No second engine, workflow, register, calendar, task list or navigation. Read the neighbour first.
6. Existing tests are never weakened. Where a test holds the very behaviour the owner's words contradict, change it to demand what the words demand, and name it in your report with the sentence.
7. What only an outside service, a person or a real law can give is built up to that boundary, says so on the screen, and is `outside`.

**Migrations** carry the prefix your brief names and nothing earlier.

**Hand in, besides what the rules ask:** `$S/rows/PIECE.gaps.json`, an object of gap id to `{"state": "closed" | "stood already" | "left open" | "outside", "how": "where it stands now, or why not"}`, one entry for every gap of yours, passing `python3 tools/v4/gaps.py --check FILE`. In `$S/rows/PIECE.json` one entry for every row your gaps name: keep the evidence and the tests that stand in `tools/v4/delivered.json` where they are still true, add yours, state `implemented` (a row whose code changed has not been tested since), without `remaining` where nothing is missing. The lead puts a row back to `partial` where another piece still owes it something.

## Who is where

| Piece | Area | Prefix |
|---|---|---|
| `own` | companies outside Odoo: their books as a source of figures, the doors that count Odoo companies only | `2027_03_20_` |
| `taxes` | the arithmetic of taxes: bands, a second country, what a change costs, rates of an authority, shares of profit, relief of double taxation | `2027_03_21_` |
| `ask` | what a rule may ask: rule inputs, figures by country and state, facts by country, the grammar of a rule | `2027_03_22_` |
| `when` | when a duty falls: periods, earlier periods, limits elsewhere, the day a limit was passed, looking back to formation | `2027_03_23_` |
| `law` | official sources and texts, research, what may put a rule in force, topics of an activity | `2027_03_24_` |
| `lawphone` | writing the law on the phone | `2027_03_25_` |
| `run` | settings of the center, tax settings, guardrail policies, roles of accounts, on the phone and where the web falls short | `2027_03_26_` |
| `product` | products, their markets, harm and recalls | `2027_03_27_` |
| `company` | the life of a company: its earlier days, dividends, banks, who stands behind it | `2027_03_28_` |
| `risk` | risks and cases | `2027_03_29_` |
| `sim` | simulator and expansion studies | `2027_03_30_` |
| `papers` | documents, letters, contracts, registers | `2027_03_31_` |
| `work` | notices, escalation, tasks, what a closing asks for | `2027_04_01_` |
| `file` | what goes to an authority: XBRL, custom reports, layouts, asking for an answer | `2027_04_02_` |
| `engines` | text recognition, scanning of files, encryption of the files the platform makes | `2027_04_03_` |
| `center` | search, navigation, the tower's amounts, budgets for legal costs | `2027_04_04_` |
| `wide` | all companies at once, filters, the list of companies | `2027_04_05_` |
| `p1` | quantities from invoices, everywhere they are shown | `2027_04_06_` |
| `accounts` | several Odoo accounts side by side | `2027_04_07_` |
| `versions` | Odoo releases and protocols | `2027_04_08_` |

The others are at work beside you. Where your gap touches a file of another area, make the smallest change there and name it in your report.
