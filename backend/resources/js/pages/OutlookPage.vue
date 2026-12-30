<script setup>
/*
 * Outlook — نظرة مستقبلية.
 *
 * One figure, extended. The reader picks a metric, a bucket size and how far ahead; the
 * server reads the history through the same engine the dashboard uses, scores every method
 * the history is long enough for against held-out buckets of that very series, and projects
 * with whichever was least wrong.
 *
 * What leads is the figure of the first period to come, on the line it continues, and under it
 * between what and what it may lie. What was asked rises into its foot, and on a phone comes after the answer. Beside it stands how far it can be trusted: the method that
 * was chosen, how wrong that method has been on this history, and a sentence saying what a
 * projection is not. An owner who cannot see those cannot tell a useful line from a confident
 * one. Then the periods that stood out, and what the methods it beat scored.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import ForecastChart from '../components/ForecastChart.vue';
import PageComing from '../components/layout/PageComing.vue';
import DataTable from '../components/DataTable.vue';
import FoldedPart from '../components/legal/FoldedPart.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import RowLine from '../components/layout/RowLine.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Tile from '../components/layout/Tile.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import OutlookAsk from '../components/OutlookAsk.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { metricLabel } from '../lib/analysis.js';
import { figure, isolate } from '../components/figureText.js';
import { formatDecimal } from '../lib/money.js';
import { formatBucket, formatDate, formatFacts } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { inOneLine } from '../lib/bilingual.js';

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
const choices = computed(() => ({ metricOptions: metricOptions.value, grainOptions: grainOptions.value, horizonOptions: horizonOptions.value, methodOptions: methodOptions.value }));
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
    return isMoney.value ? figure(amount, currency.value) : isolate(amount);
}

const said = (block, key) => (locale.value === 'ar' ? block?.[`${key}_ar`] : block?.[key]) ?? null;

/** A bucket coarser than a week is no date. Naming it as one says that a whole month lands on its first day. */
const nameOf = (bucket) => (['month', 'quarter', 'year'].includes(meta.value?.grain) ? formatBucket(bucket, meta.value.grain, locale.value, { long: true }) : formatDate(bucket, locale.value));

/** The first period to come. It is not measured, and the word for that stands beside the figure. */
const first = computed(() => (projection.value?.available ? projection.value.points?.[0] ?? null : null));
const lead = computed(() => (first.value === null ? null : { state: 'ok', value: first.value.value, currency: isMoney.value ? currency.value : null, decimals: isMoney.value ? currencyDecimals.value : 0 }));
/** Between what and what, where the server drew a band; without one, nothing is claimed. */
const between = computed(() => (first.value?.lower != null && first.value?.upper != null
    ? t('outlook.between', { low: printed(first.value.lower), high: printed(first.value.upper) })
    : null));
const period = computed(() => (first.value === null ? null : inOneLine([nameOf(first.value.bucket), t('outlook.projected')], locale.value)));

const measured = computed(() => observations.value - (meta.value?.buckets_estimated ?? 0));
const facts = computed(() => [
    { key: 'measured', label: t('outlook.measuredBuckets'), text: isolate(String(measured.value)) },
    ...(meta.value?.buckets_estimated ? [{ key: 'estimated', label: t('outlook.estimatedBuckets'), text: isolate(String(meta.value.buckets_estimated)) }] : []),
    { key: 'mae', label: t('outlook.mae'), text: projection.value?.accuracy?.mae === null || projection.value?.accuracy?.mae === undefined ? t('outlook.notTestedEnough') : printed(projection.value.accuracy.mae), isWord: projection.value?.accuracy?.mae === null || projection.value?.accuracy?.mae === undefined },
    { key: 'folds', label: t('outlook.folds'), text: isolate(String(projection.value?.accuracy?.folds ?? 0)) },
]);

/*
 * What is to be known of the line, in the order it narrows: what the window could not measure, which periods are
 * estimates and why one has no figure, what has not finished yet, what did not fit on the page, which periods the fit
 * was moved off, and why nothing is marked where nothing is.
 */
