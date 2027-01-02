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
 * The question stands as a line of words at the head, its figures and what they are split by, and under
 * it how it is counted. What can be asked for lies open until the question is put, a matter at a time, and
 * opens again by pressing the line. The answer has the rest of the page and its own ways to be drawn.
 *
 * A question can be saved. What is stored is the question, never the answer, which is why a
 * saved analysis shared with a colleague shows them their own figures rather than these.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import FadedEnds from '../components/records/FadedEnds.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import AnalysisView from '../components/AnalysisView.vue';
import StateBlock from '../components/StateBlock.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import UiIcon from '../components/UiIcon.vue';
import UiSwitch from '../components/UiSwitch.vue';
import UiButton from '../components/UiButton.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import UiModal from '../components/UiModal.vue';
import { intelligence, savedAnalyses } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore, TAX_PRESENTATIONS } from '../stores/filters.js';
import { figuresOnAnotherBasis, metricLabel } from '../lib/analysis.js';
import { formatDate } from '../lib/format.js';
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
/** An answer stands there, is on its way, or did not come. */
const hasAnswer = computed(() => Boolean(result.value || answer.isLoading.value || answer.blocked.value));
const hasSaved = computed(() => Boolean(saved.blocked.value) || savedList.value.length > 0);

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

/* What can be chosen lies open until the question is put. One matter of the catalogue is read at a time, or what a word finds in all of them. */
const isChoosing = ref(true);
const group = ref(null);
const sought = ref('');
const groupInHand = computed(() => metricGroups.value.find(({ id }) => id === group.value) ?? metricGroups.value[0] ?? null);
const offered = computed(() => {
    const word = sought.value.trim().toLocaleLowerCase(locale.value);
    if (word === '') return groupInHand.value?.items ?? [];

    return metrics.value.filter((metric) => [metricLabel(metric, locale.value), locale.value === 'ar' ? metric.description_ar : metric.description].some((said) => String(said ?? '').toLocaleLowerCase(locale.value).includes(word)));
});
/* What the figures are not recorded by stands folded under what they are, each with why. A few come first, and what is chosen is among them. */
const FIRST = 16;
const showsAll = ref(false);
const wanted = computed(() => {
    const word = sought.value.trim().toLocaleLowerCase(locale.value);

    return word === '' ? availableDimensions.value : availableDimensions.value.filter((one) => labelOf(one).toLocaleLowerCase(locale.value).includes(word));
});
const ways = computed(() => {
    const [open, shut] = [wanted.value.filter((one) => one.offered), wanted.value.filter((one) => !one.offered)];
    if (showsAll.value || sought.value.trim()) return [...open, ...shut];

    return open.filter((one, index) => index < FIRST || question.dimensions.includes(one.id));
});
const chosenIn = (items) => items.filter(({ id }) => question.metrics.includes(id)).length;
const chosenMetrics = computed(() => question.metrics.map((id) => metrics.value.find((metric) => metric.id === id)).filter(Boolean));
const chosenDimensions = computed(() => question.dimensions.map((id) => dimensions.value.find((dimension) => dimension.id === id)).filter(Boolean));
const labelOf = (dimension) => (locale.value === 'ar' ? dimension.label_ar : dimension.label);

/** A word of the question is pressed: what it was chosen from opens, at its matter. */
function chooseOf(matter) {
    if (matter) group.value = matter;
    sought.value = '';
    isChoosing.value = true;
}
const periodSaid = computed(() => (filters.range === 'custom' ? `${formatDate(filters.start, locale.value)} – ${formatDate(filters.end, locale.value)}` : t(`range.${filters.range}`)));

/*
 * Questions to begin from, each a whole sentence. They are made of the figures and the ways of grouping that the server offers this
 * reader, so one whose figure they may not see is not there, and nothing is asked before one is pressed.
 */
