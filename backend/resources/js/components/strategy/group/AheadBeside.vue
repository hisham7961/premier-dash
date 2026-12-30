<script setup>
/*
 * The months to come of each company by itself, carried on from its own past: where the last of them is likely to lie, and the course to it. One
 * book, one chart, one currency. How it is reckoned is the same for all of them and stands once under them.
 */
import { computed } from 'vue';
import ExplainNotes from '../../ExplainNotes.vue';
import FigureText from '../../ui/FigureText.vue';
import ForecastChart from '../../ForecastChart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import SaidLines from '../SaidLines.vue';
import { formatDecimal } from '../../../lib/money.js';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ figure, title, companies }` */
    ahead: { type: Object, required: true },
    called: { type: Function, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
/** How many months of the past stand beside those to come: enough to see a year come round again. */
const PAST = 18;

function drawn({ book, currency, decimals, outlook, metric, doubted }, company) {
    const { projection, history, points, grain } = outlook ?? {};
    const last = points?.at(-1) ?? null;
    const amount = (value) => `${formatDecimal(value, { decimals, locale: locale.value })} ${currency}`;
    const month = last ? formatBucket(last.bucket, 'month', locale.value, { long: true }) : null;

    return {
        key: `${company}-${book ?? ''}`, book, currency, decimals, history: (history ?? []).slice(-PAST), points: points ?? [], grain, isDrawn: points?.length > 0,
        month: last ? word('inMonth', { month }) : null, likely: last?.value ?? null,
        between: last?.lower === null || last === null ? null : word('between', { low: amount(last.lower), high: amount(last.upper) }),
        why: [
            doubted ? tn('strategy.group.compare.doubted', doubted.count, { basis: inLocale(doubted, 'basis', locale.value) }) : null,
            projection && !projection.available ? inLocale(projection, 'reason', locale.value) : null,
            metric ? inLocale(metric, 'detail', locale.value) : null,
        ].filter(Boolean),
        method: projection?.available ? [inLocale(projection, 'method_label', locale.value), inLocale(projection, 'methodology', locale.value), inLocale(projection, 'interval_basis', locale.value), inLocale(projection, 'caveat', locale.value)].filter(Boolean) : [],
    };
}
const companies = computed(() => props.ahead.companies.map((one) => ({ ...one, name: props.called(one.company_id), charts: (one.lines ?? []).map((line) => drawn(line, one.company_id)) })));
const method = computed(() => [...new Set(companies.value.flatMap(({ charts }) => charts.flatMap((chart) => chart.method)))]);
</script>

<template>
  <div class="ahead">
    <section v-for="one in companies" :key="one.company_id">
      <h3><bdi>{{ one.name }}</bdi></h3>
      <SaidLines :said="one.why_not_added" />
      <template v-for="chart in one.charts" :key="chart.key">
        <figure v-if="chart.isDrawn">
          <figcaption>
            <p v-if="chart.book"><bdi>{{ chart.book }}</bdi></p>
            <p>{{ sentenceOf(ahead.title, locale) }} <span>{{ isolateFigures(chart.month) }}</span></p>
            <p class="ahead__likely"><FigureText :metric="{ state: 'estimated', value: chart.likely, currency: chart.currency, decimals: chart.decimals }" kind="money" :decimals="0" /></p>
            <p v-if="chart.between">{{ isolateFigures(chart.between) }}</p>
          </figcaption>
          <ForecastChart :history="chart.history" :points="chart.points" :currency="chart.currency" :currency-decimals="chart.decimals" :grain="chart.grain" :height="240" :label="chart.book ?? one.name" />
        </figure>
        <SaidLines :said="chart.why" :title="chart.isDrawn ? null : chart.book" />
      </template>
      <NothingYet v-if="one.state !== 'told'" :text="sentenceOf(one.said, locale) ?? inLocale(one.metric, 'detail', locale) ?? word('notAhead')" />
      <p v-if="one.until" class="ahead__note">{{ isolateFigures(word('until', { day: formatDate(one.until, locale) })) }}</p>
    </section>
    <ExplainNotes class="ahead__method" :title="t('strategy.parts.chart.method')" :notes="method" />
  </div>
</template>

<style scoped>
.ahead { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-6); align-items: start; }
.ahead section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); min-width: 0; }
.ahead figure { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); margin: 0; }
.ahead h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.ahead figcaption p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.ahead figcaption .ahead__likely { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.ahead__note { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.ahead__method { grid-column: 1 / -1; }
</style>
