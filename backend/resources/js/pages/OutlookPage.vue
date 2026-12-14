<script setup>
/*
 * Outlook — نظرة مستقبلية.
 *
 * One figure, extended. The reader picks a metric, a bucket size and how far ahead; the
 * server reads the history through the same engine the dashboard uses, scores every method
 * the history is long enough for against held-out buckets of that very series, and projects
 * with whichever was least wrong.
 *
 * The page is built around the part a forecast screen usually leaves out. The line is the
 * smallest thing on it: beside it sits the method that was chosen, how wrong that method has
 * been on this history, what the methods it beat scored, and a sentence saying what a
 * projection is not. An owner who cannot see those four things cannot tell a useful line
 * from a confident one.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import ForecastChart from '../components/ForecastChart.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import UiCard from '../components/UiCard.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { metricLabel } from '../lib/analysis.js';
import { formatDecimal } from '../lib/money.js';
import { formatDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);

/** The question. Identifiers only; the server validates every one of them. */
const question = reactive({
    metric: 'revenue',
    // Empty means "whatever the period deserves": thirty days asked monthly is two points,
    // and a forecasting page whose first answer is "not enough history" is a page nobody
    // opens twice. The server picks from the range, and the picker says what it picked.
    grain: '',
    horizon: 6,
    method: '',
});

const catalogue = useResource(() => intelligence.metrics());
const dimensionCatalogue = useResource(() => intelligence.dimensions());
const answer = useResource((signal, payload) => intelligence.forecast(payload, signal));

const metrics = computed(() => catalogue.data.value?.data ?? []);
const data = computed(() => answer.data.value?.data ?? null);
const meta = computed(() => answer.data.value?.meta ?? null);
const projection = computed(() => data.value?.projection ?? null);
const anomalies = computed(() => data.value?.anomalies ?? []);
const history = computed(() => data.value?.history ?? []);

/*
 * Only figures that make sense extended. A balance is a position at a moment and a ratio is
 * not additive over time; projecting either from a run of buckets would be arithmetic about
 * nothing. The catalogue already excludes anything this reader may not see.
 */
const projectable = computed(() =>
    metrics.value.filter((metric) => metric.aggregation === 'additive' && metric.value_type !== 'percent'),
);

/*
 * Bucket sizes come from the server's own vocabulary, in both languages, rather than from a
 * list typed here: an hourly bucket is offered where the engine offers one and nowhere else.
 */
const grains = computed(() =>
    (dimensionCatalogue.data.value?.meta?.grains ?? []).filter((grain) => grain.id !== 'hour'),
);

const methods = computed(() => meta.value?.methods ?? []);

const metricOptions = computed(() =>
    projectable.value.map((metric) => ({ value: metric.id, label: metricLabel(metric, locale.value) })),
);

const grainName = (grain) => (locale.value === 'ar' ? grain.ar : grain.en);

const chosenGrain = computed(() => grains.value.find((grain) => grain.id === meta.value?.grain) ?? null);

const grainOptions = computed(() => [
    {
        value: '',
        // The bucket first and the marker after it, so the word that matters survives a
        // narrow select: a native option clips, it does not ellipsise.
        label: chosenGrain.value
            ? `${grainName(chosenGrain.value)} · ${t('outlook.automaticBucket')}`
            : t('outlook.automaticBucket'),
    },
    ...grains.value.map((grain) => ({ value: grain.id, label: grainName(grain) })),
]);

const horizonOptions = computed(() =>
    [3, 6, 12].map((n) => ({ value: n, label: tn('outlook.buckets', n) })),
);

/*
 * A method the history is too short for is still offered, with what it would need written
 * beside it. Hiding it would leave the reader wondering why a forecasting page knows only
 * three methods; saying "needs 24 measured periods" tells them what to widen the date to.
 */
const methodOptions = computed(() => [
    { value: '', label: t('outlook.automatic') },
    ...methods.value.map((method) => ({
        value: method.id,
        label: (locale.value === 'ar' ? method.ar : method.en)
            + (observations.value < method.minimum_observations
                ? ` — ${tn('outlook.needs', method.minimum_observations)}`
                : ''),
    })),
]);
const observations = computed(() => meta.value?.observations ?? 0);

const currency = computed(() => meta.value?.currency ?? null);
const currencyDecimals = computed(() => meta.value?.currency_decimals ?? 2);

