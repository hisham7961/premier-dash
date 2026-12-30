# Settings, people, permissions and connections

Twenty pages of the web. They are opened for one of four reasons: to see who may do what and since
when, to see what is connected and whether it still answers, to do what waits for somebody, and to
change something and know beforehand what follows from it. Every page of the centre is built from
these four and in this order.

## What holds for the whole centre

1. **What is on, and whether it is well, leads.** The first figure is a count or a state of the
   thing itself. What needs somebody stands on the signal beside it, and only while there is any.
2. **The usual state has no word.** A connection that answers, a rule in use, a period that agrees
   and an account that is active say nothing about it. What is not so stands under the name, in words.
3. **A list and the reading of one thing stand side by side** where the thing has more to say than a
   line: people, roles, recoveries, files, connections, faults, findings, entries of the log, runs.
   On a narrow page the reading takes the place of the list, with the way back over it.
4. **What is written once is folded and says what it stands at**: an address, a key, a waiting time,
   an order of priority. It opens by itself while it is not set or something is wrong in it.
5. **A form asks what decides first.** What saving comes to is one sentence beside its button, and an
   error stands at its field.
6. **An act that cannot be taken back asks once, in the page.** `useAsk` puts the question and
   `AskOnce` draws it: the act by its name, what follows from it beside the button, and two ways out.
   Nothing is sent before it is meant. The browser's own question is not used in the centre.
7. **No right, no second person and no confirmation became less.** Two questions were added: more
   being sent out with a fault, and a rule of a brand being removed.

## What each page answers now

| Page | It answers | What leads |
|---|---|---|
| `settings` | Is my way in safe, and where am I signed in? | Whether the second step is on, over two gates, with the act that puts it on |
| `admin.users` | Who can come in, and who should not or cannot any more? | Everybody as a bead, heaped by role; on lime those without a company or kept out, by name |
| `admin.roles` | What does each role open, and who holds it? | Every role across every part of the house; the column that is pressed is read under it |
| `admin.permissions` | What may this person do, where, and why? | How much opens for the person, and on coral the sensitive permissions they hold, by name |
| `admin.companies` | Which companies are read into the reports? | The accounts of Odoo and the companies that come from each |
| `admin.odoo` | What is connected, does it answer, what waits for me? | The accounts, and on the signal the keys that end or were refused |
| `admin.sync` | Does everything arrive on time, and what stops the rest? | How many data sets are on time, and the one cause that stops the others |
| `admin.integrations` | What leaves for somebody else's service, and was it proven? | How far each service has come: set up, turned on, proven; the next step of the one that needs somebody is on the signal |
| `admin.ai` | Can the assistant answer, what does it cost, what may leave? | Whether it answers, what is in the way, what was spent of the limit |
| `admin.benchmarks` | Which model answers how well? | How many questions a model answered right, over a field for each kind; the runs under it, the start beside it |
| `admin.dataQuality` | What is wrong in the data, and which figures does it spoil? | The conditions that need somebody, on the signal |
| `admin.reconciliation` | Where does Premier say something else than Odoo? | The comparisons that disagree, beside whose books and which days |
| `admin.accounts` | Which account has nobody classified? | How many have a category, over a drawer for each category; the next account waits beside it on the signal |
| `admin.brands` | Which products belong to no brand? | A shelf for each brand, and one for the products of none |
| `admin.thresholds` | When does stock count as low, and for what? | The order they are asked in, and beside it what holds where nothing narrower is set |
| `admin.audit` | Who did what, and is this log still whole? | What the last reading of the whole log found, in its own sentence |
| `admin.errors` | What is broken, and what came back? | The faults open now, and on the signal those that came back |
| `admin.files` | Which file was set aside, and must somebody decide? | Whether anything looks at the files, and on lime the one that has waited longest for a decision |
| `admin.recoveries` | Is somebody locked out and waiting? | Whoever waits, by name, with the hours of their recovery |
| `admin.recovery` | How far is it, and whose step is next? | The person, the state and its hours, beside the next step with its acts |

## The drawing of each

A page of the centre leads with one drawing of its own, on the piece that stays black in the light as well. The centre itself is graphite and teal; a colour of a matter stands only where the matter does.

