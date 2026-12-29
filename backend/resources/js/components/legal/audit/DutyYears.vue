<script setup>
/*
 * What the law asked for, year by year: a cell for each duty, stacked in the column of its year, those with nothing on record at the foot.
 * A press opens the year under it. What each colour means stands beneath, with how many there are in all.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { STANDS } from '../../../lib/legalAudit.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, state, compared: { counts } }` in order. */
    periods: { type: Array, required: true },
    name: { type: Function, required: true },
});
const { t, locale } = useI18n();
const route = useRoute();

const MOST = 14;
const largest = computed(() => Math.max(1, ...props.periods.map(({ compared }) => Object.values(compared?.counts ?? {}).reduce((sum, n) => sum + n, 0))));
/** Where a year holds more duties than cells fit, a cell stands for several and the columns keep their proportion. */
const per = computed(() => Math.ceil(largest.value / MOST));
const years = computed(() => props.periods.map((period) => ({
    ...period, cells: STANDS.flatMap((is) => Array.from({ length: Math.ceil((period.compared?.counts?.[is] ?? 0) / per.value) }, () => is)),
})));
const key = computed(() => STANDS.map((is) => ({ is, n: props.periods.reduce((sum, { compared }) => sum + (compared?.counts?.[is] ?? 0), 0) })).filter(({ n }) => n > 0));
</script>

<template>
  <div class="duties">
    <ol class="duties__years">
      <li v-for="year in years" :key="year.key">
        <component :is="year.state === 'examined' ? 'router-link' : 'span'" v-bind="year.state === 'examined' ? { to: { query: { ...route.query, year: year.key }, hash: '#year' } } : {}">
          <span class="duties__cells" aria-hidden="true"><i v-for="(is, n) in year.cells" :key="n" :class="[`is-${is}`, { hatched: is === 'not_settled' }]" /><i v-if="year.cells.length === 0" class="is-none hatched" /></span>
          <span class="duties__name">{{ name(year.key) }}</span>
        </component>
      </li>
    </ol>
    <ul class="duties__key"><li v-for="one in key" :key="one.is"><i :class="[`is-${one.is}`, { hatched: one.is === 'not_settled' }]" aria-hidden="true" />{{ t(`legal.audit.law.stands.${one.is}`) }} <b>{{ isolateFigures(formatNumber(one.n, { locale })) }}</b></li></ul>
  </div>
</template>

<style scoped>
.duties__years { display: flex; align-items: flex-end; gap: var(--space-2); margin: 0; padding: 0; overflow-x: auto; list-style: none; }
.duties__years li { flex: 1 0 40px; max-inline-size: 120px; font-size: var(--type-1); text-align: center; }
.duties__years a { color: inherit; text-decoration: none; }
.duties__years a:hover .duties__name { text-decoration: underline; text-underline-offset: 4px; }
.duties__cells { display: flex; flex-direction: column-reverse; gap: var(--space-1); margin-block-end: var(--space-1); }
.duties__cells i { block-size: 16px; border-radius: var(--corner-mark); }
.duties__name { font-weight: var(--weight-name); }
.is-on_record { background: var(--sky-hue); }
.is-nothing_on_record, .is-not_met { background: var(--coral-hue); }
.is-after_its_day { background: var(--amber-hue); }
.duties__cells .is-none { block-size: 40px; }
.duties__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.duties__key li { display: flex; align-items: center; gap: var(--space-2); }
.duties__key b { font-weight: var(--weight-name); color: var(--text); }
.duties__key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); }
</style>
