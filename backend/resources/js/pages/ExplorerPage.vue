<script setup>
/*
 * The Data Explorer — مستكشف البيانات.
 *
 * A question builder. The reader picks figures from the metric catalogue, a grouping from
 * the dimension catalogue, a bucket size and a sort; the browser sends identifiers and the
 * server assembles the query from its own registries. Nothing here composes SQL, and the
 * catalogue the picker is built from already excludes anything this reader may not see — so
 * the explorer cannot offer a question that will only answer "not permitted".
 *
 * A question can be saved. What is stored is the question, never the answer, which is why a
 * saved analysis shared with a colleague shows them their own figures rather than these.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import AnalysisView from '../components/AnalysisView.vue';
import StateBlock from '../components/StateBlock.vue';
import UiCard from '../components/UiCard.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import UiModal from '../components/UiModal.vue';
import { intelligence, savedAnalyses } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore, TAX_PRESENTATIONS } from '../stores/filters.js';
import { figuresOnAnotherBasis, metricLabel } from '../lib/analysis.js';
import { isAdditive } from '../lib/series.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const { t, locale } = useI18n();
const filters = useFilterStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();

const filterOpen = ref(false);
const saveOpen = ref(false);
const saveName = ref('');
const saveDescription = ref('');
const saveShared = ref(false);
const saving = ref(false);

/** The question being built. Identifiers only — this object is what the server validates. */
const question = reactive({
    metrics: [],
    dimensions: [],
    grain: null,
    sort: null,
    direction: 'desc',
    limit: 20,
    visualisation: 'table',
});

const catalogue = useResource(() => intelligence.metrics());
const dimensionCatalogue = useResource(() => intelligence.dimensions());
/** A question put here, a panel of the statistics, or one that was saved: each over the companies and days of now. */
const answer = useResource((signal, { panel = null, saved: kept = null } = {}) => {
    if (panel !== null) return intelligence.panel(panel, filters.analyticsQuery, signal);
    if (kept !== null) return savedAnalyses.run(kept, filters.analyticsQuery, signal);

    return intelligence.explore({ ...filters.analyticsQuery, definition: definition() }, signal);
});
/** A question is made of a figure and of what it is split by. Without either there is nothing to choose from. */
const refused = computed(() => [catalogue, dimensionCatalogue].find((one) => one.blocked.value) ?? null);
const saved = useResource((signal) => savedAnalyses.list({ kind: 'analysis' }, signal));

const metrics = computed(() => catalogue.data.value?.data ?? []);
const dimensions = computed(() => dimensionCatalogue.data.value?.data ?? []);
const grains = computed(() => dimensionCatalogue.data.value?.meta?.grains ?? []);
const result = computed(() => answer.data.value?.data ?? null);
const meta = computed(() => answer.data.value?.meta ?? null);
const savedList = computed(() => saved.data.value?.data ?? []);

/** Metrics grouped as the registry groups them, so the picker reads like the business. */
const metricGroups = computed(() => {
    const groups = new Map();
    metrics.value.forEach((metric) => {
        if (!groups.has(metric.group)) groups.set(metric.group, []);
        groups.get(metric.group).push(metric);
    });
    return [...groups.entries()].map(([id, items]) => ({ id, label: t(`metricGroup.${id}`), items }));
});

/*
 * A dimension is only offered when every chosen figure is recorded against it. Picking
 * revenue and then stock quantity leaves almost nothing in common, and saying so here is
 * kinder than letting the server refuse the question afterwards.
 */
const availableDimensions = computed(() =>
    dimensions.value.map((dimension) => {
        if (!dimension.available) {
            return { ...dimension, offered: false, why: locale.value === 'ar' ? dimension.unavailable_reason_ar : dimension.unavailable_reason };
        }
        const unsupported = question.metrics.filter((id) => {
            const metric = metrics.value.find((m) => m.id === id);
            return metric && !metric.dimensions.includes(dimension.id);
        });
        return {
            ...dimension,
            offered: unsupported.length === 0,
            why: unsupported.length ? t('explorer.notRecordedFor', { metrics: unsupported.length }) : null,
        };
    }),
);

/** A balance cannot be bucketed over time, so the grain picker says so instead of failing. */
const grainBlocked = computed(() =>
    question.metrics.some((id) => metrics.value.find((m) => m.id === id)?.aggregation === 'semi_additive'),
);

