# fixfiles: what a file holds, what is said of it, and what a document for an authority is held to

Branch `wt/fixfiles`, last commit `c91c95bf`, shared branch taken in at `92055be3`. Four rows: R22.5, R22.12, R22.22 (`tested`), R22.18 (`verified`, as it was).

## What was built
- **A change of the key looks at the files**: `premier:reencrypt` decides by the bytes of each file and not by its row, counts files that no record names, and says how many are still under an older key.
- **A long file reaches the assistant whole**, in as many parts as it has. A table or a cell that was cut says so, and a page of a PDF that is packed in a way nobody here can open is named like a page that is a picture.
- **A paper that waits for a scan or was set aside gives its words to nobody**: not where a copy is made, not as a copy, not to the assistant. No redacted copy is made of a draft, and a redacted copy is not taken for the signed contract.
- **A model's words stay a model's** when they are taken out of a draft and put in again, until somebody takes them over.
- **A layout leaves a number as it is**: noughts stand only before a number, no other figure or sign fills its place, and a number on record is never cut, also where a record is written for each field. This is asked when the layout is written and once more when a file is made. The web form puts such a place on the right by itself.
- **A document is held to what stands in it beside its lines**: a number or name corrected on record asks for the document, its review and its approval again, until it is handed in.
- **One hand-in is recorded once**; the second person is told. A sending without an answer is settled before the next, and whoever approves the next is told of it.
- What is printed or read lies in the one temporary folder that is cleared, and a scan is looked at as far as its limit goes, however many pages it claims.
- Documents: `SECURITY.md`, `docs/UPGRADE.md` 5, `docs/RUNBOOK.md` 8 and 10, `docs/LIMITS.md`, `docs/v4/FILING_VALIDATION_MATRIX.md` 5.

## Decided where the brief left it open
- Passages already quoted beside a clause or a date stay on the page of a held paper; its whole text does not.
- A table and an instance name the entity, so they are held to its name as well. A layout is held to what it asks for.
- After a hand-in a corrected name no longer marks the document as moved: it was handed in under the name of that day.
- A document from before that has such a number or name beside its lines, and is not handed in, is made once more.
- A number on record that does not fit its place refuses the file. The example of a layout shows such a number with 15 digits where the place may cut, and otherwise as far as there is room.

## Not built or not tried, and why
- Papers read before name an unopened page or a cut table only once they are read again; nothing reads them again by itself.
- Not tried: a build of either client, a picture of any page, and `premier:reencrypt` over a real store.

## Existing tests changed
- `FilingSubmissionTest`, `TextRecognitionTest`, `StoredFilesAreSealedTest`, `FilingAnswersTest` and `FilingStatementLinesTest` ask what they mean to ask of today's answers. None asks for less.

## Shared files touched
`resources/js/i18n/{en,ar}.js` (one sentence, no new key), `lang/{en,ar}/legal_requests.php`, `SECURITY.md`, `docs/UPGRADE.md`, `docs/LIMITS.md`.

## Written or changed and never run
None. One class or file at a time, no whole suite. No migration.
