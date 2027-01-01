<script setup>
/*
 * What does each kind of event set off here, and has anybody changed it?
 *
 * Every kind is a column and every effect a line of beads, so that what sets off much, little or nothing stands as a shape.
 * Beside it whether this company chose otherwise, and for which kinds. The rows carry the same as ticks, what was changed
 * here first and then the gravest; from which severity on is said once where all agree.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Abacus from '../../../components/marks/Abacus.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import Register from '../../../components/layout/Register.vue';
import UiIcon from '../../../components/UiIcon.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { comma } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { HUE, say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.rules.${key}`, values);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/event-follows'));
const now = computed(() => answer.data.value ?? null);
const mayChoose = computed(() => now.value?.may.includes('choose') ?? false);
const grave = (code) => say(now.value.severities.find((one) => one.code === code), locale.value);
const weight = ({ usually }) => Object.keys(HUE).indexOf(usually.code);
const rows = computed(() => (now.value?.data ?? []).map((one) => ({ ...one, id: one.type.code })).sort((one, other) => Number(other.is_chosen) - Number(one.is_chosen) || weight(other) - weight(one)));
const chosen = computed(() => rows.value.filter(({ is_chosen: it }) => it));
const n = (count) => formatNumber(count, { locale: locale.value });

/** What an event can set off, in the order of the server, and last those of which only a line is written. */
const HUES = { finding: 'teal', brief: 'sky', work: 'orchid' };
const beads = computed(() => [
    ...(now.value?.choices ?? []).map((one) => ({ key: one.code, name: say(one, locale.value), hue: HUES[one.code] ?? 'azure', has: rows.value.filter(({ follows }) => follows.includes(one.code)).map(({ id }) => id) })),
    { key: 'nothing', name: word('nothing'), hue: 'graphite', has: rows.value.filter(({ follows }) => follows.length === 0).map(({ id }) => id) },
].map((one) => ({ ...one, say: n(one.has.length) })));

/** From which severity on: once over the rows where all that set anything off agree. */
const froms = computed(() => [...new Set(rows.value.filter(({ follows }) => follows.length > 0).map(({ from }) => from))]);
const forAll = computed(() => (froms.value.length === 1 ? [isolateFigures(t('enterprise.ground.usualRow', { label: word('from'), value: grave(froms.value[0]) }))] : []));

