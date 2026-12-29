# Pages of the Legal & Compliance Center

Every legal page is a page of one center: one entry in the main menu, one navigation inside it, one
chosen legal entity and one filing period, remembered from page to page. This is how to add one.

## Add a page

1. **The page, on the server.** One row in `app/Domain/Navigation/Pages/LegalPages.php`: its name, its
   address, the permissions it opens with and what it asks the server first:

   ```php
   new Page('legal.closing', '/legal/closing', [P::LEGAL_VIEW], ['legal.closing.periods.index']),
   ```

   `parts:` names a section that needs more, with a name in `lang/{en,ar}/pages.php`. The page opens
   without it, and `<ClosedPart part="…" />` stands in its place. Then `php tools/navigation/table.php`
   writes the table the web is tested with.

2. **Its component.** A child of the `/legal` record in `router.js`, by the same name. No permission is
   written there or in the menu: `/auth/me` says which pages a reader has.

   ```js
   { path: '/legal/closing', name: 'legal.closing', component: () => import('./pages/legal/ClosingPage.vue') },
   ```

   In the menu it is one row of `LEGAL_MODULES` (`lib/legalModules.js`), beside the others of its group:

   ```js
   { to: '/legal/closing', key: 'closing', group: 'audit' },
   ```

3. **Its name**, `legal.modules.closing`, in `i18n/en.js` and `i18n/ar.js`. One to three words: it is
   read in a column 200 pixels wide. The groups already have names.

`legalModules.test.mjs`, `router.test.mjs` and `PageRegistryTest` fail when any of the three is missing.

A link to another page asks `useOpenable()` first, or is an `OpenableLink`: whoever may not open a page is
not shown the way to it. `links.test.mjs` holds that outside the center and on the way out of it.

**The page of one record**, such as `/legal/cases/12`, has no entry in the navigation, which keeps the
longest listed address lit. Its route says which list it belongs to and what it is called on the way
back to it, in words that end "Back to …":

```js
{ path: '/legal/cases/:case(\\d+)', name: 'legal.case', component: () => import('./pages/legal/CasePage.vue'), meta: { within: 'legal.cases', label: 'legal.trail.case' } },
```

`within` may also be `{ name, query }`. A page that only a module's own tabs lead to needs the `label`
and no `within`. A form that writes a record is `passing: true`, and nobody is sent back to it.

### What a search finds

The box in the top bar and the one above the center's navigation ask the same search, which knows the
kinds of legal record from `app/Domain/Legal/Workspace/LegalSearch.php`. A new register joins it there,
with the permission its words cost and the part of the center it belongs to, a trigram index for every
column searched, and a name under `search.groups` on both clients. A kind its reader may not open is not
searched, and the box says so.

A page is found there by its name in either language, before any record. A page of the menu or of the
center's navigation is found without more. One that only tabs lead to joins `PAGES_WITHIN` in
`lib/legalModules.js`, with the keys it is called by, and `legalPagesWithin` on the phone.

### The way back

`LegalPage` draws it above the title of every record, and no page draws its own: the list, then the
page the reader came from. A guard writes that page into the record's address (`?back=/legal`) when a
link is followed, so a reload keeps it; only an address of this application that the reader may open is
drawn; one step is kept and not a chain. The rules are in `lib/legalTrail.js`. Where a record belongs to
somebody, give `LegalPage` a name in `whose`, or `whose` alone for the chosen entity. Give it `within`
(`{ label, query }`) where only the record knows what its list is called or what narrows it. On the
phone the screens stand on each other and the system's own back button does this.

### Letting an adviser in

Somebody from outside the business opens what was assigned to them, and nothing else. The server
answers them from a list (`AdviserDoors`) and writes down every address it refuses, in a log the
business reads. So a page is opened to them only when **everything** it asks for is on that list: give
its row in `app/Domain/Navigation/Pages/LegalPages.php` the part of an engagement it is in (`engagedFor`), and open it once
with an adviser's session, looking for answers of 403 and 422.

- An engagement names parts and opens nothing by itself. A list shows the records that were assigned, and says
  `legal.portal.assigned.none` where there are none. A page that counts over the whole entity is assigned by a
  name of its own: say it in the row of the page (`givenAs`), and ask `auth.opensWhole(name)` before a page of records asks
  for such a figure.
- What the page asks for and an adviser is refused is not asked for: `auth.isFromOutside`. A section
  added later to a page that is open to them is held to the same, and so is every button on it.
- A link that may lead to another part goes through `useOpenable()`, which gives the address back or
  null. Without it the words are drawn and not the link. `ModuleTabs` and `LegalTrail` do this already.
- `api/client.js` names the entity on their requests, so no page has to.
- An engagement can end while its page is open. On any refusal the auth store reads their engagements
  again and `App.vue` leads to the page that says what became of it, so no page has to do that either.

Their own pages are in `components/legal/portal/`, and their routes carry `fromOutside: true`.

## Write the page

