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
import { useRouter } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import StateBlock from '../components/StateBlock.vue';
import StatisticsPanelCard from '../components/StatisticsPanelCard.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { TAX_PRESENTATIONS } from '../stores/filters.js';
import { formatDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const { t, locale } = useI18n();
const filters = useFilterStore();
const router = useRouter();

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

function openInExplorer(panel) {
    router.push({ name: 'explorer', query: { panel: panel.id } });
}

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
            <!-- What the workspace is working from, said once, above everything it affects. -->
            <div class="bar">
                <p v-if="coverage?.earliest" class="bar__coverage">
                    {{ t('statistics.coverage') }}
                    <bdi>{{ formatDate(coverage.earliest, locale) }} – {{ formatDate(coverage.latest, locale) }}</bdi>
                </p>
                <p v-else class="bar__coverage">{{ t('statistics.noCoverage') }}</p>

                <div class="bar__controls">
                    <button
                        v-if="coverage?.full_range?.start"
                        type="button"
                        class="bar__all"
                        :class="{ 'bar__all--on': isAllHistory }"
                        @click="showAllHistory"
                    >
                        {{ t('range.all_time') }}
                    </button>

                    <label class="bar__tax">
                        <span>{{ t('explorer.tax') }}</span>
                        <select :value="filters.tax" @change="filters.setTax($event.target.value)">
                            <option v-for="option in taxOptions" :key="option.value" :value="option.value">
                                {{ option.label }}
                            </option>
                        </select>
                    </label>
                </div>
            </div>

            <SegmentedTabs
                v-if="tabs.length > 1"
                v-model="section"
                :options="tabs"
                :aria-label="t('statistics.sections')"
            />

            <p v-if="active" class="section-note">{{ locale === 'ar' ? active.description_ar : active.description }}</p>

            <div v-if="active" class="panels">
                <StatisticsPanelCard
                    v-for="panel in active.panels"
                    :key="panel.id"
                    :panel="panel"
                    @explore="openInExplorer"
                />
            </div>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.explorer-link {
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
.explorer-link:hover {
    background: var(--surface-sunken);
}
.bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
}
.bar__coverage {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.bar__controls {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    flex-wrap: wrap;
}
.bar__all {
    border: 1px solid var(--border);
    background: transparent;
    border-radius: var(--radius-sm);
    padding: var(--space-1) var(--space-3);
    font: inherit;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    cursor: pointer;
}
.bar__all--on {
    background: var(--surface-sunken);
    color: var(--text);
    border-color: var(--brand-ink);
}
.bar__tax {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.bar__tax select {
    font: inherit;
    font-size: var(--type-0);
    color: var(--text);
    background: var(--surface);
    border-radius: var(--radius-sm);
    padding: var(--space-1) var(--space-2);
}
.section-note {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
    max-width: 78ch;
}
.panels {
    display: grid;
    gap: var(--space-4);
    grid-template-columns: 1fr;
}
@media (min-width: 1100px) {
    /*
     * Two columns on a wide screen. A panel that plots a series needs the width more than a
     * four-row table does, so a series panel spans both — the grid is not a uniform wall of
     * equal cards.
     */
    .panels { grid-template-columns: 1fr 1fr; }
    .panels > :deep(.card:has(.chart__canvas)) { grid-column: 1 / -1; }
}
</style>