| Page | Drawing | Part |
|---|---|---|
| `settings` | Two gates, the second hatched until it is there | `access/TwoGates.vue` |
| `admin.users` | A bead for each person, heaped by role | `access/PeopleByRole.vue` |
| `admin.roles` | Roles across, parts of the product down, and how much of each part a role opens; in a narrow window a line of marks for each role | `access/RoleMatrix.vue`, `access/RoleStrip.vue` |
| `admin.permissions` | A bead for every right there is: held, held for some companies, held in vain, not held, sensitive | `access/PermissionDots.vue` |
| `admin.companies` | A stream from each account of Odoo to its companies, each in its own colour | `access/Outlets.vue` |
| `admin.integrations` | A track for each service through three steps, whole as far as it has come; on a phone a row that says what it is for, how it stands and since when, and opens | `access/ServiceTracks.vue` |
| `admin.odoo` | A stream to every account, which is chosen by pressing its end: whole, held back, torn, or hatched where nothing is known | `access/Outlets.vue` |
| `admin.sync` | A broad band for each of five matters, as wide as it has data sets, with a bead for each of them | `access/DataLoom.vue` |
| `admin.brands` | A shelf for each brand with a point for each product, and an open shelf for those of none | `access/WhatBelongs.vue` |
| `admin.thresholds` | The levels in the order they are asked in, the narrowest on top, hatched where none is set | `access/WhoIsAsked.vue` |
| `admin.reconciliation` | Two streams, Odoo and Premier, into one ring, which is hatched until somebody has compared | `access/TwoBooks.vue` |
| `admin.benchmarks` | A field for each kind of question, as wide as there are questions of it, filled as far as they were answered right | `access/QuestionField.vue` |
| `admin.dataQuality` | A bead for each finding, heaped by what it came to; the heap that is pressed is the one read below | `access/FoundHeaps.vue` |
| `admin.accounts` | A drawer for each category or role with its accounts in it, hatched while it is empty | `access/MeaningDrawers.vue` |
| `admin.errors` | A bar for each kind of legal work against its limit | `legal/work/LegalWorkHealth.vue` |
| `admin.recoveries`, `admin.recovery` | The hours of a recovery: hatched until the link opens, and now upon it. While nobody waits, the two waits against each other | `recovery/WayBack.vue`, `recovery/WaitGate.vue` |
| `admin.ai` | A gate for each thing that has to be true before a question can be answered; the stream stops at the first that is shut | `access/WayThrough.vue` |
| `admin.files` | The files on their way in, the scanner as a ring they pass, and beneath it a bead for each that was set aside; hatched where nothing scans | `access/Sieve.vue` |
| `admin.audit` | A rope with a seal at every turn: whole, open where nobody has read it through, parted where something was changed | `access/SealedRope.vue` |

The words beside a drawing say what it says; it is not read aloud.

**Before there is anything** a page is as full as after: what leads is drawn as it will be, hatched; beside it on lime stands what is missing and the one act that begins it; and a third piece says how the thing works. No page of the centre is a sentence in an empty window.

**The two pieces that grip** stand in the first window of nearly every page. What is written in the reaching piece stands in its body and not in its foot, for the foot runs under the piece it reaches over. Where a list and the reading beside it lie in a sheet with a heading of its own, `access/InSheet.vue` keeps the margin of the sheet.

## What moved where

| Page | What | From | To |
|---|---|---|---|
| `settings` | Name, language, theme | The first card | One quiet part under what protects the account |
| `admin.users` | Second factor, who gave the password, since when, made by | Columns | The record of the person |
| `admin.users` | What this person may do | Not reachable from here | A link in the record: `/admin/permissions?person=ID` |
| `admin.roles` | The rights of every role | Boxes under each other | The reading of one role, sensitive rights first |
| `admin.permissions` | What was changed and not saved | A line at the end | A bar that stays in sight and lists it |
| `admin.companies` | Name, colour, order, shown | Open fields on each row | One form behind Edit |
| `admin.odoo` | The accounts | A block over the page | The list beside the account |
| `admin.odoo` | Key, host, companies, capabilities, models, protocol, release, address, removal | Eleven framed blocks | Folded parts that each say what they stand at |
| `admin.sync` | The data sets that are behind | A sentence with all their names | The list, those first |
| `admin.sync` | Heavy actions, last run, errors, comparison, what the account does without | Six blocks | Folded parts, open where something is wrong |
| `admin.integrations` | The fields of a service | Open on the page | A dialog behind Set up or Edit |
| `admin.ai` | Address, key, waiting times | The first card | The last part, folded once it is set up |
| `admin.ai` | The order models are asked in | A list to be marked anew at each change | The order on record, to be moved, added to and taken from |
| `admin.benchmarks` | Runs, models, questions | Three tabs | The answer and the start beside each other, the runs under them |
| `admin.dataQuality` | What a finding means, what it touches, what to do | On every card | The reading beside the list |
| `admin.reconciliation` | The periods of a measure | A second table | The reading beside the measures |
| `admin.accounts` | What a category means | On every account, and a list at the end | Under the drawers, for the one that is pressed, and over the accounts it holds |
| `admin.brands` | The number of products of no brand | Under the title | The last shelf, open |
| `admin.thresholds` | The order of precedence | A paragraph | The order of the rows |
| `admin.audit` | Subject, address, what changed | Columns | The reading of the entry |
| `admin.errors` | What can be done with a fault, and the reason | In each row, and under the table | The reading of the fault |
| `admin.files` | Who, when, why | Columns | The reading of the file |
| `admin.files` | The scanner: whether it answers, since when, what waits | The last part | The leading piece, since it decides what the list is worth |
| `admin.recoveries` | What to do when one's own phone is lost | Over the table | A part of the sheet |
| `admin.recoveries` | The rule about waiting | The leading piece | A small piece; it leads only while nobody waits |
| `admin.recovery` | Opened, opens from, has to be agreed by | The facts | The drawing of its hours |
| `admin.users` | Adding somebody | A coloured piece | The row of the pages |
| `admin.users` | The role nearly all of them have | On each row | Once under the list |
| `admin.permissions` | The sensitive permissions somebody holds | A number | By name on coral |
| `admin.audit` | The number of entries, and the latest | A coloured piece | The opening line of the list, and its first row |
| `admin.audit` | The same act several times on end | A row each | One row with how often; the reading holds each of them |
| `admin.files` | What the page is for | A piece | The mark in the head |
| `admin.files` | The file that waits longest | On lime and in the list | On lime |
| `settings` | Linked accounts of Google and Apple | A piece | With the password |

## Left out on purpose

- The short name of a brand in the address (`slug`) is not said: nobody finds a brand by it.
- Deleting a brand that has products is not offered: the server keeps such a brand, and the page says so.
- A service that signs people in has no test button: only a real sign-in proves it, and the page says that.
