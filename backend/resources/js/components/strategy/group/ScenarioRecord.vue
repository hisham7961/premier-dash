<script setup>
/* What a choice of options would mean, company by company. Nothing of one company is ever added to another. */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PageSection from '../../PageSection.vue';
import SaidLines from '../SaidLines.vue';
import { CASE_FIGURES, callsBy, monthOf, optionAt } from '../../../lib/strategy/group.js';
import { asWritten } from '../../../lib/bilingual.js';
import { emptyText, isAvailable } from '../../../lib/metric.js';
import { formatDecimal } from '../../../lib/money.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ record: { type: Object, required: true }, scope: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.group.scenario.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));

/** What is over is shown with its state, since nothing of it is in the sum. */
const STILL_OPEN = ['draft', 'asked'];
const lines = computed(() => [
    { key: 'need', label: word('need') },
    ...CASE_FIGURES.map(([key, name]) => ({ key, label: t(`strategy.parts.project.figures.${name}`) })),
]);
const companies = computed(() => props.record.companies_then.map((one) => ({
    ...one, name: called.value(one.company_id),
    things: one.options.map((row) => ({
        key: String(row.option.id), name: row.option.title, to: optionAt({ id: row.option.id, company_id: one.company_id }),
        note: formatFacts([STILL_OPEN.includes(row.option.state) ? null : t(`strategy.group.states.${row.option.state}`), t(`strategy.parts.project.cases.${row.chosen}`), row.later_months > 0 ? tn('strategy.group.scenario.later', row.later_months) : null].filter(Boolean), locale.value),
    })),
    cash: one.cash_now.state === 'told' ? one.cash_now.figure : null,
    months: one.together.map((all) => ({
        ...all, rows: all.months.map((row, index) => ({
            id: index, month: monthOf(row.month, locale.value) ?? word('atStart'),
            ...Object.fromEntries(['cash', 'cash_so_far'].map((key) => [key, row[key] === null ? t('strategy.parts.notKnown') : formatDecimal(row[key], { decimals: all.need?.decimals ?? all.net_cash?.decimals ?? 2, locale: locale.value })])),
        })),
    })),
})));
const optionOf = (company, { key }) => company.options.find(({ option }) => String(option.id) === key);
const monthColumns = (currency) => [{ key: 'month', label: word('month'), primary: true }, { key: 'cash', label: word('inMonth', { currency }), numeric: true }, { key: 'cash_so_far', label: word('soFar', { currency }), numeric: true }];
</script>

<template>
  <SaidLines :said="record.said" />
  <PageSection v-for="one in companies" :key="one.company_id" :title="one.name">
    <div class="then">
      <p class="then__cash">{{ one.cash ? word('cashOn', { day: formatDate(one.cash.days.end, locale) }) : word('cash') }}
        <template v-if="one.cash?.parts.length > 0"><strong v-for="part in one.cash.parts" :key="part.name"><bdi>{{ part.name }}</bdi> <FigureValue :metric="part.metric" /></strong></template>
        <strong v-else-if="isAvailable(one.cash?.metric)"><FigureValue :metric="one.cash.metric" /></strong>
        <span v-else>{{ isolateFigures(one.cash ? emptyText(one.cash.metric, t('strategy.parts.notKnown'), t, locale) : sentenceOf(one.cash_now.said, locale) ?? t('strategy.parts.notKnown')) }}</span>
      </p>
      <p v-if="one.things.length === 0" class="then__none">{{ word('nothing') }}</p>
      <CompareTable v-else :things="one.things" :lines="lines" :caption="word('caption', { company: asWritten(one.name) })">
        <template #cell-need="{ thing }"><FigureValue class="then__value" :metric="optionOf(one, thing).need" /></template>
        <template v-for="[key, , kind] in CASE_FIGURES" :key="key" #[`cell-${key}`]="{ thing }">
          <FigureValue v-if="optionOf(one, thing).figures" class="then__value" :metric="optionOf(one, thing).figures[key]" :kind="kind" />
          <span v-else class="then__none">{{ sentenceOf(optionOf(one, thing).why_none, locale) }}</span>
        </template>
      </CompareTable>
      <section v-for="all in one.months" :key="all.currency" class="then__all">
        <h3>{{ word('together', { currency: all.currency }) }}</h3>
        <dl>
          <div><dt>{{ word('most') }}</dt><dd><FigureValue :metric="all.need" /></dd></div>
          <div><dt>{{ t('strategy.parts.project.figures.net_cash') }}</dt><dd><FigureValue :metric="all.net_cash" /></dd></div>
        </dl>
        <FoldedPart :label="word('byMonth')"><DataTable :columns="monthColumns(all.currency)" :rows="all.rows" :most="12" /></FoldedPart>
      </section>
      <SaidLines :said="one.together_none" />
      <SaidLines :said="one.left_out_because" :title="word('leftOut')" />
    </div>
  </PageSection>
</template>

<style scoped>
.then { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.then__cash, .then__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.then__cash strong { margin-inline-end: var(--space-3); color: var(--text); }
.then__value { font-weight: 500; }
.then__all h3 { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.then__all dl { margin: var(--space-1) 0; font-size: var(--type-1); }
.then__all dl > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.then__all dt { color: var(--text-muted); }
.then__all dd { margin: 0; font-weight: 500; color: var(--text); }
</style>
