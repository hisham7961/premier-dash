# The Strategic Intelligence Center: where everything is, on the web and on the phone

Both clients show the same pages under the same names, in the same groups and the same order. This file says
how somebody gets there and what every page has around it. The web is described first; what the phone does
otherwise is said where it differs.

## How somebody gets there

- **One entry.** The side menu of the web holds one entry, "Strategic Intelligence Center", in a group of its
  own under the legal center. It opens the first page its reader may open: the control tower, where they may.
- **Inside.** Pages stand in seven groups. A page its reader may not open is not offered, and a group with
  nothing left in it is not drawn. The map is `backend/resources/js/lib/strategy/sitemap.js`; a page of a piece
  is listed in `lib/strategy/pages/<piece>.js` and takes the place the map gives it.
- **Search.** The box in the center's own navigation finds its records for the company in view, grouped by
  kind, and its pages by name.
- **Work that lives elsewhere.** Legal work stays in the legal center, and orders, products, invoices and
  payments open where they always did. The center leads there and does not repeat them.

| Group | Page | Address | What it answers |
|---|---|---|---|
| Overview | Control tower | `/strategy` | What needs attention today, over everything the reader may see |
|  | Portfolio | `/strategy/portfolio` | The companies beside one another |
|  | Health | `/strategy/health` | How sound the business is, and what that is made of |
|  | Coverage | `/strategy/coverage` | What is known, what is missing and what has gone out of date |
|  | Daily briefing | `/strategy/briefing` | What is new since yesterday |
| Our business and brands | Onboarding | `/strategy/onboarding` | What the center still has to be told, and the questions for it |
|  | Knowledge | `/strategy/knowledge` | What is known about the company, each statement with what it rests on |
|  | Digital assets | `/strategy/assets` | Our sites, shops and accounts, and whether they are ours for certain |
|  | Brands | `/strategy/brands` | Our brands and what each stands for |
| Market intelligence | Research | `/strategy/research` | Questions put to public sources, and what came of them |
|  | Finds | `/strategy/finds` | Who and what was found outside, how well it fits, and what was decided about it |
|  | Expansion | `/strategy/expansion` | Places and activities that could be entered, with what the legal center says of them |
|  | Markets | `/strategy/markets` | A country, a category and its demand |
|  | Gaps | `/strategy/gaps` | What a market asks for and nobody offers |
|  | Competitors | `/strategy/competitors` | Who competes with us, and in what |
|  | Comparisons | `/strategy/comparisons` | Us and them, side by side |
|  | Changes | `/strategy/changes` | What changed at them, and when it was seen |
|  | Presence | `/strategy/presence` | How we and they show up in public |
|  | Channels | `/strategy/channels` | Where is sold and spoken |
|  | Reputation | `/strategy/reputation` | What is said in public |
|  | Brand score | `/strategy/brand-score` | The score of a brand and its parts |
|  | Watchlists | `/strategy/watchlists` | What is looked at again, and how often |
| Opportunities and strategy | Pipeline | `/strategy/pipeline` | Opportunities and the step each is at |
|  | Papers | `/strategy/papers` | The study behind an opportunity |
|  | Partners | `/strategy/partners` | Whom it could be done with |
|  | Plans | `/strategy/plans` | Strategies and their versions |
|  | Objectives | `/strategy/objectives` | What is to be reached, and how far it is |
|  | Initiatives | `/strategy/initiatives` | The work that leads there |
|  | Analyses | `/strategy/analyses` | The analyses a plan rests on |
|  | Uses of capital | `/strategy/capital-options` | What the company would use money for, what it takes and what became of it |
| Business Autopilot | Guardians | `/strategy/guardians` | What is watched, and by which rule |
|  | Incidents | `/strategy/incidents` | What was found, and what was done about it |
|  | Forecasts | `/strategy/forecasts` | What is expected, within which bounds |
|  | Remediation | `/strategy/remediation` | Repairs that are proposed, approved and checked |
| Executive management | War room | `/strategy/war-room` | One matter in view of everybody it concerns |
|  | Decisions | `/strategy/decisions` | What waits for a decision, and what was decided |
|  | Executive office | `/strategy/office` | Tasks, meetings and follow-up |
|  | Briefings | `/strategy/briefings` | Briefings that were written, by day and week |
|  | Accountability | `/strategy/accountability` | Who took on what, and what became of it |
| AI and administration | Workspace | `/strategy/workspace` | Questions about one company, and what was asked about it before |
|  | Strategy adviser | `/strategy/officer` | How it stands, what it did day by day, what it may do and its mandate |
|  | Sources | `/strategy/sources` | The public pages that are read, and by which rules |
|  | Budget | `/strategy/budget` | What research may cost, and what it did |
|  | Settings and permissions | `/strategy/settings` | Whether the center is on, for whom, and by which figures |

