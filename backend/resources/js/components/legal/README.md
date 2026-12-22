# Pages of the Legal & Compliance Center

Every legal page is a page of one center: one entry in the main menu, one navigation inside it, one
chosen legal entity and one filing period, remembered from page to page. This is how to add one.

## Add a page

1. **Route.** A child of the `/legal` record in `router.js`, with its whole address, a name, and its
   own permission:

   ```js
   { path: '/legal/closing', name: 'legal.closing', component: () => import('./pages/legal/ClosingPage.vue'), meta: { permission: 'legal.view' } },
   ```

2. **Navigation.** One row in `LEGAL_MODULES` (`lib/legalModules.js`), beside the others of its
   group and with the same permission the route asks for:

   ```js
   { to: '/legal/closing', key: 'closing', group: 'audit', permission: ['legal.view'] },
   ```

3. **Its name**, `legal.modules.closing`, in `i18n/en.js` and `i18n/ar.js`. One to three words: it is
   read in a column 200 pixels wide. The groups already have names.

`legalModules.test.mjs` fails when any of the three is missing. A detail page, such as
`/legal/cases/12`, needs only its route: the navigation keeps the longest listed address lit.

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
| `LegalPage` | The title and the page's padding. `entity` and `period` draw the two choosers; its content is drawn only once there is an entity. Slots: `actions` (beside the title), `choices` (beside the choosers), default. Do not draw your own `PageBody`, `PageHeader` or entity menu. |
| `useEntityResource(loader, also?)` | An answer about the chosen entity. `loader(entityId, signal)` runs again when the entity changes or when `also()` returns something else, and the previous entity's answer is cleared at once. |
| `useCompanyResource(loader, also?)` | An answer about the chosen companies, for a page that is not about one entity: `loader(signal)`. |
| `useLegalEntity()` | `{ entity, entityId, choose }`, when a page needs the entity itself. `?entity=12` in an address opens a page on that entity. |
| `useFilingPeriod()` | `{ periods, period, choose }`; a period has `key`, `from` and `to`. |
| `ResourceState` | Loading, empty, refused, failed and offline, for one resource. Give each region that loads on its own one of these, so that one failure does not blank the page. |

A filter that belongs to one page stays in that page. A choice that two pages share goes into
`stores/filters.js`, never into a second store.

## Before handing a page over

- A reader without the permission for a figure sees that it is withheld, a reader of an entity with
  no linked company sees that there are no books, and neither sees a zero.
- Dates go through `formatDate` and `formatDateRange`, money through `MoneyText`, counts through
  `formatNumber`, and a figure inside an Arabic sentence through `isolateFigures`.
- Look at it: Arabic and English, light and dark, desktop and phone
  (`tools/screens/live.mjs`), and against `.claude/skills/premier-ui-excellence/SKILL.md`.
