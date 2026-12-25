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
| Office, filters, two views | the bar above every page | to be entered by the piece that builds the phone |
| Turning offices on and off | settings | to be entered by the piece that builds the phone |