A record stands behind its page and under its address, such as `/strategy/brands/12`. A page is in the
navigation once its piece lists it; until then its address leads to the first page the reader may open. Pages
with a place here have exactly this address, and `lib/strategy/center.test.mjs` holds this table to the map.

## What every page has around it

- **Above it.** The company and the days in view, the filters the page takes, and the saved views.
- **On it.** Its answer first and the detail under it. Every figure says its days, where it comes from and as
  of when. What is not known is said to be, and is never shown as nought.
- **Beside a statement.** Whether it is on record, stated, seen in public, estimated or not known; how
  confident it is and why; and what it rests on, for and against, in a sheet of its own.
- **Beside a score.** Its parts and their weights, how much of what counts is known, and what stands in the way
  even when the score is high.
- **Beside a chart.** Its unit and days, a sentence saying what it shows, the same figures as a list, and how
  to read it, folded.
- **Lists.** Search, filters and pages are answered by the server and stand in the address.
- **An act.** Who may not do something is told why. An act that needs approval asks for it in the approvals
  there are already, and is carried out only after them.
- **Waiting, empty, withheld, offline, failed, out of date.** Each is said in the same words on every page, and
  one part of a page that fails leaves the others standing.

The parts are those of `backend/resources/js/components/strategy/`; what each takes is in the README there.

## What is in view

- **Company.** One company is chosen above the page, among those its reader holds. One they hold in part is
  named with the reason and not opened. The companies of Odoo behind the chosen one come into view in the rest
  of the application as well.
- **Several companies.** Only by asking for it, on a page that can compare, with the permission for it. What
  was chosen elsewhere never adds companies to a comparison.
- **Filters.** Days, activity, brand, product, category, market, country, tax and currency. A page shows those
  it takes. What belongs to one company, such as a brand, is dropped when another is chosen.
- **The address.** Company, days and filters stand in it, so a page can be reloaded, handed on and gone back
  to. It gives no access: every address asks for its rights again, and the server asks again for each answer.
- **Late answers.** An answer about the company that was left is dropped, whenever it arrives.
- **Saved views.** A page and what it is narrowed to, under a name. They belong to one person and one company.

## What stands there while no page can

| State | What is said |
|---|---|
| The companies are being read, or could not be | Loading, no connection, or that it failed, with a way to try again |
| No company is open to the reader | That, and who can change it |
| The center is off | That it is off, and where to turn it on for whoever may |
| It is off for this company | The same, by the company's name |
| The company is held in part | Which company, and that all its books are needed |
| The address names a company that is not theirs | That it cannot be opened, and the way to their own |

The settings and the pages about the whole center open without a company, and the settings also while the
center is off, because it is turned on there.

## Languages and screens

English and Arabic are written for both clients in `backend/resources/js/i18n/strategy/` and
`mobile/lib/l10n/strategy/`, one file for each piece. On a narrow screen the groups open as a sheet, and tables
become cards. Light, dark and the setting of the device are followed, and so is the wish for less movement.

## What the phone does otherwise

One entry of the menu leads into the center there too, and a page of it is listed in
`mobile/lib/ui/screens/strategy/pages/<piece>.dart`. `strategy_frame_test.dart` compares that list with the web's,
and `reader_pages_test.dart` the addresses with the table of the server.

