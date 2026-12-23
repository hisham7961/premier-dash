1. Nothing of the brief is left to build, and nothing is left to join: `4b0a8dba` is in the shared branch.
2. Run `legal_company_life_test`, `legal_company_forms_test`, `legal_governance_test` and the five others that use `legal_company.dart`. None of the new ones has ever run, so expect some to need correcting.
3. `add` has the rest of R35.21: records from a file, a copy without some of its words, and the parity document for entering a company. `run` has the settings (S31.6) and guardrail policies (S31.8). Then the row can say `implemented`.
4. Two spinners make `legal_shared_parts_test` fail: `answer_offer.dart:128`, `workspace_screen.dart:574`.
5. The web's forms for steps and decisions have the faults named in `reports/acts.md`; the phone does each of them right and can be copied.
6. No address, migration or word on the server changed, so `openapi.json` and the locale manifest need nothing from this piece.
