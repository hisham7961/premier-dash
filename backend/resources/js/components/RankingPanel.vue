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
import UiCard from './UiCard.vue';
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
import { changeChannel, isAvailable, unavailableText } from '../lib/metric.js';
import { formatNumber } from '../lib/format.js';
import { formatPercent } from '../lib/money.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';
import UiIcon from './UiIcon.vue';

const props = defineProps({
    /** Dimension identifiers this page offers, in the order they should be listed. */
    dimensions: { type: Array, required: true },
    /** Metric identifiers this page offers, in the order they should be listed. */
    metrics: { type: Array, required: true },
    /** Where the reader's choice is remembered. */
    storageKey: { type: String, required: true },
    title: { type: String, default: null },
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

/** The bar behind each row is a share of the largest, so one giant does not flatten the rest. */
const largest = computed(() => {
    let max = 0;
    rows.value.forEach((row) => {
        const value = Math.abs(Number(figure(row)?.value ?? 0));
        if (Number.isFinite(value) && value > max) max = value;
    });
    return max;
});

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

function share(row) {
    if (largest.value <= 0) return 0;
    const value = Math.abs(Number(figure(row)?.value ?? 0));
    if (!Number.isFinite(value) || value <= 0) return 0;
    return Math.max(2, Math.round((value / largest.value) * 100));
}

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
    <UiCard :title="title ?? t('ranking.title')">
        <template #actions>
            <div class="controls">
                <label class="controls__field">
                    <span class="t-label controls__label">{{ t('ranking.group') }}</span>
                    <UiSelect v-model="dimension" :options="dimensionOptions" />
                </label>
                <label class="controls__field">
                    <span class="t-label controls__label">{{ t('ranking.by') }}</span>
                    <UiSelect v-model="metric" :options="metricOptions" />
                </label>
                <label class="controls__field">
                    <span class="t-label controls__label">{{ t('ranking.order') }}</span>
                    <UiSelect v-model="order" :options="orderOptions" />
                </label>
                <label class="controls__field controls__field--narrow">
                    <span class="t-label controls__label">{{ t('ranking.size') }}</span>
                    <UiSelect
                        :model-value="size"
                        :options="sizeOptions"
                        @update:model-value="size = Number($event)"
                    />
                </label>
            </div>
        </template>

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
            <ol :key="`${dimension}:${trail.length}`" class="rank reveal">
                <li v-for="(row, index) in rows" :key="row.keys?.[dimension] ?? index" class="rank__row">
                    <span class="rank__index num" aria-hidden="true">{{ index + 1 }}</span>

                    <!--
                        The bar is a cell of the grid, not a wash across the row, so it can
                        never stop halfway through a digit: it measures the name track and
                        the figures always sit on clean ground.
                    -->
                    <span class="rank__fill" :style="{ width: `${share(row)}%` }" aria-hidden="true" />

                    <router-link v-if="recordLink(row)" :to="recordLink(row)" class="rank__name">
                        <bdi>{{ label(row) }}</bdi>
                    </router-link>
                    <button v-else-if="canDrill" type="button" class="rank__name" @click="drill(row)">
                        <bdi>{{ label(row) }}</bdi>
                    </button>
                    <span v-else class="rank__name"><bdi>{{ label(row) }}</bdi></span>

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
                </li>
            </ol>

            <RowNotes class="rank__notes" :figures="doubtful" :rows="rows" :name-of="label" missing />

            <p v-if="summary" class="t-body-sm rank__summary">{{ summary }}</p>
            <p v-if="currencyNote" class="t-body-sm rank__hint">{{ currencyNote }}</p>
            <p v-if="canDrill" class="t-body-sm rank__hint">
                {{ t('ranking.drillHint', { group: dimensionLabel(NEXT[dimension]) }) }}
            </p>
            <p v-else-if="opensRecord" class="t-body-sm rank__hint">
                {{ t('ranking.openHint') }}
            </p>

            <div v-if="mayExport && rows.length" class="rank__take">
                <span class="t-label rank__takeLabel">{{ t('ranking.export') }}</span>
                <button
                    v-for="format in FORMATS"
                    :key="format"
                    type="button"
                    class="rank__format"
                    :disabled="Boolean(exporting)"
                    :aria-busy="exporting === format"
                    @click="take(format)"
                >
                    {{ exporting === format ? t('ranking.exporting') : format.toUpperCase() }}
                </button>
                <label v-if="hasMore" class="t-body-sm rank__scope">
                    <input v-model="everything" type="checkbox" />
                    <span>{{ t('ranking.exportAll', { total: formatNumber(total, { locale }) }) }}</span>
                </label>
            </div>
        </template>
    </UiCard>
</template>

<style scoped>
.controls {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
    align-items: end;
}
.controls__field {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    min-width: 140px;
}
.controls__field--narrow {
    min-width: 84px;
}
.controls__label {
    color: var(--text-muted);
}
.trail {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    margin-bottom: var(--space-2);
}
.trail__step {
    border: 0;
    background: none;
    padding: var(--space-1) var(--space-1);
    border-radius: var(--radius-sm);
    font: inherit;
    font-size: var(--type-1);
    color: var(--brand-ink);
    cursor: pointer;
}
.trail__step:disabled {
    color: var(--text);
    cursor: default;
    font-weight: 500;
}
.trail__divider {
    color: var(--text-subtle);
}
.rank {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}
.rank__row {
    /*
     * One grid for every row, so the figures and the movement stand in columns of the same
     * width down the list. Laid out as a flex row they shifted by a few pixels wherever a
     * badge was present, which reads as a misprint on a page of numbers.
     */
    display: grid;
    grid-template-columns: 20px minmax(0, 1fr) auto auto;
    align-items: center;
    column-gap: var(--space-2);
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius-sm);
    min-height: 40px;
}
.rank__row > * {
    grid-row: 1;
}
/*
 * The fill grows from the reader's start, so it mirrors in Arabic — and that is a decision,
 * not an oversight.
 *
 * `DESIGN_SYSTEM.md` §6 says "progress direction does not mirror", and `ProgressBar` holds
 * to it with `direction: ltr`: a meter is a gauge, read the same way in both languages. A
 * ranking row is not a meter. It is a row of text — rank, name, figure — and the tint behind
 * it is the row's own length, so it begins where the row begins. Growing it from the
 * physical left in an Arabic layout would put the block at the far end of the row from the
 * label it belongs to.
 *
 * `BarList` does the same. The three were inconsistent because the rule was stated for one
 * of the two shapes and applied to both; the document is being corrected to distinguish an
 * inline bar-in-a-row from a progress meter rather than the code being changed to match a
 * rule that was written about something else.
 */
.rank__fill {
    grid-column: 1 / 3;
    align-self: stretch;
    justify-self: start;
    margin-block: calc(-1 * var(--space-2));
    margin-inline: calc(-1 * var(--space-3)) calc(-1 * var(--space-1));
    background: var(--brand-50);
    border-radius: var(--radius-sm);
    transition: width var(--time-slow) var(--spring);
}
.rank__index {
    position: relative;
    grid-column: 1;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-subtle);
}
.rank__name {
    /*
     * The same bidirectional recipe as the other ranked lists: <bdi> so a Latin name keeps
     * its full stop and an Arabic one its order, and align-self so neither is stranded at
     * the far edge of the row by a stretched box taking its own direction's alignment.
     */
    position: relative;
    grid-column: 2;
    min-width: 0;
    align-self: center;
    text-align: start;
    border: 0;
    background: none;
    padding: 0;
    font: inherit;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
    text-decoration: none;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.rank__name:is(a, button) {
    cursor: pointer;
}
.rank__name:is(a, button):hover,
.rank__name:is(a, button):focus-visible {
    text-decoration: underline;
}
.rank__value {
    position: relative;
    grid-column: 3;
    justify-self: end;
    font-weight: 500;
    font-size: var(--type-1);
    color: var(--text);
}
.rank__move {
    position: relative;
    grid-column: 4;
    justify-self: start;
    min-width: 64px;
}
.rank__note {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-subtle);
}
/*
 * On a phone the four columns leave the name perhaps a third of the row, and a Latin name
 * in a right-to-left layout is then clipped at its front — "…ra Trading Co." — which is the
 * half a reader needs. Below the breakpoint the name takes the whole line and the figures
 * move underneath it, where they are still both visible without opening anything.
 */
