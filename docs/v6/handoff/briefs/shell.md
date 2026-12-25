# `shell` — one entry, five groups, two views (web)

Paragraphs: §20, §23, §27, D11. Read `.claude/skills/premier-ui-excellence/SKILL.md`, `backend/resources/js/components/strategy/README.md`, and how the center of V5 is put together (`resources/js/lib/strategy/`, `components/strategy/StrategyPage.vue`, `StrategyNav.vue`): the same manner, its own folder. `base` builds the ground at the same time; until it is joined your pages ask the addresses below and your tests answer them.

One entry in the main menu, `AI Workforce Center — مركز القوى العاملة الذكية`, id `workforce`, address `/workforce`. Groups and their pages, each listed by the piece that builds it in `resources/js/lib/workforce/pages/<piece>.js`:
Virtual Headquarters (office, organisation, rooms, meetings), Workforce Management (employees, studio, templates, skills, people, my assistant), Operations Center (tower, work, projects, schedules, results, messages), Learning and Performance (academy, memory, lessons, performance, models, cost), Governance and Control (approvals, governance, quality, emergency, health, settings).
Build the frame (which office: company or group, asked for by name; Office View or Management View; department, role, days; search; saved views), what keeps the scope while one moves between pages, talks or opens a detail, drops an answer that comes for an office left in the meantime, tells off, paused, stopped, not permitted and nothing yet, and leads from a link to the page or says why not.
The settings page: turning an office on and off (`GET center/offices`, `POST center/offices`, `PUT offices/{office}/state`; answers in `base.md`).

Shared parts in `components/workforce/shared/`, with a page `README.md` for the engineers who come after you: who (face, name, role, AI or human, never by colour alone), state (every state of §10 of the architecture, icon and word), steps done of steps known or unknown, a task row, a result with its evidence and coverage, a verdict of review, level, limits and cost, since when and how fresh, an approval row, a timeline of events, choose an employee or colleague, a confirm for stopping. Faces come from `resources/office/cast.json`; until pictures stand, initials.

No page of another piece. No invented figure on any page: where nothing is known it says so. Arabic and English, both directions, light and dark, 390 to 1600 wide, keyboard.
