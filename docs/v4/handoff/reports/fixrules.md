# fixrules: what a figure of a limit is certain of, and by which law

Everything the brief asks for is built, on the server, the web and the phone. Branch `wt/fixrules`, with the shared branch taken in.

## What holds now
- **In force as approved.** A rule or a pack goes in force in the wording and for the days that were approved. It is read again under its lock, and other cases or other texts send a checked version back to be checked.
- **What the books do not hold.** `WindowOfBooks` says for the days of a window which of them the books on Odoo cannot speak for: before the first document, a company nobody confirmed, records not read, not read lately or read without their lines. Rules, limits, the look back and suppositions ask it. What is known is "this much or more", so a limit it passes is passed and anything else stays open with each reason named.
- **The months before the books.** A person can say on both clients that nothing was sold in them, which settles the figure.
- **Which passing counts.** The time to register runs from the oldest passing that no registration followed, for the duty, the page, the watch and the look back alike. Falling back under a limit ends the duty only where the rule says so (`ends_when_below`).
- **Tax on profit.** A relief that reaches the entity, or a share of a cost, that changed inside the period leaves the tax without a figure and names the day. A year whose tax came to nothing, with nothing recorded, is not called recorded.
- **Last days.** A rule can name the last day of a month (`last_day_of_month`). A year of holidays is whole only where no list in its line of places is marked as not complete.

## Decided where the brief left it open
- A loss is relieved by the law of the year it was made in, as before.
- One duty is kept for a limit passed twice: the oldest open passing dates it, and the page names the others.

## Not built
- **For the owner to decide.** In books kept by hand one accepted entry covers its month, the running month too, as decided when they were built. Stricter would make every figure of a running month "this much or more".
- The tax position, digital services, tax held back and purchases go on saying what the books hold and how far back they were read. They do not ask `WindowOfBooks` for the other reasons.
- A fact about the entity that changed inside a period, as against the law, is still read on the last day for the tax on profit.

## What the night costs
Queries for one entity on the second night, before and after: 198 and 254 with six limits, 352 and 444 with twelve.

## Tests not run
No whole suite was run and nobody looked at the pages. The classes this touches were run one at a time and pass, and each part was switched off once to see its test fail.
`manifest.test.mjs` differs until `locale-keys.json` is made again, and `docs/openapi.json` has to be made again too.

## Shared files touched
`en.js`, `ar.js`, `strings.dart`, `lang/*/legal.php`, `lang/*/legal_books.php`, `lang/*/legal_outcomes.php`, `lang/*/legal_rules.php`, `lang/*/monitoring.php`, `docs/UPGRADE.md`, `docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md`, `docs/v4/TAX_CALCULATION_AND_RECONCILIATION.md`, `CorporateTaxComputation.php`.

## Seen outside this piece
- `ClosingInformationAskedTest`: three tests name a reviewer who does not hold the permission to review, which a close now asks for.
- `OutlookOfEstimatesTest::months_without_a_figure_say_why_there_is_none` does not find the sentence it looks for. Nothing here touches the forecast.
- `SecurityDocumentsTest` waits for the line of `SECURITY_TEST_MATRIX.md` that says when the gate was last run.
