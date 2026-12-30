<script setup>
/* How the work of the AI employees of an office turns out, each by the measures of its own role. They stand in the order of their departments and are not ranked. */
import { computed } from 'vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import StaffRow from '../../../components/workforce/quality/StaffRow.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { daysOf } from '../../../lib/strategy/words.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { tooFewFor } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceView } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.performance.${key}`, values);
const list = useWorkforceList((ask, params) => ask('/performance', params), ['days']);
const { isNarrowed } = useWorkforceView();
const now = computed(() => list.resource.data.value?.data ?? null);
/** Nobody was ever taken in: no days are there to choose, and the first step is the first employee. */
const isFirst = computed(() => now.value?.staff.length === 0 && !list.isNarrowed.value && !isNarrowed.value);
const lengths = computed(() => [30, 90, 180, 365].map((n) => ({ value: n === 90 ? '' : String(n), label: tn('workforce.quality.performance.last', n) })));
/** What its reader may not open is not counted for them, and that is said beside what is. */
const leftOut = computed(() => (now.value?.staff ?? []).reduce((all, one) => all + (one.left_out ?? 0), 0));
/** In the order the server gave them, one heading for each department. */
const departments = computed(() => {
    const groups = [];
    for (const one of now.value?.staff ?? []) {
        const name = inLocale(one.who, 'department', locale.value) ?? word('noDepartment');
        if (groups.at(-1)?.name !== name) groups.push({ name, staff: [] });
        groups.at(-1).staff.push(one);
    }

    return groups;
});
const fewer = computed(() => tooFewFor((now.value?.staff ?? []).flatMap((one) => one.measures)));
const toOne = (one) => ({ path: `/workforce/performance/${one.who.id.slice(1)}`, query: list.filters.value.days ? { days: list.filters.value.days } : {} });
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.performance')" :subtitle="word('subtitle')">
    <QualityTabs of="performance" />
    <UiField v-if="!isFirst" class="days" :label="word('days')" for-id="performance-days"><UiSelect id="performance-days" :model-value="list.filters.value.days" :options="lengths" @update:model-value="(days) => list.set({ days })" /></UiField>
    <WorkforceRegion :title="t('workforce.quality.pages.performance')" quiet :resource="list.resource" :is-empty="(answer) => answer.data.staff.length === 0" :empty="word('none')" :rows="8">
      <template #empty><OpenableLink v-if="isFirst" to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink></template>
      <div v-if="now" class="parts">
        <p class="note">{{ isolateFigures(daysOf({ start: now.from, end: now.until }, locale)) }}. {{ word('how') }}{{ fewer === null ? '' : ` ${isolateFigures(word('fewer', { n: formatNumber(fewer) }))}` }}{{ leftOut > 0 ? ` ${isolateFigures(tn('workforce.quality.measures.leftOut', leftOut))}` : '' }}</p>
        <section v-for="group in departments" :key="group.name"><h3>{{ group.name }}</h3><ul><StaffRow v-for="one in group.staff" :key="one.who.id" :one="one" :to="toOne(one)" /></ul></section>
      </div>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.days { width: 100%; max-width: 15rem; }
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.parts h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); }
.parts ul { list-style: none; margin: 0; padding: 0; }
.note { margin: 0; max-width: 60rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
