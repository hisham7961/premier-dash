# `ops` — rhythm, triggers, recovery, the tower (migrations `2027_07_13`)

Paragraphs: §17, §18, §20 (Control Tower), §27, §28.8. Stands on `work` (Runner, turns), `gov` (holds), `Support\WorkTurns`, the scheduler of `routes/console.php`.

`Rhythm\Schedules`: of an office and its employees, in the zone of the company (`EntityClock`), daily to quarterly, with quiet hours, pause, next and last time, and what came of it; proposals for a day that fits the company (§17, A3), nothing on by itself. One turn is claimed once. A time that was missed is said to be missed with its cause, and made up only if it still makes sense. A schedule carries the person it works for, and stops with their rights.
`Rhythm\Triggers`: what the platform tells already (`HearsOfAChange`, sync done, new observation, change of law, incident of a guardian, day of a milestone, approval given, due day): `workforce_heard` keeps each once, joined with its like for a while, checked for office and version, and at most one order for one cause while nothing new is known. One result of one watch serves every employee who may have it.
Admission: what may start now, by priority, due day, budget, places of an employee, and turns between offices; web, phone and sync come first.
`Recovery`: leases that ran out, orders that wait for ever, dead letters with a person's hand (again, give to another, close, each with reason), a breaker for a provider or source that fails, another way only if approved and evaluated, late work told to the manager, over budget: what costs stops and what is free goes on. After a restart everything is asked again. The table of §18 is a table in the code, each line with its test.
`Tower`: employees by state, work by state, priorities, what was finished with a result, late, at risk, approvals waiting, projects, quality, cost if allowed, sources and models, data and last sync, queue, next times. Every count is a query that opens exactly its list, with its moment and how it was counted; what the reader may not see is not in it; unknown is said.
`Health`: workers, queue, ages, repeats, failures, breakers, missed times, from the monitoring that is there; without a company's name for who only runs the installation. Alerts through the dispatcher: failures, loops, unexpected cost, refused scope, old state.
End of the day: what was really finished, failed, left, and what comes tomorrow.

Pages (Operations Center: tower, schedules; Governance and Control: health).

Hold by tests: summer time, two zones, the day of the company; ten offices with one that asks for a hundred orders; a dead worker at every step; the provider down, the limit reached, the source old; the same event ten times; each count of the tower equal to its list for three readers with different rights; emptiness told as emptiness.
