<script setup>
/*
 * One tax worked out, now or as it was kept, read as a paper: each part has its total at its head and under it the steps that make it,
 * the largest first, with the rule that was asked and the records that were read. A step opens to the amounts it converted. What only
 * stands beside a part is set under its steps, and what comes to nothing is folded.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Sheet from '../../layout/Sheet.vue';
import WorkingStep from './WorkingStep.vue';
import { figure, isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { conversionsOf, partsOf, placesRounded, saidOf } from '../../../lib/taxWorking.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ working: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`legal.taxWork.working.${key}`, params);
const count = (n) => formatNumber(n, { locale: locale.value });

const conversions = computed(() => new Map(conversionsOf(props.working, {
    t, locale: locale.value,
    amount: (value, currency, places) => figure(formatDecimal(value, { decimals: Math.max(decimalsOf(value, 0), places), locale: locale.value }), currency),
}).map(({ key, said }) => [key, said])));
const read = ({ count: n, kind_not_said: unknown }) => [
    tn('legal.taxWork.working.records', n, { n: count(n) }),
    unknown > 0 && tn('legal.tax.linesOfNoKind', unknown, { n: count(unknown) }),
].filter(Boolean).join(' ');

const size = ({ amount }) => Math.abs(Number(amount?.value ?? 0));
const parts = computed(() => {
    const all = partsOf(props.working);
    const most = Math.max(...all.flatMap(({ steps }) => steps.map(size))) || 1;
    const written = (line) => ({ ...line, name: inLocale(line, 'label', locale.value), where: inLocale(line, 'place', locale.value), says: saidOf(line, locale.value, read), converted: conversions.value.get(line.key) ?? [], share: (size(line) / most) * 100 });

    return all.map((part) => ({
        ...part, name: part.heading ? inLocale(part.heading, 'label', locale.value) : null, totalName: part.total && inLocale(part.total, 'label', locale.value), totalSays: part.total ? saidOf(part.total, locale.value, read) : [],
        steps: part.steps.map(written), noughts: part.noughts.map(written), memos: part.memos.map(written),
    }));
});
const rounded = computed(() => placesRounded(props.working).map((places) => word('rounded', { n: count(places) })));
</script>

<template>
  <Sheet :title="word('lines')">
    <section v-for="part in parts" :key="part.key" class="part">
      <header class="part__head">
        <h3 v-if="part.name ?? part.totalName">{{ part.name ?? part.totalName }}</h3>
        <!-- With one step the total is charged on what that step is, and it says it. -->
        <p v-if="part.steps.length > 1 && isAvailable(part.total?.base)" class="part__base"><span>{{ word('base') }}</span> <b><FigureText :metric="part.total.base" /></b></p>
        <p v-if="part.total" class="part__total"><span v-if="part.name">{{ part.totalName }}</span> <b :class="{ unknown: !isAvailable(part.total.amount), nought: isAvailable(part.total.amount) && size(part.total) === 0 }"><FigureText :metric="part.total.amount" /></b></p>
      </header>
      <NoteLine v-if="part.totalSays.length > 0" :notes="part.totalSays" />
      <ol v-if="part.steps.length > 0" class="part__steps"><WorkingStep v-for="step in part.steps" :key="step.key" :step="step" /></ol>
      <ul v-if="part.memos.length > 0" class="part__memos"><WorkingStep v-for="memo in part.memos" :key="memo.key" :step="memo" memo /></ul>
      <details v-if="part.noughts.length > 0" class="part__noughts">
        <summary>{{ word('noughts') }} <span class="num">{{ count(part.noughts.length) }}</span></summary>
        <ul class="part__memos"><WorkingStep v-for="step in part.noughts" :key="step.key" :step="step" memo /></ul>
      </details>
    </section>
    <template v-if="$slots.margin" #margin><slot name="margin" /></template>
    <template v-if="rounded.length > 0" #foot><p class="to-places">{{ rounded.join(' ') }}</p></template>
  </Sheet>
</template>

<style scoped>
.part { display: grid; gap: var(--space-3); padding: var(--space-5) var(--table-inset); }
.part__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-5); }
.part__head h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.part__total { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; margin-inline-start: auto; font-size: var(--type-1); color: var(--text-2); }
.part__base { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.part__base b { font-weight: var(--weight-name); color: var(--text); }
.part__total b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
/* A total of nought is said, and is not the loudest figure of the paper. */
.part__total .nought { font-size: var(--type-3); font-weight: var(--weight-figure); }
.part__total .unknown { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-3); }
.part__steps, .part__memos { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.part__memos { gap: var(--space-2); }
.part__noughts summary { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.to-places { margin: 0; font-size: var(--type-1); color: var(--text-3); }
</style>