const definition = computed(() =>
    metrics.value.find((metric) => metric.id === question.metric) ?? null,
);

const plotted = computed(() => (definition.value ? metricLabel(definition.value, locale.value) : question.metric));

const isMoney = computed(() => definition.value?.value_type === 'money');

function printed(value) {
    if (value === null || value === undefined || value === '') return '—';
    const amount = formatDecimal(String(value), {
        decimals: isMoney.value ? currencyDecimals.value : 0,
        locale: locale.value,
    });
    return isMoney.value && currency.value ? `${amount} ${currency.value}` : amount;
}

async function run() {
    await answer.load({
        ...filters.analyticsQuery,
        metric: question.metric,
        grain: question.grain || null,
        horizon: Number(question.horizon),
        method: question.method || null,
    });
}

/** The methods that were scored, worst-to-best left as the server ordered them. */
const consideredColumns = computed(() => [
    { key: 'label', label: t('outlook.method'), align: 'start' },
    { key: 'mae', label: t('outlook.mae'), align: 'end' },
    { key: 'mape', label: t('outlook.mape'), align: 'end' },
    { key: 'rmse', label: t('outlook.rmse'), align: 'end' },
]);

const consideredRows = computed(() =>
    (projection.value?.considered ?? []).map((entry) => ({
        id: entry.method,
        label: (locale.value === 'ar' ? entry.label_ar : entry.label)
            + (entry.method === projection.value?.method ? ` · ${t('outlook.chosen')}` : ''),
        mae: printed(entry.accuracy?.mae),
        mape: entry.accuracy?.mape === null || entry.accuracy?.mape === undefined
            ? '—'
            : `${formatDecimal(String(entry.accuracy.mape), { decimals: 2, locale: locale.value })}%`,
        rmse: printed(entry.accuracy?.rmse),
    })),
);

const anomalyColumns = computed(() => [
    { key: 'bucket', label: t('outlook.period'), align: 'start' },
    { key: 'direction', label: t('outlook.direction'), align: 'start' },
    { key: 'observed', label: t('outlook.observed'), align: 'end' },
    { key: 'expected', label: t('outlook.expected'), align: 'end' },
    { key: 'deviation', label: t('outlook.gap'), align: 'end' },
]);

const anomalyRows = computed(() =>
    anomalies.value.map((anomaly) => ({
        id: anomaly.bucket,
        bucket: formatDate(anomaly.bucket, locale.value),
        direction: t(`outlook.${anomaly.direction}`),
        observed: printed(anomaly.observed),
        expected: printed(anomaly.expected),
        deviation: printed(anomaly.deviation),
    })),
);

onMounted(async () => {
    await Promise.all([catalogue.load(), dimensionCatalogue.load()]);
    await run();
});

