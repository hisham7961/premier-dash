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
/** What there is to choose from did not come, so there is no question to put. */
const refused = computed(() => [catalogue, dimensionCatalogue].find((one) => one.blocked.value) ?? null);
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
            ? `${grainName(chosenGrain.value)} (${t('outlook.automaticBucket')})`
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

/*
 * Why an error figure is withheld, in the server's own words, when one is withheld.
 *
 * The field is present only where there is nothing to publish, so there is nothing to decide
 * here: if the engine wrote a sentence, the sentence is printed. Two states arrive in it and
 * the reader needs to tell them apart — a method the history was too short to hold anything out
 * from, and a method measured over a single held-out window whose figures are deliberately not
 * quoted. Three em dashes and no sentence read as neither.
 */
const reasonOf = (accuracy) =>
    (locale.value === 'ar' ? accuracy?.reason_ar : accuracy?.reason) ?? null;

/*
 * The one sentence every candidate shares, when they all share one.
 *
 * A history between one and two held-out windows long withholds every candidate's figures for
 * the same reason, in the same words, and copying forty words onto each of five rows is a wall
 * rather than a disclosure. Said once above the table in that case, and per row in every other
 * — where the rows differ it is because the methods differ, and the difference is the point.
 */
const sharedReason = computed(() => {
    const entries = projection.value?.considered ?? [];
    const first = reasonOf(entries[0]?.accuracy);

    if (entries.length < 2 || !first) return null;

    return entries.every((entry) => reasonOf(entry.accuracy) === first) ? first : null;
});

/** The measured buckets the fit was moved off, and why. Null on an unholed series. */
const excluded = computed(() =>
    (locale.value === 'ar'
        ? projection.value?.buckets_excluded_reason_ar
        : projection.value?.buckets_excluded_reason) ?? null,
);

/**
 * Why the chart carries no rings, when it carries none for want of a typical figure.
 *
 * A period in which most buckets record no trade has no typical bucket to measure an unusual
 * one against, so the scan draws nothing — and a chart with no rings reads as a period with no
 * surprises in it unless this says otherwise (FOR-01). The server writes the sentence in both
 * languages; nothing is phrased here.
 */
const noBaseline = computed(() =>
    (locale.value === 'ar'
        ? meta.value?.anomalies_unavailable?.said?.ar
        : meta.value?.anomalies_unavailable?.said?.en) ?? null,
);

/** What the history itself has to say: periods that are estimates, and why a period has no figure. */
const notes = computed(() =>
    (meta.value?.notes ?? []).map((note) => (locale.value === 'ar' ? note.ar : note.en)),
);

/** The methods that were scored, worst-to-best left as the server ordered them. */
const consideredColumns = computed(() => [
    { key: 'label', label: t('outlook.method'), align: 'start' },
    { key: 'mae', label: t('outlook.mae'), align: 'end' },
    { key: 'mape', label: t('outlook.mape'), align: 'end' },
    { key: 'rmse', label: t('outlook.rmse'), align: 'end' },
]);

/*
 * What the three error figures are errors IN.
 *
 * On a sparse series the methods are compared on the total over a held-out window of several
 * buckets rather than on a single bucket — `Accuracy::basis` says so in the payload, and nothing
 * here rendered it. The reader saw an RMSE of 0.0000 beside a wide dashed projection with nothing
 * on the screen saying the figure was an error in a two-bucket total, which is the one sentence
 * that makes the two halves of this page readable together.
 */
const accuracyBasis = computed(() =>
    (locale.value === 'ar'
        ? projection.value?.accuracy?.basis_ar
        : projection.value?.accuracy?.basis) ?? null,
);

