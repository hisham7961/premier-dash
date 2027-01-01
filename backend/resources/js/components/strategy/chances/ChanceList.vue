<script setup>
/*
 * The opportunities one beneath the other: where each stands, its place in the order with what is known, and what comes next in whose hands.
 * What most of them have in common, that they were only found, that nobody has them, how much is known and why they have no score, is said once under them.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChanceFilters from './ChanceFilters.vue';
import DataTable from '../../DataTable.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingHere from '../NothingHere.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, priorityOf, STAGE_TONES } from '../../../lib/strategy/chances.js';
import { pointsOf, sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useUsualState } from '../../../composables/useUsualState.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const list = useStrategyList((ask, params) => ask('/opportunities', params), ['stage', 'type', 'whose', 'words', 'sort'], { opens: { stage: 'all' } });
const { resource, meta, set } = list;
const columns = computed(() => [['name', { primary: true, prose: true }], ['stage', { beside: true, nothing: (row) => !isSaid(row) }], ['priority', { figure: true, nothing: isUsual }], ['next', { prose: true, nothing: (row) => row.next === null }]].map(([key, more]) => ({ key, label: word(`columns.${key}`), ...more })));
const rows = computed(() => list.rows.value.map((one) => ({
    id: one.id, one, name: inLocale(one, 'title', locale.value), state: labelOf(one.stage, locale.value), tone: STAGE_TONES[one.stage.value] ?? 'neutral',
    value: pointsOf(one.score.value, locale.value), known: shareOf(one.score.coverage, locale.value), priority: priorityOf(one.score, { t, locale: locale.value }),
    about: formatFacts([labelOf(one.type, locale.value), one.country ? countryName(one.country, locale.value) : null, one.reopened ? word('reopened') : null].filter(Boolean), locale.value),
    blockers: sentencesOf(one.blockers, locale.value), next: one.next_step ? asWritten(one.next_step) : one.owner || one.deferred_until ? word('noStep') : null,
    with: formatFacts([one.owner ? asWritten(one.owner.name) : one.next_step || one.deferred_until ? word('nobodyYet') : null, one.deferred_until ? word('deferred', { day: day(one.deferred_until) }) : one.next_step ? day(one.next_step_on) : null].filter(Boolean), locale.value),
})));
/** A row whose place in the order says no more than the lines under the list. */
const isUsual = (row) => row.value === null && row.priority === unscored.value && row.known === usualKnown.value && row.blockers.length === 0;
const { isSaid, usual } = useUsualState(() => rows.value);
const unscored = computed(() => theUsual(rows.value.filter(({ value }) => value === null).map(({ priority }) => priority)));
/** How much is known of most of them: a row says only a share that differs. */
const usualKnown = computed(() => theUsual(rows.value.map(({ known }) => known)));
const notes = computed(() => [...usual.value, usualKnown.value ? word('usualKnown', { share: usualKnown.value }) : null, unscored.value ? word('usualScore', { what: unscored.value }) : null, rows.value.some(({ next }) => next === null) ? word('usualNext') : null].filter(Boolean));
</script>

<template>
  <div class="bar"><slot /><ChanceFilters :list="list" with-stages /></div>
  <CenterRegion quiet :title="word('list')" :resource="resource" :rows="6" :withheld="(answer) => answer.meta.withheld">
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="(row) => `/strategy/pipeline/${row.id}`">
      <template #cell-name="{ row }"><OpenableLink class="name" :to="`/strategy/pipeline/${row.id}`"><bdi>{{ row.name }}</bdi></OpenableLink><span class="line">{{ row.about }}</span></template>
      <template #cell-stage="{ row }"><StatusChip v-if="isSaid(row)" :tone="row.tone" :label="row.state" /><span v-else class="sr-only">{{ row.state }}</span></template>
      <template #cell-priority="{ row }">
        <span aria-hidden="true"><b v-if="row.value !== null" class="value">{{ row.value }}</b><span v-if="row.known !== usualKnown" class="line">{{ isolateFigures(word('known', { share: row.known })) }}</span></span><span class="sr-only">{{ isolateFigures(row.priority) }}</span>
        <span v-if="row.value === null && row.priority !== unscored" class="line" aria-hidden="true">{{ isolateFigures(row.priority) }}</span>
        <span v-for="line in row.blockers" :key="line" class="line line--bad">{{ isolateFigures(line) }}</span>
      </template>
      <template #cell-next="{ row }"><template v-if="row.next"><span class="wide">{{ isolateFigures(row.next) }}</span><span class="line">{{ isolateFigures(row.with) }}</span></template><span v-else class="sr-only">{{ word('noStep') }}, {{ word('nobodyYet') }}</span></template>
    </DataTable>
    <NothingHere v-else :list="list" :none="word('none')" :opens-with="word('stages.open')" />
    <ListNotes v-if="rows.length > 0" :notes="notes" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.bar > :last-child { flex: 1 1 24rem; min-width: 0; }
.name { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.value { display: block; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.wide { display: block; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.line--bad { color: var(--critical); }
@media (max-width: 720px) { .value, .value + .line { text-align: end; } }
</style>
