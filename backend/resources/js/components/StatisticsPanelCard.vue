<script setup>
/*
 * One panel of the Statistics Centre, fetching its own answer.
 *
 * Each card loads independently so a slow question does not hold up the rest of the
 * workspace, and each carries the view switch for its own answer: the panel declares how it
 * is drawn, and the reader can change their mind without changing the question.
 */
import { computed, onMounted, ref, watch } from 'vue';
import Tile from './layout/Tile.vue';
import AnalysisView from './AnalysisView.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useI18n } from '../i18n/index.js';
import Lanes from './records/Lanes.vue';
import { isAdditive } from '../lib/series.js';
import { formatBucket, formatNumber } from '../lib/format.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { metricKind } from '../lib/analysis.js';
import { isAvailable } from '../lib/metric.js';

const props = defineProps({
    panel: { type: Object, required: true },
    /** Its place on the wall (`Wall`), and whether it is the great answer of it. */
    wide: { type: Number, default: 6 },
    tall: { type: Number, default: 1 },
    leads: Boolean,
    /** The block of colour it becomes where its answer is figures and not a list. */
    hue: { type: String, default: null },
    /** Where the same question is taken further. */
    to: { type: [String, Object], default: null },
});

/** What its answer rests on: the page says it once for all of them. */
const emit = defineEmits(['rests']);
const { t, locale } = useI18n();
const isPhone = useNarrow('row');
const filters = useFilterStore();

/** The great answer of the wall stands as columns: a period is a sum, and a line through sums joins days that have nothing to do with each other. */
const view = ref(props.leads && props.panel.visualisation === 'line' ? 'bar' : props.panel.visualisation ?? 'table');
const sort = ref(props.panel.sort ?? null);
const direction = ref('desc');

const { data, state, load, blocked } = useResource((signal) =>
    intelligence.panel(
        props.panel.id,
        {
            ...filters.analyticsQuery,
            ...(sort.value ? { sort: sort.value, direction: direction.value } : {}),
        },
        signal,
    ),
);

const result = computed(() => data.value?.data ?? null);
const meta = computed(() => data.value?.meta ?? null);
const title = computed(() => (locale.value === 'ar' ? props.panel.label_ar : props.panel.label));
const description = computed(() => (locale.value === 'ar' ? props.panel.description_ar : props.panel.description));

/*
 * Which views make sense for this answer. A time series is not a ranking, so it is not
 * offered as bars; a ranking of twenty products is not a donut.
 */
const views = computed(() => {
    const isSeries = Boolean(meta.value?.grain ?? props.panel.grain);
    const rows = result.value?.rows?.length ?? 0;
    const options = [{ value: 'table', label: t('explorer.view.table') }];
    if (isSeries) {
        options.push({ value: 'line', label: t('explorer.view.line') });
        options.push({ value: 'area', label: t('explorer.view.area') });
        // Bars belong on a time axis too: a column per period is how a split answer is read,
        // because one stack per period shows a mix that a run of lines cannot.
        options.push({ value: 'bar', label: t('explorer.view.bar') });
    } else if (rows > 1) {
        options.push({ value: 'bar', label: t('explorer.view.bar') });
        /*
         * A ring, only where the figure adds up. The row count was the whole test before:
         * three margin percentages were offered as a donut and drawn as three parts of a
         * circle, asserting shares of a total that does not exist. `isAdditive()` reads the
         * registry's `totals_by_sum`, which is what decides this everywhere else.
         */
        if (rows <= 3 && donutIsHonest.value) {
            options.push({ value: 'donut', label: t('explorer.view.donut') });
        }
    }
    return options;
});

/** One row of figures is read as figures; only several are a list. */
const isFigures = computed(() => view.value === 'table' && result.value?.rows?.length === 1);

/** Whether this panel's single measure is one a ring may divide. */
const donutIsHonest = computed(() => {
    const definitions = meta.value?.definitions ?? [];

    return definitions.length === 1 && isAdditive(definitions[0]);
});

