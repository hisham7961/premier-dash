# `speed` — how quick, how large, and what happens when something breaks

Part of `proof` (read `proof.md`). Paragraphs: §15.2, §15.5, §17.2. Rows: `S15.5.1`, `S15.5.2`, `T19`. The machine is yours alone while you measure: nothing else runs, and its load stands above each table.

**Measures** with `tools/bench` (what V5 and V6 used, `docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md` says how) and the large invented business (`php tools/v7/world/Make.php large`): p50 and p95 of every view and page of the center for the first reader and the next, questions to the database, memory, size of the answer; taking in 100,000 rows by a reading and 200,000 lines by a file; one day read again; tying a month; matching; the nightly work; an hour of messages. The pages of V1 to V6 before (`f657d983`) and after with the center off, on, and on with readings under way.

PostgreSQL makes no programs out of our questions (`server_options` in `config/database.php`, new with V7): with that on, as its own images have it, three pages of marketing took 4 to 7 s over 300,000 orders where they take under 2 s without. V4 to V6 were measured here with it off on the server, so what stands in their tables holds for an installation only since then. Say that in part 1, with the slowest ten pages of V1 to V6 asked both ways.

**Aims**: a list 700 ms, one record 1,000, what asks every register 2,000, the next reader 700 ms, at most 90 questions. More than 20 % slower than before is explained or mended. What is too slow is made faster in this piece, the slowest first, without an older figure or a wider answer: an index, one question for many, work done when something arrives. No answer is kept without all it rests on.

**Breaks**: database, Redis, queue, provider, model, disk and clock taken away for a while in the middle of each long work of V7, and a worker killed at each step: nothing twice, nothing lost, what is missing is said, and it goes on by itself.

**Writes** `docs/v7/PERFORMANCE_AND_MIGRATION.md` part 1 (what, on which machine, over how many records, cold and next, before and after, what is still over its aim and why).
