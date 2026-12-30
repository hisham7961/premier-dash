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
import BarField from '../components/frame/BarField.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import PageComing from '../components/layout/PageComing.vue';
import StateBlock from '../components/StateBlock.vue';
import StatisticsPanelCard from '../components/StatisticsPanelCard.vue';
import UiField from '../components/UiField.vue';
import UiIcon from '../components/UiIcon.vue';
import UiModal from '../components/UiModal.vue';
import UiSelect from '../components/UiSelect.vue';
import Wall from '../components/layout/Wall.vue';
import { intelligence } from '../api/endpoints.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { TAX_PRESENTATIONS } from '../stores/filters.js';
import { formatDate, formatList } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);
const narrow = useNarrow();
const isChoosing = ref(false);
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

/*
 * What the answers rest on, said once under all of them: the days, the currency and the tax they share, and each way of counting with the
 * answers it is of, where they are not all counted the same way.
 */
const rests = ref({});
const shared = computed(() => (active.value?.panels ?? []).map(({ id }) => rests.value[id]).filter(Boolean));
const ways = computed(() => {
    const found = new Map();
    shared.value.filter(({ says }) => says).forEach(({ says, name }) => found.set(says, [...(found.get(says) ?? []), name]));

    return [...found].map(([says, names]) => ({ says, of: found.size > 1 ? formatList(names, locale.value) : null }));
});

onMounted(load);
watch(() => filters.analyticsQuery, () => load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('statistics.title')" :subtitle="[t('statistics.subtitle'), active && (locale === 'ar' ? active.description_ar : active.description)].filter(Boolean).join(' ')" show-range @open-filters="filterOpen = true" />

        <PageComing v-if="blocked || (state === 'loading' && !data)" :state="state" :wide="8" :reach="0" :rows="[420, 380]" @retry="load" />
        <StateBlock
            v-else-if="!sections.length"
            state="empty"
            :retryable="false"
            :title="t('statistics.emptyTitle')"
            :body="t('statistics.emptyBody')"
        />

        <template v-else>
            <!-- With or without tax is a choice of the whole page and stands in the bar; the way into the Explorer is its page beside this one and the corner of every answer. -->
            <BarField v-if="!narrow" :label="t('explorer.tax')"><UiSelect :model-value="filters.tax" :options="taxOptions" @update:model-value="filters.setTax($event)" /></BarField>
            <!-- Which matter is asked about and how far back the answers reach: one row over all of them. -->
            <div class="bar">
                <SegmentedTabs v-if="tabs.length > 1" v-model="section" :options="tabs" :aria-label="t('statistics.sections')" />
                <button v-if="narrow" type="button" class="bar__more" :aria-label="t('records.filters')" aria-haspopup="dialog" @click="isChoosing = true"><UiIcon name="sliders" :size="18" /></button>
                <div v-else class="bar__controls">
                    <button v-if="coverage?.full_range?.start" type="button" class="bar__all" :class="{ 'bar__all--on': isAllHistory }" :aria-pressed="isAllHistory ? 'true' : 'false'" @click="showAllHistory">{{ t('range.all_time') }}</button>
                    <AskButton kind="dashboard" :label="t('statistics.title')" />
                </div>
            </div>

            <!-- A wall of answers: the first is the great one, two stand beside it, and the rest share the rows under them in turns. -->
            <Wall v-if="active" :key="active.id" :count="active.panels.length">
                <template #default="{ index, wide, tall }">
                    <StatisticsPanelCard
                        :key="active.panels[index].id"
                        :panel="active.panels[index]"
                        :wide="wide" :tall="tall" :leads="index === 0"
                        :hue="index === 1 ? hues[active.id] ?? 'violet' : null"
                        :to="{ name: 'explorer', query: { panel: active.panels[index].id } }"
                        @rests="rests = { ...rests, [$event.id]: $event }"
                    />
                </template>
            </Wall>
            <dl v-if="shared.length > 0" class="rests">
                <div><dt>{{ t('statistics.coverage') }}</dt><dd><bdi v-if="coverage?.earliest">{{ formatDate(coverage.earliest, locale) }} – {{ formatDate(coverage.latest, locale) }}</bdi><template v-else>{{ t('statistics.noCoverage') }}</template></dd></div>
                <div><dt>{{ t('explorer.period') }}</dt><dd><bdi>{{ formatDate(shared[0].range?.start, locale) }} – {{ formatDate(shared[0].range?.end, locale) }}</bdi></dd></div>
                <div v-if="shared[0].currency"><dt>{{ t('explorer.currency') }}</dt><dd><bdi>{{ shared[0].currency }}</bdi></dd></div>
                <div v-if="shared[0].tax"><dt>{{ t('explorer.tax') }}</dt><dd>{{ t(`taxPresentation.${shared[0].tax}`) }}</dd></div>
                <div v-for="way in ways" :key="way.says"><dt>{{ t('explorer.source') }}</dt><dd>{{ way.says }}<span v-if="way.of"> ({{ way.of }})</span></dd></div>
            </dl>
        </template>

        <!-- In a small window what narrows the answers, and the ways on from them, stand in one sheet, so that the first answer is in sight. -->
        <UiModal :open="narrow && isChoosing" :title="t('records.filters')" lightly @close="isChoosing = false">
            <div class="choices">
                <UiField :label="t('explorer.tax')"><UiSelect :model-value="filters.tax" :options="taxOptions" @update:model-value="filters.setTax($event)" /></UiField>
                <button v-if="coverage?.full_range?.start" type="button" class="bar__all" :class="{ 'bar__all--on': isAllHistory }" :aria-pressed="isAllHistory ? 'true' : 'false'" @click="showAllHistory">{{ t('range.all_time') }}</button>
                <div class="choices__on"><AskButton kind="dashboard" :label="t('statistics.title')" /><RouterLink class="explorer-link" :to="{ name: 'explorer' }">{{ t('statistics.explorer') }}</RouterLink></div>
            </div>
        </UiModal>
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
.bar__more { display: grid; flex: none; place-items: center; inline-size: 44px; block-size: 44px; border: 0; border-radius: var(--corner-pill); background: var(--tile); color: var(--text); cursor: pointer; }
.choices, .choices__on { display: grid; gap: var(--space-3); }
.choices :is(.bar__all, .explorer-link) { justify-content: center; background: var(--control); }
.choices .bar__all--on { background: var(--bone); }
@media (max-width: 899px) { .bar { flex-wrap: nowrap; } }
.rests { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-6); margin: 0; padding-inline: var(--space-2); color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.rests > div { display: flex; gap: var(--space-2); min-width: 0; }
.rests dt { flex: none; font-weight: var(--weight-word); color: var(--text-2); }
.rests dd { margin: 0; min-width: 0; }
</style>
