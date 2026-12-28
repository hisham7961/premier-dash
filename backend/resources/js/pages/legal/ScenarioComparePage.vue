<script setup>
/*
 * Scenarios side by side, line by line.
 *
 * Nothing here is ranked: fewer duties may only mean a place with fewer rules on file, which is why
 * what is not known stands in the same table as what is.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FigureValue from '../../components/FigureValue.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StateBlock from '../../components/StateBlock.vue';
import { simulations as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { sayFiguresAreSupposed } from '../../composables/useEstimates.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { formatDate, formatList } from '../../lib/format.js';
import { counted, inLanguage, nameIn } from '../../lib/legalRisk.js';
import { placeName } from '../../lib/legalPlaces.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
sayFiguresAreSupposed();

const asked = computed(() => String(route.params.scenarios ?? '').split(',').map(Number).filter((id) => Number.isInteger(id) && id > 0));
const matrix = useCompanyResource((signal) => (asked.value.length < 2 ? Promise.resolve({ data: null }) : api.compare(asked.value, signal)), () => asked.value.join());

const data = computed(() => matrix.data.value?.data ?? null);
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);

const metricOf = (cell) => (typeof cell === 'number' ? counted(cell) : cell);
/** A line nobody has an answer to says so once, beneath, and not in every cell. */
const answered = computed(() => data.value.rows.filter(({ cells }) => cells.some((cell) => metricOf(cell).state !== 'unavailable')));

/** The lines in their order, with those that count one thing together under its name. */
const blocks = computed(() => {
    const found = [];

    for (const row of answered.value) {
        if (found.at(-1)?.group !== row.group) found.push({ group: row.group, name: row.group ? inLanguage(locale.value, data.value.groups[row.group].en, data.value.groups[row.group].ar) : null, rows: [] });
        found.at(-1).rows.push(row);
    }

    return found;
});
const unanswered = computed(() => data.value.rows.filter((row) => !answered.value.includes(row)));

const notes = computed(() => [
    ...answered.value.flatMap((row) => figureNotes(
        row.cells.map((cell, at) => ({ label: nameIn(data.value.scenarios[at].name), metric: metricOf(cell) })),
        { t, locale: locale.value },
    ).map(({ text, labels }) => t('legal.scenario.side.missing', { what: words(row, 'label'), scenarios: formatList(labels, locale.value), why: text }))),
    ...answered.value.filter((row) => row.why_not).map((row) => `${words(row, 'label')}: ${words(row, 'why_not')}`),
    unanswered.value.length > 0 && t('legal.scenario.side.nowhere', { lines: formatList(unanswered.value.map((row) => words(row, 'label')), locale.value) }),
].filter(Boolean));

const under = (scenario) => [
    words(scenario, 'scenario_type_label'),
    formatList(scenario.places.map((place) => nameIn(placeName(place, locale.value))), locale.value),
    t('legal.scenario.side.rulesOf', { date: formatDate(scenario.definition.as_of, locale.value) }),
];
</script>

<template>
  <LegalPage :title="t('legal.scenario.side.title')" :subtitle="t('legal.scenario.side.subtitle')">
    <StateBlock v-if="asked.length < 2" state="empty" :title="t('legal.scenario.side.none')" :body="t('legal.scenario.chooseTwo')" :retryable="false" />
    <RecordState v-else :resource="matrix" :title="t('legal.scenario.side.gone')" :body="t('legal.scenario.notHereBody')">
      <template v-if="data">
        <div class="side">
          <table class="side__table" :style="{ '--columns': data.scenarios.length }">
            <caption class="sr-only">{{ t('legal.scenario.side.title') }}</caption>
            <thead>
              <tr>
                <th scope="col" class="side__line">{{ t('legal.scenario.side.line') }}</th>
                <th v-for="scenario in data.scenarios" :key="scenario.id" scope="col">
                  <router-link :to="{ name: 'legal.scenario', params: { scenario: scenario.id } }" class="side__name">{{ nameIn(scenario.name) }}</router-link>
                  <span v-for="line in under(scenario)" :key="line" class="side__under">{{ isolateFigures(line) }}</span>
                </th>
              </tr>
            </thead>
            <tbody v-for="(block, index) in blocks" :key="index">
              <tr v-if="block.name" class="side__group">
                <th :colspan="data.scenarios.length + 1" scope="rowgroup">{{ block.name }}</th>
              </tr>
              <tr v-for="row in block.rows" :key="row.key">
                <th scope="row" class="side__line">{{ words(row, 'label') }}</th>
                <td v-for="(cell, at) in row.cells" :key="data.scenarios[at].id">
                  <span class="side__of" aria-hidden="true">{{ nameIn(data.scenarios[at].name) }}</span>
                  <span class="side__figure" :class="{ 'side__figure--nought': cell === 0 }"><FigureValue :metric="metricOf(cell)" :kind="row.kind" /></span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ListNotes :notes="notes" />
        <p class="notice">{{ words(data, 'note') }}</p>
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.side { overflow-x: auto; background: var(--surface); border-radius: var(--radius-lg); }
.side__table { width: 100%; min-width: calc(13rem + var(--columns) * 12rem); border-collapse: collapse; table-layout: fixed; }
th, td { padding: var(--space-3) var(--space-4); text-align: start; vertical-align: top; }
thead th { border-block-end: 1px solid var(--border); font-weight: 400; }
thead .side__line { width: 13rem; vertical-align: bottom; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
tbody tr + tr > *, tbody + tbody tr:first-child > * { border-block-start: 1px solid var(--border); }
.side__group th { padding-block: var(--space-4) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.side__group + tr > * { border-block-start: 0; }
tbody .side__line { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.side__name { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.side__name:hover { color: var(--brand-ink); text-decoration: underline; }
.side__under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.side__of { display: none; }
.side__figure { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; }
.side__figure--nought { font-weight: 400; color: var(--text-muted); }
.notice {
    margin: 0;
    padding: var(--space-3) var(--space-4);
    max-width: 60rem;
    font-size: var(--type-1);
    line-height: var(--leading-read);
    color: var(--text);
    background: var(--surface);
    border-radius: var(--radius-md);
}

/* Columns do not fit a phone: each line stands as a block, and names the scenario beside its figure. */
@media (max-width: 640px) {
    .side { overflow: visible; background: none; border: 0; }
    .side__table { min-width: 0; }
    .side__table, tbody, tr, th, td { display: block; }
    thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    tbody tr { margin-block-end: var(--space-2); padding-block: var(--space-1) var(--space-2); background: var(--surface); border-radius: var(--radius-lg); }
    tbody tr + tr > *, tbody + tbody tr:first-child > * { border-block-start: 0; }
    .side__group { margin-block: var(--space-3) var(--space-1); padding: 0; background: none; border: 0; }
    .side__group th { padding: 0 var(--space-1); font-size: var(--type-1); }
    tbody .side__line { padding: var(--space-3) var(--space-4) var(--space-1); font-size: var(--type-2); }
    td { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); padding: var(--space-2) var(--space-4); }
    .side__of { display: block; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
    .side__figure { flex: none; max-width: 55%; text-align: end; }
}
</style>