| What | On the web | On the phone |
| --- | --- | --- |
| Navigation | A list beside the page | A line at the top that says where you are and opens the list of all groups |
| Company | A list above the page | The first line of the card above the page |
| Several companies | A dialog with ticks | A sheet with ticks |
| What a page is narrowed to | A dialog | A sheet, taken up only by its button |
| Saved views | Kept, opened, deleted | Kept, opened, deleted, the same ones |
| Search | Records of the company in view, and pages by name | The same |
| Tables | Tables | Rows that open, or a card for each when things are compared |
| Fields of points and grids | Drawn, with a table | Drawn, with the list under them |
| Settings | Switches, reasons, permissions in words | The same |
| Several companies side by side | A table with a column for each company | A card for each company, or a line for each fact with every company beneath it. What is known of none of them stands folded, each with its reason |
| The control tower of several companies | A table with a column for each company, all four questions under one another | A card for each company, one question at a time, with what presses at any of them first. The same lines stand on every card, and what is said leads to its page as it does there |
| The control tower on a dashboard | What presses at each company | The same, with the button into the center under it |
| Asking on about a brief | A conversation inside the page of the meeting | The assistant's own page, opened from the meeting, about that company and the days of the brief. It is the same conversation, and what stands in it can be read while the assistant is not ready |
| The workspace | The conversation inside the page, with the questions to begin with | The questions and what was asked before on the page; the conversation is the assistant's own page, opened from there with the company in view. Without a model or the right it can be read and not written in |
| Another day of the adviser, an earlier mandate | Opened in the place of the last day, or in its row | A page of its own under the same address. An earlier mandate stands there word for word |
| The law that is looked for by itself | Parts of the page of official sources, chosen above it | Pages of their own, opened from the page of official sources; what one company wants opens from its legal officer as well |

### What stays on the web

Only forms of administration may, each named in `strategyWebOnly` (`strategy_modules.dart`) with its reason. The
test of the frame fails where a page is on the web alone and nothing says why. There is none at present.

Of a page that the phone has, a part can stay on the web as well: a form with many fields, or a file that is matched
column by column. The page on the phone says so where somebody would look for it.

| Page | Stays on the web | Why |
| --- | --- | --- |
| Knowledge | Files that are brought: their columns, their rows, the papers read into statements | Columns are matched against a table beside them, and the file is on a computer |
| Brands, brand, products | Entering and changing a brand, a product, a price, a role and its proof | Long forms that are filled in from papers |
| Sources and research | Setting up a search service with its key, price and limits; entering a list of one's own | A key is copied out of the contract with the service, and an address out of a browser |
| One site | Its rules: pace, days its words are kept, closed parts | A dozen fields that are weighed against the terms of the site |
| Research budget and use | Asking for a budget and setting one; the limits of free reading; ceilings over several companies | Seventeen fields that depend on one another, fifteen limits in one table. Answering, taking back and ending a budget, and every pause, are on the phone |
| Competitors | Entering what one saw oneself: an item, a price with its terms, a campaign, a claim or a rating | Eight to twelve fields that are copied from a page or a receipt beside them. Everything else, the terms their prices are read by and the pages that are followed included, is on both |
| One channel | Bringing the statistics of the account: figures or comments | The table is exported from the account on a computer and is a file there. What came of each table that was brought is on both |
| Digital assets | Entering and changing an address or a name | The address is copied out of a browser |
| Decision | Writing how far a question reaches, its options with their money and levers, what is assumed and what counts for how much | Several options are weighed beside one another, and the money of one is a table of lines over months. All of it is read on the phone |
| One guardian | What it looks for: how sensitive it is, its days, the questions it leaves out and their limits | Every limit is weighed against the usual one beside it. How it watches, a look now and the change the center suggests are on the phone |
| Plans, one plan | Beginning a plan and writing it: its frame, themes, goals, work, calculation, assumptions and risks; linking a record to a part of it, also from the page of an incident | Parts that are weighed against one another, up to twenty fields each. A draft out of a question, a new version, handing in, approving, refusing, taking back, leaving and ending, a step, a count, a task and setting a review aside are on the phone |
| One plan: the work on its months | The bars over the months | The list says the same in words, as it does on the web for a screen reader |
| Analyses, one analysis | Beginning one, changing a point, and points of shares, places, scenarios and capital | Figures that are copied out of a paper together with their source. A point of strengths, surroundings and forces is added on the phone, and suggestions are kept or left out |
| Markets, one market | Adding a market and changing what it is; entering and replacing a number; costs and trying a price | A dozen fields that depend on the kind of market. A number is copied out of a report with its definition, its years and its address. What somebody said is written down on both |
| Expansion, one paper | Writing and revising a paper, and trying other numbers on it | Its lines are a table with a column for each month |
| Partners, one partner | Adding a business and describing it; bringing a paper an answer rests on | What it handles, its risks and its contact are copied from its own pages, and the file is on a computer. The papers that are there are listed on both |
| Opportunity | Judging a side of it, with a range, a list of risks and the evidence behind it; joining it to one that is found by its name | Twelve forms, each with rows of its own, and evidence that is chosen out of what is kept |
| Feasibility papers | Writing a paper and a new version of it | It is written part by part over the figures the server works out after each part, and kept only at the end |
| Uses of capital | Writing one and changing it: its amount, or the plan it is worked out from, and what it rests on | The amounts come out of offers and papers, or out of a plan by months that is made on the web |
| Strategy adviser | Writing a new mandate | Eleven duties, four limits, quiet hours and the people who hear are weighed beside one another. Every line of one is read on the phone, and it is approved, refused or taken back there |
| What is written down over several companies | Writing a what if or an arrangement between companies, and changing what stands in any record | A choice for every company and every option beside one another. A choice of companies and an order are kept, renamed, moved on and set aside on both, and options are tied and untied on both |

