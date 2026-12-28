# `scenes` — the scenarios of the master, played from the source to the person

Part of `proof` (read `proof.md`: its rows and what is reported). Paragraphs: §17.2, §17.3. Rows: `A` to `G`, `T01`, `T04` to `T18`.

**First, a list and no test**: `docs/v7/TEST_FAMILIES.md`, one line for each half of a sentence in T01 to T20 with the test that holds it (`` `SomethingTest::method` ``, as the pages in `docs/v7/data/` write it). What the pieces hold already is not written again. Only what no test holds gets one, beside the tests of its piece.

**Then the scenarios**, `tests/Feature/Enterprise/Scenarios/{A…G}Test`, on `EnterpriseWorld`, `MoneyOnItsWay`, `TreasuryWorld`, `WorkforceWorld`:
- Each begins with what the invented providers answer or send (`PlaysAProvider`, `KnocksWithMessages`, a file), goes the ordinary way (reading, intake, matching, ties, events, trust, findings, work of an employee, approval) and ends with what each person sees by the addresses of web and phone: views, lists, search, a file, the tower, a task. Nothing is put into a table past its own way.
- The numbers are worked out by hand in a table at the head of the test, with the sum of each line, before the engine is asked.
- A: the other company tries every way with the numbers of the first. B: one finding, four roles, one approval, no question to a provider beside its readings, and an outcome told with its doubt. C: the fee, several orders in one payout, late COD, a restricted balance, landed cost once, lots for whom may see them. D: no Odoo at all. E: a right that ends, a silence that is no outage, a new right, a replay without doubles. F: a document that gives an order, rights taken away in the middle, stop and go on, the budget at its end. G: one saving in two areas, once in the group, and a bad result that stays.

**Reports**: which step of which scenario no code carries out yet, by its row, before anything is written around it.
