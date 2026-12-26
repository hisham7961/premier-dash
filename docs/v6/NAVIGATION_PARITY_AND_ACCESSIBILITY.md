# V6: navigation, the same on web and phone, and access for everybody

Rows S20.1 to S20.3, S23.1, S23.8, D11, S30.12. What a page is built of stands in `backend/resources/js/components/workforce/README.md`.

## One entry, five groups

The main menu has one entry, AI Workforce Center (مركز القوى العاملة الذكية), at `/workforce`. The entries that were there before stay, and the legal and the strategic center keep their own.

| Group | Pages, in their order |
|---|---|
| Virtual Headquarters | office, organisation, rooms, meetings |
| Workforce Management | employees, studio, templates, skills, people, my assistant |
| Operations Center | tower, work, projects, schedules, results, messages |
| Learning and Performance | academy, memory, lessons, performance, models, cost |
| Governance and Control | approvals, governance, quality, emergency, health, settings |

A page is drawn in the menu once it is built and its reader may open it (`PageRegistry` on the server). A group with nothing to open is not drawn.

## What is in view

| Question | Answer |
|---|---|
| Which office | Chosen by name. A group is one office of its own and is called a group; its companies are named under it |
| Narrowed by | Company (in a group), department, role and days, as far as the page follows them |
| Kept | From page to page and in the address, so that a link opens the same view. Another office takes along no department, role or chosen person |
| Two ways to read | Office view and management view at one address with the same rights, choice and filters |
| A link | Gives no right. A stranger's office, one held in part, one not permitted, one turned off, a company without an office and a center that is off each say so |
| Late answers | A page goes with its office. What arrives for the office that was left has nowhere to be shown |
| Turned off | The other centers and pages do not depend on this one and go on |

## Access

- Everything works with the keyboard: the office is a list of the browser, filters and saved views are dialogs that hold the focus and give it back, choosing somebody is a group of radio buttons.
- A state is a mark and a word, an AI employee and a colleague differ by the shape of the face and by the words beside the name. Colour repeats what is said and says nothing alone.
- The management view offers every action of the office view and needs no graphics.
- Right to left and left to right by logical properties; figures, dates and codes keep their direction inside Arabic.
- Checked for widths of 390, 768, 1024, 1440 and 1600, light and dark, in both languages: nothing runs past the window.

## Web and phone

