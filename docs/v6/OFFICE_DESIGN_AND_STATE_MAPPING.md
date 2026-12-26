# The office as it is seen: its design, and the one table from records to pictures

The look itself is in `OFFICE_VISUAL_DIRECTION.md`, the engine that draws it in `backend/resources/js/office/README.md`, how a house grows in `ARCHITECTURE_AND_REUSE.md` §14. This page says what a figure in the picture means.
It is the only such table. The code of it is `App\Domain\Workforce\Office\Seen` (the rows) and `StateMapping` (when a row is true); `HowSomebodyStandsTest` reads this page and holds the two together, and brings each row about by what really happens.

## 1. The rule

Nobody sets how somebody is seen. It is worked out at each asking from records that were written because something happened: orders and their stages, runs with their lease and steps, holds, reviews, meetings, the registry of employees, and what a person said of themselves. Nothing is kept beside them, no model is asked, and nothing is written.

- **Nobody is drawn at work without a run that is alive and was heard of within its lease** (three minutes). A stage of the board that says "running" is not enough.
- **Progress is counted**: steps that were done, of the steps there are. Where nobody knows how many there are, there is no share and no bar.
- **Not known is a state.** Silence is shown as the last that is known, never as work and never as rest.
- **The office, the lists and the phone say the same**, because they ask the same table.

## 2. The table

Of an employee several rows can be true at once: one piece of work runs, another waits for an answer. **The first row that is true holds.** What else lies there is told as a number on the desk and in the panel. The states of people are asked in the order of their rows as well.

| Row | What the records say | State | Posture | Mark | Place |
|---|---|---|---|---|---|
| `in_a_meeting` | A meeting is open, and their part in it is worked on (an employee) or they joined, have not left and did something lately (a person) | `meeting` | `sits_in_meeting` | `busy` | table |
| `in_a_meeting_without_a_place` | The same, where no room is drawn for it or the table is full | `meeting` | `sits_at_desk` | `busy` | desk |
| `looks_at_a_result` | A run is alive and its step now is a look at the work of a colleague | `reviewing` | `reviews_standing` | `review` | board |
| `looks_at_a_result_at_its_desk` | The same, where no place before the wall is free | `reviewing` | `reads_at_desk` | `review` | desk |
| `checks_its_result` | A run is alive and its step now is the check of what it made | `working` | `reads_at_desk` | `busy` | desk |
| `works` | A run is alive, somebody holds it, and its lease is not over | `working` | `works_at_desk` | `busy` | desk |
| `comes_to_rest` | A run is alive, and it was told to stop or a hold stands over it | `stopping` | `stands_by` | `stopped` | desk |
| `nothing_heard` | A run began and its lease is over, or the board says "running" and there is no run | `unknown` | `sits_at_desk` | `old` | desk |
| `suspended` | The employee was paused | `off` | `away` | `off` | none |
| `not_today` | Before its first day, after its last, or nobody who reaches the office answers for it | `off` | `away` | `off` | none |
| `held` | A hold stands over everything, the office, its department or itself | `paused` | `stands_by` | `stopped` | desk |
| `needs_approval` | Its work waits for a yes | `waiting_approval` | `waits_at_desk` | `waits` | desk |
| `needs_answer` | Its work waits for an answer | `waiting_answer` | `waits_at_desk` | `waits` | desk |
| `failed` | Its work did not succeed, and nobody has opened it again or called it off | `failed` | `stands_by` | `failed` | desk |
| `blocked` | Its work is held up | `blocked` | `stands_by` | `stopped` | desk |
| `paused` | Somebody paused its work | `paused` | `stands_by` | `stopped` | desk |
| `work_is_held` | A hold stands over this work, what it is a part of, or its schedule | `paused` | `stands_by` | `stopped` | desk |
| `result_is_looked_at` | Its result was handed in, and the look it needs has not been given | `reviewing` | `waits_at_desk` | `review` | desk |
| `queued` | Work lies before it that has not begun, or a result waits for its look | `queued` | `sits_at_desk` | `none` | desk |
| `handed_in` | Its last work was completed less than ten minutes ago, with a result that passed | `done` | `sits_at_desk` | `done` | desk |
| `free` | None of these | `available` | `sits_at_desk` | `none` | desk |
| `person_away` | A person says that they are away | `off` | `away` | `off` | none |
| `person_off` | A person says that they are not at work | `off` | `away` | `off` | none |
| `person_works` | A person began a piece of work on the board | `working` | `works_at_desk` | `busy` | desk |
| `person_busy` | A person says that they are busy | `working` | `sits_at_desk` | `busy` | desk |
| `person_free` | A person says that they are there | `available` | `sits_at_desk` | `none` | desk |
| `person_never_said` | A person has not said anything | `unknown` | `away` | `none` | none |

`Place` is where they are drawn: their own desk; a chair of the table in the room of the meeting, filled in the order the furniture names; a spot before the wall of the reviews; or nowhere in the house. Whoever is drawn nowhere keeps their desk, with an empty chair. Whoever has no desk, because the house is full, stands in the lists with their true state and in no picture.
An employee who is being prepared, tested or approved, and one who was let go, is not in the picture at all.