const consideredRows = computed(() =>
    (projection.value?.considered ?? []).map((entry) => ({
        id: entry.method,
        label: (locale.value === 'ar' ? entry.label_ar : entry.label)
            + (entry.method === projection.value?.method ? ` (${t('outlook.chosen')})` : ''),
        // Under the method's own name, so the three figure columns stay columns of figures.
        note: sharedReason.value ? null : reasonOf(entry.accuracy),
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

async function begin() {
    await Promise.all([catalogue.load(), dimensionCatalogue.load()]);
    // Revenue where it is theirs to read, and otherwise the first figure that is.
    if (projectable.value.length > 0 && !projectable.value.some(({ id }) => id === question.metric)) question.metric = projectable.value[0].id;
    await run();
}
onMounted(begin);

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

        <StateBlock v-if="refused" :state="refused.state.value" @retry="begin" />
        <StateBlock v-else-if="answer.blocked.value" :state="answer.state.value" @retry="run" />
        <StateBlock v-else-if="(catalogue.isLoading.value || dimensionCatalogue.isLoading.value || answer.isLoading.value) && !data" state="loading" :rows="5" />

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

                <!--
                    Three sentences about one chart, and they are in this order because they
                    narrow: what the window could not measure, what has not finished yet, and
                    then what the fit was left with. The first two stay outside the
                    projection's own card, where they have always been, because they are facts
                    about the measured line rather than about the fit — the chart draws the
                    history whether or not a projection was made, and where every bucket in the
                    window was unmeasurable the history is empty and the first of them is the
                    only account of why the chart is.
                -->
                <p v-if="meta?.buckets_not_measured" class="outlook__note">
                    {{ tn('outlook.gaps', meta.buckets_not_measured) }}
                </p>

                <!-- Which of these periods nobody measured, and why. The points are hollow in the chart. -->
                <p v-for="note in notes" :key="note" class="outlook__note">{{ note }}</p>

                <p v-if="meta?.buckets_incomplete" class="outlook__note">
                    {{ tn('outlook.incomplete', meta.buckets_incomplete) }}
                </p>

                <p v-if="meta?.buckets_dropped" class="outlook__note">
                    {{ tn('outlook.dropped', meta.buckets_dropped) }}
                </p>

                <!--
                    The third is about the line itself and cannot wait for the methodology card
                    below: a fit moved off five measured buckets because of a hole draws exactly
                    like one that read all thirteen, so a reader who stops at the chart has
                    still been told. The engine writes it in both languages, counts included —
                    nothing is phrased here.
                -->
                <p v-if="excluded" class="outlook__note">{{ excluded }}</p>

                <!--
                    And the rings, or rather their absence. Last, because it is the narrowest of
                    the five and the only one that explains something the chart does *not* draw.
                -->
                <p v-if="noBaseline" class="outlook__note">{{ noBaseline }}</p>
            </UiCard>

            <UiCard v-if="projection?.available" :title="t('outlook.howItWasMade')">
                <dl class="outlook__facts">
                    <div>
                        <dt>{{ t('outlook.method') }}</dt>
                        <dd>{{ locale === 'ar' ? projection.method_label_ar : projection.method_label }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('outlook.measuredBuckets') }}</dt>
                        <dd><bdi>{{ observations - (meta?.buckets_estimated ?? 0) }}</bdi></dd>
                    </div>
                    <div v-if="meta?.buckets_estimated">
                        <dt>{{ t('outlook.estimatedBuckets') }}</dt>
                        <dd><bdi>{{ meta.buckets_estimated }}</bdi></dd>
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

                <!-- What those error figures are errors in, where it is not one bucket. -->
                <p v-if="accuracyBasis" class="outlook__note">{{ accuracyBasis }}</p>

                <!--
                    Why the error above is a dash, immediately under it. A method measured on a
                    single held-out window and deliberately not published reads, with only the
                    dash, as a method nobody checked — which is the opposite of what happened.
                -->
                <p v-if="reasonOf(projection.accuracy)" class="outlook__methodology">
                    {{ reasonOf(projection.accuracy) }}
                </p>

                <p class="outlook__methodology">
                    {{ locale === 'ar' ? projection.methodology_ar : projection.methodology }}
                </p>

                <p v-if="projection.interval_shown" class="outlook__methodology">
                    {{ locale === 'ar' ? projection.interval_basis_ar : projection.interval_basis }}
                </p>
                <!-- Where the server says WHY no band was drawn, that sentence stands in for the
                     generic line: on a sparse series it is the same sentence that explains the
                     error figures above. -->
                <p v-else class="outlook__methodology">
                    {{ (locale === 'ar' ? projection.interval_basis_ar : projection.interval_basis) || t('outlook.noBand') }}
                </p>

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
                <!-- Beside the figures themselves, not only on the card above: these three
                     columns are the error figures, and a column of errors in a window total
                     labelled only "RMSE" is not a column a reader can act on. -->
                <p v-if="accuracyBasis" class="outlook__note">{{ accuracyBasis }}</p>
                <p v-if="sharedReason" class="outlook__note">{{ sharedReason }}</p>
                <DataTable :columns="consideredColumns" :rows="consideredRows" :empty-text="t('table.noResults')">
                    <template #cell-label="{ row }">
                        <bdi>{{ row.label }}</bdi>
                        <!-- A row whose three figures are dashes says which of the two reasons
                             it has, rather than leaving the reader to guess at a blank. -->
                        <span v-if="row.note" class="outlook__rowNote">{{ row.note }}</span>
                    </template>
                </DataTable>
            </UiCard>

            <UiCard :title="t('outlook.anomalies')">
                <p class="outlook__note">{{ t('outlook.anomaliesNote') }}</p>

                <!-- Said in a line rather than through an empty table: nothing unusual is an
                     answer, and an empty-state panel would read as missing data. -->
                <p v-if="!anomalyRows.length" class="outlook__quiet">{{ t('outlook.nothingUnusual') }}</p>
                <DataTable v-else :columns="anomalyColumns" :rows="anomalyRows" />
            </UiCard>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/*
 * Literal values from the scales in `docs/DESIGN_SYSTEM.md` — spacing on the 4px base,
 * `body-sm` at 13.5/20 and `label` at 12.5/16 — because the names this file used for them
 * (`--space-3`, `--space-4`, `--text-small`, `--text-label`, `--text-secondary`) are defined
 * nowhere: `resources/css/app.css` declares `--text`, `--text-muted`, `--text-subtle` and the
 * radii, and no spacing or type token at all. An unresolvable `var()` is not a fallback, it is
 * an invalid declaration, so every rule below that named one was being dropped — the three
 * sentences under the chart ran together with no margin between them, the labels in the facts
 * row were body-sized, and the caveat was full-strength text rather than a step down. This was
 * the only file in `resources/js` using any of the five.
 */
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
    font-size: var(--type-0);
    font-weight: 500;
    line-height: var(--leading-head);
    margin-bottom: var(--space-1);
}

.outlook__facts dd {
    margin: 0;
    font-variant-numeric: tabular-nums;
    font-weight: 500;
}

.outlook__methodology,
.outlook__note {
    color: var(--text-muted);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    margin: 0 0 var(--space-3);
    max-width: 68ch;
}

/* The last sentence of a block carries no margin of its own; the card's padding ends it. */
.outlook__methodology:last-child,
.outlook__note:last-child {
    margin-bottom: 0;
}

.outlook__caveat {
    border-inline-start: 2px solid var(--border-strong);
    color: var(--text);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    margin: var(--space-4) 0 0;
    max-width: 68ch;
    padding-inline-start: var(--space-3);
}

.outlook__quiet {
    color: var(--text);
    margin: 0;
}

/*
 * The sentence under a method's name in the table of candidates. A second line rather than a
 * second column: it is prose of forty words, and the three columns beside it hold figures that
 * have to stay comparable down the stack. Size and weight are stated because the method name
 * is the card's heading on a phone, where DataTable sets both on the cell.
 */
.outlook__rowNote {
    display: block;
    color: var(--text-muted);
    font-size: var(--type-1);
    font-weight: 400;
    line-height: var(--leading-head);
    margin-block-start: var(--space-1);
    max-width: 62ch;
}

/* The refusal. Not muted and not small: on a refused question it is the whole answer. */
.outlook__unavailable {
    color: var(--text);
    margin: 0 0 var(--space-4);
    max-width: 68ch;
}
</style>