```vue
<script setup>
import { computed } from 'vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ResourceState from '../../components/ResourceState.vue';
import { legal as api } from '../../api/endpoints.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const { period } = useFilingPeriod();

const closing = useEntityResource(
    (entity, signal) => api.closing(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);

const rows = computed(() => closing.data.value?.data ?? []);
</script>

<template>
  <LegalPage :title="t('legal.closing.title')" :subtitle="t('legal.closing.subtitle')" entity period>
    <ResourceState :resource="closing">
      …
    </ResourceState>
  </LegalPage>
</template>
```

| Piece | What it is for |
|---|---|
| `LegalPage` | The title and the page's padding. `entity` and `period` draw the two choosers; its content is drawn only once there is an entity. `whose` and `within` serve the way back. Slots: `actions` (beside the title), `choices` (beside the choosers), default. Do not draw your own `PageBody`, `PageHeader`, entity menu or link back. |
| `useEntityResource(loader, also?)` | An answer about the chosen entity. `loader(entityId, signal)` runs again when the entity changes or when `also()` returns something else, and the previous entity's answer is cleared at once. |
| `useRecordResource(loader, also)` | The same for one record of the chosen company, as `/legal/risks/12`. It stays with the company it was opened for. Where another is chosen beside it, the page goes to the register the record is kept in. `useRecordOwner()` is the number of that company alone. |
| `useCompanyResource(loader, also?)` | An answer about the chosen companies, for a page that is not about one entity: `loader(signal)`. |
| `useResource(loader, options?)` | What all of these stand on, and what a page outside the center uses. The reader and the chosen companies are part of its question by themselves: when they change, the answer goes at once, a late one is dropped, and the page asks again. `also` names what a page narrows by itself; until the new answer comes, `isEarlier` is true and `ResourceState` dims what is there. |
| `useLegalEntity()` | `{ entity, entityId, choose }`, when a page needs the entity itself. `?entity=12` in an address opens a page on that entity (see below). |
| `useEntityBooks()` | `{ books, book, choose, closed }`: the books behind the chosen entity, read one set at a time. A company that is not on Odoo keeps its own. Their `id` is null, and a question about them names no `company_id`. `{ onOdoo: true }` leaves them out, for what only Odoo can answer. |
| `useFilingPeriod()` | `{ periods, period, choose }`; a period has `key`, `from` and `to`. |
| `follows` on `LegalPage`, and `useLegalView(follows)` | The country, the activity, the day and the legal form the center is narrowed to (see below). |
| `useLegalList(loader, names, follows, more?)` | A list whose filters live in the address. `{ several: true }` lets it be read over every company at once (see below), and `{ under: 'permit' }` keeps its filters apart from those of the other lists on its page. |
| `useUnsaved(isUnsaved)` | For a page somebody writes on: following a link and closing the window ask first while `isUnsaved()` says there is something to lose. What comes back asks the same for a button that leaves the form. |
| `ResourceState` | Loading, empty, refused, failed and offline, for one resource. Give each region that loads on its own one of these, so that one failure does not blank the page. |

A filter that belongs to one page stays in that page. A choice that two pages share goes into
`stores/filters.js`, never into a second store.

### One country, one activity, one day

A reader chooses a country (or a part of it), an activity and a day once, and every register keeps
them. A page names the parts its answer can be narrowed by, `['place', 'activity', 'day']`, in two
places that must agree: `:follows` on `LegalPage`, which draws the choice in words above the page, and
the loader, which sends them. `form` is the legal form of the companies: it chooses among them, so it
is offered and sent only where the answer is about more than one.

```js
const { view, viewed } = useLegalView(['place', 'day']);
const summary = useCompanyResource((signal) => api.summary(view.value, signal), () => JSON.stringify(view.value));
```

`useLegalList(loader, names, follows)` and `useAcrossEntities(loader, names, follows)` do both the
sending and the asking again, and hand back `view` and `viewed`. A place means that place and
everything inside it, which the server works out (`Jurisdiction::idsWithin`). While `viewed` is true an
empty list says `legal.view.nothing`, because "nothing on record" would be about more than was read.
A page whose answer cannot be narrowed names nothing, and then says nothing about it either: a page
that shows a choice it does not send lies about every row in it. `legalView.test.mjs` holds the two
together, and holds the handset to the same parts.

### Every company at once

The chooser of the legal entity offers "All companies I may open" to whoever may read several together
(`reports.view_combined`). A page whose list the server answers over all of them says `several` on
`LegalPage` and `{ several: true }` to `useLegalList`, and its loader is then given `'all'` in place of a
number; `listOf()` in `api/endpoints.js` turns that into the address over several. Any other page goes
on showing one company, and the chooser says so by itself.

Nothing is added up across companies, whatever it is counted in. So where `every` is true:

- each row names its company (`withCompany` puts the column in) and opens under it (`underItsCompany`);
- the figures above the list give way to `EachCompany`, a line a company with its own counts;
- what is read of one company only, such as an exposure or a form that writes, rests
  (`useEntityResource(…, { alone: true })`) and a sentence says where it is.