| | Web | Phone |
|---|---|---|
| Entry, groups and their order | `lib/workforce/sitemap.js` | the same keys |
| Rights to pages | `PageRegistry` through `/auth/me` | the same answer |
| Office, filters, two views | the bar above every page | the bar above every page; filters open in a sheet, the view is chosen beneath the office |
| Turning offices on and off | settings | settings, with pausing, stopping and lifting; a reason is asked where the server asks it |
| Saved views, search | beside the office | the same views, kept by the server; the search of the center and the search of the app both lead into it |
| Why a page stays closed | one sentence for each state | the same sentence for the same state |
| Organisation, employees, colleagues | their pages | the same pages; the tree is an indented list, a move shows first what it would change |
| Virtual Headquarters | the house in three dimensions, moved with the pointer | the same house from the same angle, drawn out of pictures the engine of the web took: the house as its front with its floors to choose, a floor at a time, nearer and further, full screen, day and evening, the round, all houses. People walk where the server says that they moved |
| Beside the picture | the plan and the list, with every act of the picture | the same two; whoever is chosen, their work and its acts stand beneath the picture |
| Who sits where, versions, appearance | on the plan of the floor, their pages | another desk or an exchange out of a list of the free and the taken ones; the versions are read and compared; the appearance is chosen on the same figures and colours |
| Studio, templates | their pages | the same pages; a new employee is three questions, one at a time, and the ten steps of a version are a list, each opened and saved by itself |
| Somebody else wrote meanwhile | what they wrote beside what was typed | the same: what they wrote is shown and what was typed is kept |
| Skills, memory, preferences, common knowledge | their pages | the same pages; the parts of the memory are chosen above the list |
| History, promotion and handing over of an employee | on its page | on its page, in parts as on the web |
| Control tower | what is wrong, the numbers, what comes next, what it rests on | the first things that need somebody are read out, each with its reason, its age and one act; then the same numbers, each opening the list it counts |
| Control tower, all my offices | a table with a row for each office, cards on a narrow screen; `?view=all` in the address | a card for each office with the same numbers, each opening its list in that office |
| The day | the day before and after, by the clock of the office | the same |
| Schedules, one schedule | forms in a window; its next time | setting or moving one is a few questions, one at a time; the next three times are shown before it is kept |
| Health | the troubles, the measures, over all offices for whoever administers | the same, what stands still apart from what rests and is tried again |
| No connection | the pages say that they could not be read | the tower, its lists, the day, the schedules and the health show the last answer with its age, and offer no act on it |
| My work | what waits over all offices, with one act beside each | the same, each with its office |
| Work | the board, the list and one piece of work | the same; the page is read as what it is, who has it, how it stands, what came out and what happened |
| Giving work | a form beside the page | the same questions, one at a time |
| Results | the list and one result, with its file | the same; a table is read row by row |
| Chief of Staff, projects | asking, the plan as a graph or a list, the project | the same; the plan is a list in its order that says what waits for what |
| Messages | boxes, one message with its thread, writing in a form | the same; what a message is about stands above it and opens with one step |
| Meetings | the list, calling one, its minutes | the same; one is called in two steps, and the minutes come before who takes part |
| Talking with an employee | on its page, beside its work | a part of its page; the talk opens in the one conversation of the app, with dictation and reading aloud where the phone has them |
| Quality, reviews, rules | their pages | the same pages; a review is read whole before a verdict is given |
| Performance, models | their pages | the same, with the sample beside every share |
| Advice on the staff | the form it means opens filled in, and what was carried out stands beneath | the same |
| Budgets and costs, approvals, governance, stopping, the trail | their pages | the same pages |
| Older centers and the workforce | who works on it stands on a decision, plan, opportunity, study and officer; a list of tasks says which an employee has, with the work and its result; a result names what it opened there | the same |
| What a project came from | the hour or the event, with its way | the same |
| My assistant | the talk, what waits, the ticks | the same; what a tick changes is saved at the foot of the page |
| Academy, one employee in it, one test | their pages | the same: who may use what because they passed, what waits, each exercise with its reckoning; a test is told to run and may be left |
| Papers | the list, one paper beside its words | the same; a paper is added as a file, a photograph or its words, in three steps, and read, approved and ended on its page |
| Exercises, what has to be known | the list, forms in a window with the books beside | the same; a form is three steps with the books under the answer that is reckoned from them |
| Remarks | the buttons under a result, the list of them | under a result and on the page of its work, in two touches; answering one is a sheet, and one that becomes an exercise goes on in steps |
| Lessons, one lesson | the list, one lesson, its form | the same; one begins from a result or a decision that is over |
| What may be done about a record | on the page | at the foot of the page, in reach of the thumb |

Nothing of the office, who sits where, the appearance, the frame, the settings, the organisation, the employees, the
colleagues, the Studio, the skills, the memory, the work, the results, the projects, the messages, the meetings, the
assistant, the reviews, the performance, the advice, the costs, the tower, the day, the schedules, the health, the
academy and the lessons stays on the web alone.
Only two things may, each with its reason in `workforceWebOnly` (`mobile/lib/ui/screens/workforce/workforce_modules.dart`):
arranging rooms and furniture, which needs a wide surface and a pointer, and long
forms of administration. Furniture is placed to a hand's breadth between walls, ways and doors that all have to be in
sight at once: a floor of twenty metres leaves a metre less than twenty points on a phone, so that a desk is some
fifteen points deep where a finger needs 44, and from nearer nobody sees what they push against. Going back to an earlier version is a step of arranging and stands there
with it; the phone names the page of the web where one looks for it. Every other page of the web stands on the phone. One that comes and is not there yet is named in
`mobile/test/workforce_still_to_come.dart`; the test of the pages fails when one is missing without being named there, or is named there and stands.

On the phone every state has a shape and a word, targets are at least 44 points high, and the pages were drawn in
Arabic and English, light and dark, at 320, 340, 390 and 1000 points, with text up to twice its size.
