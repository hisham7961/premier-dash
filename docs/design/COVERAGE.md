# What a finished screen is, and how it is proven

The owner's order of 28 December 2026 (end of `OWNER_DIRECTIVE.md`): a deep redesign of every interface that exists, 100 per cent, each looked at by itself. New clothes on the old layout are the start and not the result.

## The register

`coverage.mjs` writes `coverage/web.md`, `coverage/phone.md` and `coverage/parts.md` out of the source, so that nothing depends on somebody's memory. One line for each surface:

- every address of the web, with each of its tabs and parts, for each kind of record it shows;
- every dialog, side panel, form, filter, builder and wizard;
- every screen, sheet and dialog of the phone, on iOS and Android;
- every shared part, every kind of drawing and table;
- what is not in the router: sign-in and outside pages, the page of an error, printed papers and files made for people, letters and notices;
- every state of the above that exists: loading, empty, wrong, forbidden, offline, old, partly known, waiting for approval, done, turned off.

A surface that is added appears by itself and is open. `--check` fails while one is open, and it is the last gate of this work.

## A surface is done when all of this is written in its line

1. **Rethought.** Its question in a few words; what leads; what was moved, joined, folded or drawn, and why. "Took the new parts" is no answer. Where the old order was the right one, the line says why.
2. **Seen.** Pictures before and after: Arabic and English, dark and light, 1440 and 375 (phone: 390 in both languages and themes, a tablet, large text), and each of its states. Somebody looked at them.
3. **Whole.** What it says and does is compared by machine with the release before: every figure, name, word of meaning, link, button, field, choice and request. What is not there any more, or is somewhere else, stands with its reason. Nothing is lost.
4. **Works.** Opened, pressed, filled in and sent in the invented world, for the owner, for a reader without rights and for another company; keyboard on the web, large text and a screen reader's order on the phone; no error in the console; no overflow; 60 frames where something moves.
5. **Judged by another** than its maker, screen by screen, with the pictures in hand.

A line may not be closed by the one who opened it, nor many lines by one sentence.

**The shapes of the other two directions.** The look the owner settled on 28 December at 21:43 (`SYSTEM.md`, the last line of "What the owner decided") takes them in where they serve a page: the current of the money is drawn, a statement may be ruled like a ledger, a heading may say the finding. None of the three keeps a line open any more. They are still counted, so that whoever judges a surface sees where they stand and asks of each whether it serves what the page is asked, or was merely left over:

| | What is counted | What stays |
|---|---|---|
| `paper` | a line between one row and the next, or a ground of ruled lines | one hairline under the head, one over the total |
| `flow` | a shape whose edges curve from one side to the other, or lines that are thicker where they carry more | columns of the days, a stepped balance, a waterfall |
| `finding` | a heading with a figure in it that the page puts there, one that says a sentence over a panel, whatever a part is given as its `finding` | a name of two or three words, a version or a year in it; the title of a state or of a question |

They are counted twice. In the source (`borrowed.mjs`), for every surface at once, opened or not: it has what its own file has and what each part has that it is built of. And on the page as it is drawn, whenever its center is proven. `coverage/borrowed.md` says how many there are and which parts carry them to most surfaces. Where the program takes something for one that is none, the judge writes it into `coverage/known/borrowed.json`: `[{"what": "paper", "file": "components/…vue", "why": "…", "by": "who", "on": "2026-12-28"}]`.

## How a center is proven, step by step

What lies outside the repository (the release before as a tree of its own, the invented world, its people, the letters) is named in `proof.json` in one folder, `PROOF_HOME`; the head of `tools/screens/prove.mjs` says what stands in it. The pictures and the sheets go there too.

```bash
export PROOF_HOME=/the/folder/of/proof.json
(cd backend && npm run build)                                   # the tour looks at the built web files
node tools/screens/prove.mjs sales --only='^orders$' --quick    # while at work: one page, one window
node tools/screens/prove.mjs sales                              # the center, in every window, state and for other readers
node tools/screens/prove.mjs sales --phone                      # its screens in the app
node docs/design/coverage.mjs --open sales                      # what each line still needs
node docs/design/coverage.mjs --borrowed=sales                  # every line, flow and heading of another direction, with its place
```

What is folded where it stands (a row that opens in its place, the end of a list that shows its first few) is opened, all of it at once, in the browser as in the app, and is taken down as `folded` after the first sight of the page: the rows of a list are one line of code, and the press of one of them says nothing of what the others hold.

A run that was stopped goes on with `--go-on`. It writes into `PROOF_HOME/sheets/<tree>/<center>`:

- `index.html` and the sheets, before beside after, for the eye; `00-all` shows the whole center at once;
- `whole.md`: what is gone, changed, stands there less often or is asked of the server in another way;
- `faults.md`: what does not work and did before, and under it what a reason was given for: only words that the server wrote or somebody typed can have one (`"faults"` in `known/`); `clothes.md`: what is not of the design system, and first what is of another direction.

and into the repository `coverage/proven/<center>.json` and `coverage/found/<center>.json`, which nobody edits by hand.