const lineNotes = computed(() => [
    excluded.value,
    meta.value?.buckets_not_measured ? tn('outlook.gaps', meta.value.buckets_not_measured) : null,
    ...notes.value,
    meta.value?.buckets_incomplete ? tn('outlook.incomplete', meta.value.buckets_incomplete) : null,
    meta.value?.buckets_dropped ? tn('outlook.dropped', meta.value.buckets_dropped) : null,
    noBaseline.value,
    projection.value?.available && first.value?.lower == null ? said(projection.value, 'interval_basis') || t('outlook.noBand') : null,
]);

/** How far it can be leaned on: a withheld error says why. A band that was not drawn is said under the drawing it is missing from. */
const sure = computed(() => [...new Set([
    accuracyBasis.value,
    reasonOf(projection.value?.accuracy),
    first.value?.lower == null ? null : said(projection.value, 'interval_basis'),
    projection.value?.accuracy?.buckets_without_percentage ? tn('outlook.noPercentage', projection.value.accuracy.buckets_without_percentage) : null,
].filter(Boolean))]);

const basisNotes = computed(() => [sharedReason.value, accuracyBasis.value, t('outlook.consideredNote')].filter(Boolean));
/** The ways that were tried are one line that names the one in use; how it was done is behind it, for whoever asks. */
const inUse = computed(() => formatFacts([t('outlook.inUse', { method: said(projection.value, 'method_label') ?? '—' }), tn('outlook.waysTried', consideredRows.value.length)], locale.value));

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
    { key: 'mae', label: t('outlook.mae'), numeric: true },
    { key: 'mape', label: t('outlook.mape'), numeric: true },
    { key: 'rmse', label: t('outlook.rmse'), numeric: true },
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
    { key: 'observed', label: t('outlook.observed'), numeric: true },
    { key: 'expected', label: t('outlook.expected'), numeric: true },
    { key: 'deviation', label: t('outlook.gap'), numeric: true },
]);

const anomalyRows = computed(() =>
    anomalies.value.map((anomaly) => ({
        id: anomaly.bucket,
        bucket: nameOf(anomaly.bucket),
        direction: t(`outlook.${anomaly.direction}`),
        observed: printed(anomaly.observed),
        expected: printed(anomaly.expected),
        deviation: printed(anomaly.deviation),
    })),
);

