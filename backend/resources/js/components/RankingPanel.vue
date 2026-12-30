<script setup>
/*
 * What is driving the period — ranked, re-sorted and drilled into without leaving the page.
 *
 * Section 9 of the brief asks for rankings by any of the headline figures, over any of the
 * business dimensions, ordered highest, lowest, alphabetically or by how far the figure
 * moved, in pages of five to a hundred, "across the entire filtered dataset, not merely the
 * current pagination page". None of that is computed here: the panel sends identifiers to
 * /analytics/query, which assembles the question from its own registries, ranks the whole
 * filtered set and returns the page. The comparison is always asked for, so every row
 * carries what it did in the period before — a ranking without the movement answers half
 * the question.
 *
 * A row leads wherever there is more to see. Customers and products have pages of their own
 * — built in sections 17 and 18 — so those rows open them. A brand, a category, a city or a
 * salesperson has no page, so those rows open *here*: the panel ranks what is inside the row
 * and keeps it as a chip, and the chips are the way back. The trail is sent as ordinary
 * filters, so a drilled ranking is the same validated question as an undrilled one.
 */
import { computed, onMounted, ref, watch } from 'vue';
import Bars from './charts/Bars.vue';
import FilterBar from './legal/FilterBar.vue';
import Tile from './layout/Tile.vue';
import NoteLine from './ui/NoteLine.vue';
import UiField from './UiField.vue';
import UiIcon from './UiIcon.vue';
import UiSelect from './UiSelect.vue';
import ChangeBadge from './ChangeBadge.vue';
import EstimateMark from './EstimateMark.vue';
import MoneyText from './MoneyText.vue';
import RowNotes from './RowNotes.vue';
import StateBlock from './StateBlock.vue';
import { intelligence, exportsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { saveResponse, tokenOf } from '../lib/download.js';
import { metricLabel, metricKind, decimalsFor, rowLabel } from '../lib/analysis.js';
import { changeChannel, isAvailable, isEstimate, unavailableText } from '../lib/metric.js';
import { formatNumber } from '../lib/format.js';
import { formatPercent } from '../lib/money.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** Dimension identifiers this page offers, in the order they should be listed. */
    dimensions: { type: Array, required: true },
    /** Metric identifiers this page offers, in the order they should be listed. */
    metrics: { type: Array, required: true },
    /** Where the reader's choice is remembered. */
    storageKey: { type: String, required: true },
    title: { type: String, default: null },
    /** Of twelve columns. */
    wide: { type: Number, default: 12 },
});

const { t, locale } = useI18n();
const filters = useFilterStore();
const authStore = useAuthStore();
const ui = useUiStore();

/** Which record page a drilled row can be opened on, where there is one. */
const RECORDS = { product: '/products', customer: '/customers', company: null };

const SIZES = [5, 10, 20, 50, 100];

/*
 * An order is a sort key and a direction together, because "largest rise" and "steepest
 * fall" are the same key read from opposite ends. The four movement orders are only
 * offered with a comparison, which this panel always asks for.
 */
const ORDERS = {
    highest: (metric) => ({ sort: metric, direction: 'desc' }),
    lowest: (metric) => ({ sort: metric, direction: 'asc' }),
    rising: (metric) => ({ sort: `change:${metric}`, direction: 'desc' }),
    falling: (metric) => ({ sort: `change:${metric}`, direction: 'asc' }),
    growing: (metric) => ({ sort: `change_percent:${metric}`, direction: 'desc' }),
    shrinking: (metric) => ({ sort: `change_percent:${metric}`, direction: 'asc' }),
    alphabetical: () => ({ sort: 'label', direction: 'asc' }),
};

function remembered() {
    try {
        return JSON.parse(window.localStorage.getItem(props.storageKey) ?? 'null') ?? {};
    } catch {
        return {};
    }
}

const saved = remembered();
const dimension = ref(props.dimensions.includes(saved.dimension) ? saved.dimension : props.dimensions[0]);
const metric = ref(props.metrics.includes(saved.metric) ? saved.metric : props.metrics[0]);
const order = ref(Object.keys(ORDERS).includes(saved.order) ? saved.order : 'highest');
const size = ref(SIZES.includes(saved.size) ? saved.size : 10);

/** The drill trail: [{ dimension, key, label }], outermost first. */
const trail = ref([]);

const catalogue = useResource(() => intelligence.metrics());
const dimensionCatalogue = useResource(() => intelligence.dimensions());
const { data: answer, state, load: ask, blocked } = useResource(
    (signal, payload) => intelligence.query(payload, signal),
);

