<script setup>
/* Two to four ways beside one another: what each wants, costs, risks and gives up. Nothing is ranked, and sums in different currencies are never added. */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import { amountOf, lastsFrom, sumsOf } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ compared: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.compare.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const things = computed(() => props.compared.plans.map((one) => ({ key: String(one.id), name: one.name, to: `/strategy/plans/${one.id}`, note: word(`state.${one.state}`, { n: one.version }) })));
const KEYS = ['goals', 'days', 'countries', 'budget', 'work', 'risks', 'assumptions', 'law', 'trade_off', 'in_the_way'];
const lines = computed(() => KEYS.map((key) => ({ key, label: word(key), note: key === 'budget' ? word('budgetNote') : null })));
const planOf = ({ key }) => props.compared.plans.find(({ id }) => String(id) === key);

/** The lines of a cell that are words, one beneath the other. */
function saysOf(one, key) {
    const says = {
        goals: () => one.goals.map((goal) => word('goal', { name: asWritten(goal.name), target: amountOf(goal.target, { ...goal, measure: goal.metric ? 'metric' : 'counted' }, locale.value), day: formatDate(goal.target_on, locale.value) })),
        days: () => [lastsFrom(one.starts_on, one.ends_on, (name, values) => t(`strategy.plans.${name}`, values), locale.value)],
        countries: () => [formatList(one.countries.map((code) => countryName(code, locale.value)), locale.value)],
        budget: () => (one.money_is_withheld ? [t('strategy.plans.frame.budgetWithheld')] : [...sumsOf(one.budget, locale.value), one.work_without_a_budget > 0 ? tn('strategy.plans.compare.without', one.work_without_a_budget) : null]),
        risks: () => [tn('strategy.plans.compare.riskCount', one.risks.count), one.risks.by_effect?.high ? word('high', { n: number(one.risks.by_effect.high) }) : null],
        assumptions: () => [tn('strategy.plans.compare.assumptionCount', one.assumptions.count), one.assumptions.assumed ? word('assumed', { n: number(one.assumptions.assumed) }) : null],
        trade_off: () => [one.trade_off ? asWritten(one.trade_off) : null],
        in_the_way: () => (one.in_the_way.length > 0 ? sentencesOf(one.in_the_way, locale.value) : [word('nothingInTheWay')]),
    }[key]().filter(Boolean);

    return says.length > 0 ? says : [word('notWritten')];
}
</script>

<template>
  <div class="compared">
    <p>{{ sentenceOf(compared.note, locale) }}</p>
    <CompareTable :things="things" :lines="lines" :caption="word('title')">
      <template v-for="key in KEYS.filter((one) => !['work', 'law'].includes(one))" :key="key" #[`cell-${key}`]="{ thing }">
        <span class="compared__cell"><span v-for="line in saysOf(planOf(thing), key)" :key="line">{{ isolateFigures(line) }}</span></span>
      </template>
      <template #cell-work="{ thing }">
        <span class="compared__cell">
          <span v-for="one in planOf(thing).work" :key="one.name">
            {{ isolateFigures(formatFacts([asWritten(one.name), one.due_on ? formatDate(one.due_on, locale) : null], locale)) }}
            <small v-if="one.cases?.base">{{ word('leaves') }} <FigureValue :metric="one.cases.base.figures.net_cash" /></small>
            <small v-if="one.cases?.worst">{{ word('atWorst') }} <FigureValue :metric="one.cases.worst.figures.net_cash" /></small>
          </span>
          <span v-if="planOf(thing).work.length === 0">{{ word('notWritten') }}</span>
        </span>
      </template>
      <template #cell-law="{ thing }">
        <span class="compared__cell"><span v-for="(standing, country) in planOf(thing).law" :key="country">{{ countryName(country, locale) }}: {{ sentenceOf(standing.said, locale) }}</span></span>
      </template>
    </CompareTable>
  </div>
</template>

<style scoped>
.compared { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.compared p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.compared__cell { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); white-space: normal; }
.compared__cell small { display: block; font-size: var(--type-0); color: var(--text-muted); }
</style>
