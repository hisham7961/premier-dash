<script setup>
/* The opportunities one beneath the other: where each stands, its place in the order with what is known, and what comes next. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChanceFilters from './ChanceFilters.vue';
import ChanceLook from './ChanceLook.vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, priorityOf, STAGE_TONES } from '../../../lib/strategy/chances.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

defineProps({ mayWrite: { type: Boolean, default: false } });
const { t, locale } = useI18n();
const { isNarrowed: isOneCountry } = useStrategyView();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const list = useStrategyList((ask, params) => ask('/opportunities', params), ['stage', 'type', 'whose', 'words', 'sort']);
const { resource, meta, set, clear } = list;
const isNarrowed = computed(() => list.isNarrowed.value || isOneCountry.value);
const columns = computed(() => [['name', { primary: true, prose: true }], ['stage'], ['priority', { prose: true }], ['next', { prose: true }], ['owner']].map(([key, more]) => ({ key, label: word(`columns.${key}`), ...more })));
const rows = computed(() => list.rows.value.map((one) => ({
    id: one.id, one, name: inLocale(one, 'title', locale.value), stage: labelOf(one.stage, locale.value), priority: priorityOf(one.score, { t, locale: locale.value }),
    about: formatFacts([labelOf(one.type, locale.value), one.country ? countryName(one.country, locale.value) : null, one.reopened ? word('reopened') : null].filter(Boolean), locale.value),
    blockers: sentencesOf(one.blockers, locale.value), owner: one.owner?.name ?? word('nobodyYet'),
    next: one.next_step ? asWritten(one.next_step) : word('noStep'), on: one.deferred_until ? word('deferred', { day: day(one.deferred_until) }) : one.next_step ? day(one.next_step_on) : null,
})));
</script>

<template>
  <ChanceLook v-if="meta" :look="meta.look" :may-ask="mayWrite" @asked="resource.load()" />
  <CenterRegion :title="word('list')" :resource="resource" :rows="6" :withheld="(answer) => answer.meta.withheld">
    <ChanceFilters :list="list" with-stages />
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="(row) => `/strategy/pipeline/${row.id}`">
      <template #cell-name="{ row }"><OpenableLink class="name" :to="`/strategy/pipeline/${row.id}`"><bdi>{{ row.name }}</bdi></OpenableLink><span class="line">{{ row.about }}</span></template>
      <template #cell-stage="{ row }"><StatusChip :tone="STAGE_TONES[row.one.stage.value] ?? 'neutral'" :label="row.stage" /></template>
      <template #cell-priority="{ row }"><span class="wide">{{ isolateFigures(row.priority) }}</span><span v-for="line in row.blockers" :key="line" class="line line--bad">{{ isolateFigures(line) }}</span></template>
      <template #cell-next="{ row }"><span class="wide">{{ isolateFigures(row.next) }}</span><span v-if="row.on" class="line">{{ row.on }}</span></template>
    </DataTable>
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="clear()">{{ word('showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.name { font-weight: 600; color: var(--brand-ink); text-decoration: none; overflow-wrap: anywhere; }
.wide { display: block; }
.line { display: block; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.line--bad { color: var(--danger-text); }
</style>
