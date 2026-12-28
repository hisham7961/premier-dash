<script setup>
/* What this office learned from what came of its advice, and what it is still finding out: expected beside what came, for each. */
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NarrowBy from '../../../components/workforce/academy/NarrowBy.vue';
import OpenableName from '../../../components/OpenableName.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WhatCame from '../../../components/workforce/academy/WhatCame.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { markOf } from '../../../lib/workforce/academy.js';
import { useAcademyChoices } from '../../../composables/useAcademyChoices.js';
import { useI18n } from '../../../i18n/index.js';
import { useLessonActs } from '../../../composables/useLessonActs.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.lessons.${key}`);
const router = useRouter();
const { result, of, decision } = useRoute().query;
const list = useWorkforceList((ask, params) => ask('/academy/lessons', params), ['state', 'deployment_id']);
const { dialog, write } = useLessonActs(({ data }) => router.push(`/workforce/lessons/${data.id}`));
const { choicesOf } = useAcademyChoices();
const by = computed(() => [{ key: 'state', label: t('workforce.academy.state'), any: t('workforce.academy.anyState'), options: choicesOf('lesson_states') }]);
const numberIn = (value) => Number(value) || undefined;
// A result and a decision lead here with their number: the form is open then, and tied to them.
onMounted(() => { if (numberIn(result) || numberIn(decision)) write(null, { result: numberIn(result), order: numberIn(of), decision: numberIn(decision) }); });
</script>

<template>
  <WorkforcePage :title="t('workforce.academy.pages.lessons')" :subtitle="word('subtitle')">
    <template v-if="list.meta.value?.may?.write" #actions><UiButton variant="primary" @click="write()">{{ word('add') }}</UiButton></template>
    <NarrowBy :by="by" :list="list" />
    <WorkforceRegion :title="t('workforce.academy.pages.lessons')" quiet framed :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.academy.nothingFits') : word('none')">
      <template v-if="list.isNarrowed.value" #empty><UiButton size="sm" @click="list.clear()">{{ t('workforce.academy.clear') }}</UiButton></template>
      <ul class="rows">
        <li v-for="one in list.rows.value" :key="one.id">
          <div class="rows__what"><p><OpenableName :to="`/workforce/lessons/${one.id}`"><bdi>{{ one.title }}</bdi></OpenableName></p><WhoLine v-if="one.employee" :who="whoOf(one.employee)" :size="26" /></div>
          <div><p v-if="one.measure" class="rows__of" dir="auto">{{ one.measure }}</p><WhatCame :lesson="one" short /></div>
          <div class="rows__how"><StateMark :told="markOf('lesson', one.state)" /><p v-if="one.cause" class="rows__of">{{ word('cause') }} {{ one.cause[locale] }}</p></div>
        </li>
      </ul>
      <TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.rows { list-style: none; margin: 0; padding: 0; }
.rows li { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1.8fr) minmax(9rem, .8fr); gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-4); border-block-end: 1px solid var(--border); }
.rows li:last-child { border-block-end: 0; }
.rows li > div { min-width: 0; }
.rows p { margin: 0; line-height: var(--leading-body); }
.rows__what { display: grid; align-content: start; gap: var(--space-2); font-size: var(--type-2); font-weight: 500; overflow-wrap: anywhere; }
.rows__how { display: grid; align-content: start; justify-items: start; gap: var(--space-1); }
.rows .rows__of { font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 900px) { .rows li { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) { .rows li { padding-inline: 0; } }
</style>
