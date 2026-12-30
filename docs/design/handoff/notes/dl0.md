# dl0, judged: the front rooms of the law

- `overview`, `status`, `duty`, `calendar`, `inbox`, `inbox.everybody`, `approvals`, `outside` and `workspace` are looked at and judged; `calendar` is unchanged.
- Each head draws its own list and no two neighbours alike: beads on rows (tower), beads by standing (status) and by kind (inbox), shelves by time (everybody), a band by age (approvals), a band of the period (duty), one line of counts (outside).
- The drawing of a head stands only where more than one kind, time or age holds something. One piece of work gets a low head.
- Shared in the centre: `useCornerHeight.js` measures the corner of `LegalPage` and `RecordLead`; `LegalRegister` takes `opening`, and says `line` where another piece leads the page.
- A dialog that acts on a duty, a piece of evidence, a judgement or a piece of work names it under its title (`about`, `note` of `ActForm`).
- The figures of a lens are left out while the head says them.
- The act on an outside approval (record, do it from here) and the stop of a work were looked at with a changed answer of the server, since the example data holds none in that state.
- `risks`, `risk`, `cases`, `case`, `reviews`, `review`, `legalHistory`, `officer` and `officerRun` are looked at and judged, all of them with a drawing or a conclusion in their black head.
- What each draws: the grid of how grave against how likely (risks), the span to the legal day (risk), a line of days (cases), the stations of the matter (case), bars of what was found open (review), beads by kind (history), bars of what each step left (officer run). The officer has its leave in black and its last run in blue at one height.
- `RiskGrid` stands on black and takes three strengths of sky; a late cell has a ring and its word.
- The steps of a review and of a run are closed lines with their counts; a step of a review that did not come to its end stands open.
- `LegalRegister` passes `#drawing` on to `Register`.
- The refusal of a closing, a payment on a fine, taking a payment off it and moving a fine to a tax were looked at with a changed answer of the server in the browser, since the example data holds none in that state.
