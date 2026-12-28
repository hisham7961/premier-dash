<script setup>
/*
 * What each kind of event sets off in a company, from which severity on, and the choice of whoever administers it.
 *
 * The page is asked one thing: has anybody here changed what an event sets off? That answer stood in a column saying "As
 * usual" on every row, which is where an answer goes to hide. It is now said once over the table, and a row carries a
 * word only where this company chose otherwise. What an event sets off was one line for each choice, so a kind with four
 * followed acts made its row four times as tall as its neighbour; the acts are one sentence in the order the server gave
 * them. No kind, no act, no severity and no way to change one is dropped.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.rules.${key}`, values);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/event-follows'));
const now = computed(() => answer.data.value ?? null);
const mayChoose = computed(() => now.value?.may.includes('choose') ?? false);
const sets = (row) => row.follows.map((code) => say(now.value.choices.find((one) => one.code === code), locale.value));
const grave = (code) => say(now.value.severities.find((one) => one.code === code), locale.value);
const rows = computed(() => (now.value?.data ?? []).map((one) => ({
    ...one,
    id: one.type.code,
    sets: one.follows.length === 0 ? word('nothing') : formatList(sets(one), locale.value),
    whose: word(one.is_chosen ? 'chosen' : 'usual'),
})));

/** Whether this company chose otherwise is the whole question of the page, and it is said once over the table. */
const COLUMNS = [{ key: 'kind', label: word('kind') }, { key: 'sets', label: word('sets') }, { key: 'from', label: word('from') }, { key: 'whose', label: word('whose') }];
const grid = computed(() => sameForAll(COLUMNS, rows.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => (column.key !== 'whose' ? null : t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value })),
}));
const isQuiet = (row) => isUsual(row.whose, grid.value.usual.whose);
const hasWhose = computed(() => grid.value.columns.some(({ key }) => key === 'whose'));
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
const chosen = computed(() => rows.value.filter(({ is_chosen: it }) => it).length);
const finding = computed(() => (rows.value.length === 0 ? null
    : word(chosen.value === 0 ? 'allUsual' : 'someChosen', { n: formatNumber(rows.value.length, { locale: locale.value }), chosen: formatNumber(chosen.value, { locale: locale.value }) })));

const dialog = useDialog(answer.load);
const address = (row) => `/event-follows/${row.type.code}`;
const change = (row) => dialog.ask({
    title: word('title', { what: say(row.type, locale.value) }), action: word('save'), said: word('saved'), held: { follows: row.follows, from: row.from },
    fields: [
        { key: 'follows', type: 'several', label: word('pick'), options: now.value.choices.map((one) => ({ value: one.code, label: say(one, locale.value) })), wide: true },
        { key: 'from', type: 'choice', required: true, label: word('from'), hint: word('fromHint'), options: now.value.severities.map((one) => ({ value: one.code, label: say(one, locale.value) })) },
    ],
    send: (body) => api.put(address(row), { follows: body.follows ?? [], from: body.from }),
});
const back = (row) => dialog.ask({ title: word('title', { what: say(row.type, locale.value) }), action: word('back'), body: word('backMeans'), said: word('saved'), send: () => api.put(address(row), { follows: null }) });
const columns = computed(() => [
    { key: 'kind', width: '30%', label: word('kind'), primary: true },
    { key: 'sets', width: '38%', label: word('sets') },
    { key: 'from', width: '16%', label: word('from') },
    ...(hasWhose.value ? [{ key: 'whose', width: '16%', label: word('whose'), nothing: (row) => isQuiet(row) }] : []),
    ...(mayChoose.value ? [{ key: 'act', width: '16%', label: '', align: 'end' }] : []),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.hub.pages.follows')" :subtitle="word('subtitle')">
    <ResourceState :resource="answer" :rows="10">
      <LeadArea v-if="rows.length > 0" :label="word('kindsFact')" :metric="{ state: 'ok', value: rows.length }" kind="count"
                :facts="chosen > 0 ? [{ key: 'chosen', label: word('chosen'), metric: { state: 'ok', value: chosen }, kind: 'count' }] : []">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <Sheet :title="word('kind')" :notes="forAll">
        <SheetPart flush>
          <DataTable :columns="columns" :rows="rows">
            <template #cell-kind="{ row }"><span class="name">{{ say(row.type, locale) }}</span><span class="quiet">{{ word('usually', { severity: say(row.usually, locale) }) }}</span></template>
            <template #cell-sets="{ row }"><span :class="row.follows.length === 0 ? 'quiet' : null">{{ row.sets }}</span></template>
            <template #cell-from="{ row }">{{ row.follows.length === 0 ? '' : grave(row.from) }}</template>
            <!--
                Where a kind follows the usual rule, the line over the table has already said so. It is still read out,
                so that whoever hears the page hears every row whole and never an empty cell.
            -->
            <template #cell-whose="{ row }"><span :class="isQuiet(row) ? 'asUsual' : 'quiet'">{{ row.whose }}</span></template>
            <template #cell-act="{ row }">
              <span class="acts"><UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${say(row.type, locale)}`" @click="change(row)">{{ word('change') }}</UiButton>
                <UiButton v-if="row.is_chosen" size="sm" variant="ghost" :aria-label="`${word('back')}: ${say(row.type, locale)}`" @click="back(row)">{{ word('back') }}</UiButton></span>
            </template>
          </DataTable>
        </SheetPart>
      </Sheet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.name { font-weight: 500; }
.quiet { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
