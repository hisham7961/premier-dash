<script setup>
/*
 * The days of a promise: the one it ends on, and its whole run as one line with today on it. The days of notice before the end are hatched
 * amber, for they are the last in which somebody can still speak; the days to ask afterwards lie behind the end as an outline.
 */
import { computed } from 'vue';
import DaysAway from '../../legal/DaysAway.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatDate } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useTermSays } from '../../../lib/enterprise/termSays.js';

const props = defineProps({ term: { type: Object, required: true } });
const { word, number, locale } = useTermSays();
const day = (value) => formatDate(value, locale.value);
const at = (value) => Date.parse(`${value}T00:00:00Z`) / 86_400_000;
const isOver = computed(() => ['replaced', 'ended', 'dropped'].includes(props.term.state.value));
const line = computed(() => {
    const { from, last_day: last, notice_days: notice, claim_days: claim } = props.term;
    if (!from || !last || at(last) <= at(from)) return null;
    const run = at(last) - at(from) + 1;
    const whole = run + (claim ?? 0);
    const share = (days) => (days / whole) * 100;
    const now = at(today()) - at(from);
    const told = Math.min(notice ?? 0, run);

    return { parts: [{ key: 'run', look: 'full', wide: share(run - told) }, { key: 'notice', look: 'open', wide: share(told) }, { key: 'claim', look: 'empty', wide: share(claim ?? 0) }].filter(({ wide }) => wide > 0), now: now >= 0 && now <= whole ? share(now) : null };
});
</script>

<template>
  <div class="days">
    <template v-if="term.last_day"><p class="days__last">{{ day(term.last_day) }}</p><p v-if="!isOver" class="days__away"><DaysAway :on="term.last_day" :soon="Math.max(30, term.notice_days ?? 0)" /></p></template>
    <p v-else class="days__last days__last--none">{{ word('noLastDay') }}</p>
    <div v-if="line" class="days__line" dir="ltr" aria-hidden="true">
      <span v-for="part in line.parts" :key="part.key" :style="{ flex: `0 1 ${part.wide}%` }"><Stretch :look="part.look" :hue="part.key === 'notice' ? 'amber' : 'sky'" :round="6" /></span>
      <i v-if="line.now !== null" :style="{ insetInlineStart: `${line.now}%` }" />
    </div>
    <dl>
      <div v-if="term.from"><dt>{{ word('from') }}</dt><dd>{{ day(term.from) }}</dd></div>
      <div v-if="term.notice_days !== null"><dt><i v-if="line" class="is-notice" aria-hidden="true" />{{ word('noticeDays') }}</dt><dd class="num">{{ number(term.notice_days) }}</dd></div>
      <div v-if="term.claim_days !== null"><dt><i v-if="line" class="is-claim" aria-hidden="true" />{{ word('claimDays') }}</dt><dd class="num">{{ number(term.claim_days) }}</dd></div>
    </dl>
  </div>
</template>

<style scoped>
.days p { margin: 0; }
.days__last { margin-block-start: var(--space-2); font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.days .days__last--none { font-size: var(--type-4); }
.days__away { font-size: var(--type-1); }
.days__line { position: relative; display: flex; gap: var(--space-1); block-size: 26px; margin-block: var(--space-4) var(--space-4); }
.days__line span { display: flex; min-inline-size: 0; }
.days__line i { position: absolute; inset-block: calc(-1 * var(--space-1)); inline-size: 3px; margin-inline-start: -1px; background: var(--text); border-radius: var(--corner-mark); }
dl { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
dl > div { display: flex; justify-content: space-between; gap: var(--space-3); }
dt { color: var(--text-2); }
dt i { display: inline-block; inline-size: 10px; block-size: 10px; margin-inline-end: var(--space-2); border-radius: var(--corner-mark); }
dt .is-notice { background: var(--amber-hue); }
dt .is-claim { border: 1px solid var(--text-3); }
dd { margin: 0; font-weight: var(--weight-name); }
</style>
