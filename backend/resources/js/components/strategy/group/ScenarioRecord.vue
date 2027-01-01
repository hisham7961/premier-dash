<script setup>
/*
 * What a choice of options would mean, company by company: the cash it has over what all of it together takes at its deepest, on the scale of its own
 * currency. Under it what would be done in each, use by use. Nothing of one company is ever added to another.
 */
import { computed } from 'vue';
import CashCourse from './CashCourse.vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Gripping from '../../layout/Gripping.vue';
import ListNotes from '../../legal/ListNotes.vue';
import OpenableName from '../../OpenableName.vue';
import SaidLines from '../SaidLines.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import { CASE_FIGURES, callsBy, monthOf, optionAt } from '../../../lib/strategy/group.js';
import { emptyText, isAvailable } from '../../../lib/metric.js';
import { formatDecimal } from '../../../lib/money.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ record: { type: Object, required: true }, scope: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
// All but the cash are, and what is said under the lead says so once.
sayFiguresAreSupposed();
const word = (key, values) => t(`strategy.group.scenario.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const numberOf = (metric) => (isAvailable(metric) ? Number(metric.value) : 0);

/** What is over is shown with its state, since nothing of it is in the sum. */
const STILL_OPEN = ['draft', 'asked'];
const companies = computed(() => props.record.companies_then.map((one) => {
    const cash = one.cash_now.state === 'told' ? one.cash_now.figure : null;
    const books = cash ? (cash.parts.length > 0 ? cash.parts : [{ name: null, metric: cash.metric }]) : [];

    return {
        ...one, name: called.value(one.company_id), day: cash ? formatDate(cash.days.end, locale.value) : null,
        why: cash && books.some(({ metric }) => isAvailable(metric)) ? null : cash ? emptyText(cash.metric, t('strategy.parts.notKnown'), t, locale.value) : sentenceOf(one.cash_now.said, locale.value) ?? t('strategy.parts.notKnown'),
        // One of its books may be without a sum while another has one: it stands there with the reason.
        books: books.some(({ metric }) => isAvailable(metric)) ? books.map((book) => ({ ...book, none: isAvailable(book.metric) ? null : emptyText(book.metric, t('strategy.parts.notKnown'), t, locale.value) })) : [],
        // Two lengths share a scale only where they are of one currency.
        needs: one.together.map((all) => {
            const own = books.find(({ metric }) => isAvailable(metric) && metric.currency === all.currency)?.metric ?? null;
            const most = Math.max(numberOf(own), numberOf(all.need));

            return { ...all, cashWide: own && most > 0 ? (Math.max(0, numberOf(own)) / most) * 100 : null, needWide: most > 0 ? (numberOf(all.need) / most) * 100 : null };
        }),
        uses: one.options.map((row) => ({
            ...row, id: row.option.id, title: row.option.title, to: optionAt({ id: row.option.id, company_id: one.company_id }), why: row.figures ? null : sentenceOf(row.why_none, locale.value),
            note: formatFacts([STILL_OPEN.includes(row.option.state) ? null : t(`strategy.group.states.${row.option.state}`), t(`strategy.parts.project.cases.${row.chosen}`), row.later_months > 0 ? tn('strategy.group.scenario.later', row.later_months) : null].filter(Boolean), locale.value),
        })),
        months: one.together.map((all) => ({
            ...all, course: all.months.map((row) => row.cash_so_far), rows: all.months.map((row, index) => ({
                id: index, month: monthOf(row.month, locale.value) ?? word('atStart'),
                ...Object.fromEntries(['cash', 'cash_so_far'].map((key) => [key, row[key] === null ? t('strategy.parts.notKnown') : formatDecimal(row[key], { decimals: all.need?.decimals ?? all.net_cash?.decimals ?? 2, locale: locale.value })])),
            })),
        })),
    };
}));
const active = computed(() => companies.value.filter(({ uses, together_none: none, left_out_because: left }) => uses.length > 0 || none || left?.length > 0));
const monthColumns = (currency) => [{ key: 'month', label: word('month'), primary: true }, { key: 'cash', label: word('inMonth', { currency }), numeric: true }, { key: 'cash_so_far', label: word('soFar', { currency }), numeric: true }];
</script>

<template>
  <Gripping form="step" :wide="8" :rows="[380, 0]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('carries')" :wide="12" :grips="grips">
        <div class="then">
          <article v-for="one in companies" :key="one.company_id">
            <h3><bdi>{{ one.name }}</bdi></h3>
            <dl>
              <div v-if="one.why"><dt>{{ word('cash') }}</dt><dd class="then__why">{{ isolateFigures(one.why) }}</dd></div>
              <div v-for="book in one.books" :key="book.name ?? 'all'"><dt>{{ isolateFigures(word('cashOn', { day: one.day })) }} <bdi v-if="book.name">{{ book.name }}</bdi></dt><dd v-if="book.none" class="then__why">{{ isolateFigures(book.none) }}</dd><dd v-else class="then__figure"><FigureValue :metric="book.metric" /></dd></div>
              <div v-for="all in one.needs" :key="all.currency"><dt>{{ word('most') }}</dt><dd class="then__figure"><FigureValue :metric="all.need" /></dd></div>
            </dl>
            <template v-for="all in one.needs" :key="all.currency"><span v-if="all.needWide !== null" class="then__bars" aria-hidden="true"><Stretch v-if="all.cashWide !== null" look="full" hue="azure" :round="8" :style="{ inlineSize: `${all.cashWide}%` }" /><Stretch look="open" hue="coral" :round="8" :style="{ inlineSize: `${all.needWide}%` }" /></span></template>
            <p v-if="one.uses.length === 0">{{ word('nothing') }}</p>
          </article>
        </div>
      </Tile>
    </template>
    <template #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
  </Gripping>
  <ListNotes :notes="sentencesOf(record.said ?? [], locale)" />
  <Tile v-for="one in active" :key="one.company_id" :title="one.name" :period="word('done')" :wide="12">
    <div class="uses">
      <div class="uses__each">
        <article v-for="use in one.uses" :key="use.id">
          <h3><OpenableName :to="use.to"><bdi>{{ use.title }}</bdi></OpenableName></h3>
          <p>{{ isolateFigures(use.note) }}</p>
          <dl>
            <div><dt>{{ word('need') }}</dt><dd><FigureValue :metric="use.need" /></dd></div>
            <template v-if="use.figures"><div v-for="[key, name, kind] in CASE_FIGURES" :key="key"><dt>{{ t(`strategy.parts.project.figures.${name}`) }}</dt><dd><FigureValue :metric="use.figures[key]" :kind="kind" /></dd></div></template>
          </dl>
          <p v-if="use.why">{{ isolateFigures(use.why) }}</p>
        </article>
        <section v-for="all in one.months" :key="all.currency" class="uses__all">
          <h3>{{ word('together', { currency: all.currency }) }}</h3>
          <p class="uses__net">{{ t('strategy.parts.project.figures.net_cash') }} <strong><FigureValue :metric="all.net_cash" /></strong></p>
          <CashCourse :values="all.course" />
          <FoldedPart :label="word('byMonth')"><DataTable :columns="monthColumns(all.currency)" :rows="all.rows" :most="12" /></FoldedPart>
        </section>
      </div>
      <SaidLines :said="one.together_none" />
      <SaidLines :said="one.left_out_because" :title="word('leftOut')" />
    </div>
  </Tile>
</template>

<style scoped>
.then { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-6); block-size: 100%; }
.then article { display: grid; gap: var(--space-3); }
.then h3, .uses h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.then dl { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.then dt, .uses dt, .then p, .uses p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.then p, .uses p { margin: 0; }
.then dd, .uses dd { margin: 0; }
.then__figure { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.then__why { font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.then__bars { display: grid; gap: var(--space-1); }
.then__bars :deep(svg) { min-inline-size: 6px; block-size: 28px; }
.uses { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.uses__each { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: var(--space-5) var(--space-6); }
.uses article { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
.uses dl { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; }
.uses dl div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.uses dd { font-size: var(--type-2); font-weight: var(--weight-figure); }
.uses dl div:first-child dd { font-size: var(--type-4); }
.uses__all { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-3); min-width: 0; }
.uses__net strong { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
@media (max-width: 719px) { .then__figure { font-size: var(--type-4); } }
</style>