const definitions = computed(() => {
    const map = new Map();
    (catalogue.data.value?.data ?? []).forEach((definition) => map.set(definition.id, definition));
    return map;
});

const dimensionDefinitions = computed(() => {
    const map = new Map();
    (dimensionCatalogue.data.value?.data ?? []).forEach((definition) => map.set(definition.id, definition));
    return map;
});

/*
 * Only what this reader may actually ask for. The catalogues already exclude a metric whose
 * components are out of reach and a dimension the mirror cannot supply, so an option that
 * would only ever answer "not permitted" is never offered.
 */
const metricOptions = computed(() =>
    props.metrics
        .filter((id) => definitions.value.has(id))
        .map((id) => ({ value: id, label: metricLabel(definitions.value.get(id), locale.value) })),
);

/* Not every figure is recorded by every grouping. What is chosen stays, and the server says why not. */
const goesWithTheFigure = (id) =>
    id === dimension.value || definitions.value.get(metric.value)?.dimensions?.includes(id) !== false;

const dimensionOptions = computed(() =>
    props.dimensions
        .filter((id) => dimensionDefinitions.value.get(id)?.available !== false)
        .filter((id) => dimensionDefinitions.value.has(id))
        .filter(goesWithTheFigure)
        .map((id) => ({ value: id, label: dimensionLabel(id) })),
);

const orderOptions = computed(() =>
    Object.keys(ORDERS).map((key) => ({ value: key, label: t(`ranking.${key}`) })),
);

const sizeOptions = computed(() =>
    SIZES.map((value) => ({ value, label: formatNumber(value, { locale: locale.value }) })),
);

function dimensionLabel(id) {
    const definition = dimensionDefinitions.value.get(id);
    if (!definition) return id;
    return (locale.value === 'ar' ? definition.label_ar : definition.label) || definition.label;
}

const definition = computed(() => definitions.value.get(metric.value) ?? null);
const kind = computed(() => metricKind(definition.value));
const result = computed(() => answer.value?.data ?? null);
const meta = computed(() => answer.value?.meta ?? null);
const rows = computed(() => result.value?.rows ?? []);
const total = computed(() => result.value?.total_groups ?? 0);
const currency = computed(() => meta.value?.currency ?? null);

function figure(row) {
    return row?.metrics?.[metric.value]?.current ?? null;
}

function movement(row) {
    return row?.metrics?.[metric.value] ?? null;
}

/*
 * Whether a row's movement can be drawn, and what to say when it cannot.
 *
 * A customer who bought nothing in the period before has no percentage — dividing by zero
 * is not a very large rise, it is no answer — so the engine sends the figure as
 * unavailable with the reason `new_activity`. Leaving that cell empty made the column
 * ragged and read as an oversight, so the common case is given its word, "New", and every
 * other reason a muted dash carrying the server's own sentence on hover.
 */
/*
 * Whether there is a movement to draw at all.
 *
 * Asked of the channel rather than of `percent`, because a ranking by margin or return rate has
 * no percentage — a percentage metric's movement is in points — and gating on `percent` alone
 * would have left the whole column blank for exactly the metrics whose movement is most often
 * asked about.
 */
function moved(row) {
    return changeChannel(movement(row)) !== null;
}

function note(row) {
    if (moved(row)) return null;
    const percent = movement(row)?.percent;
    if (!percent) return null;
    return percent.reason === 'new_activity' ? t('ranking.new') : '—';
}

function noteDetail(row) {
    const percent = movement(row)?.percent;
    return percent && !isAvailable(percent) ? unavailableText(percent, t, locale.value) : '';
}

/** The rows as the drawing takes them, a figure that is not there as one that is not there. */
const bars = computed(() => rows.value.map((row, index) => ({ key: row.keys?.[dimension.value] ?? index, name: label(row), value: isAvailable(figure(row)) ? figure(row).value : null, isUnsure: isEstimate(figure(row)), row })));

/*
 * The row's name. A few dimensions group by codes rather than names — what Odoo recorded
 * about a tax, whether a payment was collected or paid — and the engine sends the words for
 * those with the answer, which `rowLabel` reads, so no row ever reaches the reader as an
 * identifier.
 */
function label(row) {
    return rowLabel(row, { meta: meta.value, locale: locale.value, unnamed: '—' });
}

function reading(row) {
    const value = figure(row);
    if (!isAvailable(value)) return null;
    const decimals = decimalsFor(value, definition.value, 2);
    if (kind.value === 'percent') return formatPercent(value.value, { locale: locale.value, decimals });
    if (kind.value === 'money') return null; // drawn by MoneyText, which carries the code
    return formatNumber(value.value, { locale: locale.value, decimals });
}