`?entity=all` in the address asks for it and grants nothing: the server checks the permission and the
companies again.

### An address that names an entity or a company's books

`?entity=12`, `?company=9` and `/legal/entities/12` all say whose records the page is about, and that
may be a company the reader has not chosen at the top. The frame settles it before the page is drawn
(`composables/useNamedEntity.js` in `LegalCenter.vue`): one of the entity's companies is brought into
view and the reader is told, or the page says that they cannot open it. So a page never moves the
companies itself, never looks for the entity a second time, and never shows another one in its place.
On the phone `legalLink` and `OfEntity` do the same.

## Draw what it says

How each kind of page is built — a register, a record, a paper, a date, a form, a dialog — and which part draws it is
in `docs/design/pages/legal.md`. In short: one day or one figure answers the page's question (`DayLead`,
`layout/LeadArea`), a list stands in a `LegalRegister`, a record in one `layout/Sheet`. A grid of equal cards has not
decided what the page is about.

| Piece | What it is for |
|---|---|
| `layout/LeadArea` | `label`, `metric`, `kind` (`money`, `count`, `percent`), `facts`: the figure, its own reason when there is none, and what it is made of beside it. Slots: `acts`, `change` (under the figure), `beside` (what is confirmed wrong, on the signal). |
| `DayLead` | The day that comes next with the weight of a figure, how far off it is, and what is due on it. |
| `LegalRegister` | A list from `useLegalList`: its count, the few that want somebody, the lenses, the bar, the rows, the pager and the way to its report. |
| `DueDay`, `NameCell` | The last cell of a row and the first. |
| `useUsualState`, `useQuietColumns`, `NoneIn` | What most rows share, a column every row agrees on, companies with nothing: said once under the rows. |
| `FigureStrip` | `figures: [{ key, label, metric, kind?, signed?, to?, tone?, note? }]` in one bordered region. A reason several figures share is printed once. `to` links a count to what it counts; `tone` colours a figure that is not nought. `basis` prints what each estimate rests on. |
| `PageSection` | A quiet heading (`title`, `subtitle`, slot `actions`) over the region it names. `framed` when that region is a `DataTable`. |
| `FigureValue` | One figure in a table cell or a sentence, with its currency, its estimate mark or "Not available". |
| `ExplainNotes` | How the figures are worked out, closed until asked: the notes a payload sends with every answer. A reason a figure is missing today does not go here. |
| `RatesTable`, `ContestedRules` | The approved rates in force over a period, and the rules that two versions both claim. |
| `ReportLink` | The way from a register to its own report in the report centre: `report` (what that centre calls it) and `of`, which is `company` or `every` where the register is somebody's. It brings whoever is read here into view there, and is not drawn for a reader who may not open that centre. |

A metric the server sent goes to these pieces whole. Do not read its `value`, choose its decimals or
write "Not available" in a page.

## Test it

Open the page and read it. `testing/openPage.mjs` mounts a real page through the app's own routes,
guard, stores and request layer, with no browser; `testing/legal.mjs` has the answers every page of
this center needs.

```js
const page = await openPage('/legal/closing', {
    answers: { '/legal/entities': legalEntities(), '/legal/entities/1/closing': answer, 'POST /legal/closings': (request) => created },
    locale: 'ar',                    // English without it
    permissions: ['legal.view'],     // the owner without it
    selected: [1],                   // of the companies the reader holds; all of them without it
});

assert.match(page.text(), /…/);                     // a line to each block, figures as they are printed
assert.deepEqual(page.driftingFigures(), []);       // nothing an Arabic sentence would rearrange
await page.fill('Filing period', '2026-Q3');
await page.click('Save');
assert.deepEqual(page.asked.at(-1).body, { … });
await page.choose([2]);                             // other companies at the top
assert.deepEqual(page.toasts(), ['Now showing …']); // what was said in passing
page.close();                                       // fails if a request went unanswered
```

A test that opens a page on an entity answers `/legal/entities` for the companies chosen and for
`entities[]=12`, the entity asked for by its number whichever companies are chosen.

An answer may be a function that returns `new Response('{}', { status: 403 })`. A Vue warning fails
the test. `pages/legal/taxPages.test.mjs` is a worked example: figures, refusals, a reader without a
permission, a failure and its retry, and Arabic.

## Before handing a page over

- A reader without the permission for a figure sees that it is withheld, a reader of an entity with
  no linked company sees that there are no books, and neither sees a zero.
- Dates go through `formatDate` and `formatDateRange`, money through `MoneyText`, counts through
  `formatNumber`, and a figure inside an Arabic sentence through `isolateFigures`.
- Look at it: Arabic and English, light and dark, desktop and phone
  (`tools/screens/live.mjs`), and against `.claude/skills/premier-ui-excellence/SKILL.md`.
