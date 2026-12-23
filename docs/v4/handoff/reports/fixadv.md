# fixadv: what an adviser and a guest of a room get, and what an adviser's signature is worth

Branch `wt/fixadv`, last commit `b18c2a25`, shared branch taken in at `880b8980`. 31 rows: section 28, R21.20, R25.12 and R25.13, all `tested`.

## What was built
- **An adviser is told by a list**: what is written to them, and the days of the records in the parts their engagement opens. The list stands beside the engagement (`Access\Engagement`); the dispatcher and every reading ask it, and a test asks for every kind of notice there is. Nobody from outside takes a matter on for the business.
- **A question ends with the engagement it was asked under.** The next engagement takes over what it opens, the rest is taken back with the reason, also when a last day simply passes (`premier:settle-adviser-questions`, every hour). One place says what can be asked and answered (`WhatMayBeAsked`), and both clients say why a question can no longer be answered.
- **A copy that leaves a room holds the pages as they are seen**, and nothing else of the file: no page that was taken out, small pictures, bookmarks, tags, earlier states or attached files (`WhatPagesShow`). Photographs go out without what a telephone noted beside them (`BarePicture`). A paper that cannot go out as it is seen is not put in a room and says why.
- **A redacted copy is privileged with its paper**, whichever came first and in open rooms too; both clients say how many went along. Lifting the paper lifts no copy.
- **A passage is found however the paper writes it**, on the server, the web and the phone by one list of cases, and the finished copy is asked in the same way (`HoweverWritten`).
- **An adviser's signature waits for a second colleague** who says that the account is in the adviser's own hands and how they know (`Vouching`): nobody who let them in, and not whoever asks. A new link, address, name or password from somebody else ends it. Web and phone.
- A name or address of a closed account is refused with who can bring it back; the trail names the version that was asked about, answered and signed; every report of a month in which nothing happened is made; the form that engages somebody says that the compliance reports are over every register.
- The documents say all this: `SECURITY.md` 5 and 9, `docs/UPGRADE.md` 5, `docs/RUNBOOK.md` 6 and 9, `docs/LIMITS.md`, `docs/NOTIFICATIONS.md`, `docs/V4_THREAT_MODEL.md` 9 and 10, the security matrix, the data model.

## Decided where the brief left it open
- Too much taken out is preferred to too little; few letters are never put together across a plain space. Copies made before are not made anew.
- A changed name ends the confirmation as a changed address does. While an adviser signs in with a password given here nobody confirms. The word of a colleague who has left since still stands. The remark is read by whoever manages advisers and is not on the trail.
- The server has no program for pictures, so a photograph is written anew without decoding it. The limit of dots holds for pictures the server lays on a page itself.
- Signatures given before stay as they are and say that they are from before.

## Not built or not tried, and why
- Nothing of the brief is open. Which registers an engagement for "Compliance reports" should show is for the owner: it shows all of them, and the form says so now.
- The invented world of `tools/screens/demo` was built once with the present code, a colleague's word about its tax adviser among the rest, and the four migrations went back and forward over it. The rehearsal in `docs/v4/DEPLOYMENT_AND_ROLLBACK.md` 8 had them too.
- Not tried: a build of either client, and a picture of any page.

## Existing tests changed
- `AdviserEngagementTest`, `LegalCalendarTest`, `Modules/ModulePagesTest`, `RequestsSaidInWordsTest`, `WhoCanBeGivenWorkTest` and `NoticeAudienceTest` ask what they mean to ask, `LegalEntityIsolationTest` knows two numbers more, `legal_outsider_test.dart` answers as the server does, `legal_redacted_copy_test.dart` presses as a hand does. An adviser made for a test is read back (`EngagesAnAdviser`), and tests that ask for a signature vouch for the account first. None asks for less.

## Written or changed and never run
None. Server, web and phone ran one class or file at a time, no whole suite.

## Shared files touched
`Redactor`, `AuditLogger`, `NotificationDispatcher`, `NoticeAccess`, `NoticeRows`, `AdviserDoors`, `SignInNameIsFree`, `ResetPassword`, `PeriodName`, `FilingSheet`, `FilingDocuments`, `LegalServiceProvider`, `CapabilityRegister`, `GenerateOpenApi`, `routes/api.php`, `routes/console.php`, `endpoints.js`, `openPage.mjs`, both dictionaries, `strings.dart`, `legal_nav.dart`, `lang/*`.

## Defects found outside my piece
- A return whose form names where it was published in words ended its page with an error; mended (`4db3bd6a`).
- On the phone the button that opens the other groups of legal pages could run out of its line where a name is long; mended (`fe2ab938`).
- Six existing test classes could not pass and are mended: the calendar and the module pages of an adviser, a room's papers, the notices and their readers, who can be given work, and the walk over numbers in a question.