A statement is added, corrected, confirmed, refused, withdrawn and asked about on both, and brands, products and
addresses are confirmed, refused, archived and brought back on both. A market is followed and set aside, a gap is
entered and judged, a paper on going in is made ready and its open points are given out as tasks, and the ten points
of a partner are answered on both. An opportunity is written down, moved on, put off, turned down, approved with the
password, refused and taken back on both, and so are its next step, its tasks, its evidence, the figures somebody
counted and what was learned. Of two opportunities the center shows as the same, a person says on both which goes on.
A paper is read on both and taken along as a file.

What a way out of an incident costs is written down, changed and taken back on both, as the word of whoever says it.
The warehouse behind an offer is looked into beside a market on both, only once somebody asks. The whole history of
something watched, and everything that was ever left out, is read on both, a page at a time.

Nothing of the control tower, the briefings and the executive office stays on the web. A brief is taken along as a file
through the phone's own sheet, and a rhythm is turned on and off on its line while its hour and days are set on a sheet.

Nothing of research, finds, watchlists and coverage stays on the web. On the phone research is asked for on a sheet and
its words are shown on the page before anything leaves, what is followed stands with now and before under each other,
and research that is under way is read again only while its page is the one in view.

Of the board everything else is on both: what waits is acknowledged, put off, taken and made a question; a request is
read in full and approved, refused or taken back; a question is asked, handed on, chosen on, brought to the board, sent,
put off, begun, closed and opened again; a meeting is read with its voices, facts and open points, judged and put into
words; outcomes, lessons and what is told as less sure are answered. What the research found is a file on both.

From the settings of the center the web also leads to the companies and their books and to the providers of AI.
Both are set up on the web alone, as before.

### Android and iOS

Both are built from one code, and nothing in the center asks which of the two it runs on.

| What | Android | iOS |
| --- | --- | --- |
| Refreshing in the background | None. A page is asked again when it is opened, pulled down, or its company or filters change | The same |
| Notices | In the list of notices of the app. A message on the lock screen needs the Firebase app of the installation and its library in the app, neither of which is there yet | The same, and an APNs key in the Firebase project |
| Files | Kept in the cache of the app and handed over by the share sheet | The same. The cache is left out of the backups of the phone |
| Going back | The gesture or button of the system | The swipe from the edge |

A figure of a brief opens the page of finance with its companies and its days on both. No choice of companies is
stored by that, and whoever may not bring those companies into view together is offered no such way. What was said of a party that became another one, what somebody answered before a question was asked
again and the plans an incident led to are told on both.

A notice that names a page of the center opens it on both, after the rights and the companies of the reader are
asked for again.
