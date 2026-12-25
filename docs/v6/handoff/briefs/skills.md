# `skills` — the library of what an employee can do (migrations `2027_07_04`)

Paragraphs: §7, §3 (table of reuse), §25 (injection, minimising), §28.3, §28.7. Sheets: `docs/v5/handoff/reuse/{ai,fin,tax}.md`, `../reuse/README.md`. Stands on the ground of `base` (`Contracts\Skills`, `ActingFor`) and the ceiling of `gov`.

`Skills\SkillDesk::use()` is the one way to a skill. In this order: the definition and its version are on; the version of the deployment holds it; `Capabilities` allows the act; no hold; the input fits its schema; the purse is open; then, as the person it works for, inside the office, under the ceiling (rights of the version ∩ rights of the skill), it runs;
the output is held to its schema, `rests_on` is filled from what was really asked, and refusal, missing data, half a coverage and failure come back as themselves with a reason. Every use leaves a trace with skill, version, time, sources and cost, never a private word.
Most skills bind one or several of the 42 tools (`ToolRegistry::invoke`, `ToolResult`) or a finished service and turn the answer into typed figures (value, unit, currency, basis, day, source), findings and tables. **No arithmetic here**: a figure the engines lack is added in the engine it belongs to, with its test.

The library of §7, each skill with its real coverage: finance 8, trade 8, law 7 (drafts through `legal_contract_draft`, `legal_remediation_proposals`; research only through what V4 allows), strategy and market 10 (`strategy_*`, `StrategyResearch…`; group portfolio only in a group office), work 11 (coverage and sync, data quality, benchmark, finding evidence, OCR and reading documents, reports as files, scheduling,
internal messages, asking for approval, review of a result, notices), voice where it is set up. A skill whose piece is not joined yet (`talk`, `ops`, `quality`) is listed as not ready, with the reason, and answered by them later.
A skill with an effect makes a draft, an order, a message or a notice inside the house, through the service that owns it. Text of documents, pages and people goes to a model only as `Quoted`, and no result can name a next skill to run.

`workforce_skills`: version, digest of the definition, tested, reviewed by whom and when, on. A skill that only reads is on with the release that brings it (its tests are the proof); one that makes something, costs or is sensitive waits for a review by `workforce.govern`; a changed definition is a new version and waits again.
`Skills\Standing`: can it work here and now, and if not what is missing (right, data, connection, provider, budget, activity) and what else would do.

Pages (Workforce Management): the library with search and domain; one skill with purpose, input, output, effect, what it needs, who holds it, how it stands in this office, versions, tests, review.

Hold by tests: every skill in an office of two Odoo accounts with the same numbers and in one with books kept here; the same figure as the page of its center, to the last digit; a right taken away between two uses; hostile text in a document, a page and a product name; every skill refuses without its data and says what is missing; nothing outward and nothing in Odoo.
