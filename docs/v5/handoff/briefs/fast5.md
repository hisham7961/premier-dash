# `fast5`: speed, size, migration and way back
Paragraph §30, directive §17 and §35. Sheet `perf`; `tools/bench/README.md`. Document: S32.12.

Extend the bench world with V5's own data at a size that means something (companies, pages, observations, prices over a year, opportunities, findings, plans), measure every page of the center and the pages of the business beside a running research lane, compare with the figures before V5 on the same data, and mend what is slow (queries, indexes,
kept answers that carry rights and versions). Then migration from V4 with data, back and forward again, backup and restore with the new tables, retention of pages and observations, and the operator's guide for the lanes `strategy` and `research` and the renderer.

**What of it is done.** The way from the release before, the three ways back, the backup, the retention and the guide of the operator: sections 2 to 5 of the document. Section 1, on speed, is open, with the rows S30.13 and S32.12.

**How to go about it.** `tools/bench/README.md` is the method; the figures before V5 are in `docs/pre-v5-review/PERFORMANCE_RESULTS.md`, taken on `d43778c3`. The world that was measured is the database `premier_bench_all`: work in a copy, and drop the copy at the end. V5's own records are written into it in bulk, invented, by one more script beside `legal-records.php`.
A page is measured as a reader meets it: every address it asks for when it opens. Each in the state of the first reader after a change and of the next one, alone and while the lane `research` walks a server of our own with invented pages. Counted besides the time: statements, memory, and how often one statement is asked again.
Other people work on this machine. Compare only in turns within the same minutes, say how busy it was, and leave one command that takes every figure of section 1 again: the lead runs it at the end, when nothing else does.