/*
 * The great answer is read twice: as it went, and under it the same periods from the highest down. A period that is not over is left out of
 * that order, because it is not comparable with the others.
 */
const most = computed(() => (isPhone.value ? 6 : 10));
const ranked = computed(() => {
    // The measure the picture above it draws: the first that was asked for.
    const only = meta.value?.definitions?.[0];
    const rows = result.value?.rows ?? [];
    if (!props.leads || !only || (meta.value?.dimensions ?? []).length > 0 || rows.length < 4 || !rows.every((row) => row.bucket)) return [];
    const part = new Set((meta.value?.partial_buckets ?? []).map((key) => String(key).slice(0, 10)));

    return rows.filter((row) => isAvailable(row.metrics?.[only.id]) && Number(row.metrics[only.id].value) >= 0 && !part.has(String(row.bucket).slice(0, 10)))
        .map((row) => ({ key: row.bucket, name: formatBucket(row.bucket, meta.value?.grain ?? props.panel.grain, locale.value), value: row.metrics[only.id].value }))
        .sort((a, b) => Number(b.value) - Number(a.value)).slice(0, most.value);
});
/** With its periods in order under it the drawing ends in the first window; alone it has the whole piece. */
const height = computed(() => (!props.leads ? 240 : isPhone.value ? 300 : ranked.value.length > 0 ? 400 : 600));
const sayRank = (value) => {
    const kind = metricKind(meta.value?.definitions?.[0]);

    return kind === 'percent' ? formatPercent(String(value), { locale: locale.value }) : kind === 'money' ? formatDecimal(String(value), { decimals: 0, compact: true, locale: locale.value }) : formatNumber(value, { locale: locale.value });
};

function onSort(event) {
    sort.value = event.sort;
    direction.value = event.direction;
    load();
}

watch(meta, (now) => { if (now) emit('rests', { id: props.panel.id, name: title.value, range: now.range, currency: now.currency, tax: now.tax, says: Object.values(now.sources ?? {}).map((one) => (locale.value === 'ar' ? one.ar : one.en)).join('؛ ') }); }, { immediate: true });
onMounted(load);
watch(() => filters.analyticsQuery, () => load(), { deep: true });
watch(views, (options) => {
    if (!options.some((option) => option.value === view.value)) view.value = 'table';
});
</script>

<template>
    <Tile :title="title" :rank="leads ? 'lead' : null" :hue="isFigures ? hue : null" :wide="wide" :tall="tall" :to="to">
        <p v-if="description" class="asks">{{ description }}</p>
        <div v-if="views.length > 1" class="views" role="group" :aria-label="t('explorer.viewLabel')">
            <button v-for="option in views" :key="option.value" type="button" class="views__item" :aria-pressed="option.value === view ? 'true' : 'false'" @click="view = option.value">{{ option.label }}</button>
        </div>
        <AnalysisView
            :result="result" :meta="meta" :view="view" :sort="sort" :direction="direction" :chart-height="height" :conditions="false"
            :loading="state === 'loading'" :state="state" figures :under="title"
            @sort="onSort" @retry="load"
        />
        <section v-if="ranked.length" class="ranked"><h3>{{ t('statistics.ranked') }}</h3><Lanes :label="t('statistics.ranked')" :items="ranked" :say="sayRank" hue="violet" thin /></section>
    </Tile>
</template>

<style scoped>
.asks { margin: 0 0 var(--space-3); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
/* Clear of the round button in the corner, which is why it stands under the name and not beside it. */
.views { display: inline-flex; align-self: start; flex-wrap: wrap; gap: var(--space-1); margin-block-end: var(--space-3); padding: var(--space-1); border-radius: var(--corner-pill); background: var(--control-ground, var(--up)); }
.views__item { min-block-size: 38px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-0); cursor: pointer; }
.views__item[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-name); }
:deep(.analysis) { flex: 1 1 auto; }
.ranked { margin-block-start: var(--space-5); }
.ranked h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
</style>