const dialog = useDialog(answer.load);
const address = (row) => `/event-follows/${row.type.code}`;
const change = (row) => dialog.ask({
    note: word('usually', { severity: say(row.usually, locale.value) }), title: word('title', { what: say(row.type, locale.value) }), action: word('save'), said: word('saved'), held: { follows: row.follows, from: row.from },
    fields: [
        { key: 'follows', type: 'several', label: word('pick'), options: now.value.choices.map((one) => ({ value: one.code, label: say(one, locale.value) })), wide: true },
        { key: 'from', type: 'choice', required: true, label: word('from'), hint: word('fromHint'), options: now.value.severities.map((one) => ({ value: one.code, label: say(one, locale.value) })) },
    ],
    send: (body) => api.put(address(row), { follows: body.follows ?? [], from: body.from }),
});
const back = (row) => dialog.ask({ title: word('title', { what: say(row.type, locale.value) }), action: word('back'), body: word('backMeans'), said: word('saved'), send: () => api.put(address(row), { follows: null }) });
/** On a phone the ticks have no head over them, so what follows is said in words. */
const isNarrow = useNarrow('row');
const sets = (row) => (row.follows.length === 0 ? word('nothing') : formatList(row.follows.map((code) => say(now.value.choices.find((one) => one.code === code), locale.value)), locale.value));
const columns = computed(() => [
    { key: 'kind', width: '32%', label: word('kind'), primary: true },
    ...(isNarrow.value ? [{ key: 'sets', label: word('sets') }] : now.value?.choices ?? []).map((one) => (one.key ? one : { key: one.code, width: '14%', label: say(one, locale.value), nothing: ({ follows }) => !follows.includes(one.code) })),
    ...(froms.value.length > 1 ? [{ key: 'from', width: '12%', label: word('from'), nothing: ({ follows }) => follows.length === 0 }] : []),
    ...(mayChoose.value ? [{ key: 'act', label: '', align: 'end' }] : []),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.hub.pages.follows')" :subtitle="word('subtitle')">
    <ResourceState :resource="answer" :rows="10" page>
      <!-- Where nobody chose otherwise that is the whole answer, and the drawing of the usual rule has the width to itself. -->
      <Tile v-if="rows.length > 0 && chosen.length === 0" rank="lead" :title="word('kindsFact')" :wide="12">
        <p class="whose__says whose__says--all">{{ isolateFigures(word('allUsual', { n: n(rows.length) })) }}</p>
        <Abacus :label="word('sets')" :things="rows.map(({ id }) => ({ key: id }))" :rows="beads" :row="40" />
      </Tile>
      <Gripping v-else-if="rows.length > 0" form="step" :wide="8" :rows="[150, 60]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('kindsFact')" :wide="12" :grips="grips">
            <p class="count"><FigureText :value="rows.length" kind="count" /></p>
            <Abacus :label="word('sets')" :things="rows.map(({ id }) => ({ key: id }))" :rows="beads" :row="40" />
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile hue="graphite" :title="word('whose')" :wide="12" :grips="grips" class="whose">
            <p class="whose__says">{{ isolateFigures(word('someChosen', { n: n(rows.length), chosen: n(chosen.length) })) }}</p>
            <ul class="whose__kinds"><li v-for="row in chosen" :key="row.id"><span>{{ say(row.type, locale) }}</span><UiButton v-if="mayChoose" size="sm" :aria-label="`${word('back')}: ${say(row.type, locale)}`" @click="back(row)">{{ word('back') }}</UiButton></li></ul>
          </Tile>
        </template>
      </Gripping>
      <Register :label="word('kind')" :noun="word('sets')" opening="line" :notes="forAll">
        <DataTable :columns="columns" :rows="rows" framed>
          <template #cell-kind="{ row }">
            <span class="kind"><i :class="`hue-${HUE[row.usually.code]}`" aria-hidden="true" /><span class="name">{{ say(row.type, locale) }}</span>
            <span class="quiet">{{ word('usually', { severity: say(row.usually, locale) }) }}<template v-if="row.is_chosen">{{ comma(locale) }}<b>{{ word('chosen') }}</b></template><template v-if="row.follows.length === 0 && !isNarrow">{{ comma(locale) }}{{ word('nothing') }}</template></span></span>
          </template>
          <template v-for="one in now.choices" :key="one.code" #[`cell-${one.code}`]="{ row }"><span v-if="row.follows.includes(one.code)" class="tick" :class="`hue-${HUES[one.code] ?? 'azure'}`"><UiIcon name="done" :size="20" /><span class="sr-only">{{ say(one, locale) }}</span></span></template>
          <template #cell-sets="{ row }">{{ sets(row) }}</template>
          <template #cell-from="{ row }">{{ row.follows.length === 0 ? '' : grave(row.from) }}</template>
          <template #cell-act="{ row }"><UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${say(row.type, locale)}`" @click="change(row)">{{ word('change') }}</UiButton></template>
        </DataTable>
      </Register>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.count { margin: 0 0 var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.whose__says { margin: var(--space-2) 0 0; max-inline-size: 24ch; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.whose__says--all { max-inline-size: none; margin-block: var(--space-3) var(--space-5); font-size: var(--type-5); text-wrap: balance; }
.whose__kinds { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-2); }
.whose__kinds li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
.kind { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; column-gap: var(--space-2); }
.name { font-weight: var(--weight-name); }
.kind i { inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); background: var(--hue); }
.quiet { display: block; grid-column: 2; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet b { color: var(--text); font-weight: var(--weight-name); }
.tick { display: inline-flex; color: var(--hue); }
</style>