## 3. What else is seen, and where it comes from

| Seen | Out of |
|---|---|
| "Finance · 3 of 4", a lit floor, a lit window | How many of those who have their desk there are in a row that means work: a meeting, a look, a check, a run, or a person at work they began. A person who only says "busy" is not counted |
| Folders on a desk | Orders before that employee or person that have not begun |
| Cards on the wall of the reviews | Results that wait for a look |
| Somebody carries a folder | An order was given, by somebody in the picture to somebody in the picture: once, for its event |
| Somebody carries a tablet | A result was sent for its review: the same |
| Who sits together | A meeting that is open. Nobody records who speaks, so nobody is drawn speaking |
| A hold over the whole office | The hold itself, with its scope and since when |
| Breathing, a glance, a cup, light by the hour | Nothing. It is decoration, means nothing, and stops where somebody wants less motion |

A specialist whom several offices share is seen in each with its work there and never with that of another. That it works for another office as well is said only to whoever may open that office too, and neither which nor what.

## 4. Who sees what

- The door of the office comes first. Whoever may not enter gets no answer that tells an office from a number that was never given out.
- A number is only of what the reader may know. The one exception is the state itself: **an employee at work of which the reader may know nothing is shown at work, in the state it is in, with the sentence that the details are not open to them.** Shown as idle it would be untrue. Neither a title, a step, a reason, a time, a folder on the desk nor an event of that work is sent.
- A look that waits for an employee is named as a look only to whoever may know of the work it is about. Everybody else is told that it has work whose details are not open to them.
- An assistant works for its person alone. Others see its desk and its name, and of its work what is said above.
- People are seen by what they set themselves and by what they began on the board. Nobody measures when they were last there.
- A colleague is in the picture as long as they reach the office: with an account that is in use and all companies of the office. That is asked at every look.
- Where a right, the house or its rooms changed since the last answer, the page is told to ask for everything anew.

## 5. How a page follows

`GET …/now` gives the office whole, with its number `seq` and the name of the answer `known`. `GET …/events?after=seq&known=…` gives what happened since and the figures that are different, those that are gone, all gatherings and all counts. Also what changes without an event arrives that way: a moment that is over, a lease that ran out, a right that was taken away.
The server says when to ask again (`poll_after`: 5 seconds while somebody works, 20 otherwise). A page that is hidden does not ask. An answer whose `office_id` is not the office that is shown is dropped. With `resync: true` the page asks for `now`.

## 6. The same without a third dimension

The light plan (`plan.js`) and the list of rooms with their people are drawn from the same answer. Every act stands in the panel and works by keyboard. Each state has its word (`said`), its reason where there is one (`why`) and a ring of its own form; colour never stands alone. Whoever has nothing in hand (`available`, `queued`) bears the mark `none` in the records; the page draws a thin grey ring for them, in the model as well, so that they are told from somebody whose state nobody gave.

## 7. The ten questions, answered

`OFFICE_VISUAL_DIRECTION.md` §5 asks ten things of a picture. Asked on 26 December 2026 of our own pictures beside the three approved ones: a whole floor, the house from the street, a room from near, by day and in the evening, 1600 by 900 and 390 by 844.

1. **Would the owner rather have ours?** For the floor by day and in the evening and for the house in the evening it can be laid beside the approved picture. In a single still picture theirs is finer in cloth, skin and leaves; ours is true, moves, and can be gone into.
2. **As full and as warm?** Yes for a floor with thirty people or more. A floor of a large office where few work looks emptier than the approved one, and stays so: nobody is put there who does not work there.
3. **Light from lamps that falls off?** Yes: pools of light at walls, desks and sofas, darker floor between them, brighter rooms where somebody works. There is no light thrown back from one coloured wall to another.
4. **Do wood, stone, glass, leather and metal differ at a glance?** Wood, stone and glass do. Leather and cloth of the chairs are told apart only from near.
5. **Anything like a box, a toy or a sample room?** Not on a floor and not from the street. The houses of a group on their table are models, are meant as models, and are the plainest picture we have.
6. **People told at once from the furniture, and seen to do something?** Yes at every place of a floor at 1600 by 900. On a phone the whole floor shows signs more than people; one goes nearer to see them. From very near hair and hands are simpler than in the approved picture.
7. **Does anything float, cut through, flicker or stand empty?** Nothing floats, and no way leads through furniture (tested). A sleeve may touch the edge of a table for a moment while somebody turns to a neighbour.
8. **Are the states read without colour?** Yes: each has a drawing of its own, in the model, the plan, the lists and the counts, and its word beside it (tested for every row of §2).
9. **Does one know where to click?** People, rooms and floors answer the pointer, and plates name them. That a figure can be pressed is said by the pointer alone, not by the still picture.
10. **The office of this company, nothing invented?** The name on the wall, the departments, the desks and the people are those of the records. Pictures on walls, books and plants are decoration and carry no words or numbers.
