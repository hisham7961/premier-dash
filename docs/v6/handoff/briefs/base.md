# `base` — offices, employees, deployments, orders, events (migrations `2027_07_01`)

Paragraphs: §1, §3, §4, §5, §8 (canonical task object, statuses), §25, §26, §27, A1. Sheets: `docs/v5/handoff/reuse/arch.md`, `../reuse/README.md`. Everything else of V6 stands on this piece. It is built in two halves; the first is joined. Orders, stages and the task board are a piece of their own: `board`.

**First half, the ground** (commit, then hand in): module and boundaries (`ModuleBoundaryTest::BOUNDARIES`, `ARCHITECTURE.md` §2), migrations and models of all tables below, `OfficeContext`, `KeptInAnOffice`, `OfficesInReach`, `OfficeDesk`, `WorkforceSwitch`, the doors with `routes/workforce.php`, the permissions of §7 of the architecture,
the rows of `PageRegistry` for the center and its five groups with one main entry, provider list, `OfficeEvents`, `ActingFor`, the interfaces of §5 of the architecture in `Workforce\Contracts` with their value objects in the folder of the piece that will answer and an honest empty answer each, `tests/Support/WorkforceWorld.php`.
`GET workforce/center/offices` → `{on, offices: [{id, kind, name, companies: [{id, name}], state, why, may: []}]}`: companies in reach that have no office yet are in the list with `id: null` and `state: 'none'`, so that somebody with the right can open one (`POST workforce/center/offices`, `PUT workforce/offices/{office}/state`).

**Second half, the staff.** `Staff\StaffDesk` (every state and move of a deployment, versions that do not change once they left the draft, placing with manager, reviewer and responsible person; no circle, no self-review; what an act will change is told before it is done: `StaffDesk::wouldChange(…)`), `Staff\TemplateCatalogue` with every role of §4.1, §4.2 and A1 in both languages, `Staff\Terms` (the typed reading of a version, bounded and checked),
departments (made from the templates that fit, renamed, moved, archived without losing who was there), people of an office with their part, title and standing. Handing over when somebody goes: open orders are named, and none is left without somebody who answers for it (orders themselves: `board`, at the same time as you).
Addresses under the door of an office, names `workforce.offices.<departments|employees|deployments|versions|people>.*`: lists with filters, one with everything a page needs, every act with `may` and refusals in words; `center/templates`; `choices` (departments, roles) in the shape `backend/resources/js/components/workforce/OfficeBar.vue` reads, taken out of `NOT_THERE_YET`.
`OfficeDesk`: a pause is lifted by whoever may set it; a stop only by `workforce.govern` or `workforce.administer`, with a reason. No pages.

| Table | Columns beside id and times |
|---|---|
| `workforce_offices` | kind `company\|group`, legal_entity_id (company offices only, unique), name_en, name_ar (groups), state `off\|on\|paused\|stopped`, state_reason, state_by, state_at, last_seq, settings, created_by, lock_version |
| `workforce_office_members` | office_id, legal_entity_id: one row for a company, several for a group, never changed |
| `workforce_departments` | office_id, key, name_en, name_ar, parent_id, lead_deployment_id, manager_user_id, position, archived_at |
| `workforce_people` | office_id, user_id, department_id, part, title_en, title_ar, manager_user_id, standing `available\|busy\|away\|off`, standing_until, look, from_on, until_on |
| `workforce_employees` | kind `dedicated\|shared\|group\|personal`, home_office_id (all but shared), template_key, template_version, specialist, officer, name_en, name_ar, title_en, title_ar, about_en, about_ar, look `{cast, cloth, accent}` (keys of `resources/office/cast.json`), for_user_id, created_by, retired_at |
| `workforce_deployments` | office_id, employee_id, department_id, manager_user_id or manager_deployment_id, responsible_user_id, reviewer_user_id or reviewer_deployment_id, level 1–4, state, state_reason, state_at, version_id, at_once, from_on, until_on, lock_version |
| `workforce_deployment_versions` | office_id, deployment_id, number, state, terms, digest, made_by, approval_id, approved_by, approved_at, effective_at; not changed once it left the draft |
| `workforce_orders` | as §4 of the architecture; needs, purpose, result expected and limits as json; `on_behalf_of` NOT NULL; unique (office_id, dedupe_key) |
| `workforce_order_needs` | office_id, order_id, needs_order_id, kind |
| `workforce_events` | office_id, seq (unique together), type, version, at, actor_kind, actor_id, deployment_id, order_id, run_id, meeting_id, department_id, person_id, facts |

`terms` of a version: `duties, goals, instructions, language, tone, skills [{key, version}], permissions, sources, level, may_begin, limits {at_once, depth, children, attempts, seconds, pages, tokens}, budget {run, day, month, currency}, model {policy, allowed}, schedules, triggers, results [{kind, to}], review {routine, moderate, sensitive}, escalate_to, training {curriculum, required}, activities, brands`.

Hold by tests: a stranger's office, employee, deployment, order, event is not there; half of a company opens nothing; a group needs all and both rights; a shared employee shows in one office nothing of another; circles, self-review and a title give nothing; the board of V4 and V5 behaves as before for people and shows a task given to an employee as the same task;
an illegal move, a move by who may not, two at once; the number of an event has no gap and no double under parallel writes; off changes nothing for V1 to V5; back and forth of the migrations with tasks of V5 in them.
