<script setup>
/*
 * The Statistics Centre — مركز الإحصاء.
 *
 * A workspace for asking a question of the whole history, not a second copy of the home
 * dashboard. Every card is a question declared on the server and answered by the one
 * intelligence engine, so a figure here is the same figure the dashboard shows. The server
 * returns only the panels this reader may be shown, which is why there is no permission
 * logic in this file.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import StateBlock from '../components/StateBlock.vue';
import StatisticsPanelCard from '../components/StatisticsPanelCard.vue';
import UiField from '../components/UiField.vue';
import UiSelect from '../components/UiSelect.vue';
import Wall from '../components/layout/Wall.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { TAX_PRESENTATIONS } from '../stores/filters.js';
import { formatDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);
const section = ref(null);

const { data, state, load, blocked } = useResource((signal) =>
    intelligence.statistics(filters.analyticsQuery, signal),
);

const sections = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);
const coverage = computed(() => meta.value?.coverage ?? null);

const tabs = computed(() =>
    sections.value.map((item) => ({
        value: item.id,
        label: locale.value === 'ar' ? item.label_ar : item.label,
    })),
);

/** The hue of the matter a section asks about: docs/design/SYSTEM.md holds the list. */
const hues = { company: 'violet', sales: 'violet', products: 'amber', brands: 'amber', customers: 'orchid', finance: 'azure', inventory: 'teal', geography: 'sky' };

const active = computed(() => sections.value.find((item) => item.id === section.value) ?? sections.value[0] ?? null);

const taxOptions = computed(() =>
    TAX_PRESENTATIONS.map((id) => ({ value: id, label: t(`taxPresentation.${id}`) })),
);

/**
 * "All available history" has no fixed dates: the server reports how far the data actually
 * reaches, and that answer becomes a custom range. Offering it as a preset would mean
 * guessing a start date the import may not support.
 */
function showAllHistory() {
    const full = coverage.value?.full_range;
    if (!full?.start || !full?.end) return;
    filters.setCustomRange(full.start, full.end);
}

const isAllHistory = computed(() => {
    const full = coverage.value?.full_range;
    return Boolean(full && filters.range === 'custom' && filters.start === full.start && filters.end === full.end);
});

watch(
    sections,
    (list) => {
        if (list.length && !list.some((item) => item.id === section.value)) section.value = list[0].id;
    },
    { immediate: true },
);

onMounted(load);
watch(() => filters.analyticsQuery, () => load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('statistics.title')" :subtitle="t('statistics.subtitle')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <AskButton kind="dashboard" :label="t('statistics.title')" />
                <RouterLink class="explorer-link" :to="{ name: 'explorer' }">{{ t('statistics.explorer') }}</RouterLink>
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !data" state="loading" :rows="6" />
        <StateBlock
            v-else-if="!sections.length"
            state="empty"
            :retryable="false"
            :title="t('statistics.emptyTitle')"
            :body="t('statistics.emptyBody')"
        />

        <template v-else>
            <!-- Which matter is asked about, how far back the answers reach, and with or without tax: said once, over all of them. -->
            <div class="bar">
                <SegmentedTabs v-if="tabs.length > 1" v-model="section" :options="tabs" :aria-label="t('statistics.sections')" />
                <div class="bar__controls">
                    <button v-if="coverage?.full_range?.start" type="button" class="bar__all" :class="{ 'bar__all--on': isAllHistory }" :aria-pressed="isAllHistory ? 'true' : 'false'" @click="showAllHistory">{{ t('range.all_time') }}</button>
                    <FilterBar><UiField :label="t('explorer.tax')"><UiSelect :model-value="filters.tax" :options="taxOptions" @update:model-value="filters.setTax($event)" /></UiField></FilterBar>
                </div>
            </div>
            <p v-if="active" class="section-note">
                {{ locale === 'ar' ? active.description_ar : active.description }}
                <span v-if="coverage?.earliest">{{ t('statistics.coverage') }} <bdi>{{ formatDate(coverage.earliest, locale) }} – {{ formatDate(coverage.latest, locale) }}</bdi></span>
                <span v-else>{{ t('statistics.noCoverage') }}</span>
            </p>

            <!-- A wall of answers: the first is the great one, two stand beside it, and the rest share the rows under them in turns. -->
            <Wall v-if="active" :key="active.id" :count="active.panels.length">
                <template #default="{ index, wide, tall }">
                    <StatisticsPanelCard
                        :key="active.panels[index].id"
                        :panel="active.panels[index]"
                        :wide="wide" :tall="tall" :leads="index === 0"
                        :hue="index === 1 ? hues[active.id] ?? 'violet' : null"
                        :to="{ name: 'explorer', query: { panel: active.panels[index].id } }"
                    />
                </template>
            </Wall>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.explorer-link { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--tile); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: none; }
.explorer-link:hover { background: var(--control); }
.bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.bar > * { min-width: 0; }
.bar__controls { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.bar__all { min-block-size: var(--frame-touch); padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--tile); color: var(--text); font: inherit; font-size: var(--type-1); cursor: pointer; }
.bar__all--on { background: var(--bone); color: var(--on-bone); }
.section-note { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-5); margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.section-note span { color: var(--text-3); }
</style>