/*
 * For the notes beneath: the figure ranked by and the way it moved. A row has no room for the reason one
 * of them is an estimate or is not there.
 */
const doubtful = computed(() => [
    {
        label: definition.value ? metricLabel(definition.value, locale.value) : metric.value,
        total: result.value?.totals?.[metric.value]?.current ?? null,
        of: figure,
    },
    {
        label: t('metric.change'),
        total: changeChannel(result.value?.totals?.[metric.value])?.metric ?? null,
        // Only a change that is drawn. One that is not says why where it would stand.
        of: (row) => changeChannel(movement(row))?.metric ?? null,
    },
]);

/** Where a drilled row leads next, so the trail reads like a question being narrowed. */
const NEXT = {
    company: 'customer',
    brand: 'product',
    category: 'product',
    customer: 'product',
    salesperson: 'customer',
    sales_team: 'salesperson',
    country: 'customer',
    customer_state: 'customer',
    city: 'customer',
    customer_kind: 'customer',
    warehouse: 'product',
    product: 'customer',
};

/*
 * A row drills only where it does not already lead somewhere better. Offering both from one
 * click is not possible, and a hint that promised a drilldown while the row navigated to a
 * record page was simply untrue.
 */
const canDrill = computed(() => {
    const next = NEXT[dimension.value];
    return Boolean(next) && props.dimensions.includes(next) && !RECORDS[dimension.value];
});

/** Whether rows on this dimension open a record page instead. */
const opensRecord = computed(() => Boolean(RECORDS[dimension.value]));

const opens = useOpenable();
function recordLink(row) {
    const base = RECORDS[dimension.value];
    const key = row?.keys?.[dimension.value];
    return base && key ? opens(`${base}/${key}`) : null;
}

function drill(row) {
    if (!canDrill.value) return;
    const key = row?.keys?.[dimension.value];
    if (key === null || key === undefined) return;
    trail.value = [...trail.value, { dimension: dimension.value, key, label: label(row) }];
    dimension.value = NEXT[dimension.value];
}

function backTo(index) {
    trail.value = trail.value.slice(0, index);
    dimension.value = index === 0
        ? (trail.value[0]?.dimension ?? props.dimensions[0])
        : NEXT[trail.value[index - 1].dimension];
    if (index === 0) dimension.value = props.dimensions.includes(saved.dimension) ? saved.dimension : props.dimensions[0];
}

const drillFilters = computed(() => {
    const out = {};
    trail.value.forEach((step) => {
        out[step.dimension] = [step.key];
    });
    return out;
});

const question = computed(() => {
    const { sort, direction } = ORDERS[order.value](metric.value);
    return {
        /*
         * `analyticsQuery`, not `query`: the intelligence engine reads `tax`, and `query`
         * carries only `tax_basis` — the dashboard's two-way flag, which this endpoint ignores
         * (BIA-02). Every ranking on the site, and every export taken from one, answered as
         * though tax were excluded whatever the reader had chosen, and a switch from "tax only"
         * to "full breakdown" did not even reload the panel, because `tax_basis` is the same
         * value under both. §11 says the switch applies to charts, KPIs, tables and exports
         * alike, so the whole question comes from one getter rather than from two.
         */
        ...filters.analyticsQuery,
        metrics: [metric.value],
        dimensions: [dimension.value],
        filters: { ...(filters.analyticsQuery.filters ?? {}), ...drillFilters.value },
        sort,
        direction,
        limit: size.value,
        totals: true,
        // Always, whatever the order: a ranking that cannot say which way each row moved
        // answers half the question, and the engine pairs both periods before it pages.
        compare: 'previous_period',
    };
});

/** The sentence under the list, so nobody has to infer what they are looking at. */
const summary = computed(() => {
    if (!result.value) return null;
    return t('ranking.summary', {
        shown: formatNumber(rows.value.length, { locale: locale.value }),
        total: formatNumber(total.value, { locale: locale.value }),
        group: dimensionLabel(dimension.value),
        order: t(`ranking.${order.value}`),
        metric: definition.value ? metricLabel(definition.value, locale.value) : metric.value,
    });
});

/*
 * The currency and the comparison period are named under the list rather than repeated on
 * every row: ten rows each carrying "KWD" is ten times the ink for one fact.
 */
const currencyNote = computed(() => {
    if (kind.value !== 'money' || !currency.value) return null;
    const days = meta.value?.range?.days ?? null;
    if (!days) return null;
    return t('ranking.currencyNote', {
        currency: currency.value,
        days: formatNumber(days, { locale: locale.value }),
    });
});