watch(
    () => [
        question.metric, question.grain, question.horizon, question.method,
        filters.range, filters.start, filters.end, filters.currency, filters.companies, filters.tax,
    ],
    run,
    { deep: true },
);
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('outlook.title')"
            :subtitle="t('outlook.subtitle')"
            show-range
            @open-filters="filterOpen = true"
        >
            <template #actions>
                <RouterLink class="back" :to="{ name: 'statistics' }">{{ t('statistics.title') }}</RouterLink>
            </template>
        </PageHeader>

        <UiCard>
            <div class="outlook__controls">
                <UiField :label="t('outlook.figure')" for-id="outlook-metric">
                    <UiSelect id="outlook-metric" v-model="question.metric" :options="metricOptions" />
                </UiField>

                <UiField :label="t('outlook.bucket')" for-id="outlook-grain">
                    <UiSelect id="outlook-grain" v-model="question.grain" :options="grainOptions" />
                </UiField>

                <UiField :label="t('outlook.horizon')" for-id="outlook-horizon">
                    <UiSelect id="outlook-horizon" v-model="question.horizon" :options="horizonOptions" />
                </UiField>

                <UiField :label="t('outlook.method')" for-id="outlook-method">
                    <UiSelect id="outlook-method" v-model="question.method" :options="methodOptions" />
                </UiField>
            </div>
        </UiCard>

        <StateBlock v-if="answer.blocked.value" :state="answer.state.value" @retry="run" />
        <StateBlock v-else-if="answer.isLoading.value && !data" state="loading" :rows="5" />

        <template v-else-if="data">
            <UiCard>
                <!-- Said before the line, not after it. -->
                <p v-if="!projection?.available" class="outlook__unavailable">
                    {{ locale === 'ar' ? projection?.reason_ar : projection?.reason }}
                </p>

                <ForecastChart
                    :history="history"
                    :points="projection?.points ?? []"
                    :label="plotted"
                    :currency="isMoney ? currency : null"
                    :currency-decimals="isMoney ? currencyDecimals : 0"
                    :grain="meta?.grain"
                    :anomalies="anomalies"
                    :height="320"
                />

                <p v-if="meta?.buckets_not_measured" class="outlook__note">
                    {{ tn('outlook.gaps', meta.buckets_not_measured) }}
                </p>

                <p v-if="meta?.buckets_incomplete" class="outlook__note">
                    {{ tn('outlook.incomplete', meta.buckets_incomplete) }}
                </p>
            </UiCard>

            <UiCard v-if="projection?.available" :title="t('outlook.howItWasMade')">
                <dl class="outlook__facts">
                    <div>
                        <dt>{{ t('outlook.method') }}</dt>
                        <dd>{{ locale === 'ar' ? projection.method_label_ar : projection.method_label }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('outlook.measuredBuckets') }}</dt>
                        <dd><bdi>{{ observations }}</bdi></dd>
                    </div>
                    <div>
                        <dt>{{ t('outlook.mae') }}</dt>
                        <dd><bdi>{{ printed(projection.accuracy?.mae) }}</bdi></dd>
                    </div>
                    <div>
                        <dt>{{ t('outlook.folds') }}</dt>
                        <dd><bdi>{{ projection.accuracy?.folds ?? 0 }}</bdi></dd>
                    </div>
                </dl>

                <p class="outlook__methodology">
                    {{ locale === 'ar' ? projection.methodology_ar : projection.methodology }}
                </p>

                <p v-if="projection.interval_shown" class="outlook__methodology">
                    {{ locale === 'ar' ? projection.interval_basis_ar : projection.interval_basis }}
                </p>
                <p v-else class="outlook__methodology">{{ t('outlook.noBand') }}</p>

                <p
                    v-if="projection.accuracy?.buckets_without_percentage"
                    class="outlook__note"
                >
                    {{ tn('outlook.noPercentage', projection.accuracy.buckets_without_percentage) }}
                </p>

                <!-- The sentence the whole page exists to keep honest. -->
                <p class="outlook__caveat">{{ locale === 'ar' ? projection.caveat_ar : projection.caveat }}</p>
            </UiCard>

            <UiCard v-if="consideredRows.length > 1" :title="t('outlook.considered')">
                <p class="outlook__note">{{ t('outlook.consideredNote') }}</p>
                <DataTable :columns="consideredColumns" :rows="consideredRows" :empty-text="t('table.noResults')" />
            </UiCard>

            <UiCard :title="t('outlook.anomalies')">
                <p class="outlook__note">{{ t('outlook.anomaliesNote') }}</p>

                <!-- Said in a line rather than through an empty table: nothing unusual is an
                     answer, and an empty-state panel would read as missing data. -->
                <p v-if="!anomalyRows.length" class="outlook__quiet">{{ t('outlook.nothingUnusual') }}</p>
                <DataTable v-else :columns="anomalyColumns" :rows="anomalyRows" />
            </UiCard>
        </template>

        <DateFilterSheet v-model:open="filterOpen" />
    </PageBody>
</template>

<style scoped>
.outlook__controls {
    display: grid;
    gap: var(--space-4);
    grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
}

.outlook__facts {
    display: grid;
    gap: var(--space-4);
    grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
    margin: 0 0 var(--space-4);
}

.outlook__facts dt {
    color: var(--text-muted);
    font-size: var(--text-label);
    margin-bottom: 2px;
}

.outlook__facts dd {
    margin: 0;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

.outlook__methodology,
.outlook__note {
    color: var(--text-muted);
    font-size: var(--text-small);
    margin: 0 0 var(--space-3);
    max-width: 68ch;
}

.outlook__caveat {
    border-inline-start: 2px solid var(--border-strong);
    color: var(--text-secondary);
    font-size: var(--text-small);
    margin: var(--space-4) 0 0;
    max-width: 68ch;
    padding-inline-start: var(--space-3);
}

.outlook__quiet {
    color: var(--text-secondary);
    margin: 0;
}

.outlook__unavailable {
    color: var(--text-secondary);
    margin: 0 0 var(--space-4);
    max-width: 68ch;
}
</style>
