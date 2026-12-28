<script setup>
/* The rows of an account that came and were not taken in: why, in words, and what can be done about each. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ of: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.refused.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/refused-rows', { state: 'open', ...own, ...props.of }), ['state'], { under: 'rows', also: () => JSON.stringify(props.of) });
const { rows, meta, filters, set } = list;
const states = computed(() => ['open', 'played', 'given_up'].map((value) => ({ value, label: t(`enterprise.center.refused.states.${value}`) })));
const isOpen = computed(() => (filters.value.state || 'open') === 'open');
const playable = computed(() => rows.value.filter(({ may }) => may.includes('play')));
const columns = computed(() => [
    { key: 'row', label: word('row'), primary: true }, { key: 'why', label: word('why') }, { key: 'times', label: word('times') },
    ...(rows.value.some(({ may }) => may.length > 0) ? [{ key: 'act', label: '', nothing: ({ may }) => may.length === 0 }] : []),
]);
const why = (row) => (row.field === null ? say(row.why, locale.value) : `${say(row.field_label, locale.value) ?? `\u2068${row.field}\u2069`}: ${say(row.why, locale.value)}`);

const dialog = useDialog(list.resource.load);
const play = (some) => dialog.ask({ title: word(some.length === 1 ? 'play' : 'playAll'), action: word('play'), said: word('played'), fields: [], send: () => api.post('/refused-rows/play', { ids: some.map(({ id }) => id) }) });
const leave = (row) => dialog.ask({
    title: word('leaveTitle', { row: row.key ?? word('noKey') }), body: word('leaveSays'), action: word('leave'), said: word('left'),
    fields: [{ key: 'why', type: 'long', label: t('enterprise.center.whyLabel'), hint: t('enterprise.center.whyHint'), required: true, wide: true }], send: (body) => api.post(`/refused-rows/${row.id}/give-up`, body),
});
</script>

<template>
  <div class="refused">
    <p class="says">{{ word('subtitle') }}{{ isOpen && rows.length > 0 ? ` ${word('todo')}` : '' }}</p>
    <FilterBar>
      <UiField :label="word('state')" for-id="rows-state"><UiSelect id="rows-state" :model-value="filters.state || 'open'" :options="states" @update:model-value="set({ state: $event === 'open' ? '' : $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="word(isOpen ? 'none' : 'noneFits')" />
      <template v-else>
        <div v-if="isOpen && playable.length > 1"><UiButton size="sm" @click="play(playable)">{{ word('playAll') }}</UiButton></div>
        <DataTable :columns="columns" :rows="rows" framed>
          <template #cell-row="{ row }"><bdi class="name">{{ row.key ?? word('noKey') }}</bdi><span class="line quiet">{{ say(row.dataset, locale) }}, <bdi>{{ row.source.name }}</bdi></span></template>
          <template #cell-why="{ row }">{{ isolateFigures(why(row)) }}<span v-if="row.ended_at" class="line quiet">{{ isolateFigures(word('ended', { name: row.ended_by?.name ?? '', at: formatDateTime(row.ended_at, locale), why: row.ended_why ?? '' })) }}</span></template>
          <template #cell-times="{ row }">{{ isolateFigures(tn('enterprise.center.refused.timesN', row.times, { n: formatNumber(row.times, { locale }) })) }}<span class="line quiet">{{ isolateFigures(word('last', { at: formatDateTime(row.last_at, locale) })) }}</span></template>
          <template #cell-act="{ row }">
            <UiButton v-if="row.may.includes('play')" size="sm" variant="ghost" @click="play([row])">{{ word('play') }}</UiButton>
            <UiButton v-if="row.may.includes('give_up')" size="sm" variant="ghost" @click="leave(row)">{{ word('leave') }}</UiButton>
          </template>
        </DataTable>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" />
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.refused { display: grid; gap: var(--space-3); }
.says { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.name { font-weight: 500; overflow-wrap: anywhere; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { color: var(--text-muted); }
</style>