const STARTS = [
    { metrics: ['revenue', 'gross_profit'], dimensions: ['customer'], visualisation: 'bar' },
    { metrics: ['revenue', 'order_count'], dimensions: [], grain: 'week', visualisation: 'bar' },
    { metrics: ['margin_percent'], dimensions: ['product'], visualisation: 'bar' },
    { metrics: ['operating_expenses'], dimensions: ['expense_category'], visualisation: 'bar' },
];
const starts = computed(() => STARTS.map((one) => ({
    ...one, key: [...one.metrics, ...one.dimensions].join(),
    figures: one.metrics.map((id) => metrics.value.find((metric) => metric.id === id)),
    by: one.dimensions.map((id) => dimensions.value.find((dimension) => dimension.id === id)),
    over: grainOptions.value.find(({ value }) => one.grain && value === one.grain)?.label ?? null,
})).filter(({ figures, by, over, grain }) => figures.every(Boolean) && (!grain || over)
    && by.every((dimension) => dimension?.available && figures.every((metric) => metric.dimensions.includes(dimension.id)))));
function beginWith({ metrics: figures, dimensions: by, grain, visualisation }) {
    applyDefinition({ metrics: figures, dimensions: by, grain, visualisation });
    run();
}

async function run() {
    if (!canRun.value) return;
    isChoosing.value = false;
    await answer.load();
}

/** What did not come is asked again: the question as it stands, or the panel that was on its way before there was one. */
const askAgain = () => (canRun.value ? run() : answer.again());

function onSort(event) {
    question.sort = event.sort;
    question.direction = event.direction;
    run();
}