/**
 * Which of the chosen figures will not move when the tax switch does.
 *
 * Only revenue and the invoiced total have a gross sibling recorded against them. An average
 * order value, a margin or a profit is computed from net columns and stays net whatever the
 * switch says, so a table can hold a gross revenue beside a net average and look consistent.
 * The switch's own field is where a reader is thinking about tax, so it is where this belongs.
 */
const mixedBasis = computed(() =>
    figuresOnAnotherBasis(
        question.metrics.map((id) => metrics.value.find((m) => m.id === id)),
        filters.tax,
        locale.value,
    ));

const join = (labels) => labels.join(locale.value === 'ar' ? '، ' : ', ');

/*
 * The sentence under the tax switch, from whichever side disagrees.
 *
 * It used to be one-directional: it named the figures that stayed net under a gross reading
 * and said nothing at all on the net reading, which is the default. A figure recorded only
 * gross — the tax-inclusive invoiced total a collected share is measured against — therefore
 * sat beside net ones with no disclosure in any presentation.
 */
const basisNote = computed(() => {
    const { staysNet, staysGross } = mixedBasis.value;

    if (staysNet.length) return t('explorer.staysNet', { metrics: join(staysNet) });
    if (staysGross.length) return t('explorer.staysGross', { metrics: join(staysGross) });

    return null;
});

/** The bucket the question is asked in. A balance has none, whatever was chosen before it. */
const bucket = computed(() => (grainBlocked.value ? null : question.grain || null));

const sortOptions = computed(() => [
    ...(bucket.value ? [{ value: 'time', label: t('explorer.sortByTime') }] : []),
    ...(question.dimensions.length ? [{ value: 'label', label: t('explorer.sortByLabel') }] : []),
    ...question.metrics
        .map((id) => metrics.value.find((m) => m.id === id))
        .filter((metric) => metric?.sortable)
        .map((metric) => ({ value: metric.id, label: metricLabel(metric, locale.value) })),
]);

/** What was chosen to sort by, as long as the question still has it. */
const chosenSort = computed(() => (sortOptions.value.some(({ value }) => value === question.sort) ? question.sort : null));

/** Where nothing was chosen the engine goes by the days of a series, and by the first figure of anything else. */
const sortInForce = computed(() => chosenSort.value ?? (bucket.value ? 'time' : (question.metrics[0] ?? null)));

const grainOptions = computed(() => [
    { value: '', label: t('explorer.noBucket') },
    ...grains.value.map((grain) => ({ value: grain.id, label: locale.value === 'ar' ? grain.ar : grain.en })),
]);

const directionOptions = computed(() => [
    { value: 'desc', label: t('explorer.highestFirst') },
    { value: 'asc', label: t('explorer.lowestFirst') },
]);

const rowOptions = [5, 10, 20, 50, 100, 500].map((size) => ({ value: String(size), label: String(size) }));

const taxOptions = computed(() =>
    TAX_PRESENTATIONS.map((id) => ({ value: id, label: t(`taxPresentation.${id}`) })),
);

/*
 * Whether a ring can divide this answer.
 *
 * A donut asserts that each slice is a share of one whole, and that only means something
 * where the figure adds up. The picker offered it for any figure with a dimension and no
 * grain, so an owner could draw four margin percentages as quarters of a circle, or customer
 * counts whose slices double-count anyone who bought from two salespeople. `isAdditive()`
 * reads the registry's own `totals_by_sum`, which is the predicate that already decides this
 * everywhere else — the same flag `totalIsASum()` uses to decide whether a column may carry
 * a total at all.
 *
 * One metric, too: a ring of two measures is two wholes.
 */
const donutIsHonest = computed(() => {
    if (question.metrics.length !== 1) return false;

    const only = metrics.value.find((metric) => metric.id === question.metrics[0]);

    return isAdditive(only);
});

const viewOptions = computed(() => {
    const options = [{ value: 'table', label: t('explorer.view.table') }];
    if (question.grain) {
        options.push({ value: 'line', label: t('explorer.view.line') });
        options.push({ value: 'area', label: t('explorer.view.area') });
        // Bars belong on a time axis too: a column per period is how a split answer is read,
        // because one stack per period shows a mix that a run of lines cannot.
        options.push({ value: 'bar', label: t('explorer.view.bar') });
    } else if (question.dimensions.length) {
        options.push({ value: 'bar', label: t('explorer.view.bar') });
        // The bar is offered in its place for a figure that does not add up.
        if (donutIsHonest.value) options.push({ value: 'donut', label: t('explorer.view.donut') });
    }
    return options;
});

