<script setup>
/*
 * The control tower of the office in view. The open work leads: how much there is, and at which station of its way each piece
 * stands, with the employees that stand there. What waits for this reader grips into it on the lime, and what is wrong stands under
 * that on the hue of what is late. Then the next times along their days, and last what else is so now and what the page rests on.
 * Each number leads to the list it was counted from, and what nobody counts is named and never told as nought.
 */
import { computed } from 'vue';
import ComingLine from './ComingLine.vue';
import DotCount from '../../layout/DotCount.vue';
import LeadArea from '../../layout/LeadArea.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import RestsOn from './RestsOn.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import WorkWay from './WorkWay.vue';
import WrongNow from './WrongNow.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { BENDS, clockStands, elseNow, listOf, todayIn, waitsForYou, wrongIn } from '../../../lib/workforce/ops.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.tower.${key}`, words);
const read = useWorkforceResource((ask) => ask('/tower'));
/** Who stands where. It is asked for besides: where it is not open to this reader, the stations are without faces. */
const staff = useWorkforceResource((ask) => ask('/now'));
const now = computed(() => read.data.value?.data ?? null);
const figures = computed(() => staff.data.value?.data?.figures ?? []);
const counts = computed(() => now.value.counts);
/** What is stuck has its station; it is said here as well only where nothing else is wrong. */
const wrong = computed(() => { const all = wrongIn(counts.value), others = all.filter(({ key }) => key !== 'work.stuck'); return others.length > 0 ? others : all; });
/** While the clock stands no number of what is wrong can be trusted, so that is said before any of them. */
const stands = computed(() => clockStands(now.value.clock, t, locale.value));
/** Words that follow a number elsewhere stand here alone over it, as a name. */
const asName = (words) => words.charAt(0).toUpperCase() + words.slice(1);
const count = (n) => ({ metric: { value: n, state: 'ok' }, kind: 'count' });
/** What it is of, over its number: "approvals for you", bent as the number asks. */
const yours = computed(() => waitsForYou(counts.value).map(({ key, count: n }) => ({ key, n, kind: asName(tn(`workforce.ops.counts.said.${key}`, n)), figure: count(n), to: listOf(key) })));
const facts = computed(() => (counts.value.employees ? ['at_work', 'suspended', 'being_prepared'].filter((key, at) => at === 0 || counts.value.employees[key] > 0).map((key) => ({ key, label: asName(t(`workforce.ops.counts.employees.${key}`)), to: listOf(`employees.${key}`), ...count(counts.value.employees[key]) })) : []));
const beside = computed(() => elseNow(counts.value));
const isNobody = computed(() => figures.value.length === 0 && staff.data.value !== null && !((counts.value.employees?.at_work ?? 0) > 0));
/** Whatever is counted is nought, and nothing is left out of the count. */
const isBare = computed(() => counts.value.work.open === 0 && !(counts.value.work.done_today > 0) && yours.value.length === 0 && wrong.value.length === 0 && now.value.next.length === 0 && now.value.not_counted.length === 0 && beside.value.every(({ counts: some }) => some.every(({ count: n }) => n === 0)));
/** It moves by itself while somebody works, and is asked for again quietly. */
useWhileUnderWay(() => now.value !== null, () => { read.again(); staff.again(); }, 60000);
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="now" class="tower">
      <!-- An office in which nothing is open, done, planned or wrong says so once, and begins. That the clock stands is said right under it. -->
      <template v-if="isBare">
        <NothingYet leads :text="isNobody ? t('workforce.office.nobodyYet') : `${t('workforce.work.board.nothing')}. ${t('workforce.work.board.nothingSays')}`">
          <OpenableLink v-if="isNobody" to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink>
          <OpenableLink to="/workforce/work">{{ t('workforce.work.result.toWork') }}</OpenableLink>
        </NothingYet>
        <p v-if="stands" class="tower__stands" role="alert"><UiIcon name="alert" :size="18" /><span>{{ word('wrong') }} {{ isolateFigures(stands) }}</span></p>
      </template>
      <LeadArea v-else form="step" :rows="[250, 250]" :label="word('work')" :metric="count(counts.work.open).metric" kind="count" :facts="facts">
        <p class="tower__open"><OpenableLink :to="listOf('work.open')">{{ word('openWork') }}</OpenableLink><span v-if="yours.length === 0">{{ word('nothingYours') }}</span></p>
        <WorkWay :counts="counts" :figures="figures" />
        <template v-if="counts.work.done_today > 0" #foot><p class="tower__result"><router-link :to="listOf('work.done_with_a_result')">{{ isolateFigures(tn('workforce.ops.tower.withResult', counts.work.done_with_a_result)) }}</router-link></p></template>
        <template #beside="{ grips }">
          <NeedsYou v-if="yours.length > 0" :title="word('yours')" :items="yours" :nothing="word('nothingYours')" :grips="grips">
            <template #first="{ item }">
              <DotCount :count="item.n" :lines="3" />
              <router-link v-for="other in yours.slice(1)" :key="other.key" :to="other.to" class="tower__also"><span>{{ other.kind }}</span> <strong class="num">{{ formatNumber(other.n, { locale }) }}</strong><DotCount :count="other.n" :lines="1" /></router-link>
            </template>
            <template #acts="{ item }"><UiButton variant="primary" :to="item.to">{{ word('open') }}</UiButton></template>
          </NeedsYou>
          <WrongNow v-else :wrong="wrong" :stands="stands" :grips="grips" />
        </template>
        <!-- With nothing for the reader what is wrong takes that place, and what the office rests on the one under it. -->
        <template #others>
          <WrongNow v-if="yours.length > 0" :wrong="wrong" :stands="stands" />
          <RestsOn v-else :now="now" />
        </template>
      </LeadArea>

      <ComingLine v-if="!isBare && (now.next.length > 0 || !(counts.schedules.due_and_waiting > 0))" :next="now.next" :today="todayIn(read.data.value.meta.zone, new Date(read.data.value.meta.as_of))" />

      <TileGrid>
        <Tile v-if="!isBare" :title="word('now')" :wide="yours.length > 0 ? 7 : 12">
          <dl class="now">
            <div v-for="{ group, counts: some } in beside" :key="group">
              <dt>{{ t(`workforce.ops.counts.groups.${group}`) }}</dt>
              <dd><router-link v-for="one in some" :key="one.key" :to="listOf(one.key)"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong> <span>{{ BENDS.has(one.key) ? tn(`workforce.ops.counts.said.${one.key}`, one.count) : t(`workforce.ops.counts.${one.key}`) }}</span></router-link></dd>
            </div>
            <div v-for="one in now.not_counted" :key="one.group"><dt>{{ t(`workforce.ops.counts.groups.${one.group}`) }}</dt><dd class="now__unknown">{{ saidIn(one.why, locale) }}</dd></div>
          </dl>
        </Tile>
        <RestsOn v-if="isBare || yours.length > 0" :now="now" :wide="isBare ? 12 : 5" />
      </TileGrid>
      <p class="counted" role="status">{{ isolateFigures(word('counted', { when: formatDateTime(read.data.value.meta.as_of, locale) })) }} <OpenableLink to="/workforce/day">{{ word('toDay') }}</OpenableLink></p>
    </div>
  </ResourceState>
</template>

<style scoped>
.tower { display: flex; flex-direction: column; gap: var(--space-2); }
.tower > * { min-width: 0; }
.tower__open, .tower__result, .counted { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.tower__open { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-4); margin-block-end: var(--space-4); }
.tower__open a, .tower__result a, .counted a { display: inline-flex; align-items: center; min-height: 32px; color: var(--text-2); text-decoration-line: underline; text-underline-offset: 3px; }
.tower__stands { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; padding: var(--space-4) var(--space-5); border-radius: var(--corner-tile); background: var(--tile); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
.tower__stands > :first-child { flex: none; color: var(--coral-b); }
.tower__also { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-1) var(--space-3); min-height: 44px; margin-block-start: var(--space-3); color: inherit; font-size: var(--type-1); text-decoration: none; }
.tower__also strong { font-size: var(--type-4); }
.tower__also > :deep(.dots) { grid-column: 1 / -1; }
.tower__also:hover { text-decoration: underline; text-underline-offset: 3px; }
.counted { padding-inline: var(--space-3); color: var(--text-3); }
.now { display: grid; grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.now dt { margin-block-end: var(--space-1); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.now dd { display: grid; margin: 0; font-size: var(--type-1); }
.now a { display: inline-flex; align-items: baseline; gap: var(--space-2); min-height: 32px; color: var(--text-2); text-decoration: none; }
.now a:hover, .now a:focus-visible { text-decoration: underline; text-underline-offset: 3px; }
.now strong { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.now__unknown { line-height: var(--leading-read); color: var(--text-2); }
</style>
