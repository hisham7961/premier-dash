# dl3: the companies, their papers and their contracts (legal, 23 pages)

Kept by whoever works in `wt/dl3`. Latest first under each heading.

## Where it stands (29 December, evening, the second builder)

- Every one of the 23 pages has its line in `docs/design/coverage/done/legal.dl3.json` (question, what leads, what moved; words of
  its own for each of the 167 parts, dialogs, forms and filters under it) and its row in `docs/design/pages/legal.md`.
- All 23 pages went through the proof once as the first builder left them, and 15 of them again after the changes below.
  After the reasons in `known/legal.dl3.json`, what stays open in every run is the frame round the page (side navigation, top bar).
- Still open, plainly:
  - Five dialogs nobody opened, because the invented data offers no record for them: the papers a bank asked for, who reviews and
    approves the books, taking back that nothing was booked, entering a formed company as registered, taking a dividend payment back.
    Their lines say so and carry no `looked`; `coverage.mjs` keeps `web:legal.entity` and `web:legal.decision` open on "seen" for them.
  - When the tour chooses other companies in the bar of the frame while a record of one company is open, the centre moves to another
    company and the record page asks for the same number under it: the server answers 404 and the page shows that the record is not
    there. It comes from `composables/useLegalScope.js`, which every record page of the centre shares; the proof names it on
    whichever record page its run meets first (`AgreementPage.vue` in run 52528888148). Not mended here.
  - The contrast of the centre's name in `components/SideNav.vue` (1.02 to 1) is of the frame.
- Pictures while at work: `bash /tmp/premier-v4/tools/xserve.sh dl3 8502`, then `node /tmp/premier-v4/tools/snap.mjs --port=8502 --out=DIR --type=jpg "name|/address|ar-light-1440|full"`.

## What was changed by the second builder

- `composables/useUsualState.js` (shared): `USUAL_OF_THE_PAGE` and `usualOfAll(rows)`. A page of several short lists provides the
  state most of all their rows share, says it once at its foot, and every list under it leaves that state off its rows. Used by
  the company as it stood on a day.
- `components/marks/Split.vue` (shared mark): every share stands on a plate of the ground, on a run of colour as on hatching.
  The run goes from the deep step of a hue to its light one, and no single ink reads at both ends. It shows on every page that
  draws `Split` (finance, the weights of the tower, the opening drawing of enterprise, the record of a company).
- `components/legal/rooms/WhoSaw.vue` (new, of the centre): papers by guests, read off the log of a room.
- `components/legal/entity/CaseSection.vue`: with `leads`, the open work of a company is a lead with the step it waits at beside it.
- `components/legal/entity/RecordKinds.vue`: a name that opens is as high as a finger needs.
- Pages: the room (who came in, who saw what), who can open a company (names under what they share), the companies (facts on
  record of each on one scale; the sentence about companies not formed yet names them), the documents (views with nothing in one
  line), a document (particulars nobody recorded in one line), the company on a day (the usual state once), the life of a company
  (led by its open work), a letter and a contract text (what the page belongs to takes the place beside the lead where no step
  waits), an agreement (its worth on violet only where a figure is there), the steps of adding a company (the part by its name).

## The proofs

| Run | Pages | What it said after the reasons |
|---|---|---|
| 52517690291 | entities, entity, documents, document, decision, letter, correspondence (as the first builder left them) | 175 of 190 openings whole before the reasons of this run were written; 20 faults, none that breaks: the share on `Split`, three names too near for a finger, the frame |
| 52517931855 | entities-compared, entity-day, entity-file, entity-access, related-parties, related-party, agreements, agreement (as left) | 149 of 154 whole; 2 faults, both the frame |
| 52518118691 | contractTexts, contractText, redacted-copy, data-rooms, data-room, onboarding, onboarding.steps, settings (as left) | 116 of 121 whole; 2 faults, both the frame |
| 52528888148 | entities, documents, document, letter, entity-day, entity-access, agreement (after the changes) | 165 of 170 whole; 6 faults: the 404 above four times, the frame twice |
| 52538089516 | entities, entity, contractText, contractTexts, data-room, onboarding.steps, settings, redacted-copy (after the changes) | see below |

What is not whole in each run is the frame: its buttons, its menu and the counts in it.

## How to work here

- `node design/rewrite.mjs PATH…` takes paths named from `resources/js`. Without a path it rewrites files of other pieces: never run it bare.
- A reason in `known/legal.dl3.json` is tested against the words after the kind only, without ", under …, after …"; `page` is a whole-name pattern.
- `prove.mjs --compare` rewrites `docs/design/coverage/found` and `proven`: `git checkout --` both before a commit, with the generated lists.
- The guards of `proof.sh` hold a word put together from a record (`t(\`…${x}\`)`) to the list in `WordsOfCodesTest`; three words are written out one by one in `WhoSaw` instead.
- `:decimals="0"` bound on a drawing is taken for money by `lib/moneyPrecision.test.mjs`; `kind="number"` writes a count whole by itself.
