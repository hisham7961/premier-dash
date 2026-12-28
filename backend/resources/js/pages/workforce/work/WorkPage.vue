<script setup>
/*
 * The work of an office: first what waits for the reader, then what goes on, what is held up and why, what comes
 * next and what was done, or all of it as a list. What the law and the strategy ask for stands among it.
 *
 * `?to=d12` opens the form with somebody chosen, and `?task=9` with work of another center.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import GiveWork from '../../../components/workforce/work/GiveWork.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkBoard from '../../../components/workforce/work/WorkBoard.vue';
import WorkList from '../../../components/workforce/work/WorkList.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import YoursPart from '../../../components/workforce/work/YoursPart.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { formatTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource, useWorkforceView } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.${key}`, values);
const route = useRoute();
const router = useRouter();
const { isNarrowed } = useWorkforceView();

const NAMES = ['as', 'part', 'from', 'who', 'q', 'sort'];
const isList = () => route.query.as === 'list';
const board = useWorkforceResource((ask) => ask('/tasks/board'), { ready: () => !isList() });
/** The words of the address are ours, and `part` is what is not finished until somebody asks for more. */
const list = useWorkforceList(async (ask, { as: shown, q, part, page, per_page: size, ...own }) => {
    if (shown !== 'list') return { data: [], meta: null };
    const { data, meta } = await ask('/tasks', { ...own, part: part || 'open', ...(q ? { words: q } : {}), ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, NAMES);

const shown = computed(() => (list.filters.value.as === 'list' ? 'list' : 'board'));
const ways = computed(() => ['board', 'list'].map((value) => ({ value, label: word(`board.${value}`) })));
const now = computed(() => board.data.value?.data ?? null);
const meta = computed(() => (shown.value === 'list' ? list.meta.value : board.data.value?.meta) ?? null);
const mayGive = computed(() => meta.value?.may.includes('give') === true);
const isEmpty = (answer) => answer.data.parts.every(({ total }) => total === 0);

useWhileUnderWay(() => shown.value === 'board' && (now.value?.parts.find(({ part }) => part === 'now')?.total ?? 0) > 0, () => board.again(), 15000);

const named = computed(() => (typeof route.query.to === 'string' && /^[du][1-9]\d*$/.test(route.query.to) ? route.query.to : null));
const isGiving = ref(named.value !== null || /^[1-9]\d*$/.test(route.query.task ?? ''));
const task = computed(() => (/^[1-9]\d*$/.test(route.query.task ?? '') ? { id: Number(route.query.task) } : null));

function close() {
    isGiving.value = false;
    if (route.query.to || route.query.task) router.replace({ query: { ...route.query, to: undefined, task: undefined } });
}
</script>

<template>
  <WorkforcePage :title="word('pages.work')" :subtitle="word('subtitle')">
    <template v-if="mayGive" #actions><UiButton variant="primary" @click="isGiving = true">{{ word('give.open') }}</UiButton></template>

    <WorkforceRegion v-if="shown === 'board'" :title="word('yours.title')" :resource="board" :rows="3"><YoursPart :groups="now.yours" /></WorkforceRegion>

    <div class="ways">
      <SegmentedTabs :options="ways" :model-value="shown" :aria-label="word('board.label')" @update:model-value="list.set({ as: $event === 'list' ? 'list' : null, part: null, from: null, who: null, q: null, sort: null })" />
      <p v-if="shown === 'board' && meta" class="ways__when">{{ isolateFigures(word('board.asOf', { when: formatTime(meta.as_of, locale) })) }}</p>
    </div>
    <WorkforceRegion v-if="shown === 'board' && now" quiet :title="word('pages.work')" :resource="board" :is-empty="(answer) => !isNarrowed && isEmpty(answer)" :empty="word('board.nothingSays')">
      <WorkBoard :parts="now.parts" :to-list="(part) => list.address({ as: 'list', part })" />
      <template #empty><UiButton v-if="mayGive" size="sm" @click="isGiving = true">{{ word('give.open') }}</UiButton></template>
    </WorkforceRegion>
    <WorkList v-else-if="shown === 'list'" :list="list" />

    <GiveWork v-if="isGiving" :to="named" :task="task" @close="close" />
  </WorkforcePage>
</template>

<style scoped>
.ways { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.ways__when { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
