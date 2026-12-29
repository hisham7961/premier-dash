<script setup>
/* The tests of one employee, the last first: of which version, how each ended, and the way to its answers. */
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import TablePager from '../../TablePager.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/academy.js';
import { ref, watch } from 'vue';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({ deployment: { type: Number, required: true } });
/** How many there are, once that is known: a page that has none of them says so in a line of its own. */
const emit = defineEmits(['counted']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.employee.${key}`);
const page = ref(1);
const read = useWorkforceResource((ask) => ask('/academy/trials', { deployment_id: props.deployment, per_page: 10, page: page.value }), { also: () => [page.value] });
watch(() => read.data.value?.meta?.total ?? read.data.value?.data.length ?? null, (count) => { if (count !== null) emit('counted', count); }, { immediate: true });
</script>

<template>
  <WorkforceRegion :title="word('tests')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('testsNone')">
    <ul class="tests">
      <li v-for="one in read.data.value.data" :key="one.id">
        <StateMark :told="markOf('verdict', one.verdict)" />
        <OpenableName :to="`/workforce/academy/trials/${one.id}`"><bdi>{{ formatDateTime(one.asked_at, locale) }}</bdi></OpenableName>
        <span v-if="one.version">{{ isolateFigures(t('workforce.academy.version', { n: one.version.number })) }}</span>
      </li>
    </ul>
    <TablePager v-if="read.data.value.meta.last_page > 1" :meta="read.data.value.meta" :per-page-options="[10]" @page="(to) => { page = to; }" />
  </WorkforceRegion>
</template>

<style scoped>
.tests { margin: 0; padding: 0; list-style: none; }
.tests li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); min-height: 44px; padding: var(--space-2) 0; font-size: var(--type-1); }
.tests li > :first-child { min-inline-size: 7rem; }
.tests a { font-weight: var(--weight-word); color: var(--text); text-decoration: none; }
.tests a:hover { text-decoration: underline; }
.tests span { color: var(--text-3); }
</style>
