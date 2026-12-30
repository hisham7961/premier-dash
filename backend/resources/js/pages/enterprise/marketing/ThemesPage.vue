<script setup>
/*
 * What each creative is about (T3 register), in a word of the company. The platforms neither tell it nor see it.
 *
 * **The question.** Of every creative that ran, which of them nobody has said anything about?
 *
 * **What leads.** How many creatives there are, and on the signal how many carry no word yet — the only thing here
 * anybody has to do. Both are the server's own counts, and `without` is a filter the endpoint already takes.
 *
 * **What moves.** The two narrowings that stood as a select become lenses. A table still holds the rows, because
 * creatives are compared rather than worked through one at a time, but a column every row agrees on — one account,
 * one format — is said once under the count instead of twenty-five times down the grid (`lib/sameForAll`). The
 * search stays in the bar.
 */
import { computed, watch } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import { listOver } from '../../../composables/centerList.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useComing } from '../../../composables/useComing.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { sameForAll } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const word = (key, values) => t(`enterprise.marketing.themes.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/creative-themes', own), ['search', 'without']);
const { rows, meta, filters, set } = list;
const known = computed(() => list.resource.data.value?.themes ?? []);
const mayWrite = computed(() => useAuthStore().can('enterprise.improve'));
const dialog = useDialog(list.resource.load);
const creatives = computed(() => rows.value.map((one) => ({ ...one, id: `${one.source}:${one.key}` })));
const COLUMNS = computed(() => [
    { key: 'headline', label: word('creative'), primary: true },
    { key: 'account', label: word('account') },
    { key: 'format', label: word('format') },
    { key: 'theme', label: word('theme') },
    ...(mayWrite.value ? [{ key: 'act', label: '' }] : []),
]);

const formatOf = (row) => word(`formats.${row.format ?? 'unknown'}`);

/*
 * The columns that still tell the rows apart, and the lines for the ones that do not.
 *
 * The account and the format repeat down a page of creatives of one campaign, and a column that says the same thing
 * twenty-five times takes a sixth of the width to say nothing. The theme never leaves, because the whole page is
 * about which creatives have one.
 */
const grid = computed(() => sameForAll(COLUMNS.value, creatives.value, {
    of: (row, key) => (key === 'format' ? formatOf(row) : row[key]),
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
    keep: (column) => ['theme', 'act'].includes(column.key),
}));

/* How many carry no word yet: the server's own count, under the filter the endpoint takes. */
const none = useEnterpriseResource((ask) => ask('/creative-themes', { without: 1, per_page: 1 }));
const noneCount = computed(() => none.data.value?.meta?.total ?? null);
const isComing = useComing(none);
watch(() => list.resource.data.value, () => none.load(), { immediate: true });

const on = computed(() => (filters.without === '1' ? 'without' : 'all'));
const lenses = computed(() => [
    { key: 'all', label: word('lensAll'), held: null },
    { key: 'without', label: word('withoutOne'), held: null },
]);
const choose = (key) => set({ without: key === 'without' ? '1' : '' });

const notes = computed(() => [word('subtitle'), ...grid.value.forAll]);
const say = (one) => dialog.ask({
    title: word('say'), action: t('app.save'), body: word('means'), said: word('kept'), held: { theme: one.theme ?? '' },
    fields: [{ key: 'theme', type: 'text', label: word('theme'), hint: word('hint'), options: known.value.map((value) => ({ value, label: value })), wide: true }],
    send: ({ theme }) => api.put('/creative-themes', { source: one.source, creatives: [one.key], theme: theme ?? null }),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.marketing.pages.themes')">
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0 && !list.isNarrowed.value" :text="word('nothing')">{{ word('subtitle') }}</NothingYet>
      <Register
        v-else
        :label="word('noun')"
        :noun="word('noun')"
        :held="meta?.total ?? rows.length"
        :notes="notes"
        :exception="{ key: 'without', label: word('withoutOne'), held: noneCount, lens: 'without' }"
        :awaits="isComing"
        :lenses="lenses"
        :on="on"
        @lens="choose"
      >
        <template #bar>
          <FilterBar>
            <SearchField id="themes-search" :label="word('search')" :model-value="filters.search" @update:model-value="set({ search: $event })" />
          </FilterBar>
        </template>

        <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneInLens')" :retryable="false" />
        <DataTable v-else :columns="grid.columns" :rows="creatives">
          <template #cell-headline="{ row }"><bdi class="name">{{ row.headline ?? row.key }}</bdi></template>
          <template #cell-account="{ row }"><bdi>{{ row.account }}</bdi></template>
          <template #cell-format="{ row }">{{ formatOf(row) }}</template>
          <template #cell-theme="{ row }"><bdi v-if="row.theme">{{ row.theme }}</bdi><span v-else class="none">{{ word('notSaid') }}</span></template>
          <template #cell-act="{ row }"><UiButton size="sm" variant="secondary" :aria-label="`${word(row.theme ? 'changeIt' : 'say')}: ${row.headline ?? row.key}`" @click="say(row)">{{ word(row.theme ? 'changeIt' : 'say') }}</UiButton></template>
        </DataTable>

        <template v-if="meta && meta.last_page > 1" #foot>
          <TablePager :meta="meta" @page="(page) => set({ page })" />
        </template>
      </Register>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { overflow-wrap: anywhere; }
.none { font-size: var(--type-1); color: var(--text-muted); }
</style>