/** So few that they are read beside the line they stand out of. */
const areFew = computed(() => projection.value?.available === true && anomalyRows.value.length <= 3);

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

        <!-- The tool stands beside what it makes; while there is nothing made yet it stands alone, so that something else can be asked. -->
        <Tile v-if="!data || refused || answer.blocked.value" :title="t('outlook.ask')" :wide="12"><OutlookAsk v-model="question" v-bind="choices" /></Tile>
        <PageComing v-if="refused" :state="refused.state.value" @retry="begin" />
        <PageComing v-else-if="answer.blocked.value" :state="answer.state.value" @retry="run" />
        <PageComing v-else-if="(catalogue.isLoading.value || dimensionCatalogue.isLoading.value || answer.isLoading.value) && !data" state="loading" form="bay" :reach="96" :rows="[540, 232]" />

        <template v-else-if="data">
            <!-- Where nothing could be projected, that is the answer, and it stands where the figure would: before the line and not after it. -->
            <LeadArea
                :label="plotted"
                :period="period"
                :metric="lead"
                :statement="projection?.available ? null : said(projection, 'reason')"
                :finding="between"
                :facts="projection?.available ? facts : []"
                form="bay" across :reach="96" :rows="[540, 232]"
            >
                <ForecastChart
                    :history="history"
                    :points="projection?.points ?? []"
                    :label="plotted"
                    :currency="isMoney ? currency : null"
                    :currency-decimals="isMoney ? currencyDecimals : 0"
                    :grain="meta?.grain"
                    :anomalies="anomalies"
                    :height="312"
                    :says-end="false"
                />
                <template #foot><NoteLine :notes="lineNotes" /></template>

                <template #beside="{ grips }">
                    <Tile :title="t('outlook.ask')" :wide="12" :grips="grips"><OutlookAsk v-model="question" v-bind="choices" /></Tile>
                </template>
                <template v-if="projection?.available" #others>
                    <Tile class="made" :title="t('outlook.howSure')" hue="amber">
                        <!-- The sentence the whole page exists to keep honest. -->
                        <p class="made__caveat">{{ said(projection, 'caveat') }}</p>
                        <p v-for="line in sure" :key="line" class="made__line">{{ line }}</p>
                    </Tile>
                    <!-- A few periods stand here with what they were and what was expected of them; more of them are a table. -->
                    <Tile v-if="areFew" :title="t('outlook.anomalies')">
                        <ul class="apart">
                            <li v-for="row in anomalyRows" :key="row.id">
                                <RowLine :name="row.bucket" :figure-label="t('outlook.gap')">{{ row.deviation }}<template #under><span>{{ row.direction }}</span><span>{{ t('outlook.instead', row) }}</span></template></RowLine>
                            </li>
                        </ul>
                        <p v-if="!anomalyRows.length" class="quiet">{{ noBaseline ?? t('outlook.nothingUnusual') }}</p>
                        <NoteLine v-else :notes="[t('outlook.anomaliesNote')]" />
                    </Tile>
                </template>
            </LeadArea>

            <Sheet v-if="!areFew" :title="t('outlook.anomalies')" :notes="anomalyRows.length ? [t('outlook.anomaliesNote')] : []">
                <!-- Nothing unusual is an answer, and an empty-state panel would read as missing data. -->
                <SheetPart v-if="!anomalyRows.length"><p class="quiet">{{ noBaseline ?? t('outlook.nothingUnusual') }}</p></SheetPart>
                <SheetPart v-else flush><DataTable :columns="anomalyColumns" :rows="anomalyRows" /></SheetPart>
            </Sheet>

            <!--
                How it was done, for whoever asks: one line that names the way in use, and behind it what that way does,
                what the errors are errors in, and the ways it was weighed against. What the errors are in stands over the
                table: a column of errors in the total of a window is not one a reader can act on without it.
            -->
            <FoldedPart v-if="projection?.available || consideredRows.length > 0" :label="t('outlook.howItWasMade')" :says="inUse">
                <p v-if="said(projection, 'methodology')" class="how">{{ said(projection, 'methodology') }}</p>
                <template v-if="consideredRows.length > 0">
                    <h3 class="how__name">{{ t('outlook.considered') }}</h3>
                    <p v-for="line in basisNotes" :key="line" class="how">{{ line }}</p>
                    <DataTable :columns="consideredColumns" :rows="consideredRows" :empty-text="t('table.noResults')">
                        <template #cell-label="{ row }">
                            <bdi>{{ row.label }}</bdi>
                            <!-- A row whose three figures are dashes says which of the two reasons it has. -->
                            <span v-if="row.note" class="why">{{ row.note }}</span>
                        </template>
                    </DataTable>
                </template>
            </FoldedPart>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.back { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); color: var(--text-2); font-size: var(--type-1); text-underline-offset: 4px; }
.made p { margin: 0; line-height: var(--leading-body); }
.made .made__caveat { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); }
.made .made__line { margin-block-start: var(--space-3); color: var(--text-2); font-size: var(--type-0); }
.how { max-width: 78ch; margin: 0 0 var(--space-3); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.how__name { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-1); font-weight: 500; }
.apart { display: grid; gap: var(--space-3); margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.apart :deep(.line__name) { font-size: var(--type-1); }
.apart :deep(.line__figure) { font-size: var(--type-1); font-weight: 500; }
.quiet { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.why { display: block; max-width: 46ch; color: var(--text-3); font-size: var(--type-0); white-space: normal; }
</style>