The release before is what V7 ended with: `BEFORE` in `.github/workflows/ci.yml` (`954a9be3a`), which stands in `/tmp/premier-v4/wt/before`. What it says is taken down once for each page and kept in `PROOF_HOME/before` and `before-phone`; what a center still lacks there its first proof takes down by itself, or `--before` ahead of it. `prove.mjs --keep` packs what was said, without the pictures, into `coverage/before/web-<center>.json.br` and `phone-<center>.json.br`. Where no tree of the release before is at hand, a center is held against those. To make all of it again: a worktree of that commit with its built web files, a copy of the invented world, `proof.json`, and `prove.mjs CENTER --before` for each center, with `--phone` for the app: its first run walks through the whole app once, to learn which presses lead to which screen.

### On the machines of GitHub

One machine goes through all pages and screens in a day. The job `proof` of `.github/workflows/ci.yml` deals them out to as many as there are, over the branch as it was pushed:

```bash
gh workflow run ci.yml --ref BRANCH -f only=proof -f pages='sales phone/sales'          # everything, or legal:^legal\.risk for some pages
```

It makes the invented world from nothing (`tools/screens/proof/world.sh`, a quarter of an hour, kept until its recipe changes), opens the release before and this one over the same world and prints `whole.md`, `faults.md` and `clothes.md` into its log. What the pages said comes as `told-<part>`, the pictures and sheets as `seen-<part>`, for five days. The release before is there what V7 ended with (`BEFORE` in the job). Nothing is written into the repository by it: whoever has looked lays the `told-` of a whole center into one folder (`before/`, `after-<tree>/<center>/`, a `proof.json` that names no `before`) and writes the last word with

```bash
PROOF_HOME=/that/folder node tools/screens/prove.mjs sales --compare
```

A page may keep its browser busy without an end, or take the memory of the machine. `tools/screens/standstill.mjs` looks after the tour from outside: after ten minutes without a word the process of that page is ended and the page is opened again, and a page that no browser lives through three times stands in `faults.md`.

The app itself is gone through on two telephones as well, Android's emulator and Apple's simulator: built for them, signed in by typing, with larger letters, on white, away and back, and while no answer comes. The hand is `mobile/test/device.dart`, the walk `tools/screens/device/walk.mjs`; the pictures lie with the run for five days.

```bash
gh workflow run ci.yml --ref BRANCH -f only=proof -f pages=device          # or device/android, device/ios
```

And both releases are looked at for what they do not say (`tools/screens/looks`): what axe-core meets on every page (`access.md`), how quickly twelve pages come and how evenly they move beside the release before (`speed.md`), and one way through both on film, at a desk and in a telephone's width. `film.mjs --beside` lays two films beside each other. `rights.md` names what a reader with a part of the rights found on a page then and does not find now.

```bash
gh workflow run ci.yml --ref BRANCH -f only=proof -f pages=look            # or look/access, look/speed, look/films, look/guide, look/room, look/rights
```

What a person writes:

- `coverage/known/<center>.json`, for what `whole.md` names and was meant: `{"renamed": [{"before": "Old name", "after": "New name", "why": "…"}], "reasons": [{"page": "orders", "what": "a pattern of the line in whole.md", "why": "…"}]}`. A reason may be held to one part of a page with `"under": "a pattern of the heading it stood under"`, and to one press with `"after"`. Whatever has no reason goes back on the page.
- `coverage/done/<center>.json`, one entry for each line by its name in `web.md`, `phone.md` or `parts.md`:

```json
{
  "web:orders": {
    "rethought": { "by": "who", "on": "2026-12-28", "question": "Which orders wait for me", "leads": "the orders that are late", "why": "what was moved, joined, folded or drawn, and why" },
    "seen": { "by": "who", "on": "2026-12-28" },
    "with": { "filter:OrdersPage.status": "how this part of the page was thought anew", "dialog:orders.cancel": { "words": "the same for a dialog", "looked": "who opened it and how, where no press of the tour did" } },
    "exceptions": [{ "what": "en dark narrow", "why": "why this is not there" }],
    "judged": { "by": "another", "on": "2026-12-29", "words": "what they saw with the pictures in hand" }
  }
}
```

Several people write beside each other, each in the files of their own center. `web.md`, `phone.md`, `parts.md`, `borrowed.md`, `unreached.md` and `register.json` are written out of the source and out of those files: whoever joins the branches writes them anew with `node docs/design/coverage.mjs`, and nobody mends them by hand.

`whole` and `works` are the machine's word for a page and a screen. For what no machine opens (a paper, a letter, a page of an error) a person writes them the same way: by whom, when, and how it was tried. A page that is changed after it was proven is open again.

Each run looks at a copy of the world in which looking leaves no trace: who read what is written down by the product, and a page that shows that log would say something else each time. What is for whoever is let in from outside (the pages of an adviser) is opened as an adviser, in a step of its own called `outside`.

Fifteen pages of the enterprise center and one tax working have no record in the invented world, so nothing was told of them for the release before, and no proof can be made of them: `web:enterprise.agreement`, `.budget`, `.conflict`, `.connect`, `.connector.version`, `.connector.writing`, `.experiment`, `.file`, `.improvement`, `.leak`, `.plan`, `.procedure`, `.procedure.writing`, `.project_plan`, `.request` and `web:legal.taxWorking`, with their screens in the app. Whoever redesigns one makes the record first, in the world of both releases, and runs `--before` for that page.

What the tools do not see, and a person looks for: whether the drawing says what its figures say, the 3D office, the later steps of a form that asks for a file or a second person, what only a gesture or an animation shows, and everything `coverage/unreached.md` lists.

## Order

Foundation, then the centers one after another in the order of `AUDIT.md`, web and phone of a center close together, then what is left between the centers, then the whole once more from the first line to the last.
