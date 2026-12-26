<script setup>
/*
 * The control tower: whether anything is wrong, what waits for its reader and what was finished today, in that order
 * and large. The rest of what is so now stands beneath, small. Each number leads to the list it was counted from, and
 * what nobody counts is named and never told as nought.
 */
import { computed } from 'vue';
import CountLinks from '../../../components/workforce/ops/CountLinks.vue';
import NextTimes from '../../../components/workforce/ops/NextTimes.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RestsOn from '../../../components/workforce/ops/RestsOn.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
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
const yours = computed(() => waitsForYou(counts.value));
const others = computed(() => waitsForSomebody(counts.value));
const done = computed(() => [{ key: 'work.done_today', count: counts.value.work.done_today, tone: 'good' }, ...(counts.value.projects?.finished_today > 0 ? [{ key: 'projects.finished_today', count: counts.value.projects.finished_today, tone: 'good' }] : [])].filter(({ count }) => count > 0));
const beside = computed(() => nowIn(counts.value));
/** It moves by itself while somebody works, and is asked for again quietly. */
useWhileUnderWay(() => now.value !== null, () => read.again(), 60000);
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.tower')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="8">
      <div v-if="now" class="tower">
        <div class="answers">
          <section aria-labelledby="tower-wrong">
            <h2 id="tower-wrong">{{ word('wrong') }}</h2>
            <p v-if="stands" class="answers__stands" role="alert"><UiIcon name="alert" :size="20" />{{ isolateFigures(stands) }}</p>
            <CountLinks v-if="wrong.length > 0" :counts="wrong" />
            <p v-else-if="!stands" class="answers__none answers__none--good"><UiIcon name="check" :size="20" />{{ word('nothingWrong') }}</p>
          </section>
          <section aria-labelledby="tower-yours">
            <h2 id="tower-yours">{{ word('yours') }}</h2>
            <p v-if="yours.length === 0" class="answers__none">{{ word('nothingYours') }}</p>
            <CountLinks v-else :counts="yours" />
            <template v-if="others.length > 0"><h3>{{ word('others') }}</h3><CountLinks :counts="others" small /></template>
          </section>
          <section aria-labelledby="tower-done">
            <h2 id="tower-done">{{ word('done') }}</h2>
            <p v-if="done.length === 0" class="answers__none">{{ word('nothingDone') }}</p>
            <template v-else>
              <CountLinks :counts="done" />
              <p v-if="counts.work.done_today > 0" class="answers__more"><router-link :to="listOf('work.done_with_a_result')">{{ isolateFigures(tn('workforce.ops.tower.withResult', counts.work.done_with_a_result)) }}</router-link></p>
            </template>
            <p class="answers__more"><OpenableLink to="/workforce/day">{{ word('toDay') }}</OpenableLink></p>
          </section>
        </div>
        <p class="counted" role="status">{{ isolateFigures(word('counted', { when: formatDateTime(read.data.value.meta.as_of, locale) })) }}</p>

        <WorkforceRegion :title="word('now')">
          <dl class="now">
            <div v-for="{ group, counts: some } in beside" :key="group">
              <dt>{{ t(`workforce.ops.counts.groups.${group}`) }}</dt>
              <dd><router-link v-for="one in some" :key="one.key" :to="listOf(one.key)"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong> <span>{{ t(`workforce.ops.counts.${one.key}`) }}</span></router-link></dd>
            </div>
            <div v-for="one in now.not_counted" :key="one.group"><dt>{{ t(`workforce.ops.counts.groups.${one.group}`) }}</dt><dd class="now__unknown">{{ saidIn(one.why, locale) }}</dd></div>
          </dl>
        </WorkforceRegion>

        <NextTimes v-if="now.next.length > 0 || !(counts.schedules.due_and_waiting > 0)" :next="now.next" :zone="read.data.value.meta.zone" />
        <RestsOn :now="now" />
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.tower { display: grid; gap: 28px; }
.tower > * { min-width: 0; }
.answers { display: grid; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.answers > section { padding: 16px 20px 18px; min-width: 0; }
.answers > section + section { border-block-start: 1px solid var(--border); }
.answers h2 { margin: 0 0 6px; font-size: 16px; line-height: 1.6; font-weight: 700; color: var(--text); }
.answers h3 { margin: 12px 0 2px; font-size: 13.5px; line-height: 1.6; font-weight: 600; color: var(--text-muted); }
.answers__none { display: flex; align-items: center; gap: 8px; margin: 0; min-height: 48px; font-size: 15px; line-height: 1.7; color: var(--text-muted); }
.answers__none--good { color: var(--positive-text); font-weight: 600; }
.answers__stands { display: flex; align-items: flex-start; gap: 8px; margin: 0 0 6px; font-size: 15px; line-height: 1.7; font-weight: 600; color: var(--danger-text); }
.answers__more { margin: 0; font-size: 14px; line-height: 1.7; }
.answers__more a { display: inline-flex; align-items: center; min-height: 44px; color: var(--brand-ink); }
.counted { margin: -16px 0 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.now { display: grid; margin: 0; }
.now > div { display: grid; gap: 2px 20px; padding: 8px 0; border-block-end: 1px solid var(--border); }
.now > div:last-child { border-block-end: 0; }
.now dt { font-size: 14px; line-height: 1.8; font-weight: 600; color: var(--text); }
.now dd { display: flex; flex-wrap: wrap; gap: 0 22px; margin: 0; font-size: 14px; }
.now a { display: inline-flex; align-items: center; gap: 6px; min-height: 40px; color: var(--text-muted); text-decoration: none; }
.now a:hover, .now a:focus-visible { text-decoration: underline; text-underline-offset: 3px; }
.now strong { font-size: 15px; color: var(--text); }
.now__unknown { line-height: 1.8; color: var(--text-muted); }
@media (min-width: 900px) {
    .answers { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .answers > section + section { border-block-start: 0; border-inline-start: 1px solid var(--border); }
    .now > div { grid-template-columns: 160px minmax(0, 1fr); align-items: center; padding: 2px 0; }
}
</style>
