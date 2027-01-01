<script setup>
/*
 * Scenarios side by side. It answers: where do they differ, and what is the same whichever is chosen.
 *
 * Only the lines on which they differ lie beside each other, each scenario a column, and what is counted lies there as beads. A line that reads the same under every
 * one of them is said once, on a block under the table, and so is the day whose rules they were all asked under. Nothing here is
 * ranked: fewer duties may only mean a place with fewer rules on file, which is why a line that is known for one and not for
 * another counts as one on which they differ, and the server's own warning stands under the table.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FigureValue from '../../components/FigureValue.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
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

/** What is counted lies beside its number as beads, so that the columns are weighed before they are read; amounts are not drawn. */
const beadsOf = (cell) => (typeof cell === 'number' && cell <= 24 ? cell : 0);

/** What a cell shows: two that show the same are the same, whatever stands behind them. */
const shown = (cell) => { const metric = metricOf(cell); return JSON.stringify([metric.state, metric.value ?? null, metric.low ?? null, metric.high ?? null, metric.currency ?? null]); };
const alike = (row) => new Set(row.cells.map(shown)).size === 1;
const same = computed(() => answered.value.filter(alike));
const differing = computed(() => answered.value.filter((row) => !alike(row)));

/** The lines on which they differ in their order, with those that count one thing together under its name. */
const blocks = computed(() => {
    const found = [];

    for (const row of differing.value) {
        if (found.at(-1)?.group !== row.group) found.push({ group: row.group, name: row.group ? inLanguage(locale.value, data.value.groups[row.group].en, data.value.groups[row.group].ar) : null, rows: [] });
        found.at(-1).rows.push(row);
    }

    return found;
});
const unanswered = computed(() => data.value.rows.filter((row) => !answered.value.includes(row)));

/** Why a figure is missing stands under the name of its scenario, each reason once with the lines it holds for. */
const missing = computed(() => data.value.scenarios.map((scenario, at) => ({
    id: scenario.id,
    name: nameIn(scenario.name),
    reasons: figureNotes(answered.value.map((row) => ({ label: words(row, 'label'), metric: metricOf(row.cells[at]) })), { t, locale: locale.value }),
})).filter(({ reasons }) => reasons.length > 0));
const notes = computed(() => [
    ...answered.value.filter((row) => row.why_not).map((row) => `${words(row, 'label')}: ${words(row, 'why_not')}`),
    unanswered.value.length > 0 && t('legal.scenario.side.nowhere', { lines: formatList(unanswered.value.map((row) => words(row, 'label')), locale.value) }),
].filter(Boolean));

/** The day whose rules every one of them was asked under, or null where they were asked under different days. */
const oneDay = computed(() => { const days = new Set(data.value.scenarios.map((scenario) => scenario.definition.as_of)); return days.size === 1 ? [...days][0] : null; });
const under = (scenario) => [
    words(scenario, 'scenario_type_label'),
    formatList(scenario.places.map((place) => nameIn(placeName(place, locale.value))), locale.value),
    oneDay.value === null && t('legal.scenario.side.rulesOf', { date: formatDate(scenario.definition.as_of, locale.value) }),
].filter(Boolean);
</script>

