<script setup>
/*
 * One panel of the Statistics Centre, fetching its own answer.
 *
 * Each card loads independently so a slow question does not hold up the rest of the
 * workspace, and each carries the view switch for its own answer: the panel declares how it
 * is drawn, and the reader can change their mind without changing the question.
 */
import { computed, onMounted, ref, watch } from 'vue';
import UiCard from './UiCard.vue';
import AnalysisView from './AnalysisView.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { isAdditive } from '../lib/series.js';

const props = defineProps({
    panel: { type: Object, required: true },
});

const emit = defineEmits(['explore']);

const { t, locale } = useI18n();
const filters = useFilterStore();

const view = ref(props.panel.visualisation ?? 'table');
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

/** Whether this panel's single measure is one a ring may divide. */
const donutIsHonest = computed(() => {
    const definitions = meta.value?.definitions ?? [];

    return definitions.length === 1 && isAdditive(definitions[0]);
});

function onSort(event) {
    // 'label' and 'time' order the rows themselves; a metric name orders by that figure.
    sort.value = event.sort === '__label' ? (meta.value?.grain ? 'time' : 'label') : event.sort;
    direction.value = event.direction;
    load();
}

onMounted(load);
watch(() => filters.analyticsQuery, () => load(), { deep: true });
watch(views, (options) => {
    if (!options.some((option) => option.value === view.value)) view.value = 'table';
});
</script>

<template>
    <UiCard :title="title" :subtitle="description">
        <template #actions>
            <div class="tools">
                <div v-if="views.length > 1" class="views" role="group" :aria-label="t('explorer.viewLabel')">
                    <button
                        v-for="option in views"
                        :key="option.value"
                        type="button"
                        class="views__item"
                        :class="{ 'views__item--active': option.value === view }"
                        :aria-pressed="option.value === view ? 'true' : 'false'"
                        @click="view = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>

                <button type="button" class="open" @click="emit('explore', panel)">
                    {{ t('statistics.openInExplorer') }}
                </button>
            </div>
        </template>

        <AnalysisView
            :result="result"
            :meta="meta"
            :view="view"
            :sort="sort"
            :direction="direction"
            :loading="state === 'loading'"
            :state="state"
            @sort="onSort"
            @retry="load"
        />
    </UiCard>
</template>

<style scoped>
.tools {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}
.views {
    display: inline-flex;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    overflow: hidden;
}
.views__item {
    border: 0;
    background: transparent;
    padding: var(--space-1) var(--space-3);
    font: inherit;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    cursor: pointer;
}
.views__item + .views__item {
    border-inline-start: 1px solid var(--border);
}
.views__item--active {
    background: var(--surface-sunken);
    color: var(--text);
}
.open {
    border: 0;
    background: transparent;
    padding: var(--space-1) 0;
    font: inherit;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--brand-ink);
    cursor: pointer;
}
</style>
