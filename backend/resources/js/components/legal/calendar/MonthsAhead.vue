<script setup>
/*
 * The months that hold something, each day of them in its place and darker the more falls on it. It is the way about the
 * list under it: a press on a day goes to that day. What each strength means stands under the months. On a phone one whole month
 * is in sight at a time, so that a day keeps the size one can press, and the names of the ones before and after it lead there.
 */
import { computed, ref } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { formatBucket, formatDate, formatNumber } from '../../../lib/format.js';
import { weekdayName, weeksOf } from '../../../lib/legalCalendar.js';
import { glide } from '../../../lib/motion.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    today: { type: String, default: null },
    /** Everything on show, dated. */
    entries: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();

const SUNDAY_FIRST = [7, 1, 2, 3, 4, 5, 6];
const held = computed(() => props.entries.reduce((days, { on }) => ({ ...days, [on]: (days[on] ?? 0) + 1 }), {}));

const months = computed(() => [...new Set(props.entries.map(({ on }) => on.slice(0, 7)))].map((month) => ({
    month, name: formatBucket(`${month}-01`, 'month', locale.value, { long: true }), weeks: weeksOf(month),
})));
/** Which month is in sight where only one is, by what the finger or a press brought there. */
const row = ref(null);
const at = ref(0);
const isMoving = () => { const wide = row.value?.clientWidth ?? 0; if (wide > 0) at.value = Math.min(months.value.length - 1, Math.round(Math.abs(row.value.scrollLeft) / wide)); };
const go = (n) => row.value?.children[n]?.scrollIntoView({ block: 'nearest', inline: 'start', behavior: glide() });
/** Three strengths, by how much falls on the day. */
const heat = (on) => `held--${held.value[on] >= 4 ? 3 : held.value[on] >= 2 ? 2 : 1}`;
const number = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
const says = (on) => t('legal.calendar.onThatDay', { date: formatDate(on, locale.value), dates: tn('legal.calendar.dates', held.value[on]) });
</script>

<template>
  <div>
  <div ref="row" class="months" tabindex="0" role="group" :aria-label="t('legal.calendar.dated')" @scroll.passive="isMoving">
    <table v-for="{ month, name, weeks } in months" :key="month" class="one">
      <caption>{{ name }}</caption>
      <thead>
        <tr><th v-for="day in SUNDAY_FIRST" :key="day" scope="col" :abbr="weekdayName(day, locale)">{{ weekdayName(day, locale, 'narrow') }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="(week, row) in weeks" :key="row">
          <td v-for="(on, cell) in week" :key="cell">
            <router-link v-if="on && held[on]" :to="{ query: $route.query, hash: `#day-${on}` }" replace class="held num" :class="[heat(on), { now: on === today }]" :aria-label="says(on)">{{ number(on) }}</router-link>
            <span v-else-if="on" class="num" :class="{ now: on === today }">{{ number(on) }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
  <div v-if="months.length > 1" class="ways">
    <button type="button" class="ways__way" :disabled="at === 0" :aria-label="at > 0 ? t('legal.calendar.monthBefore', { name: months[at - 1].name }) : null" @click="go(at - 1)"><UiIcon name="chevron" class="ways__back" :size="16" /><span>{{ months[at - 1]?.name ?? '' }}</span></button>
    <button type="button" class="ways__way" :disabled="at >= months.length - 1" :aria-label="at < months.length - 1 ? t('legal.calendar.monthAfter', { name: months[at + 1].name }) : null" @click="go(at + 1)"><span>{{ months[at + 1]?.name ?? '' }}</span><UiIcon name="chevron" class="mirror" :size="16" /></button>
  </div>
  <ul class="key"><li v-for="n in 3" :key="n"><i :class="`held--${n}`" />{{ t(`legal.calendar.howFull.${n}`) }}</li><li v-if="today"><i class="now" />{{ t('legal.when.today') }}</li></ul>
  </div>
</template>

<style scoped>
.months, .key { --heat-1: color-mix(in srgb, var(--sky-hue) 30%, var(--fill-b, var(--tile))); --heat-2: color-mix(in srgb, var(--sky-hue) 58%, var(--fill-b, var(--tile))); --heat-4: var(--sky-lit); }
.months { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); align-items: start; gap: var(--space-4) var(--space-5); }
.one { inline-size: 100%; border-collapse: separate; border-spacing: 3px; table-layout: fixed; font-size: var(--type-0); }
.one caption { padding: 0 var(--space-1) var(--space-1); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); text-align: start; }
.one th { padding: 0; font-weight: 400; color: var(--text-3); }
.one td { padding: 0; text-align: center; color: var(--text-3); }
.one td > * { display: grid; place-items: center; min-block-size: 28px; border-radius: var(--corner-inner); }
.one td > span { background: var(--up); color: var(--text-2); }
.held { color: var(--text); font-weight: var(--weight-name); text-decoration: none; transition: scale var(--time-quick) var(--spring); }
.held--1 { background: var(--heat-1); }
.held--2 { background: var(--heat-2); }
.held--3 { background: var(--heat-4); color: var(--sky-on); }
.held:hover { scale: 1.14; }
.held:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; padding: 0; list-style: none; color: var(--text-2); font-size: var(--type-0); line-height: var(--leading-body); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); }
.key .now { background: var(--now); }
.ways { display: none; }
.one td > .now { background: var(--now); color: var(--on-now); }
@container (max-width: 800px) { .months { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 959px) {
    .months { grid-auto-flow: column; grid-template-columns: none; grid-auto-columns: 100%; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; }
    .ways { display: flex; justify-content: space-between; gap: var(--space-3); }
    .ways__way { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: var(--frame-touch); padding: 0 var(--space-3); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); font: inherit; font-size: var(--type-1); cursor: pointer; }
    .ways__way:disabled { visibility: hidden; }
    .ways__back:dir(ltr) { transform: scaleX(-1); }
    .one { scroll-snap-align: start; }
    .one td > * { min-block-size: var(--frame-touch); }
}
</style>
