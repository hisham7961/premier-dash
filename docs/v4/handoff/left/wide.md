1. Join `wt/wide` at `7934a53b`. The shared branch holds my work up to `f9311ef1`; missing there are `f55ebea2` (the phone leads to its list of companies only where there is more than one) and two merges, both without a conflict.
2. No migration of mine. `premier:openapi` and `premier:locale-manifest` need nothing from me: all 13 addresses and all my phrases are in the generated files.
3. Run first `LegalEntityIsolationTest.php` and `legalView.test.mjs`. Neither has run since I changed them; the two new isolation tests have never run, though what they demand held when asked by hand.
4. In `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md` the row `/legal/entities` names only `entities_screen.dart`; `companies_screen.dart` belongs beside it.
5. Nobody has looked at the pages with all companies chosen, on the web or the phone, nor at the phone's list of companies.
6. The merges `b806ab60` and `1b622873` carry git's own message without the two attribution lines.
7. `legal_shared_parts_test.dart` should fail on `change_screen.dart` (531 lines) and `source_screen.dart` (555), which are not mine.
