1. Join `wt/risk` at `a9ceedd7`. `claude/intelligent-wright-6fygyy` holds my work up to `c739a65a`; what follows is one change in `CaseFile.php` and three new test files, and joins `f28e6fc6` without a conflict (`git merge-tree`).
2. Nothing to regenerate for these two commits: the addresses and the words of my piece are in `docs/openapi.json` and `locale-keys.json` already.
3. An upgrade needs the three migrations `2027_03_29_*`. They add tables and columns and rewrite no row.
4. Run the eight test files named in `reports/risk.md`. The three new ones have never run, so expect some to need correcting.
5. `RiskPapers::numbered()` repeats `DocumentLinks::numbered()`, which `papers` has since made public: call that one.
6. When `own`'s books reach the ledger of taxes, `FinesOnTaxes` and `RiskFineView::offer` name books by `company_id` and have to take them too.
7. Two small defects outside my piece stand in `reports/risk.md` for `mend`: duties recorded by hand without a name in the compliance forms, and proof on the tax registers.
8. Nobody has looked at a picture of the new parts: the page and the forms of a risk, the fine, the evidence, a case being corrected, on both clients.