@media (max-width: 560px) {
    .rank__row {
        grid-template-columns: 20px minmax(0, 1fr) auto;
        row-gap: 0;
        padding-block: var(--space-2);
    }
    /*
     * The share becomes a rule under the row rather than a wash behind it. A pale block
     * sitting behind one of two lines reads as a selected row, not as a measurement.
     */
    .rank__fill {
        grid-row: 3;
        grid-column: 1 / 4;
        height: 3px;
        align-self: end;
        margin-block: var(--space-1) calc(-1 * var(--space-2));
        margin-inline: calc(-1 * var(--space-3)) calc(-1 * var(--space-1));
        border-radius: var(--corner-mark);
        background: var(--brand-300);
    }
    .rank__index {
        grid-row: 1 / 3;
        grid-column: 1;
        align-self: center;
    }
    .rank__name {
        grid-row: 1;
        grid-column: 2 / 4;
    }
    .rank__value {
        grid-row: 2;
        grid-column: 2;
        justify-self: start;
    }
    .rank__move {
        grid-row: 2;
        grid-column: 3;
        justify-self: end;
        min-width: 0;
    }
}
.rank__take {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    margin-top: var(--space-3);
    padding-top: var(--space-3);
    border-top: 1px solid var(--border);
}

.rank__takeLabel {
    color: var(--text-muted);
}

.rank__format {
    border: 1px solid var(--border);
    border-radius: var(--corner-mark);
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: var(--type-0);
    padding: var(--space-1) var(--space-2);
    cursor: pointer;
}

.rank__format:hover:not(:disabled) {
    border-color: var(--brand-500);
    color: var(--brand-ink);
}

.rank__format:disabled {
    opacity: 0.55;
    cursor: progress;
}

.rank__scope {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    color: var(--text-muted);
    margin-inline-start: var(--space-2);
    cursor: pointer;
}

.rank__notes { margin-top: var(--space-3); }
.rank__summary,
.rank__hint {
    margin: var(--space-2) 0 0;
    color: var(--text-muted);
}
.rank__hint {
    margin-top: var(--space-1);
    color: var(--text-subtle);
}
</style>
