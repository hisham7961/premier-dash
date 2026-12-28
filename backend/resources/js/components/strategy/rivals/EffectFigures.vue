<script setup>
/*
 * What it may come to for us: where our price stands beside theirs, and our own figures in several cases.
 * The cases are assumptions and stand under that word. A figure somebody may not read is not there, and
 * one that nobody has says so.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { distanceOf, hasFigure, labelOf, moneyOf, wayOf } from '../../../lib/strategy/rivals.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `RivalAnswer::effect` gives it, of today or as it was kept. */
    effect: { type: Object, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.rivals.effect.${key}`, values);
const beside = (pair) => (pair ? word('beside', { ours: moneyOf(pair.ours, locale.value), theirs: moneyOf(pair.theirs, locale.value), way: t(`strategy.rivals.compare.${wayOf(pair.percent)}`, { share: distanceOf(pair.percent, locale.value) }) }) : null);
const facts = computed(() => {
    const { offer, match, position } = props.effect;

    return [
        { key: 'offer', label: word('offer'), value: asWritten(inLocale(offer, 'name', locale.value)), sentence: true, note: match ? [t(`strategy.rivals.words.verdicts.${match.verdict}`), t(`strategy.rivals.words.match_states.${match.state}`)].join('. ') : null },
        { key: 'now', label: word('now'), value: beside(position?.now) ?? sentenceOf(position?.why_none, locale.value), sentence: true, note: position?.now ? labelOf(position.now.basis, locale.value) : null },
        { key: 'after', label: word('after'), value: beside(position?.after), sentence: true, note: word('afterNote') },
    ];
});

const part = (key, percent) => (Number(percent) === 0 ? word(`case.${key}Same`) : word(`case.${key}${Number(percent) < 0 ? 'Down' : 'Up'}`, { share: distanceOf(percent, locale.value) }));
const nameOf = ({ volume, price }) => (Number(price) === 0 ? part('volume', volume) : `${part('volume', volume)}. ${part('price', price)}`);
const columnsOf = (keys) => [{ key: 'name', label: word('case.title'), primary: true }, ...keys.map(([key, kind]) => ({ key, label: word(`figures.${key}`), numeric: true, sentence: true, kind }))];
const OF_ARTICLES = [['revenue', 'money'], ['revenue_change', 'money'], ['gross_profit', 'money'], ['margin_percent', 'percent'], ['stock_cover_days', 'decimal']];
const NOW = [['revenue', 'money'], ['gross_profit', 'money'], ['margin_percent', 'percent'], ['quantity', 'quantity'], ['stock', 'quantity'], ['stock_cover_days', 'decimal']];
/* Where not one figure is known, the reason stands alone and no table of nothing. */
const blocks = computed(() => [
    ...props.effect.accounts.map((one) => ({ key: one.company_id ?? 'all', name: one.name, now: NOW.map(([key, kind]) => ({ key, kind, label: word(`figures.${key}`), metric: one.now[key] })), kinds: OF_ARTICLES, cases: one.cases })),
    ...(props.effect.subscriptions ? [{
        key: 'subscriptions', name: null, note: props.effect.subscriptions.of_all_plans, kinds: [['recurring_revenue', 'money']], cases: props.effect.subscriptions.cases,
        now: [{ key: 'recurring_revenue', kind: 'money', label: word('figures.recurring_revenue'), metric: props.effect.subscriptions.recurring_revenue }, { key: 'active', kind: 'count', label: word('figures.active'), metric: props.effect.subscriptions.active }],
    }] : []),
].map((block) => ({
    ...block, isKnown: block.cases.some((one) => block.kinds.some(([key]) => hasFigure(one[key]))), isMeasured: block.now.some(({ metric }) => hasFigure(metric)), columns: columnsOf(block.kinds), rows: block.cases.map((one, at) => ({ ...one, id: at, name: isolateFigures(nameOf(one)) })),
    notes: figureNotes([...block.now, ...block.cases.flatMap((one) => block.kinds.map(([key]) => ({ label: word(`figures.${key}`), metric: one[key] })))], { t, locale: locale.value, basis: true })
        .map(({ text, labels, all }) => (all ? text : `${[...new Set(labels)].join(locale.value === 'ar' ? '، ' : ', ')}: ${text}`)),
})));
</script>

<template>
  <NothingYet v-if="effect.why_none" :text="sentenceOf(effect.why_none, locale)" />
  <div v-else class="effect">
    <FactList :facts="facts" />
    <section v-for="block in blocks" :key="block.key" class="effect__block">
      <h3>{{ block.name ? word('of', { name: asWritten(block.name) }) : word('ofAll') }}</h3>
      <p class="effect__days">{{ word('days', { days: daysOf(effect.days, locale) }) }}</p>
      <SaidLines :said="block.note" />
      <dl v-if="block.isMeasured" class="effect__now"><div v-for="one in block.now" :key="one.key"><dt>{{ one.label }}</dt><dd><FigureValue :metric="one.metric" :kind="one.kind" /></dd></div></dl>
      <h4 v-if="block.isKnown">{{ word('cases') }}</h4>
      <DataTable v-if="block.isKnown" :columns="block.columns" :rows="block.rows">
        <template v-for="[key, kind] in block.kinds" :key="key" #[`cell-${key}`]="{ row }"><FigureValue :metric="row[key]" :kind="kind" :signed="key.endsWith('_change')" /></template>
      </DataTable>
      <SaidLines :said="block.notes.length > 0 || block.isKnown || block.isMeasured ? block.notes : t('metric.unavailable')" />
      <OpenableLink v-if="!block.isKnown && !block.isMeasured" class="way" to="/strategy/knowledge">{{ t('strategy.rivals.directory.toProfile') }}</OpenableLink>
    </section>
    <SaidLines :said="effect.limits" :title="word('limits')" />
  </div>
</template>

<style scoped>
.effect { display: grid; gap: var(--space-4); }
.effect__block { display: grid; gap: var(--space-2); min-width: 0; }
.effect__block h3, .effect__block h4 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; }
.effect__block h4 { margin-block-start: var(--space-2); font-size: var(--type-1); }
.effect__days { margin: calc(-1 * var(--space-2)) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.way { width: fit-content; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.effect__now { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; }
.effect__now dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.effect__now dd { margin: 0; font-size: var(--type-2); font-weight: 500; }
</style>
