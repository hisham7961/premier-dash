<script setup>
/*
 * The control tower of the office in view. The fleet leads: how many are at work, and each employee as its face with
 * the others that are at the same. Beside it stands what waits for the reader, the first of it on the signal, then what
 * is wrong and what was finished. The rest of what is so now stands beneath, small. Each number leads to the list it
 * was counted from, and what nobody counts is named and never told as nought.
 */
import { computed, ref } from 'vue';
import CountLinks from './CountLinks.vue';
import FleetNow from '../shared/FleetNow.vue';
import LeadArea from '../../layout/LeadArea.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NextTimes from './NextTimes.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import RestsOn from './RestsOn.vue';
import UiIcon from '../../UiIcon.vue';
import WayTo from '../shared/WayTo.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { clockStands, listOf, nowIn, waitsForSomebody, waitsForYou, wrongIn } from '../../../lib/workforce/ops.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.tower.${key}`, words);
const read = useWorkforceResource((ask) => ask('/tower'));
const now = computed(() => read.data.value?.data ?? null);
const counts = computed(() => now.value.counts);
const wrong = computed(() => wrongIn(counts.value));
/** While the clock stands no number of what is wrong can be trusted, so that is said before any of them. */
const stands = computed(() => clockStands(now.value.clock, t, locale.value));
const count = (n) => ({ metric: { value: n, state: 'ok' }, kind: 'count' });
/** What it is of, under its number: "approvals for you", bent as the number asks. */
const matter = ({ key, count: n }) => ({ key, kind: tn(`workforce.ops.counts.said.${key}`, n), figure: count(n), to: listOf(key) });
const yours = computed(() => waitsForYou(counts.value).map(matter));
const others = computed(() => waitsForSomebody(counts.value));
const facts = computed(() => (counts.value.employees ? ['suspended', 'being_prepared'].filter((key) => counts.value.employees[key] > 0).map((key) => ({ key, label: t(`workforce.ops.counts.employees.${key}`), ...count(counts.value.employees[key]) })) : []));
const fleet = ref(null);
const done = computed(() => [{ key: 'work.done_today', count: counts.value.work.done_today, tone: 'good' }, ...(counts.value.projects?.finished_today > 0 ? [{ key: 'projects.finished_today', count: counts.value.projects.finished_today, tone: 'good' }] : [])].filter(({ count }) => count > 0));
const beside = computed(() => nowIn(counts.value));
/** It moves by itself while somebody works, and is asked for again quietly. */
useWhileUnderWay(() => now.value !== null, () => { read.again(); fleet.value?.again(); }, 60000);
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <div v-if="now" class="tower">
      <LeadArea :label="word('fleet')" :metric="count(counts.employees?.at_work ?? null).metric" kind="count" :finding="t('workforce.ops.counts.employees.at_work')" :facts="facts" :to="listOf('employees.at_work')">
        <FleetNow ref="fleet" />
        <template #beside>
          <div class="tower__waits">
            <NeedsYou :title="word('yours')" :items="yours" :nothing="word('nothingYours')">
              <template #acts="{ item }"><WayTo :to="item.to">{{ word('open') }}</WayTo></template>
            </NeedsYou>
            <section v-if="others.length > 0" class="tower__others" aria-labelledby="tower-others"><h2 id="tower-others">{{ word('others') }}</h2><CountLinks :counts="others" small /></section>
          </div>
        </template>
      </LeadArea>

      <div class="tower__two">
        <WorkforceRegion :title="word('wrong')">
          <p v-if="stands" class="stands" role="alert"><UiIcon name="alert" :size="18" />{{ isolateFigures(stands) }}</p>
          <CountLinks v-if="wrong.length > 0" :counts="wrong" />
          <p v-else-if="!stands" class="none"><UiIcon name="done" :size="18" />{{ word('nothingWrong') }}</p>
        </WorkforceRegion>
        <WorkforceRegion :title="word('done')">
          <template #actions><OpenableLink class="way" to="/workforce/day">{{ word('toDay') }}</OpenableLink></template>
          <p v-if="done.length === 0" class="none">{{ word('nothingDone') }}</p>
          <template v-else>
            <CountLinks :counts="done" />
            <p v-if="counts.work.done_today > 0" class="more"><router-link :to="listOf('work.done_with_a_result')">{{ isolateFigures(tn('workforce.ops.tower.withResult', counts.work.done_with_a_result)) }}</router-link></p>
          </template>
        </WorkforceRegion>
        <NextTimes v-if="now.next.length > 0 || !(counts.schedules.due_and_waiting > 0)" :next="now.next" :zone="read.data.value.meta.zone" />
      </div>

      <div class="tower__two tower__two--even">
        <WorkforceRegion :title="word('now')">
          <dl class="now">
            <div v-for="{ group, counts: some } in beside" :key="group">
              <dt>{{ t(`workforce.ops.counts.groups.${group}`) }}</dt>
              <dd><router-link v-for="one in some" :key="one.key" :to="listOf(one.key)"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong> <span>{{ t(`workforce.ops.counts.${one.key}`) }}</span></router-link></dd>
            </div>
            <div v-for="one in now.not_counted" :key="one.group"><dt>{{ t(`workforce.ops.counts.groups.${one.group}`) }}</dt><dd class="now__unknown">{{ saidIn(one.why, locale) }}</dd></div>
          </dl>
        </WorkforceRegion>
        <RestsOn :now="now" />
      </div>
      <p class="counted" role="status">{{ isolateFigures(word('counted', { when: formatDateTime(read.data.value.meta.as_of, locale) })) }}</p>
    </div>
  </ResourceState>
</template>

<style scoped>
.tower, .tower__two, .tower__waits { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.tower > *, .tower__two > * { min-width: 0; }
.tower__waits { align-content: start; }
.tower__others { padding: var(--space-4) var(--space-5); background: var(--tile); border-radius: var(--corner-tile); }
.tower__others h2 { margin: 0 0 var(--space-1); font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; }
.stands, .none { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.stands { margin-block-end: var(--space-2); font-weight: 500; color: var(--critical); }
.none { color: var(--text-2); }
.way { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.more { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.more a { display: inline-flex; align-items: center; min-height: 40px; color: var(--text-2); text-decoration-line: underline; }
.counted { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.now { display: grid; margin: 0; gap: var(--space-3); }
.now dt { font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.now dd { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); margin: 0; font-size: var(--type-1); }
.now a { display: inline-flex; align-items: baseline; gap: var(--space-2); min-height: 32px; color: var(--text-2); text-decoration: none; }
.now a:hover, .now a:focus-visible { text-decoration: underline; text-underline-offset: 3px; }
.now strong { font-size: var(--type-3); font-weight: 400; color: var(--text); }
.now__unknown { line-height: var(--leading-read); color: var(--text-2); }
@media (min-width: 900px) {
    .tower__two { grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); }
    .tower__two--even { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); }
}
</style>
