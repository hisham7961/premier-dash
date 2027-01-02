<script setup>
/*
 * What money could be put into, beside the cash there is and the ceilings somebody set. The options stand in the
 * order they were written and are not ranked. Nothing is paid here: an option is approved with a plan.
 */
import { computed } from 'vue';
import CenterFigure from '../CenterFigure.vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import LaidAmounts from './LaidAmounts.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { amountOf, planAt } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatFacts, quantityDecimals } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    drawn: { type: Object, required: true },
    /** What leads the page, or what stands under it (`rest`). */
    part: { type: String, default: 'lead' },
    /** Each opens under its bar to be read (`#opened`). */
    opens: Boolean,
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.capital.${key}`, values);
const FIGURES = [['net_cash', 'money'], ['lowest_cash', 'money'], ['payback_months', 'decimal'], ['npv', 'money'], ['roi', 'percent']];

const worked = computed(() => props.drawn.options.filter((one) => one.figures));
const things = computed(() => worked.value.map((one) => ({ key: String(one.item_id), name: one.name, note: t('metric.estimate') })));
/** All that is worked out of an option is an estimate: its column says so once. */
const sure = (metric) => (isAvailable(metric) ? { ...metric, state: 'ok' } : metric);
const lines = computed(() => FIGURES.map(([key, kind]) => ({ key, kind, label: t(`strategy.parts.project.figures.${key}`), note: ['net_cash', 'lowest_cash', 'npv'].includes(key) ? word('worstBelow') : null })));
/** A scale for each currency, with the lowest ceiling of that currency that stands on it. */
const scales = computed(() => [...new Set(props.drawn.options.map(({ currency }) => currency))].map((currency) => {
    const ceiling = props.drawn.limits.filter((one) => one.currency === currency).sort((a, b) => Number(a.amount) - Number(b.amount))[0];

    return {
        currency, ceiling: ceiling ? { value: ceiling.amount, name: formatFacts([word('ceiling', { amount: amountOf(ceiling.amount, ceiling, locale.value) }), asWritten(ceiling.text)], locale.value) } : null,
        rows: props.drawn.options.filter((one) => one.currency === currency).map((one) => ({
            key: String(one.item_id), one, opens: props.opens, name: one.name, look: 'open', hue: 'azure', metric: { state: 'ok', value: one.amount, currency: one.currency, decimals: quantityDecimals(one.amount) },
            notes: [formatFacts([sentenceOf(one.use.label, locale.value), one.basis ? sentenceOf(one.basis.label, locale.value) : null, one.source ? asWritten(one.source) : null], locale.value), ...besideOf(one), ...(one.figures ? [] : [word('notWorkedOut')]), ...sentencesOf([one.said, one.feasibility], locale.value)],
        })),
    };
}));
const optionOf = ({ key }) => props.drawn.options.find(({ item_id: id }) => String(id) === key);
/** Whether it fits what there is. Not known is said as not known. */
const besideOf = (one) => [
    word(one.is_more_than_the_cash === null ? 'cashNotKnown' : one.is_more_than_the_cash ? 'moreThanCash' : 'withinCash'),
    one.is_more_than_a_limit === null ? word('limitNotKnown') : one.is_more_than_a_limit ? word('moreThanLimit') : null,
].filter(Boolean);
</script>

<template>
  <Tile v-if="part === 'rest'" class="capital__all" :title="word('caption')" :wide="12">
    <CompareTable :things="things" :lines="lines" :caption="word('caption')">
      <template v-for="[key, kind] in FIGURES" :key="key" #[`cell-${key}`]="{ thing }">
        <span class="capital__cell"><strong><FigureValue :metric="sure(optionOf(thing).figures[key])" :kind="kind" /></strong><small v-if="optionOf(thing).worst?.[key]"><FigureValue :metric="sure(optionOf(thing).worst[key])" :kind="kind" /></small></span>
      </template>
    </CompareTable>
  </Tile>
  <div v-else class="capital">
    <CenterFigure v-if="drawn.cash" :label="word('cash')" :figure="drawn.cash" />
    <section v-for="scale in scales" :key="scale.currency">
      <h3 v-if="scales.length > 1">{{ word('asked', { currency: scale.currency }) }}</h3>
      <LaidAmounts :rows="scale.rows" :ceiling="scale.ceiling">
        <template #opened="{ row }"><slot name="opened" :id="row.key" /></template>
        <template #default="{ row }"><OpenableLink v-if="row.one.approved_with" class="capital__way" :to="planAt(row.one.approved_with.plan_id, { version: row.one.approved_with.version })"><bdi>{{ row.one.approved_with.plan }}</bdi></OpenableLink></template>
      </LaidAmounts>
    </section>
    <p class="capital__note">{{ sentenceOf(drawn.note, locale) }}</p>
  </div>
</template>

<style scoped>
.capital__all { --box-inset: 0px; --box-ground: transparent; }
.capital { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.capital h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-2); }
.capital__note { margin: 0; max-width: 75ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.capital__cell { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.capital__cell small { font-size: var(--type-0); color: var(--text-3); }
.capital__way { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--text); }
</style>
