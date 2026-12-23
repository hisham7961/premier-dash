1. `wt/when` ends at `6e69f9a6`: the shared branch at `4ce74b0c` and three commits of mine after `d803b910`, which change `RecordOfATax.php` and add one test. While the shared branch stands there, taking it in is a fast-forward.
2. Record `rows/when.json` (10 rows, all `implemented`) and `rows/when.gaps.json` (6 gaps, all `closed`). Both pass `--check`. R9.13 is in `ask.json` too: mine now names the tests of both, so record mine after it.
3. Nothing has to be generated for this piece: `docs/openapi.json` and `locale-keys.json` hold it already.
4. Run the 21 test files of `reports/when.md`. Six are new and have never run, so expect some to need correcting.
5. Look at both clients in Arabic and English, which nobody has done: a registration's form with how often it files; earlier periods under "What is met"; the grid by activity under "What applies"; "Registration limits" with a passed limit and a place known only from the sales; "Law of past periods" with a year of duties opened.
6. After the update the queue `legal` has to run (`LookBackAtDuties`, `CarryLegalAudit`). The first night looks back for every company and gives passed limits a last day to register, so new duties, "nothing is recorded" and overdue ones can appear at once.
7. Measure looking back and an audit from formation over large books; neither was timed.
8. For whoever writes the documents: the two lines named at the end of `reports/when.md`.