/** What was ranked, what the figures are in, and what a press on a row does: one line, the rest of it a press away. */
const said = computed(() => [
    summary.value,
    currencyNote.value,
    canDrill.value ? t('ranking.drillHint', { group: dimensionLabel(NEXT[dimension.value]) }) : null,
    !canDrill.value && opensRecord.value ? t('ranking.openHint') : null,
]);

/*
 * Taking the list away.
 *
 * The same question, sent to the same engine, written into a file — not a copy of the rows
 * this component is holding. A client-side CSV of what is in memory would lose the figures
 * the engine withheld as unavailable, round money to whatever JavaScript thinks a dinar is,
 * and carry none of the period, currency, order or comparison window a file is read out of
 * context without. So the server writes it.
 *
 * Three formats and two scopes: the page in front of the reader, or every group behind it,
 * which is only offered when there is more than the page.
 */
const FORMATS = ['csv', 'xlsx', 'pdf'];

const exporting = ref(null);
const everything = ref(false);

/** Hiding a control the server would refuse anyway. The server refuses it regardless. */
const mayExport = computed(() => authStore.can('reports.export'));

const hasMore = computed(() => total.value > rows.value.length);

async function take(format) {
    if (exporting.value) return;
    exporting.value = format;

    try {
        const answer = await intelligence.exportQuery({
            ...question.value,
            format,
            scope: everything.value && hasMore.value ? 'all' : 'page',
        });

        const token = tokenOf(answer?.data?.download_url);

        if (!token) throw new Error(t('ranking.exportFailed'));

        await saveResponse(await exportsApi.download(token), `${dimension.value}-${metric.value}.${format}`);
    } catch (cause) {
        ui.toast(cause.message ?? t('ranking.exportFailed'), 'danger');
    } finally {
        exporting.value = null;
    }
}

function run() {
    ask(question.value);
}

watch([dimension, metric, order, size], () => {
    window.localStorage.setItem(
        props.storageKey,
        JSON.stringify({ dimension: dimension.value, metric: metric.value, order: order.value, size: size.value }),
    );
});

watch(question, run, { deep: true });
onMounted(() => {
    catalogue.load();
    dimensionCatalogue.load();
    run();
});
</script>

