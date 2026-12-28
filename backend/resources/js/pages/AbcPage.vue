<script setup>
/*
 * ABC Analysis — V3 §32.
 *
 * A Pareto curve is the chart that most invites a lie, because a plausible-looking one can be
 * drawn over a total that should never have been added up. The engine refuses to classify
 * anything it was unwilling to total — quantities in units that do not convert, amounts with no
 * rate on the transaction's own date, a distinct count whose parts overlap — and this screen's
 * job is to show the refusal as prominently as it would have shown the curve.
 *
 * The class boundary rule is published rather than implied: an entity belongs to the class the
 * cumulative share stood in *before* it was added, so the one that carries the cumulative past a
 * threshold sits in the class below it. Without that sentence two readers counting class A from
 * the same table get different answers and both think the other cannot read.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import UiCard from '../components/UiCard.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import { abc as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);
const metric = ref('invoiced_total');
const dimension = ref('customer');

const options = useResource((signal) => api.options(signal));
const ranking = useResource((signal) =>
    api.run(
        { metric: metric.value, dimension: dimension.value, ...filters.query, currency: filters.currency ?? undefined },
        signal,
    ),
);

const metrics = computed(() =>
    (options.data.value?.data?.metrics ?? []).map((row) => ({
        value: row.id,
        label: locale.value === 'ar' ? row.label_ar : row.label,
    })),
);

const entities = computed(() =>
    (options.data.value?.data?.entities ?? [])
        .filter((row) => row.available !== false)
        .map((row) => ({ value: row.id, label: locale.value === 'ar' ? row.label_ar : row.label })),
);

const data = computed(() => ranking.data.value?.data ?? null);
const entries = computed(() => data.value?.entries ?? []);
const classes = computed(() => data.value?.classes ?? {});
const catalogue = computed(() => data.value?.class_catalogue ?? []);

const CLASS_TONE = { a: 'brand', b: 'info', c: 'neutral', zero: 'neutral', negative: 'warning', excluded: 'neutral' };

/*
 * Only the classes something is actually in.
 *
 * The engine answers with all six every time, so a tidy business with no negative contributors
 * and nothing excluded opens this screen behind three tiles reading "0" and "not available".
 * They are not findings. The catalogue at the foot still names and defines every class, which
 * is where a reader goes to ask what `negative` would have meant.
 */
const occupied = computed(() =>
    Object.fromEntries(Object.entries(classes.value).filter(([, row]) => Number(row.count ?? 0) > 0)),
);

function label(entry) {
    const labels = entry.labels ?? {};
    return labels[dimension.value] ?? Object.values(labels)[0] ?? '—';
}

function classLabel(key, row) {
    if (row) return locale.value === 'ar' ? (row.label_ar ?? row.label) : row.label;
    const found = catalogue.value.find((entry) => entry.class === key);
    return found ? (locale.value === 'ar' ? found.label_ar : found.label) : key;
}

function described(row) {
    return locale.value === 'ar' ? (row.description_ar ?? row.description) : row.description;
}

/*
 * The curve: a bar per entity by share, with the cumulative share as a line above it. Capped at
 * the first forty so the bars stay distinguishable — the table below holds every row, and the
 * cap is stated rather than silent.
 */
const CURVE_MAX = 40;

const curve = computed(() => entries.value.slice(0, CURVE_MAX));

const curvePath = computed(() => {
    const rows = curve.value;
    if (rows.length < 2) return '';

    const step = 100 / (rows.length - 1);

    return rows
        .map((row, index) => {
            const x = index * step;
            const y = 100 - Math.min(Number(row.cumulative_share ?? 0), 100);
            return `${index === 0 ? 'M' : 'L'}${x.toFixed(2)},${y.toFixed(2)}`;
        })
        .join(' ');
});

const tallest = computed(() => Math.max(...curve.value.map((row) => Number(row.share ?? 0)), 1));

function reload() {
    ranking.load();
}

