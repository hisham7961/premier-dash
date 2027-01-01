<script setup>
/*
 * The guardians of a company. Who watches leads, drawn from last look to next with what each found; beside it on lime the one incident to begin
 * with. Those that are off are one list, and of the data only what is behind has a row.
 */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GuardFirst from '../../../components/strategy/guard/GuardFirst.vue';
import OpenCounts from '../../../components/strategy/guard/OpenCounts.vue';
import OpenableName from '../../../components/OpenableName.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SeverityChip from '../../../components/strategy/SeverityChip.vue';
import SourceTable from '../../../components/strategy/guard/SourceTable.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import WatchLanes from '../../../components/strategy/guard/WatchLanes.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { guardianAt, openOf, totalOf } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardians.${key}`, values);
const all = useStrategyResource((ask) => ask('/guard'));
const now = computed(() => all.data.value?.data ?? null);
const said = (one) => sentenceOf(one, locale.value);
const begin = computed(() => now.value.begin_with ?? []);
/** Those that do not watch, in one list: what holds of those that look at connected sources is said over it once, and one of our own books among them says so itself. */
const off = computed(() => now.value.guardians.filter((one) => !one.is_on).sort((a, b) => Number(Boolean(b.is_connected)) - Number(Boolean(a.is_connected))));
/** What it found before it was turned off is still open, and is counted with the rest. */
const putOffOf = (some) => tn('strategy.guard.guardians.putOff', totalOf(some), { worst: t(`strategy.parts.severity.${openOf(some)[0].severity}`) });
const isOfSources = computed(() => off.value.some((one) => one.is_connected));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.guardians')" :subtitle="word('subtitle')">
    <ResourceState page :resource="all" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="step" :rows="[760, 200]" @retry="again" /></template>
      <template v-if="now">
        <AlertBanner v-if="!now.is_working" :body="word('paused')" />
        <Gripping v-if="begin.length > 0" class="first" form="step" stacked :wide="8" :rows="[240, 120]">
          <template #lead="{ grips }"><WatchLanes :guard="now" :grips="grips" /></template>
          <template #beside="{ grips }"><GuardFirst :begin-with="begin" :grips="grips" /></template>
          <Tile hue="teal" :title="word('remedies')" :wide="4" to="/strategy/remediation"><p class="going">{{ formatNumber(now.remedies_going, { locale }) }}</p><DotCount :count="now.remedies_going" :lines="2" large /></Tile>
          <Tile :title="word('sources')" :wide="4"><p class="data-note">{{ word('sourcesNote') }}</p><SourceTable :sources="now.sources" /></Tile>
        </Gripping>
        <template v-else>
          <WatchLanes :guard="now" />
          <Tile v-if="now.remedies_going > 0" hue="teal" :title="word('remedies')" :wide="12" to="/strategy/remediation"><p class="going">{{ formatNumber(now.remedies_going, { locale }) }}</p></Tile>
        </template>
        <CenterRegion v-if="now.in_part?.length > 0" :title="word('inPart')" :subtitle="word('inPartNote')">
          <ul class="part">
            <li v-for="one in now.in_part" :key="one.id"><strong>{{ isolateFigures(said(one.title)) }}</strong><SeverityChip :severity="one.severity" /><p>{{ isolateFigures(said(one.said)) }}</p><p>{{ said(one.guardian_name) }}</p></li>
          </ul>
        </CenterRegion>
        <CenterRegion v-if="off.length > 0" :title="word('notWatching')">
          <div class="off">
            <p v-if="isOfSources">{{ word('connectedNote') }}</p>
            <ul><li v-for="one in off" :key="one.key"><OpenableName :to="guardianAt(one.key)">{{ said(one.name) }}</OpenableName><small>{{ said(one.objective) }}</small><small v-if="isOfSources && !one.is_connected">{{ word('ownBooks') }}</small><small v-if="one.looked_at">{{ word('looked', { at: formatDateTime(one.looked_at, locale) }) }}</small><OpenCounts v-if="totalOf(one.open) > 0" :open="one.open" :guardian="one.key" dots /><small v-if="totalOf(one.put_off) > 0">{{ isolateFigures(putOffOf(one.put_off)) }}</small></li></ul>
          </div>
        </CenterRegion>
        <CenterRegion v-if="begin.length === 0" framed :title="word('sources')" :subtitle="word('sourcesNote')"><SourceTable :sources="now.sources" /></CenterRegion>
      </template>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
/* The remedies are as high as their count, and the data under them take what the lanes leave. */
.first > :deep(.gripping__others) { grid-template-rows: auto minmax(min-content, 1fr); }
.going { margin: 0 0 var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; }
.data-note { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.part, .off ul { margin: 0; padding: 0; list-style: none; }
.part li { padding-block: var(--space-3); }
.part strong { margin-inline-end: var(--space-2); }
.part p, .off p { margin: var(--space-1) 0 0; max-width: 70ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* Never more than three beside each other, so that each says what it is for on one line where there is room. */
.off ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, max(17rem, (100% - 2 * var(--space-5)) / 3)), 1fr)); gap: var(--space-4) var(--space-5); margin-block-start: var(--space-4); }
.off li { min-width: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.off small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
</style>
