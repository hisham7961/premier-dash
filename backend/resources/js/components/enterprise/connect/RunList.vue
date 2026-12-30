<script setup>
/*
 * The readings of an account or of one source: what was read and how, what came, and why one did not come to its end.
 *
 * What came is drawn against the largest reading in sight: new, changed, and what was there already. One that came to its
 * end says no more than that it is in the list; only one that waits, runs, halted or failed carries its state.
 */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { RUN } from '../../../lib/enterprise/connecting.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

/** `{ account }` or `{ source }`, by its number. */
const props = defineProps({ of: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.runs.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/runs', { ...own, ...props.of }), ['state'], { under: 'runs', also: () => JSON.stringify(props.of) });
const { rows, meta, filters, set } = list;
useWhileUnderWay(() => rows.value.some(({ state }) => ['queued', 'running'].includes(state.code)), list.resource.load);

const n = (value) => formatNumber(value, { locale: locale.value });
const STATES = ['queued', 'running', 'whole', 'partial', 'stopped', 'failed'];
const states = computed(() => [{ value: '', label: word('anyState') }, ...STATES.map((value) => ({ value, label: t(`enterprise.center.runs.states.${value}`) }))]);
const came = (row) => {
    const { seen, fresh, changed, refused, gone } = row.rows;
    if (row.state.code === 'queued') return [];

    return [seen === 0 ? word('nothingNew') : word('rows', { seen: n(seen), fresh: n(fresh), changed: n(changed) }), refused > 0 ? tn('enterprise.center.runs.refused', refused, { n: n(refused) }) : null, gone > 0 ? tn('enterprise.center.runs.gone', gone, { n: n(gone) }) : null].filter(Boolean);
};
const daysOf = (row) => (row.from ? [formatDate(row.from, locale.value), row.to ? formatDate(row.to, locale.value) : null].filter(Boolean).join(locale.value === 'ar' ? ' إلى ' : ' to ') : null);
/** Words of the provider that nobody described yet, each with how often it was told. */
const words = (row) => Object.keys(row.unknown.words);
const most = computed(() => Math.max(1, ...rows.value.map((row) => row.rows.seen ?? 0)));
const share = (row, part) => `${((row.rows[part] ?? 0) / most.value) * 100}%`;
/** Who asked, once over them where it is the same person for all. */
const oneAsked = computed(() => { const all = new Set(rows.value.map((row) => row.asked_by?.name ?? null)); return rows.value.length > 1 && all.size === 1 ? [...all][0] : null; });

const dialog = useDialog(list.resource.load);
const stop = (row) => dialog.ask({ title: word('stopTitle'), about: say(row.dataset, locale.value), body: word('stopSays'), action: word('stop'), said: word('stopped'), fields: [], send: () => api.put(`/runs/${row.id}/stop`) });
const goOn = (row) => dialog.ask({ title: word('goOn'), about: say(row.dataset, locale.value), action: word('goOn'), said: word('wentOn'), fields: [], send: () => api.delete(`/runs/${row.id}/stop`) });
</script>

<template>
  <div class="runs">
    <FilterBar><UiField :label="word('state')" for-id="runs-state"><UiSelect id="runs-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField></FilterBar>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ t('enterprise.center.catalogue.showAll') }}</UiButton></NothingYet>
      <template v-else>
        <p v-if="oneAsked" class="quiet">{{ isolateFigures(word('by', { name: asWritten(oneAsked) })) }}</p>
        <ul class="list">
          <li v-for="row in rows" :key="row.id" class="run">
            <div class="run__what">
              <span class="name">{{ say(row.dataset, locale) }}</span>
              <span class="line quiet">{{ say(row.mode, locale) }}<template v-if="daysOf(row)">, {{ isolateFigures(daysOf(row)) }}</template></span>
              <StatusChip v-if="row.state.code !== 'whole'" class="run__state" :tone="RUN[row.state.code] ?? 'neutral'" :label="say(row.state, locale)" /><span v-else class="heard">{{ say(row.state, locale) }}</span>
              <span v-if="row.why" class="line why">{{ say(row.why, locale) }}</span>
            </div>
            <div class="run__came">
              <span v-if="row.rows.seen > 0" class="bar" aria-hidden="true"><i class="bar__whole" :style="{ inlineSize: share(row, 'seen') }"><i class="bar__fresh" :style="{ flexGrow: row.rows.fresh }" /><i class="bar__changed" :style="{ flexGrow: row.rows.changed }" /><i :style="{ flexGrow: Math.max(0, row.rows.seen - row.rows.fresh - row.rows.changed) }" /></i></span>
              <span v-for="line in came(row)" :key="line" class="line">{{ isolateFigures(line) }}</span>
              <span v-if="words(row).length > 0" class="line quiet">{{ isolateFigures(word('unknown', { words: inOneLine(words(row), locale) })) }}</span>
            </div>
            <div class="run__when">
              {{ formatDateTime(row.ended_at ?? row.began_at ?? row.asked_at, locale) }}
              <span v-if="row.asked_by && !oneAsked" class="line quiet">{{ isolateFigures(word('by', { name: asWritten(row.asked_by.name) })) }}</span>
              <span v-if="row.next_at && row.tries > 0" class="line quiet">{{ isolateFigures(word('next', { at: formatDateTime(row.next_at, locale) })) }}</span>
              <UiButton v-if="row.may.includes('stop')" size="sm" variant="ghost" :aria-label="`${word('stop')}: ${say(row.dataset, locale)}`" @click="stop(row)">{{ word('stop') }}</UiButton>
              <UiButton v-if="row.may.includes('go_on')" size="sm" variant="ghost" :aria-label="`${word('goOn')}: ${say(row.dataset, locale)}`" @click="goOn(row)">{{ word('goOn') }}</UiButton>
            </div>
          </li>
        </ul>
        <ul class="key quiet" aria-hidden="true"><li><i class="bar__fresh" />{{ word('key.fresh') }}</li><li><i class="bar__changed" />{{ word('key.changed') }}</li><li><i />{{ word('key.same') }}</li></ul>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" />
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.runs { display: grid; gap: var(--space-4); }
.list { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.run { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.6fr) minmax(0, 11rem); align-items: start; gap: var(--space-1) var(--space-5); font-size: var(--type-2); line-height: var(--leading-body); }
.name { font-weight: var(--weight-name); }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.why { max-width: 44ch; }
.run__when { font-size: var(--type-1); text-align: end; }
.bar { display: block; margin-block: var(--space-2) var(--space-1); }
.bar__whole { display: flex; min-inline-size: 6px; block-size: 10px; overflow: hidden; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--text) 16%, transparent); }
.bar__whole i { flex-basis: 0; }
.bar__fresh { background: var(--teal-hue); }
.bar__changed { background: var(--sky-hue); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); padding: 0; list-style: none; }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); }
.key li:last-child i { background: color-mix(in srgb, var(--text) 16%, transparent); }
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
@media (max-width: 760px) {
  .run { grid-template-columns: minmax(0, 1fr) auto; }
  .run__came { grid-area: 2 / 1 / auto / span 2; }
}
</style>