onMounted(async () => {
    await options.load();
    // What was invoiced where it is theirs to read, and otherwise the first figure that is.
    if (metrics.value.length > 0 && !metrics.value.some(({ value }) => value === metric.value)) metric.value = metrics.value[0].value;
    else ranking.load();
});
watch([metric, dimension], reload);
watch(() => filters.analyticsQuery, reload, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('abc.title')"
            :subtitle="t('abc.subtitle')"
            show-range
            @open-filters="filterOpen = true"
        />

        <UiCard class="picker" padded>
            <div class="picker__row">
                <UiField :label="t('abc.metricLabel')">
                    <UiSelect v-model="metric" :options="metrics" />
                </UiField>
                <UiField :label="t('abc.dimensionLabel')">
                    <UiSelect v-model="dimension" :options="entities" />
                </UiField>
            </div>
            <p v-if="options.data.value?.meta" class="definition">
                {{ locale === 'ar' ? options.data.value.meta.eligibility_ar : options.data.value.meta.eligibility }}
            </p>
        </UiCard>

        <StateBlock v-if="ranking.state.value !== 'ready'" :state="ranking.state.value" :rows="4" @retry="ranking.load()" />

        <template v-else-if="!data?.available">
            <StateBlock
                state="empty"
                :title="t('abc.unavailableTitle')"
                :body="locale === 'ar' ? data?.basis_ar : data?.basis"
            />
        </template>

        <template v-else>
            <!-- The classes, as the answer. Counts and shares together: a class is only
                 meaningful as "how few carry how much". -->
            <div class="classes">
                <UiCard v-for="(row, key) in occupied" :key="key" padded>
                    <div class="classes__head">
                        <StatusChip :tone="CLASS_TONE[key] ?? 'neutral'" :label="classLabel(key)" />
                        <span class="classes__count" dir="ltr">{{ row.count }}</span>
                    </div>
                    <p class="classes__share" dir="ltr">{{ row.share }}%</p>
                    <p class="classes__value"><MoneyText :metric="row.contribution" compact /></p>
                </UiCard>
            </div>

            <UiCard
                :title="t('abc.curveTitle')"
                :subtitle="t('abc.curveSubtitle', { n: entries.length, total: data.ranked_entities })"
                padded
            >
                <div class="curve" role="img" :aria-label="t('abc.curveTitle')">
                    <svg class="curve__svg" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                        <rect
                            v-for="(row, index) in curve"
                            :key="`bar-${index}`"
                            :x="index * (100 / curve.length) + 0.3"
                            :y="100 - (Number(row.share) / tallest) * 92"
                            :width="Math.max(100 / curve.length - 0.6, 0.4)"
                            :height="(Number(row.share) / tallest) * 92"
                            class="curve__bar"
                            :class="`curve__bar--${row.class}`"
                        />
                        <path :d="curvePath" class="curve__line" vector-effect="non-scaling-stroke" />
                    </svg>
                    <p class="curve__axis">
                        <span dir="ltr">{{ data.net_total?.currency }}</span>
                        <span>{{ t('abc.cumulativeLegend') }}</span>
                        <span v-if="entries.length > curve.length" class="curve__cap">
                            {{ t('abc.curveCapped', { n: curve.length }) }}
                        </span>
                    </p>
                </div>

                <!-- The accessible equivalent, and the thing a printed export keeps. -->
                <div class="ranked__room" role="region" tabindex="0" :aria-label="t('abc.curveTitle')"><table class="ranked">
                    <caption class="sr-only">{{ t('abc.curveTitle') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('abc.column.rank') }}</th>
                            <th scope="col">{{ t('abc.column.entity') }}</th>
                            <th scope="col">{{ t('abc.column.class') }}</th>
                            <th scope="col">{{ t('abc.column.contribution') }}</th>
                            <th scope="col">{{ t('abc.column.share') }}</th>
                            <th scope="col">{{ t('abc.column.cumulative') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="entry in entries" :key="entry.rank">
                            <td dir="ltr">{{ entry.rank }}</td>
                            <th scope="row">{{ label(entry) }}</th>
                            <td>
                                <StatusChip
                                    :tone="CLASS_TONE[entry.class] ?? 'neutral'"
                                    :label="locale === 'ar' ? entry.class_label_ar : entry.class_label"
                                />
                            </td>
                            <td><MoneyText :metric="entry.contribution" /></td>
                            <td dir="ltr">{{ entry.share }}%</td>
                            <td dir="ltr">{{ entry.cumulative_share }}%</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td />
                            <th scope="row">{{ t('abc.total') }}</th>
                            <td />
                            <td><MoneyText :metric="data.net_total" /></td>
                            <td colspan="2" />
                        </tr>
                    </tfoot>
                </table></div>
            </UiCard>

            <UiCard :title="t('abc.boundaryTitle')" padded>
                <p class="definition">
                    {{ locale === 'ar' ? data.thresholds?.boundary_ar : data.thresholds?.boundary }}
                </p>
                <ul class="plain">
                    <li v-for="row in catalogue" :key="row.class">
                        <strong>{{ classLabel(row.class, row) }}</strong>
                        <span class="definition">{{ described(row) }}</span>
                    </li>
                    <!-- The separator is in the stylesheet, not the markup: an em dash typed
                         here would be read out by a screen reader as part of the class name. -->
                </ul>
                <p class="definition">{{ locale === 'ar' ? data.basis_ar : data.basis }}</p>
            </UiCard>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.picker {
    margin-block-end: var(--space-4);
}

.picker__row {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3) var(--space-4);
}

.definition {
    margin: var(--space-2) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.classes {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    gap: var(--space-3);
    margin-block-end: var(--space-4);
}

.classes__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
}

.classes__count {
    font-size: var(--type-1);
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.classes__share {
    margin: var(--space-2) 0 0;
    font-size: var(--type-5);
    font-weight: 500;
    line-height: var(--leading-tight);
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.classes__value {
    margin: var(--space-1) 0 0;
    font-size: var(--type-1);
    color: var(--text-muted);
}

.curve {
    margin-block-end: var(--space-4);
}

.curve__svg {
    inline-size: 100%;
    block-size: 180px;
    overflow: visible;
}

.curve__bar {
    fill: var(--brand-300);
}

.curve__bar--a {
    fill: var(--brand-600);
}

.curve__bar--b {
    fill: var(--brand-300);
}

.curve__bar--negative {
    fill: var(--warning-text);
}

.curve__line {
    fill: none;
    stroke: var(--text);
    stroke-width: 1.5;
    stroke-dasharray: 4 3;
}

.plain li strong::after {
    content: ' — ';
    font-weight: 400;
    color: var(--text-subtle);
}

.curve__cap {
    margin-inline-start: auto;
}

.curve__axis {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-3);
    margin: var(--space-2) 0 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
}

/* Six columns are wider than a phone. */
.ranked__room {
    overflow-x: auto;
}

.ranked {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
    font-size: var(--type-1);
}

.ranked th,
.ranked td {
    padding: var(--space-2) var(--space-2);
    text-align: var(--side-of-figures);
}

.ranked thead th {
    border-block-end: 1px solid var(--border);
    color: var(--text-muted);
    font-weight: 500;
    font-size: var(--type-1);
}

.ranked tbody th {
    text-align: start;
    font-weight: 500;
}

.ranked tfoot th,
.ranked tfoot td {
    border-block-start: 1px solid var(--border-strong);
    font-weight: 500;
}

.plain {
    list-style: none;
    margin: var(--space-3) 0 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}

.sr-only {
    position: absolute;
    inline-size: 1px;
    block-size: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}
</style>
