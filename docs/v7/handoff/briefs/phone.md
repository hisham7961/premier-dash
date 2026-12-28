# `phone` — the center on the phone: shell and blocks

Paragraphs: §15.4, T18. On `ground`: the contract of the blocks and one invented answer of each (`tests/Fixtures/enterprise/blocks/*.json`), the same the web is tested against. Read `.claude/skills/premier-ui-excellence/SKILL.md`, then how V6 did it (`mobile/lib/ui/screens/workforce/`, `mobile/lib/data/workforce/`).

**Builds**
- `mobile/lib/data/enterprise/`: the views, their filters and blocks as typed values, strict where a wrong value would show a wrong amount and forgiving where a newer server says more than this app knows ("your app does not know this part yet", with its table if there is one); the last answer kept for reading without a connection, with its age, and gone when the right is.
- One widget for each of the sixteen blocks: lists instead of squeezed tables, charts with the parts that exist, their numbers in words for the screen reader, amounts in their order from right to left, a row that leads on.
- The page of an area and of a view: companies, days, comparison, currency, filters in one sheet; coverage and age in one line that opens; pulled down it asks again; states told apart as on the web; a file made and shared as elsewhere.
- Everything the other pieces show by views is then there by itself. What pieces built as pages of their own on the web and not on the phone is listed in `mobile/test/enterprise_still_to_come.dart`, and is yours if nobody else has it.
- Links in notices, search, the start page and the assistant lead to the right place in the app.

**Hold by tests**: every block in Arabic and English, light and dark, at 360 points and at twice the size of letters, without anything cut off; an answer with an unknown block, an unknown state, an amount of eighteen digits, no amount; no connection; a right taken away; `strings_parity_test`, `kpi_labels_test`, `icons_test`, the test of colours; no figure is worked out on the phone.
