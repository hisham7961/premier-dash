# fixrec: account recovery, the second factor and who gives a second yes

Branch `wt/fixrec`, last commit `f5761f31`, tree clean. It is in the shared branch, which was taken in again at `880b8980`. There, one at a time on `pd_fixrec`, the 16 server classes, the four web files and the five phone files that were written or changed pass, and so do the guards over the gate, the second factor, the modules, the limits, the words, the addresses and the security documents. No suite was run.

## What was built
- **Who gives a permission that decides.** Nine of them are given by an owner only, by name, for one company, with a role or with a new account. Whoever is not an owner sets no password of an account that holds one and does not bring it back. Both clients leave them out of what can be given and say who gives them, and the page of permissions shows who holds each (`Permissions`, `Escalation`, `WhoDecides`).
- **Two people.** The one gate takes no second yes between two accounts of which one made the other or set its password last, whoever asked, prepared or took another step. For an owner who asks only the password counts, until the other has chosen their own. Two columns on `users`, filled from the trail (`TwoPeople`).
- **Who may let somebody back in alone** is decided by the operations an account decides, by a list of what administers and by what it reaches, and is asked again at each link and each use (`PrivilegedAccount`). The page of the queues takes `admin.manage_settings`.
- **Codes.** Every door looks at a code in one place: the lock is asked first, a wrong code counts as a wrong password does, a right one is used up, a recovery code works once (`SecondFactorCheck`). Stopping a recovery has a limiter of its own, and the second person has 24 hours.
- **While an account is recovered** nothing of it changes, and nobody gives it a permission for one company, access to a legal entity or an engagement. Taking something away and turning it off stay possible. A password or a sign-in name that somebody else gave lately takes a second person, unless an owner opens the recovery; who gave it is on the trail before the account is let go.
- **Six digits by voice** go to the person beside a link that takes a new password (`SpokenNumber`), and the recovery says whether the person was told and asks somebody to call them where nothing here reached them (`PersonTold`).
- **The second factor on the web and the phone**: switched on with the password and a code, new recovery codes and switching it off with both, recovery codes shown once, linked accounts of Google and Apple, and on the phone the devices signed in.
- **Accounts of others.** An administrator who is no owner sets no password of an adviser or of anybody who reaches more than they do, and brings none of them back. A name or address of a closed account is refused with the way to bring that account back.
- The documents say all this: `SECURITY.md` 5, `docs/UPGRADE.md` 5, `docs/RUNBOOK.md` 9, `docs/LIMITS.md`, `docs/V4_THREAT_MODEL.md` 10, the security matrix, `DEPLOYMENT.md`.

## Decided where the brief left it open
- Digits and not a word, because they are said alike in both languages. "The last days" are 14. A password that whoever opens the recovery set themselves counts for as long as it stands.
- The gate asks in both directions, and about whoever prepared or took another step as well as whoever asked. An account from outside is not measured by who made it, since a colleague always did: who vouches for an adviser is with `fixadv`.
- Two accounts are told apart by who made them and who set their password, which is as much as the platform can know of the people behind them (`docs/V4_THREAT_MODEL.md` 10).
- "Sent" means that the service took the notice, not that the person read it. A right password alone does not end a run of wrong codes.

## Not built or not tried, and why
- Nothing of the brief is open.
- Not tried: a build of either client, the native code that opens an authenticator (`MainActivity.kt`, `AppDelegate.swift`), `tools/release/walk.sh`, the migrations over a copy of a filled database (a test runs each over filled rows), and no page was looked at in a picture.
- An installed phone app from before cannot send the six digits; the page in the browser can.

## Existing tests changed
- `AccountRecoveryTest` looks for the operation among the requests and not in the whole answer. `FilingPreparersTest` closed one month twice. `KnocksOnDoors` knows an address that takes a kind of file. `CompanyAuthorityTest` gives the permission to read beside the one it asks about. `AdviserEngagementTest` names the refusal an adviser's account gets now. `TaxGrantsByCompanyTest` reads what stood against taking a permission back. `person_permissions_test.dart` offers only what may be given, `navigation_test.dart` looks for its entries in their order. None asks for less.

## Written or changed and never run
None.

## Shared files touched
`ApprovalGate`, `ApprovalOperation`, `ApprovalWords`, `KeepsStepsApart` with the closing's answer to it, `CompanyAuthorityDesk`, `LegalEntityAccessDesk`, `EngagementDesk`, `AuditLogger`, `Channel` and its four services, `Redactor`, `AppServiceProvider`, `HorizonServiceProvider`, `bootstrap/app.php`, `routes/api.php`, `GenerateOpenApi`, `UserResource`, `endpoints.js`, `refusals.js`, `formFields.js`, `FormFields.vue`, `LinkOnce.vue`, `CopyButton.vue`, `openPage.mjs`, both dictionaries, `repositories.dart`, `records.dart`, `app_state.dart`, `strings.dart`, `adviser_pieces.dart`, `legal_screen.dart`, `lang/*`.

## Defects found outside my piece
- Four existing tests could not pass and are mended: `ApprovalGateTest` compared two lists by their numbering, `FilingPreparersTest` closed a month twice, `TaxGrantsByCompanyTest` compared a pair with an empty list, and `navigation_test.dart` looked for entries in another order than they stand in.
