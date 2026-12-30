<script setup>
/*
 * The rows of an account that came and were not taken in. Rows that wait for the same reason are mended together, so the reason
 * leads and its rows stand under it, each with how often it came and what can be done about it.
 */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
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
const why = (row) => (row.field === null ? say(row.why, locale.value) : `${say(row.field_label, locale.value) ?? `\u2068${row.field}\u2069`}: ${say(row.why, locale.value)}`);
/** One group for each reason of one kind of data out of one source, in the order the server gave its first row. */
const groups = computed(() => {
    const all = new Map();
    for (const row of rows.value) {
        const key = [row.why?.code ?? row.why?.en, row.field, row.dataset?.code, row.source.id].join('|');
        all.set(key, [...all.get(key) ?? [], row]);
    }

    return [...all].map(([key, its]) => ({ key, first: its[0], rows: its, playable: its.filter(({ may }) => may.includes('play')) }));
});
const called = (row) => row.key ?? word('noKey');

const dialog = useDialog(list.resource.load);
const play = (some) => dialog.ask({ title: word(some.length === 1 ? 'play' : 'playAll'), about: inOneLine(some.map(called), locale.value), note: some.length === 1 ? why(some[0]) : null, action: word('play'), said: word('played'), fields: [], send: () => api.post('/refused-rows/play', { ids: some.map(({ id }) => id) }) });
const leave = (row) => dialog.ask({
    title: word('leaveTitle', { row: called(row) }), about: say(row.dataset, locale.value), note: why(row), body: word('leaveSays'), action: word('leave'), said: word('left'),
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
        <section v-for="one in groups" :key="one.key" class="group">
          <header>
            <h3>{{ isolateFigures(why(one.first)) }}</h3>
            <p class="quiet">{{ say(one.first.dataset, locale) }}, <bdi>{{ one.first.source.name }}</bdi></p>
            <UiButton v-if="isOpen && groups.length > 1 && one.playable.length > 1" size="sm" variant="ghost" :aria-label="calledBy(word('playAll'), why(one.first))" @click="play(one.playable)">{{ word('playAll') }}</UiButton>
          </header>
          <ul>
            <li v-for="row in one.rows" :key="row.id">
              <span class="row"><bdi class="name">{{ called(row) }}</bdi><span class="quiet">{{ isolateFigures(tn('enterprise.center.refused.timesN', row.times, { n: formatNumber(row.times, { locale }) })) }}, {{ isolateFigures(word('last', { at: formatDateTime(row.last_at, locale) })) }}</span><span v-if="row.ended_at" class="quiet ended">{{ isolateFigures(word('ended', { name: row.ended_by?.name ?? '', at: formatDateTime(row.ended_at, locale), why: row.ended_why ?? '' })) }}</span></span>
              <span v-if="row.may.length > 0" class="acts">
                <UiButton v-if="row.may.includes('play')" size="sm" variant="ghost" :aria-label="calledBy(word('play'), called(row))" @click="play([row])">{{ word('play') }}</UiButton>
                <UiButton v-if="row.may.includes('give_up')" size="sm" variant="ghost" :aria-label="calledBy(word('leave'), called(row))" @click="leave(row)">{{ word('leave') }}</UiButton>
              </span>
            </li>
          </ul>
        </section>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" />
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.refused { display: grid; gap: var(--space-4); }
.says { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.group { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.7fr); gap: var(--space-3) var(--space-6); padding-block: var(--space-4); }
.group h3 { margin: 0 0 var(--space-1); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.group p { margin: 0 0 var(--space-2); }
.group ul { display: grid; margin: 0; padding: 0; list-style: none; }
.group li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); padding: var(--space-1) var(--space-3); border-radius: var(--corner-small); }
.group li:nth-child(odd) { background: var(--up); }
.row { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); min-inline-size: 0; }
.name { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ended { flex-basis: 100%; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
@media (max-width: 1000px) { .group { grid-template-columns: minmax(0, 1fr); } }
</style>
