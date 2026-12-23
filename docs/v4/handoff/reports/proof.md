# proof: who may open what, and what is reused

Last commit `71300d9e` on `wt/proof`, clean tree, with the shared branch taken in at `c9218c5f`. The integration branch holds my work up to `84b03c3c`; new since are `065484cb`, `c9ba72ad`, `e4e0d44c`, `3eabbcc1`, `619eb63e` and `71300d9e`, and they join `f27a9868` without a conflict (tried with `git merge-tree`). Of 14 rows 13 are implemented and R2.19 is partial. **I started no test, and nobody has looked at a page of either client.**

## Found wrong and not mended by me
- Nothing that I found opening more than it should is left as it was. What is told on purpose stands under the decisions.
- `FILING_VALIDATION_MATRIX.md` is untrue in sections 1 and 3 until `left/proof-file-matrix.patch` is applied. The page is the lead's.

## What holds now
- **Pages that a test keeps true.** `SECURITY_TEST_MATRIX.md`: 208 rows, every scenario of sections 29 and 31 and every requirement of the five decisions with its tests by name. `AI_CLCO_AND_APPROVALS.md`: what the officer does by itself, what takes a person, what each address costs. 301 lines in front of `ARCHITECTURE_AND_REUSE.md`: what is shared, how it is called, who uses it. The isolation matrix has the new surfaces in rows 30 to 52.
- **Walks over every address.** Somebody else's number in the path, the question and the body; one of an entity's two companies; a right held for one company used for another; and what is kept from a reader changes nothing else they are told.
- **Approvals.** One is acted on only for what it was given for, and once where it is meant for once. Nobody approves what they wrote any of. A request about a letter, a product, a return or a paper that leaves is asked for, answered and taken back by whoever reaches it, and told to nobody else (loose end 39).
- **Papers and letters** of a company somebody does not hold keep their words wherever they are named, and so does the work on them. A file is compared with its digest before it leaves. A room is let out, and a link to it made, by whoever could take its papers away themselves.
- **Links and sessions.** A recovery link and an adviser's link end with the right of whoever made them. Ending a session ends the notices of its phone.
- **What is written down.** A fault of the database keeps no row, a trace keeps no argument, each act is on the trail without a secret and with the digest of what it was about. Work that gives up is counted and told, and none tries again at once.
- **The officer.** What it made says so and names nobody as its maker, on the server, the web and the phone. Asked again within the minute, it writes nothing.
- **Invented forms and taxonomies** prove nothing, are never sent and never counted as an authority's own.

## The failing tests of the lead's run over all of the server
- My work up to `8e6e06db` was in that run. 40 of its 143 failing cases are taken up here: 35 in 26 test files that said what the pages said before, five by a change of `StoppedExport`, of `Redactor` and of the invented world of the tests. `OfficerRuns` changed with one of them, `EvidencePackageTest` for its wording only.
- None of them has been run since. The step that failed was gone through by hand, except: `BooksAuditApiTest` was only read, for the two scans only the queue of the job was read, and for the three of `ContractFromItsPaperTest` only what the trail keeps. What follows that step in the same test was not always tried. The other failing cases are the lead's, who works through them.

## Not built, and why
- R2.19: 102 of 155 controller files still list the centre's own records, each through a model that narrows itself or named in `LegalControllersAreThinTest`. Moving them changes no answer and no access, and a hundred files are not moved without a run of the tests.
- No row is above implemented, because I ran no test; `scripts/isolation-gate.sh` was not run either. What an authority, a bank or a real model answers cannot be tried here.
- Not looked at beyond the wide probes: how copies of papers are written anew, the readers of PDFs and scans, protocols of older releases, relief and dividend tax, the phone's pages for writing the law.

## Decided where the brief left it open
- A link to a room is made by whoever could take each of its papers away, and nothing more goes out while a link stands whose maker may not open it. A stock threshold for every company is the owner's alone. Tax of an entity's own books needs the right for every company. Having a model word a clause takes `ai.use`. A filing on an invented form may be recorded by hand but is never sent.
- Told on purpose: that one more record exists over another company's books, as a number; the day of its paper or letter on the calendar, without words; who vouches for an adviser. The person who drafted a contract may approve it where they hold `legal.approve_actions`.

## Tests and shared files
- 114 test files written or changed and not run by me, named one by one in the hand-in. 362 other files in 86 commits, most by a few lines; more in `ApprovalGate`, `LegalEntityContext`, `LegalServiceProvider`, `RoomLinks`, `RoomReleases`, `DocumentDisclosure`, `WorkHolder`, `TaskBoard`, `routes/api.php`, `config/database.php`, `config/logging.php`, both `i18n` files and `strings.dart`.
- Outside my piece: no answer on the web when the code of a page cannot be loaded after an update; `backup-restore.test.sh` is not in the pipeline; private copies of `connectionsOf()` in five classes; the search keeps the name of a recall that its page shows.
