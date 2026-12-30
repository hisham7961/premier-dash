# dl3: the companies, their papers and their contracts (legal, 23 pages)

Kept by whoever works in `wt/dl3`. Latest first under each heading.

## Where it stands (30 December, the fourth builder)

- Every one of the 23 pages has its line in `docs/design/coverage/done/legal.dl3.json` and its row in `docs/design/pages/legal.md`; every form, part,
  filter and tab counted for the centre and used on them has its words. What is open waits for a judge.
- **A form says what it acts on.** `ActDialog` takes `about` (a name, or several under each other) and `note` (its kind, its day, the month) and shows
  them under the title; the button is described by them. A spec of `useDialog` gives both. The title stays the name of the act. `useDatedRecordActs`
  (`confirm`, `end`, `refuse`) takes them after what it sends. Whoever writes a form that confirms, ends, refuses or takes back gives `about`.
- **A tile and the list under it do not say the same.** `FactSection told="beside"` leaves off the share, the role or the sum the tile over it gives,
  `told="name"` where the tile gives the whole fact: the row then stands on its day. Only rows in force and not withheld are shortened.
- A record with a company beside it (`RelatedPartyPage`, `AgreementPage`) says at its foot whose books its figures come from (`LegalPage`).
- Files of the centre (`LegalDocument.download`, `LegalCorrespondence.evidence`, `FilingDocument.download`) were fetched from the invented world: names,
  kinds and bytes agree. The platform writes a filing in Arabic there; an English one is refused by the policy about an incomplete ledger.
- Choosing another company beside a record leads to the register of that company (`useRecordOwner`, `useRecordResource` in
  `composables/useLegalScope.js`, `registerOf` in `lib/legalTrail.js`). `ComplianceRequirementPage` and `ComplianceModulePage` do not use it.
- Still open, plainly:
  - The contrast of the centre's name in `components/SideNav.vue` (1.02 to 1) is of the frame.
- Pictures while at work: `bash /tmp/premier-v4/tools/xserve.sh dl3 8502`, then `node /tmp/premier-v4/tools/snap.mjs --port=8502 --out=DIR --type=jpg "name|/address|ar-light-1440|full"`.

## What the judge of the companies mended (30 December)

- `Gripping` (shared): what a lead writes under its name begins clear of the tongue over it (`step`). `Desk`: a tile takes its column.
- `LegalPage`: the sentence of the page and its act stand in one row, the act at the end; choices stand on one foot line.
- Pages: entities, entities-compared, entity-day, related-parties (links beside the parties, `LinkRows` draws its own sheet), onboarding.steps,
  settings, the year on the money part of a company. The form that confirms a party names it.
- A full page picture of `related-party` in dark can show the lime piece too tall: that is the picture and not the page (measured, 150 high).

## What the judge of the papers mended (30 December)

- `app.css` (shared): quotation marks follow the direction of the words they stand around, so an English passage on an Arabic page keeps its own.
- `RecordLead`: facts stand from 7.5rem (`--fact`, read by `FactGrid`, 11rem elsewhere); a state told in words begins clear of its label; on a phone the
  answer comes before the acts. `LifeSpan` takes `over`, the day it was closed: the days after it are hatched, none is late. `ReadRow` without a passage
  gives its name the row and the acts the end. `LegalPage` leaves out the kind of a record where it is its title as well.
- Pages: documents (what ended grips the lead, what waits for a check stands beside it, none in a row is said to a screen reader alone), letter (once its
  day is settled a passage it also asks for is read once), redacted-copy (the sheet runs with its words), agreements and data-rooms (one that waits is a way).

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
| 52625026097 | all 23 before this round, in five parts | three parts read (cd25b681, 1f5d9ad5, 1bacf92e): no fault; the row links and the folded bar of documents and entities have their reasons since (written, not held against the proof again); left without one: two tabs and one act of agreement, which was built anew since, one line at the foot of documents told 2 times in place of 3, and the frame |
| 52635221411 | all 23 after this round, in five parts | read by the judge of the papers for the twelve pages of papers: no fault; the reply of a letter was opened by hand in both releases, where nothing is missing, and has its reasons |
| 52665128572 | entity, onboarding.steps, decision, related-parties, related-party, agreement (forms that name their record) | no fault; one sentence of onboarding.steps was put back on the page since; the rest has its reasons |
| 52665505649 | documents, document, letter, data-rooms, data-room, entities-compared, contractTexts, entity-access | no fault; the counted acts inside a reply have their reason |
| 52665756106 | cross-border, supply-kinds, presence, industries, governance (they share the forms) | no fault; three things of supply-kinds and governance are of whoever has them |
| 52674018766 | onboarding.steps, related-party, agreement, letter, decision (after the changes) | no fault; one act counted less often has its reason since |

What is not whole in each run is the frame: its buttons, its menu and the counts in it.

## What holds since the last look at these pages

- A record that is missing or withheld has no head: `RecordState` says so as the page itself, and the note on whose books are read is not shown with it.
- `RecordHead` and `RecordLead` take `standsHigh`: the corner stands at the top beside the name, and a wide table below it has the whole width (a related party).
- `FigureStrip` on a piece lies on the ground of the piece. `ParticularsSection` takes `rank`, and is white while a company is being added.
- The list of data rooms over all companies comes without the day it is; the page then takes the day of the business from `lib/legalRisk.js`.
- In `known/` the reason for the forms of a company names its boxes one by one. A box that is not named there is a loss.

## How to work here

- `node design/rewrite.mjs PATH…` takes paths named from `resources/js`. Without a path it rewrites files of other pieces: never run it bare.
- A reason in `known/legal.dl3.json` is tested against the words after the kind only, without ", under …, after …"; `page` is a whole-name pattern.
- `prove.mjs --compare` rewrites `docs/design/coverage/found` and `proven`: `git checkout --` both before a commit, with the generated lists.
- The guards of `proof.sh` hold a word put together from a record (`t(\`…${x}\`)`) to the list in `WordsOfCodesTest`; three words are written out one by one in `WhoSaw` instead.
- `:decimals="0"` bound on a drawing is taken for money by `lib/moneyPrecision.test.mjs`; `kind="number"` writes a count whole by itself.
- The five dialogs again: a Playwright page with `page.route` on the one address, `route.fetch()`, the record put into the JSON, `route.fulfill`.
  Requests other than GET are aborted there, so nothing is written.
