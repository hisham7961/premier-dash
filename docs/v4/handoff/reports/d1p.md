# d1p: consolidation of a group on the phone (owner decision 1: R36.18, and what of R36.1 to R36.17 a person meets there)

Every screen of the brief stands. All 18 rows are `implemented`, R36.18 with both halves. **No test was run and no page was opened or photographed.**
Checked instead: `dart analyze lib test` after the last take-in (no issues), `vuecheck`, every phrase against both tables, the web's dictionaries and the server's codes, every address,
payload and key by reading routes, controllers and d1's recorded answers, `record.py --check`. No request was sent from the phone to a server.

## What was built
`mobile/lib/ui/screens/consolidation/` (20 files), `lib/models/consolidation.dart`, `lib/data/consolidation_repository.dart`.
- **Groups and a group**: what each of the two reports still waits for and the page that settles it, what waits for somebody, its companies; opening, renaming, adding, taking off, putting away.
- **Reports**: asked for by kind, reach and days; followed by itself while it is worked out; statement, reconciliation, companies, versions and rates; down to a line, its parts, the journal entries and the invoice; as xlsx, csv or pdf through the phone's own sheet.
- **Dealings**: found, verified or refused one or several at once, taken back; a document with nothing beside it is put together with another by hand.
- **Structure, policy, accounts, entries**: drafted, changed, put up, taken back, dropped, approved by the digest that was read, refused with a reason; accounts placed company by company; an entry reversed by another.
- **What is never blurred**: "combined view" and "formal consolidation" keep their own names everywhere; what is withheld says what is missing; "does not reconcile" and "incomplete" stand over the figures; an amount there is not says so and is never nought.
- **Ways in**: the menu, for whoever holds `finance.view_consolidation`, and every address of the web under `/finance/consolidation`, so a request in k2's list of approvals, a notice or the trail opens its page.

## Decided here
- An account is placed with one press and saved at once; the web sends several together. A structure is changed one company at a time and goes back whole.
- The menu entry stands in the list beside the bar, because finance itself is a tab on the phone. The parts of a line can be narrowed only where there are more than six.

## Not built
Nothing of the brief is open. What was paid for a company, goodwill, a profit still lying in stock and loans between companies are not worked out by the server either (d1's report says why).

## Mended on the web while comparing
- A policy that states nothing for other owners could not be changed or copied: `none` went back and is refused (`usePaperDrafting.js`).
- "Work it out again" was offered on a report of a group that was put away, where the server always refuses. Gone on both clients (`GroupReportPage.vue`, `report_screen.dart`).

## Written and never run
`mobile/test/consolidation_test.dart` (20 tests): the models, withheld in both languages, incomplete and unreconciled, no permission, addresses, and approving from a request's link.

## Shared files touched
Phone: `l10n/strings.dart` (words `consolidation.*`, `nav.consolidation`, acts of the trail, `legal.place.subject`, which was missing), `shell_screen.dart`, and under `legal/`: `legal_links.dart`, `choosing.dart` (`chooseOne`), `paper_pieces.dart` (`shareDownload`).
Web: the two files above. No server code, route or migration.

## Seen outside this piece
- `mobile/lib/ui/screens/legal/signing_pieces.dart` line 151 (d4): `strings_parity_test.dart` will read `status.taken_back` there as a word that is missing, though it stands under `legal.closing.signing`. `said(undone == null ? 'status.$status' : 'status.taken_back')` says the same and passes its pattern.
- No web test names the pages of a group; the rows rest on the server's tests and the phone's.
