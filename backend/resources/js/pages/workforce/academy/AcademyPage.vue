<script setup>
/*
 * Who may do what here because they showed it, who does not yet, and what is missing. What waits for a person stands
 * first. Progress is exercises passed, and nothing else is counted.
 */
import { computed } from 'vue';
import AcademyTabs from '../../../components/workforce/academy/AcademyTabs.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StandingRow from '../../../components/workforce/academy/StandingRow.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { standsBy } from '../../../lib/workforce/academy.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn } = useI18n();
const word = (key, values) => t(`workforce.academy.overview.${key}`, values);
const read = useWorkforceResource((ask) => ask('/academy'));
const counts = computed(() => read.data.value?.meta.counts);
useWhileUnderWay(() => (counts.value?.under_way ?? 0) > 0, () => read.again());

const GROUPS = ['notYet', 'partly', 'shown'];
const groups = computed(() => {
    const rows = read.data.value?.data ?? [];

    return GROUPS.map((key) => ({ key, rows: rows.filter((row) => standsBy(row) === key) })).filter(({ rows: its }) => its.length > 0);
});
const waits = computed(() => (counts.value ? [
    ['underWay', counts.value.under_way, null], ['neverTried', counts.value.never_tried, null], ['due', counts.value.due, null],
    ['toRead', counts.value.materials_to_read, '/workforce/academy/materials'], ['remarks', counts.value.feedback_open, '/workforce/academy/feedback?state=open'], ['lessons', counts.value.lessons_open, '/workforce/lessons'],
].filter(([, count]) => count > 0).map(([key, count, to]) => ({ key, to, says: isolateFigures(tn(`workforce.academy.overview.${key}`, count)) })) : []));
const inUse = ({ materials: papers, exercises, lessons }) => isolateFigures(word('inUse', { papers, exercises, lessons }));
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.academy')" :subtitle="word('subtitle')">
    <AcademyTabs />
    <WorkforceRegion :title="t('workforce.academy.tabs.staff')" plain quiet :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')" :rows="6">
      <template #empty><OpenableLink class="way" to="/workforce/studio/new">{{ word('bring') }}</OpenableLink></template>
      <div class="academy">
        <section class="waits" :aria-label="word('waits')">
          <h2>{{ word('waits') }}</h2>
          <ul v-if="waits.length > 0">
            <li v-for="one in waits" :key="one.key"><OpenableLink v-if="one.to" :to="one.to">{{ one.says }}</OpenableLink><span v-else>{{ one.says }}</span></li>
          </ul>
          <p v-else>{{ word('waitsNone') }}</p>
          <p v-if="counts">{{ inUse(counts) }}</p>
        </section>
        <WorkforceRegion v-for="group in groups" :key="group.key" :title="word(group.key)" :subtitle="word(`${group.key}Note`)" framed>
          <ul class="rows"><StandingRow v-for="row in group.rows" :key="row.employee.id" :row="row" /></ul>
        </WorkforceRegion>
      </div>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.academy { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.rows { list-style: none; margin: 0; padding: 0; }
.waits { display: grid; gap: var(--space-2); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.waits h2 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.waits ul { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); margin: 0; padding: 0; list-style: none; }
.waits li { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-2); font-weight: 500; }
.waits a, .way { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
