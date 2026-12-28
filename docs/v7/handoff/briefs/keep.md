# `keep` — what everything hangs on, and how things are done here (migrations `2027_08_24`)

Paragraphs: D11.06, D11.07, D08.10, D07.15, D06.13, T16. Look first at `Legal\Risk\*` and `Strategy` risks (a risk stands there), `Workforce\Knowledge\*` (how an employee reads, with source, version and right), `Workforce\Work\Method` and playbooks, `Legal\Documents` (papers with versions), `AuditSearch`.

**Builds, continuity**
- `enterprise_dependencies`: what needs what: process, service, supplier, payer, carrier, store, cloud, app, connection, person's role; how much hangs on it (from figures: share of sales, of payments, of parcels, with day and source, or typed with who said it), how long without it, what else could do it. Proposed from what the center knows, confirmed by a person.
- `Enterprise\Continuity\Weak`: single points, too much on one, chains; no invented hours: aims of recovery only where somebody approved them, otherwise "not agreed".
- `enterprise_recovery_plans` (owner, versions, steps, day of review, papers) and `enterprise_exercises` (what was played through, what was found, what follows, evidence). A plan without an exercise is "never tried", and that is shown.
- An outage: from `service.down` with watching that worked; from `service.unknown` nothing is concluded but that it has to be looked at; what hangs on it is named with its amounts and scenarios (`whatif`). Options are laid out; nothing is switched, ordered or written by itself. Risks go to the register that exists.
**Builds, how things are done**
- `enterprise_procedures` with versions (kind `procedure, policy, rule, lesson, guide`; text or a paper of the archive; in force from and to, writer, reviewer, scope: company, area, process; who may read; replaced by; day of review): approved by somebody else (`enterprise.keep_procedures`), one in force for a day. A draft by an employee or a model is a draft. What it says is data for whoever reads it and never an instruction that opens a tool.
- `Workforce\Knowledge\Sources\Procedures`: an employee gets what is in force today with number and version; for an old case the one of its day, named as such. Narrowed by the right of the person it works for, in search, summary, kept answers, handing on and suggestions alike; a passage somebody may not read is not hinted at.
- Conformance (D08.10): a step of a procedure may name the activity of a process (`ops`); how often it was followed, skipped or done in another order, with the cases; a proposal to improve is a new draft.
- Views (area `operations`): what we hang on, plans and exercises, procedures with what is due for review; pages to write and approve, web and phone; found by the search of the platform.

**Hold by tests**: watching that ended is no outage; a payer that carries 80 % and has no other; a chain with a circle; a replaced procedure rules nothing today and is found for a case of last year; two versions with overlapping days cannot be; a reader of one company asks for the other's by search, summary, employee and guessed number; a procedure whose text orders an employee to send a file; a paper of 200 pages.