<template>
    <Tile class="ranking" :title="title ?? t('ranking.title')" :wide="wide">
        <!-- What is asked stands over the answer, in the order it is thought: of whom, by what, from which end. -->
        <FilterBar class="ranking__ask">
            <UiField :label="t('ranking.group')"><UiSelect v-model="dimension" :options="dimensionOptions" /></UiField>
            <UiField :label="t('ranking.by')"><UiSelect v-model="metric" :options="metricOptions" /></UiField>
            <UiField :label="t('ranking.order')"><UiSelect v-model="order" :options="orderOptions" /></UiField>
        </FilterBar>

        <nav v-if="trail.length" class="trail" :aria-label="t('ranking.trail')">
            <button type="button" class="trail__step" @click="backTo(0)">{{ t('ranking.everything') }}</button>
            <template v-for="(step, index) in trail" :key="`${step.dimension}-${step.key}`">
                <UiIcon class="trail__divider mirror" name="chevron" :size="14" />
                <button
                    type="button"
                    class="trail__step"
                    :disabled="index === trail.length - 1"
                    @click="backTo(index + 1)"
                >
                    <bdi>{{ step.label }}</bdi>
                </button>
            </template>
        </nav>

        <StateBlock v-if="blocked" :state="state" @retry="run" />
        <StateBlock v-else-if="state === 'loading' && !result" state="loading" :rows="5" />
        <StateBlock
            v-else-if="!rows.length"
            state="empty"
            :retryable="false"
            :body="t('ranking.nothing', { group: dimensionLabel(dimension) })"
        />

        <template v-else>
            <!--
                Keyed on the drill level: narrowing the question answers a DIFFERENT question,
                so the new ranking is revealed rather than swapped silently under the trail.
                Re-running the same level — a moved date range — leaves the key alone and the
                figures change in place.
            -->
            <Bars :key="`${dimension}:${trail.length}`" class="rank reveal" :items="bars" ranked bare>
                <template #name="{ item: { row } }">
                    <router-link v-if="recordLink(row)" :to="recordLink(row)" class="rank__name"><bdi>{{ label(row) }}</bdi></router-link>
                    <button v-else-if="canDrill" type="button" class="rank__name" @click="drill(row)"><bdi>{{ label(row) }}</bdi></button>
                    <span v-else class="rank__name"><bdi>{{ label(row) }}</bdi></span>
                </template>
                <template #figure="{ item: { row } }">
                    <span class="rank__value">
                        <MoneyText
                            v-if="kind === 'money' && isAvailable(figure(row))"
                            :metric="figure(row)"
                            :currency="figure(row).currency ?? currency"
                            :decimals="decimalsFor(figure(row), definition, 2)"
                            :show-currency="false"
                        />
                        <template v-else-if="reading(row)">
                            <span class="num">{{ reading(row) }}</span>
                            <EstimateMark :metric="figure(row)" />
                        </template>
                        <template v-else>{{ t('metric.unavailable') }}</template>
                    </span>
                    <span class="rank__move">
                        <ChangeBadge
                            v-if="moved(row)"
                            :percent="movement(row).percent"
                            :points="movement(row).points"
                            :direction="movement(row).direction"
                            :favourable="movement(row).favourable"
                            compact
                        />
                        <span v-else-if="note(row)" class="rank__note" :title="noteDetail(row)">
                            {{ note(row) }}
                        </span>
                    </span>
                </template>
            </Bars>

            <RowNotes class="rank__notes" :figures="doubtful" :rows="rows" :name-of="label" missing />

            <NoteLine class="rank__said" :notes="said" />
            <slot name="notes" />

            <!-- How many of them, and how they are taken away: asked after the list was read, so at its foot. -->
            <div class="rank__foot">
                <label class="rank__many">
                    <span>{{ t('ranking.size') }}</span>
                    <UiSelect :model-value="size" :options="sizeOptions" @update:model-value="size = Number($event)" />
                </label>
                <div v-if="mayExport" class="rank__take" role="group" :aria-label="t('ranking.export')">
                    <span>{{ t('ranking.export') }}</span>
                    <button
                        v-for="format in FORMATS"
                        :key="format"
                        type="button"
                        class="rank__format"
                        :disabled="Boolean(exporting)"
                        :aria-busy="exporting === format"
                        @click="take(format)"
                    >{{ exporting === format ? t('ranking.exporting') : format.toUpperCase() }}</button>
                    <label v-if="hasMore" class="rank__scope">
                        <input v-model="everything" type="checkbox" />
                        <span>{{ t('ranking.exportAll', { total: formatNumber(total, { locale }) }) }}</span>
                    </label>
                </div>
            </div>
        </template>
    </Tile>
</template>

<style scoped>
.ranking__ask { margin-block-end: var(--space-4); }
.trail {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    margin-block-end: var(--space-2);
}
.trail__step {
    min-block-size: 44px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    text-decoration: underline;
    text-decoration-color: var(--edge);
    text-underline-offset: 4px;
    cursor: pointer;
}
.trail__step:disabled { color: var(--text); font-weight: var(--weight-word); text-decoration: none; cursor: default; }
.trail__divider { color: var(--text-3); }

.rank__name { font-weight: var(--weight-word); }
button.rank__name { display: block; padding: 0; border: 0; background: none; color: var(--text); font: inherit; font-weight: var(--weight-word); text-align: start; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; overflow-wrap: anywhere; cursor: pointer; }
button.rank__name:focus-visible, .trail__step:focus-visible, .rank__format:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
/* The figure, and beside it in a column of its own how far it moved: each of the two is read down by itself. */
.rank :deep(.bars__figure) { display: grid; grid-template-columns: minmax(0, 1fr) 6.5rem; align-items: baseline; column-gap: var(--space-4); }
.rank__move { font-size: var(--type-0); font-weight: 400; text-align: var(--side-of-figures); }
.rank__note { color: var(--text-3); }
@container (max-width: 560px) {
    .rank :deep(.bars__figure) { grid-template-columns: minmax(0, 1fr); }
}

.rank__notes, .rank__said { margin-block-start: var(--space-3); }
.rank__foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); margin-block-start: var(--space-4); padding-block-start: var(--space-3); border-block-start: 1px solid var(--line); color: var(--text-3); font-size: var(--type-1); }
.rank__many, .rank__take, .rank__scope { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.rank__many :deep(.select) { inline-size: auto; }
.rank__format { min-block-size: 44px; padding-inline: var(--space-3); border: 0; border-radius: var(--corner-pill); background: var(--control-ground, var(--up)); color: var(--text); font: inherit; font-size: var(--type-0); cursor: pointer; }
.rank__format:hover:not(:disabled) { background: var(--control); }
.rank__format:disabled { opacity: 0.55; cursor: progress; }
.rank__scope { min-block-size: 44px; cursor: pointer; }
</style>