/** Open a declared Statistics Centre panel as a starting point. */
async function fromPanel(id) {
    isChoosing.value = false;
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
    isChoosing.value = false;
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

        <TileGrid v-else>
            <!-- The question, as a line of words: what is asked for, by what, and how it is counted. -->
            <Tile rank="lead" :wide="hasSaved && !hasAnswer ? 9 : 12" :title="t('explorer.question')">
                <div class="line">
                    <div class="line__says">
                        <template v-if="chosenMetrics.length">
                            <button v-for="metric in chosenMetrics" :key="metric.id" type="button" class="line__word hue-violet" @click="chooseOf(metric.group)">{{ metricLabel(metric, locale) }}</button>
                            <template v-if="chosenDimensions.length || bucket"><span v-if="chosenDimensions.length" class="line__small">{{ t('explorer.by') }}</span>
                                <button v-for="dimension in chosenDimensions" :key="dimension.id" type="button" class="line__word hue-teal" @click="chooseOf(null)">{{ labelOf(dimension) }}</button>
                                <button v-if="bucket" type="button" class="line__word hue-teal" @click="chooseOf(null)">{{ grainOptions.find(({ value }) => value === bucket)?.label }}</button>
                            </template>
                            <button type="button" class="line__word line__word--when" @click="filterOpen = true"><bdi>{{ periodSaid }}</bdi></button>
                        </template>
                        <button v-else type="button" class="line__none" @click="isChoosing = true">{{ t('explorer.readyBody') }}</button>
                        <button type="button" class="line__turn" :aria-expanded="isChoosing ? 'true' : 'false'" aria-controls="explorer-choices" :aria-label="t('explorer.choose')" :title="t('explorer.choose')" @click="isChoosing = !isChoosing"><UiIcon :name="isChoosing ? 'up' : 'down'" :size="20" /></button>
                    </div>
                    <div class="line__acts">
                        <UiButton :disabled="!canRun" @click="saveOpen = true">{{ t('explorer.save') }}</UiButton>
                        <UiButton variant="signal" :disabled="!canRun" :loading="answer.isLoading.value" @click="run">{{ t('explorer.run') }}</UiButton>
                    </div>
                </div>

                <h3 v-if="!chosenMetrics.length && starts.length" class="starts__name">{{ t('explorer.starts') }}</h3>
                <div v-if="!chosenMetrics.length && starts.length" class="starts">
                    <button v-for="one in starts" :key="one.key" type="button" class="starts__one" @click="beginWith(one)">
                        <span><b>{{ join(one.figures.map((metric) => metricLabel(metric, locale))) }}</b>{{ one.by.length ? ` ${t('explorer.by')} ` : join(['', '']) }}<i>{{ one.over ?? join(one.by.map(labelOf)) }}</i></span>
                        <UiIcon name="opens" class="mirror" :size="18" />
                    </button>
                </div>

                <!-- How it is counted is asked once something is counted. -->
                <FilterBar v-if="chosenMetrics.length" class="how">
                    <UiField :label="t('explorer.bucket')">
                        <UiSelect :model-value="question.grain ?? ''" :options="grainOptions" :disabled="grainBlocked" @update:model-value="question.grain = $event || null" />
                    </UiField>
                    <UiField :label="t('explorer.sortBy')">
                        <UiSelect :model-value="sortInForce" :options="sortOptions" @update:model-value="question.sort = $event" />
                    </UiField>
                    <UiField :label="t('explorer.direction')"><UiSelect v-model="question.direction" :options="directionOptions" /></UiField>
                    <UiField :label="t('explorer.rows')">
                        <UiSelect :model-value="String(question.limit)" :options="rowOptions" @update:model-value="question.limit = Number($event)" />
                    </UiField>
                    <UiField :label="t('explorer.tax')"><UiSelect :model-value="filters.tax" :options="taxOptions" @update:model-value="filters.setTax($event)" /></UiField>
                </FilterBar>
                <p v-if="grainBlocked" class="how__says">{{ t('explorer.balanceNoBucket') }}</p>
                <p v-if="basisNote" class="how__says">{{ basisNote }}</p>

                <div v-show="isChoosing" id="explorer-choices" class="choices">
                    <section class="choices__part">
                        <header class="choices__head">
                            <h3>{{ t('explorer.figures') }}<span class="num" dir="ltr">{{ question.metrics.length }}/12</span></h3>
                            <UiInput v-model="sought" class="choices__seek" type="search" :placeholder="t('app.search')" :aria-label="t('app.search')" />
                        </header>
                        <div class="choices__two">
                            <FadedEnds v-if="!sought.trim()" along class="choices__groups" role="group" :aria-label="t('explorer.figures')">
                                <button v-for="one in metricGroups" :key="one.id" type="button" class="choices__group" :aria-pressed="one === groupInHand ? 'true' : 'false'" @click="group = one.id">{{ one.label }}<b v-if="chosenIn(one.items)" class="num" aria-hidden="true">{{ chosenIn(one.items) }}</b></button>
                            </FadedEnds>
                            <div class="choices__of">
                                <button
                                    v-for="metric in offered" :key="metric.id" type="button" class="choice hue-violet" :aria-pressed="question.metrics.includes(metric.id) ? 'true' : 'false'"
                                    :title="locale === 'ar' ? metric.description_ar : metric.description" @click="toggleMetric(metric.id)"
                                >{{ metricLabel(metric, locale) }}</button>
                                <p v-if="!offered.length" class="how__says">{{ t('table.noResults') }}</p>
                            </div>
                        </div>
                    </section>
                    <section class="choices__part">
                        <header class="choices__head"><h3>{{ t('explorer.grouping') }}<span class="num" dir="ltr">{{ question.dimensions.length }}/3</span></h3></header>
                        <div class="choices__of">
                            <button
                                v-for="dimension in ways" :key="dimension.id" type="button" class="choice hue-teal" :disabled="!dimension.offered"
                                :aria-pressed="question.dimensions.includes(dimension.id) ? 'true' : 'false'" :title="dimension.why ?? undefined" @click="toggleDimension(dimension.id)"
                            >{{ labelOf(dimension) }}</button>
                            <button v-if="!sought.trim() && (showsAll || ways.length < wanted.length)" type="button" class="choice choice--more" :aria-expanded="showsAll ? 'true' : 'false'" @click="showsAll = !showsAll">{{ showsAll ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: wanted.length }) }}</button>
                        </div>
                    </section>
                </div>
            </Tile>

            <!-- The answer, and the ways it can be drawn. -->
            <Tile v-if="hasAnswer" class="hue-violet" :wide="hasSaved ? 9 : 12" :title="t('explorer.answer')">
                <template v-if="viewOptions.length > 1" #acts>
                    <div class="views" role="group" :aria-label="t('explorer.viewLabel')">
                        <button v-for="option in viewOptions" :key="option.value" type="button" class="views__one" :aria-pressed="option.value === question.visualisation ? 'true' : 'false'" @click="question.visualisation = option.value">{{ option.label }}</button>
                    </div>
                </template>
                <AnalysisView
                    :result="result" :meta="meta" :view="question.visualisation" :sort="sortInForce" :direction="question.direction"
                    :loading="answer.isLoading.value" :error="answer.blocked.value" :chart-height="380"
                    @sort="onSort" @retry="askAgain"
                />
            </Tile>

            <!-- The questions that were kept, each a press away. -->
            <Tile v-if="hasSaved" :wide="3" :title="t('explorer.savedTitle')">
                <StateBlock v-if="saved.blocked.value" :state="saved.state.value" @retry="saved.load" />
                <ul v-else class="saved">
                    <li v-for="entry in savedList" :key="entry.id" class="saved__item">
                        <button type="button" class="saved__open" @click="openSaved(entry)">
                            <span class="saved__name"><bdi>{{ entry.name }}</bdi></span>
                            <span v-if="entry.description" class="saved__description"><bdi>{{ entry.description }}</bdi></span>
                            <span v-if="!entry.mine" class="saved__author">{{ t('explorer.sharedBy', { name: entry.author ?? '—' }) }}</span>
                        </button>
                        <button v-if="entry.mine" type="button" class="saved__remove" :aria-label="`${t('app.delete')}: ${entry.name}`" :title="t('app.delete')" @click="remove(entry)"><UiIcon name="bin" :size="17" /></button>
                    </li>
                </ul>
            </Tile>
        </TileGrid>

        <UiModal :open="saveOpen" :title="t('explorer.saveTitle')" @close="saveOpen = false">
            <div class="keeping">
                <UiField :label="t('explorer.saveName')">
                    <UiInput v-model="saveName" maxlength="120" />
                </UiField>
                <UiField :label="t('explorer.saveDescription')">
                    <UiInput v-model="saveDescription" maxlength="500" />
                </UiField>
                <p class="kept"><span v-for="metric in chosenMetrics" :key="metric.id" class="line__word line__word--small hue-violet">{{ metricLabel(metric, locale) }}</span><template v-if="chosenDimensions.length">{{ t('explorer.by') }}<span v-for="dimension in chosenDimensions" :key="dimension.id" class="line__word line__word--small hue-teal">{{ labelOf(dimension) }}</span></template></p>
                <div class="share">
                    <UiSwitch v-model="saveShared" :label="t('explorer.shareIt')" />
                    <small>{{ t('explorer.shareNote') }}</small>
                </div>
            </div>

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
.back { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--tile); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: none; }
.back:hover { background: var(--control); }
/* The question is read as a line: figures in the hue of what is earned, what they are split by in the hue of what is in order. */
.line { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.line__says { display: flex; flex: 1 1 420px; flex-wrap: wrap; align-items: center; gap: var(--space-2); min-block-size: 60px; min-inline-size: 0; padding: var(--space-2) var(--space-3); border-radius: var(--corner-inner); background: var(--up); }
.line__word { min-block-size: 40px; padding: var(--space-1) var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--hue-deep, var(--control)); color: var(--violet-on); font: inherit; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); cursor: pointer; }
button.line__word:hover { box-shadow: 0 0 0 2px var(--text-2); }
.line__word--when { background: var(--control); color: var(--text); }
.line__word--small { display: inline-flex; align-items: center; min-block-size: 30px; font-size: var(--type-1); cursor: default; }
.line__small { font-size: var(--type-3); color: var(--text-2); }
.line__none { padding: 0 var(--space-2); border: 0; background: none; font: inherit; font-size: var(--type-3); color: var(--text-2); text-align: start; cursor: pointer; }
.line__turn { display: grid; place-items: center; inline-size: 40px; block-size: 40px; margin-inline-start: auto; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); cursor: pointer; }
.line__turn:hover { background: var(--body); }
.line__acts { display: flex; gap: var(--space-2); }
.starts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); gap: var(--space-2); }
.starts__name { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.starts__one { display: flex; align-items: end; justify-content: space-between; gap: var(--space-3); min-block-size: 96px; padding: var(--space-4); border: 0; border-radius: var(--corner-inner); background: var(--rest); color: var(--text); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.starts__one span { align-self: start; color: var(--text-2); }
.starts__one b { color: var(--violet-lit); font-weight: var(--weight-name); }
.starts__one i { color: var(--teal-lit); font-style: normal; font-weight: var(--weight-name); }
.starts__one:hover { box-shadow: inset 0 0 0 1px var(--edge); }
.starts__one > svg { flex: none; }
@media (max-width: 640px) { .starts__one { align-items: center; min-block-size: 60px; padding: var(--space-3) var(--space-4); } .starts__one span { align-self: center; } }
.how { margin-block-start: var(--space-3); }
.how__says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.choices { display: grid; gap: var(--space-5); margin-block-start: var(--space-4); }
.choices__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-end: var(--space-3); }
.choices__head h3 { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.choices__head h3 span { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.choices__seek { inline-size: min(100%, 220px); }
.choices__two { display: grid; gap: var(--space-4); }
.choices__groups { display: flex; flex-wrap: wrap; align-content: start; gap: var(--space-1); }
.choices__group { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 36px; padding: 0 var(--space-3); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; }
.choices__group:hover { color: var(--text); background: var(--up); }
.choices__group[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.choices__group b { display: grid; place-items: center; min-inline-size: 20px; block-size: 20px; border-radius: var(--corner-pill); background: var(--violet-deep); color: var(--violet-on); font-size: var(--type-0); }
.choices__of { display: flex; flex-wrap: wrap; align-content: start; gap: var(--space-2); }
.choice { min-block-size: 40px; padding: var(--space-1) var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.choice:hover:not(:disabled, [aria-pressed='true']) { background: var(--body); }
.line__word.hue-teal, .choice.hue-teal[aria-pressed='true'] { background: var(--hue); color: var(--teal-on); }
.choice[aria-pressed='true'] { background: var(--hue-deep); color: var(--violet-on); }
.choice--more { background: none; color: var(--text-2); text-decoration: underline; text-underline-offset: 4px; }
.choice:disabled { background: none; box-shadow: inset 0 0 0 1px var(--line); color: var(--text-3); cursor: not-allowed; }
.views { display: flex; flex-wrap: wrap; gap: var(--space-1); padding: var(--space-1); border-radius: var(--corner-pill); background: var(--up); }
.views__one { min-block-size: 32px; padding: 0 var(--space-3); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; }
.views__one[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.saved { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
.saved__item { display: flex; align-items: center; border-radius: var(--corner-inner); }
.saved__item:hover { background: var(--up); }
.saved__open { display: grid; flex: 1; min-inline-size: 0; min-block-size: 52px; align-content: center; padding: var(--space-2) var(--space-3); border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.saved__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.saved__description, .saved__author { font-size: var(--type-1); color: var(--text-3); }
.saved__remove { display: grid; place-items: center; inline-size: 44px; block-size: 44px; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-3); cursor: pointer; }
.saved__remove:hover { color: var(--critical); }
.keeping { display: grid; gap: var(--space-4); }
.kept { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); }
.share { font-size: var(--type-2); }
.share small { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 1100px) {
    .choices { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); }
}
@media (max-width: 640px) {
    .line__acts { flex: 1 1 100%; }
    .line__acts > * { flex: 1; }
    .choices__groups { flex-wrap: nowrap; overflow-x: auto; margin-inline: calc(-1 * var(--space-4)); padding-inline: var(--space-4); scrollbar-width: none; }
    .choices__group { flex: none; }
}
</style>
