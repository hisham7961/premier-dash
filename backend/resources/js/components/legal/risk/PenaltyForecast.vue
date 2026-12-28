<script setup>
/*
 * What penalties would come to if they kept arriving as they have, or why nobody can say.
 *
 * Arithmetic over amounts already recorded, and it says so beside the line: which method was used,
 * how far off it was on the months that are over, and the rules the amounts rest on.
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import ForecastChart from '../../ForecastChart.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StateBlock from '../../StateBlock.vue';
import { figure } from '../../figureText.js';
import { risks as api } from '../../../api/endpoints.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { foundFrom, inLanguage, today } from '../../../lib/legalRisk.js';
import { formatBucket, formatList } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();

const ahead = ref(3);
const forecast = useEntityResource(
    (entity, signal) => api.forecast(entity, { from: foundFrom('any'), to: today(), horizon: ahead.value }, signal),
    () => ahead.value,
);

const answer = computed(() => forecast.data.value?.data ?? {});
const projection = computed(() => answer.value.projection ?? {});
const said = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);

/** Every month from the first to the last, with a break where nothing was recorded. */
const history = computed(() => {
    const series = answer.value.series ?? {};
    const months = Object.keys(series).sort();
    if (months.length === 0) return [];

    const out = [];
    let [year, month] = months[0].split('-').map(Number);

    for (let at = months[0]; at <= months.at(-1);) {
        out.push({ bucket: `${at}-01`, value: series[at] ?? null });
        month += 1;
        if (month > 12) [year, month] = [year + 1, 1];
        at = `${year}-${String(month).padStart(2, '0')}`;
    }

    return out;
});

const monthsAhead = computed(() => [3, 6, 12].map((number) => ({ value: number, label: tn('legal.risk.monthsAhead', number) })));

const why = computed(() => {
    if (answer.value.unavailable_reason) return t(`metric.reason.${answer.value.unavailable_reason}`);
    if (history.value.length === 0) return t('legal.risk.forecastNone');

    return said(projection.value, 'reason') ?? said(projection.value, 'detail') ?? t('metric.reason.insufficient_history');
});

const remarks = computed(() => [
    answer.value.unpriceable > 0 && tn('legal.risk.forecastUnpriced', answer.value.unpriceable),
    answer.value.banded_buckets?.length > 0 && t('legal.risk.forecastLow', {
        months: formatList(answer.value.banded_buckets.map((bucket) => formatBucket(`${bucket}-01`, 'month', locale.value)), locale.value),
    }),
    said(projection.value, 'buckets_excluded_reason'),
].filter(Boolean));

const columns = computed(() => [
    { key: 'label', label: t('legal.risk.method'), primary: true },
    { key: 'error', label: t('legal.risk.averageError'), numeric: true, sentence: true },
]);

const methods = computed(() => (projection.value.considered ?? []).map((one) => ({
    id: one.method,
    label: one.method === projection.value.method ? `${said(one, 'label')} (${t('legal.risk.methodUsed')})` : said(one, 'label'),
    error: one.accuracy?.mae == null
        ? t('legal.risk.notTested')
        : figure(formatDecimal(one.accuracy.mae, { decimals: answer.value.currency_decimals, locale: locale.value }), answer.value.currency),
})));

const rules = computed(() => (answer.value.rules ?? []).map((rule) => said(rule, 'title')).filter(Boolean));
</script>

<template>
  <ResourceState :resource="forecast">
    <StateBlock v-if="answer.exposure_withheld" state="forbidden" :body="t('legal.risk.forecastWithheld')" />
    <div v-else class="forecast">
      <SegmentedTabs v-model="ahead" :options="monthsAhead" :aria-label="t('legal.risk.ahead')" class="forecast__ahead" />

      <template v-if="projection.available">
        <ForecastChart
          :history="history"
          :points="projection.points"
          :label="t('legal.risk.forecastChart')"
          :currency="answer.currency"
          :currency-decimals="answer.currency_decimals"
          :height="260"
        />
        <p class="forecast__caption">{{ t('legal.risk.forecastChart') }} ({{ answer.currency }})</p>
      </template>
      <p v-else class="forecast__why">{{ why }}</p>

      <ul v-if="remarks.length > 0" class="forecast__remarks">
        <li v-for="remark in remarks" :key="remark">{{ remark }}</li>
      </ul>

      <ExplainNotes
        :title="t('legal.risk.forecastHow')"
        :notes="[said(answer, 'caveat'), said(projection, 'methodology'), said(projection, 'interval_basis'), rules.length > 0 && t('legal.risk.forecastRules', { rules: formatList(rules, locale) })]"
      >
        <DataTable v-if="methods.length > 0" :columns="columns" :rows="methods" />
      </ExplainNotes>
    </div>
  </ResourceState>
</template>

<style scoped>
.forecast {
    display: grid;
    gap: var(--space-3);
    padding: var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.forecast__ahead { justify-self: start; }
.forecast__caption, .forecast__why, .forecast__remarks {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.forecast__why { max-width: 46rem; color: var(--text); }
.forecast__remarks { padding: 0; list-style: none; }
</style>