<template>
  <LegalPage :title="t('legal.scenario.side.title')" :subtitle="t('legal.scenario.side.subtitle')">
    <StateBlock v-if="asked.length < 2" state="empty" :title="t('legal.scenario.side.none')" :body="t('legal.scenario.chooseTwo')" :retryable="false" />
    <RecordState v-else :resource="matrix" :title="t('legal.scenario.side.gone')" :body="t('legal.scenario.notHereBody')">
      <template v-if="data">
        <div class="beside">
            <Tile rank="lead" class="differ" :title="t('legal.scenario.side.differ')" :wide="12">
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
                      <td v-for="(cell, at) in row.cells" :key="data.scenarios[at].id" :class="row.group ? 'hue-teal' : 'hue-amber'">
                        <span class="side__of" aria-hidden="true">{{ nameIn(data.scenarios[at].name) }}</span>
                        <span class="side__figure" :class="{ 'side__figure--nought': cell === 0, 'side__figure--none': metricOf(cell).state === 'unavailable', 'side__figure--counted': beadsOf(cell) > 0 }"><FigureValue :metric="metricOf(cell)" :kind="row.kind" /></span>
                        <span v-if="beadsOf(cell) > 0" class="side__beads" aria-hidden="true"><i v-for="one in beadsOf(cell)" :key="one" /></span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p v-if="differing.length === 0" class="differ__none">{{ t('legal.scenario.side.noDifference') }}</p>
              <p class="differ__note">{{ words(data, 'note') }}</p>
            </Tile>
            <Tile hue="sky" :title="t('legal.scenario.side.same')" :wide="12">
              <dl class="same">
                <div v-for="row in same" :key="row.key">
                  <dt>{{ words(row, 'label') }}</dt>
                  <dd :class="{ 'same--nought': row.cells[0] === 0 }"><FigureValue :metric="metricOf(row.cells[0])" :kind="row.kind" /></dd>
                </div>
                <div v-if="oneDay">
                  <dt>{{ t('legal.scenario.side.rulesAsked') }}</dt>
                  <dd><bdi>{{ formatDate(oneDay, locale) }}</bdi></dd>
                </div>
              </dl>
              <p v-if="same.length === 0 && !oneDay" class="same__none">{{ t('legal.scenario.side.nothingSame') }}</p>
            </Tile>
        </div>
        <section v-if="missing.length > 0" class="missing" :aria-label="t('legal.scenario.side.why')">
          <h2 class="missing__title">{{ t('legal.scenario.side.why') }}</h2>
          <div class="missing__each">
            <div v-for="one in missing" :key="one.id">
              <h3><bdi>{{ one.name }}</bdi></h3>
              <p v-for="reason in one.reasons" :key="reason.text">{{ isolateFigures(reason.text) }} <span v-for="line in reason.labels" :key="line">{{ line }}</span></p>
            </div>
          </div>
        </section>
        <ListNotes :notes="notes" />
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.beside { display: grid; gap: var(--space-3); min-inline-size: 0; }
.differ :deep(.tile__body) { display: flex; flex-direction: column; gap: var(--space-5); }
.side { overflow-x: auto; min-inline-size: 0; }
.side__table { inline-size: 100%; min-inline-size: calc(11rem + var(--columns) * 9rem); border-collapse: collapse; table-layout: fixed; }
th, td { padding: var(--space-3) var(--space-3); text-align: start; vertical-align: top; }
th:first-child, td:first-child { padding-inline-start: 0; }
thead th { padding-block-start: 0; font-weight: var(--weight-text); }
thead .side__line { inline-size: 11rem; vertical-align: bottom; font-size: var(--type-1); color: var(--text-2); }
tbody tr > * { border-block-start: 1px solid var(--line); }
.side__group th { padding-block: var(--space-4) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text-2); }
.side__group + tr > * { border-block-start: 0; }
tbody .side__line { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text); }
.side__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.side__name:hover { text-decoration: underline; }
.side__under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.side__of { display: none; }
.side__figure { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.side__figure--nought { font-weight: var(--weight-text); color: var(--text-3); }
.side__figure--none { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.side__figure--counted { display: inline-block; min-inline-size: 2.4ch; }
.side__beads { display: inline-flex; flex-wrap: wrap; gap: var(--space-1); max-inline-size: 15rem; vertical-align: middle; }
.side__beads i { inline-size: 14px; block-size: 14px; border-radius: 50%; background: var(--hue); }
.differ__none { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.differ__note { margin: auto 0 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.same { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-8); margin: 0; }
.same div { display: grid; gap: var(--space-1); }
.same dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.same dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.same dd.same--nought { font-weight: var(--weight-text); }
.missing { display: grid; gap: var(--space-3); padding: var(--space-4) var(--space-5) 0; }
.missing__title { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-2); }
.missing__each { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); gap: var(--space-4) var(--space-7); }
.missing h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.missing p { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.missing span { display: block; color: var(--text-2); }
.same__none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }

/* Columns do not fit a phone: each line stands as a block, and names the scenario beside its figure. */
@media (max-width: 640px) {
    .side { overflow: visible; }
    .side__table { min-inline-size: 0; }
    .side__table, tbody, tr, th, td { display: block; }
    thead { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
    tbody tr { padding-block: var(--space-2); border-block-start: 1px solid var(--line); }
    tbody tr > * { border-block-start: 0; }
    .side__group { padding: 0; border: 0; }
    .side__group th { padding: var(--space-3) 0 0; }
    tbody .side__line { padding: var(--space-1) 0; }
    td { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); padding: var(--space-1) 0; }
    .side__of { display: block; min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
    .side__beads { display: none; }
    .side__figure { flex: none; max-inline-size: 55%; font-size: var(--type-3); text-align: end; }
    .side__figure--none { font-size: var(--type-1); }
}
</style>
