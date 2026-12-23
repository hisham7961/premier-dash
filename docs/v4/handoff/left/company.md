1. Join `wt/company` at `3b0778df`. The shared branch has it up to `cb18ac75`. The rest is loose ends 4 and 5, one word for a company's standing, the standing on the page of a day, and a correction of a step whose registration has ended. `4e989974` is taken in, without a conflict.
2. Nothing of the brief is left to build. Points 4 and 5 of `LOOSE_ENDS.md` can be struck.
3. Run `premier:locale-manifest`: `legal.decision.notApplied` is gone. `openapi.json` and the parity document already hold my addresses and my page, and nothing of either has changed since.
4. Migration `2027_03_28_090000` adds the table `legal_dividend_payments`. It needs no setting and no upgrade step, and taking it back deletes what was recorded in it.
5. Run the test files named in `reports/company.md`. None of the new ones has ever run, so expect some to need correcting.
6. No test of either client covers the page of a day, the list of changes or the dividend, because the rules ask for none over screens. The server's tests hold what those pages show.
7. Nobody has looked at a picture of the new parts, on either client: the page of a day, the list of changes, the dividend of a decision, who is behind an owner, a correction that opens filled in.
8. R18.14 goes from `verified` to `implemented`, because the day that both clients ask for is new and unrun. The other twelve are `implemented` as well.