const canRun = computed(() => question.metrics.length > 0);

function toggleMetric(id) {
    const index = question.metrics.indexOf(id);
    if (index >= 0) {
        question.metrics.splice(index, 1);
    } else if (question.metrics.length < 12) {
        question.metrics.push(id);
    }
    // Dropping a figure can make a chosen grouping impossible; drop those too rather than
    // sending a question the server will refuse.
    question.dimensions = question.dimensions.filter((dimension) =>
        availableDimensions.value.find((d) => d.id === dimension)?.offered,
    );
}

function toggleDimension(id) {
    const index = question.dimensions.indexOf(id);
    if (index >= 0) {
        question.dimensions.splice(index, 1);
    } else if (question.dimensions.length < 3) {
        question.dimensions.push(id);
    }
}

function definition() {
    return {
        metrics: [...question.metrics],
        dimensions: [...question.dimensions],
        grain: bucket.value,
        tax: filters.tax,
        sort: chosenSort.value,
        direction: question.direction,
        limit: Number(question.limit) || 20,
        range: filters.range,
        start: filters.start,
        end: filters.end,
        currency: filters.currency,
        companies: filters.companies,
        visualisation: question.visualisation,
    };
}

async function run() {
    if (!canRun.value) return;
    await answer.load();
}

function onSort(event) {
    question.sort = event.sort;
    question.direction = event.direction;
    run();
}

/** Open a declared Statistics Centre panel as a starting point. */
async function fromPanel(id) {
    const stored = (await answer.load({ panel: id }))?.meta?.definition;
    if (stored) applyDefinition(stored);
}

function applyDefinition(stored) {
    question.metrics = [...(stored.metrics ?? [])];
    question.dimensions = [...(stored.dimensions ?? [])];
    question.grain = stored.grain ?? null;
    question.sort = stored.sort ?? null;
    question.direction = stored.direction ?? 'desc';
    question.limit = stored.limit ?? 20;
    question.visualisation = stored.visualisation ?? 'table';
    if (stored.tax) filters.setTax(stored.tax);
    if (stored.range === 'custom' && stored.start && stored.end) {
        filters.setCustomRange(stored.start, stored.end);
    } else if (stored.range) {
        filters.setRange(stored.range);
    }
}

async function openSaved(entry) {
    applyDefinition(entry.definition ?? {});
    await answer.load({ saved: entry.id });
}

async function save() {
    if (!canRun.value || !saveName.value.trim()) return;
    saving.value = true;
    try {
        await savedAnalyses.create({
            ...filters.analyticsQuery,
            name: saveName.value.trim(),
            description: saveDescription.value.trim() || null,
            shared: saveShared.value,
            definition: definition(),
        });
        ui.toast(t('explorer.saved'), 'success');
        saveOpen.value = false;
        saveName.value = '';
        saveDescription.value = '';
        saveShared.value = false;
        saved.load();
    } catch (cause) {
        ui.toast(cause?.message ?? t('explorer.saveFailed'), 'danger');
    } finally {
        saving.value = false;
    }
}

async function remove(entry) {
    await savedAnalyses.remove(entry.id);
    ui.toast(t('explorer.deleted'), 'success');
    saved.load();
}

onMounted(async () => {
    await Promise.all([catalogue.load(), dimensionCatalogue.load(), saved.load()]);
    if (route.query.panel) {
        await fromPanel(String(route.query.panel));
        router.replace({ name: 'explorer' });
    }
});

watch(() => filters.analyticsQuery, () => {
    if (result.value) run();
}, { deep: true });

