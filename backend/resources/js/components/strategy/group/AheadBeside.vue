<script setup>
/* The months to come of each company by itself, carried on from its own past. One book, one chart, one currency. */
import { computed } from 'vue';
import ChartFigure from '../ChartFigure.vue';
import ForecastChart from '../../ForecastChart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import SaidLines from '../SaidLines.vue';
import { callsBy } from '../../../lib/strategy/group.js';
import { formatDecimal } from '../../../lib/money.js';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ figure, title, companies }` */
    ahead: { type: Object, required: true },
    scope: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
/** How many months of the past stand beside those to come: enough to see a year come round again. */
const PAST = 18;

function drawn({ book, currency, decimals, outlook, metric, doubted }, company) {
    const { projection, history, points, grain } = outlook ?? {};
    const last = points?.at(-1) ?? null;
    const amount = (value) => `${formatDecimal(value, { decimals, locale: locale.value })} ${currency}`;
    const month = last ? formatBucket(last.bucket, 'month', locale.value, { long: true }) : null;

    return {
        key: `${company}-${book ?? ''}`, book, currency, decimals, history: (history ?? []).slice(-PAST), points: points ?? [], grain, isDrawn: points?.length > 0,
        says: last === null ? null : last.lower !== null
            ? word('expectBetween', { month, amount: amount(last.value), low: amount(last.lower), high: amount(last.upper) })
            : word('expect', { month, amount: amount(last.value) }),
        why: [
            doubted ? tn('strategy.group.compare.doubted', doubted.count, { basis: inLocale(doubted, 'basis', locale.value) }) : null,
            projection && !projection.available ? inLocale(projection, 'reason', locale.value) : null,
            metric ? inLocale(metric, 'detail', locale.value) : null,
        ].filter(Boolean),
        method: projection?.available ? [inLocale(projection, 'method_label', locale.value), inLocale(projection, 'methodology', locale.value), inLocale(projection, 'interval_basis', locale.value), inLocale(projection, 'caveat', locale.value)].filter(Boolean) : [],
    };
}
const companies = computed(() => props.ahead.companies.map((one) => ({ ...one, name: called.value(one.company_id), charts: (one.lines ?? []).map((line) => drawn(line, one.company_id)) })));
</script>

<template>
  <div class="ahead">
    <section v-for="one in companies" :key="one.company_id">
      <h3><bdi>{{ one.name }}</bdi></h3>
      <p v-if="one.until" class="ahead__note">{{ word('until', { day: formatDate(one.until, locale) }) }}</p>
      <SaidLines :said="one.why_not_added" />
      <template v-for="chart in one.charts" :key="chart.key">
        <ChartFigure v-if="chart.isDrawn" :title="chart.book ?? sentenceOf(ahead.title, locale)" :says="chart.says" :unit="chart.currency" :method="chart.method">
          <ForecastChart :history="chart.history" :points="chart.points" :currency="chart.currency" :currency-decimals="chart.decimals" :grain="chart.grain" :height="220" :label="chart.book ?? one.name" />
        </ChartFigure>
        <SaidLines :said="chart.why" :title="chart.isDrawn ? null : chart.book" />
      </template>
      <NothingYet v-if="one.state !== 'told'" :text="sentenceOf(one.said, locale) ?? inLocale(one.metric, 'detail', locale) ?? word('notAhead')" />
    </section>
  </div>
</template>

<style scoped>
.ahead { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-5); align-items: start; }
.ahead section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); min-width: 0; }
.ahead h3 { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.ahead__note { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