watch(viewOptions, (options) => {
    if (!options.some((option) => option.value === question.visualisation)) question.visualisation = 'table';
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('explorer.title')" :subtitle="t('explorer.subtitle')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <RouterLink class="back" :to="{ name: 'statistics' }">{{ t('statistics.title') }}</RouterLink>
            </template>
        </PageHeader>

        <StateBlock v-if="refused" :state="refused.state.value" @retry="refused.load" />
        <StateBlock v-else-if="!catalogue.data.value || !dimensionCatalogue.data.value" state="loading" :rows="6" />

        <div v-else class="layout">
            <!-- The question. -->
            <UiCard :title="t('explorer.question')">
                <div class="builder">
                    <section class="builder__group">
                        <h3 class="builder__heading">
                            {{ t('explorer.figures') }}
                            <span class="builder__count">{{ question.metrics.length }}/12</span>
                        </h3>

                        <div v-for="group in metricGroups" :key="group.id" class="chips">
                            <p class="chips__label">{{ group.label }}</p>
                            <div class="chips__row">
                                <button
                                    v-for="metric in group.items"
                                    :key="metric.id"
                                    type="button"
                                    class="chip"
                                    :class="{ 'chip--on': question.metrics.includes(metric.id) }"
                                    :aria-pressed="question.metrics.includes(metric.id) ? 'true' : 'false'"
                                    :title="locale === 'ar' ? metric.description_ar : metric.description"
                                    @click="toggleMetric(metric.id)"
                                >
                                    {{ metricLabel(metric, locale) }}
                                </button>
                            </div>
                        </div>
                    </section>

                    <section class="builder__group">
                        <h3 class="builder__heading">
                            {{ t('explorer.grouping') }}
                            <span class="builder__count">{{ question.dimensions.length }}/3</span>
                        </h3>
                        <div class="chips__row">
                            <button
                                v-for="dimension in availableDimensions"
                                :key="dimension.id"
                                type="button"
                                class="chip"
                                :class="{ 'chip--on': question.dimensions.includes(dimension.id), 'chip--off': !dimension.offered }"
                                :disabled="!dimension.offered"
                                :aria-pressed="question.dimensions.includes(dimension.id) ? 'true' : 'false'"
                                :title="dimension.why ?? undefined"
                                @click="toggleDimension(dimension.id)"
                            >
                                {{ locale === 'ar' ? dimension.label_ar : dimension.label }}
                            </button>
                        </div>
                    </section>

                    <section class="builder__group builder__group--row">
                        <UiField :label="t('explorer.bucket')" :hint="grainBlocked ? t('explorer.balanceNoBucket') : null">
                            <UiSelect
                                :model-value="question.grain ?? ''"
                                :options="grainOptions"
                                :disabled="grainBlocked"
                                @update:model-value="question.grain = $event || null"
                            />
                        </UiField>

                        <UiField :label="t('explorer.sortBy')">
                            <UiSelect
                                :model-value="sortInForce"
                                :options="sortOptions"
                                @update:model-value="question.sort = $event"
                            />
                        </UiField>

                        <UiField :label="t('explorer.direction')">
                            <UiSelect v-model="question.direction" :options="directionOptions" />
                        </UiField>

                        <UiField :label="t('explorer.rows')">
                            <UiSelect
                                :model-value="String(question.limit)"
                                :options="rowOptions"
                                @update:model-value="question.limit = Number($event)"
                            />
                        </UiField>

                        <UiField
                            :label="t('explorer.tax')"
                            :hint="basisNote"
                        >
                            <UiSelect :model-value="filters.tax" :options="taxOptions" @update:model-value="filters.setTax($event)" />
                        </UiField>

                        <UiField :label="t('explorer.viewLabel')">
                            <UiSelect v-model="question.visualisation" :options="viewOptions" />
                        </UiField>
                    </section>

                    <div class="builder__actions">
                        <UiButton variant="primary" :disabled="!canRun" :loading="answer.isLoading.value" @click="run">
                            {{ t('explorer.run') }}
                        </UiButton>
                        <UiButton variant="ghost" :disabled="!canRun" @click="saveOpen = true">
                            {{ t('explorer.save') }}
                        </UiButton>
                        <p v-if="!canRun" class="builder__hint">{{ t('explorer.pickAFigure') }}</p>
                    </div>
                </div>
            </UiCard>

            <!-- The answer. -->
            <UiCard :title="t('explorer.answer')">
                <AnalysisView
                    v-if="result || answer.isLoading.value || answer.blocked.value"
                    :result="result"
                    :meta="meta"
                    :view="question.visualisation"
                    :sort="sortInForce"
                    :direction="question.direction"
                    :loading="answer.isLoading.value"
                    :error="answer.blocked.value"
                    :chart-height="320"
                    @sort="onSort"
                    @retry="run"
                />
                <StateBlock
                    v-else
                    state="empty"
                    :retryable="false"
                    :title="t('explorer.readyTitle')"
                    :body="t('explorer.readyBody')"
                />
            </UiCard>

            <!-- Saved questions. -->
            <UiCard v-if="saved.blocked.value" :title="t('explorer.savedTitle')">
                <StateBlock :state="saved.state.value" @retry="saved.load" />
            </UiCard>
            <UiCard v-else-if="savedList.length" :title="t('explorer.savedTitle')">
                <ul class="saved">
                    <li v-for="entry in savedList" :key="entry.id" class="saved__item">
                        <button type="button" class="saved__open" @click="openSaved(entry)">
                            <span class="saved__name"><bdi>{{ entry.name }}</bdi></span>
                            <span v-if="entry.description" class="saved__description"><bdi>{{ entry.description }}</bdi></span>
                            <span v-if="!entry.mine" class="saved__author">
                                {{ t('explorer.sharedBy', { name: entry.author ?? '—' }) }}
                            </span>
                        </button>
                        <button v-if="entry.mine" type="button" class="saved__remove" @click="remove(entry)">
                            {{ t('app.delete') }}
                        </button>
                    </li>
                </ul>
            </UiCard>
        </div>

        <UiModal :open="saveOpen" :title="t('explorer.saveTitle')" @close="saveOpen = false">
            <UiField :label="t('explorer.saveName')">
                <UiInput v-model="saveName" maxlength="120" />
            </UiField>
            <UiField :label="t('explorer.saveDescription')">
                <UiInput v-model="saveDescription" maxlength="500" />
            </UiField>
            <label class="share">
                <input v-model="saveShared" type="checkbox" />
                <span>
                    {{ t('explorer.shareIt') }}
                    <small>{{ t('explorer.shareNote') }}</small>
                </span>
            </label>

            <template #footer>
                <UiButton variant="ghost" @click="saveOpen = false">{{ t('app.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" :disabled="!saveName.trim()" @click="save">
                    {{ t('explorer.save') }}
                </UiButton>
            </template>
        </UiModal>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.back {
    display: inline-flex;
    align-items: center;
    border-radius: var(--radius-sm);
    padding: var(--space-2) var(--space-3);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
    text-decoration: none;
    background: var(--surface);
}
.layout {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
.builder {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
.builder__group {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.builder__group--row {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
}
.builder__heading {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    margin: 0;
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
}
.builder__count {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
    direction: ltr;
    unicode-bidi: isolate;
}
.chips {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
.chips__label {
    margin: 0;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
}
.chips__row {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-2);
}
.chip {
    background: var(--up);
    border-radius: var(--corner-pill);
    padding: var(--space-1) var(--space-3);
    font: inherit;
    font-size: var(--type-0);
    color: var(--text);
    cursor: pointer;
}
.chip:hover:not(:disabled) {
    background: var(--body);
}
.chip--on {
    background: var(--brand-600);
    color: var(--text-on-brand);
}
.chip--off,
.chip:disabled {
    color: var(--text-muted);
    background: var(--surface-sunken);
    cursor: not-allowed;
    text-decoration: line-through;
}
.builder__actions {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}
.builder__hint {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.saved {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
}
.saved__item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-3);
    padding: var(--space-3) 0;
    border-bottom: 1px solid var(--border);
}
.saved__item:last-child {
    border-bottom: 0;
}
.saved__open {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    border: 0;
    background: transparent;
    padding: 0;
    font: inherit;
    text-align: start;
    cursor: pointer;
}
.saved__name {
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
}
.saved__description,
.saved__author {
    font-size: var(--type-0);
    color: var(--text-muted);
}
.saved__remove {
    border: 0;
    background: transparent;
    font: inherit;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--danger-text);
    cursor: pointer;
}
.share {
    display: flex;
    gap: var(--space-2);
    align-items: flex-start;
    margin-top: var(--space-2);
    font-size: var(--type-1);
    color: var(--text);
}
.share small {
    display: block;
    margin-top: var(--space-1);
    font-size: var(--type-0);
    color: var(--text-muted);
    line-height: var(--leading-body);
}
</style>
