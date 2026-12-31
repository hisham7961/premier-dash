<script setup>
/*
 * The work of an office: all of it as discs on four lanes by how it stands, and gripping into that what waits for the reader's word; then the
 * first of each lane, or all of it as a list. What the law and the strategy ask for stands among it.
 *
 * `?to=d12` opens the form with somebody chosen, and `?task=9` with work of another center.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Gripping from '../../../components/layout/Gripping.vue';
import InHand from '../../../components/workforce/work/InHand.vue';
import GiveWork from '../../../components/workforce/work/GiveWork.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkBoard from '../../../components/workforce/work/WorkBoard.vue';
import WorkLanes from '../../../components/workforce/work/WorkLanes.vue';
import WorkList from '../../../components/workforce/work/WorkList.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import YoursPart from '../../../components/workforce/work/YoursPart.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { formatTime } from '../../../lib/format.js';
import { FROM, PARTS } from '../../../lib/workforce/work.js';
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
}, NAMES, { among: { as: ['list'], part: [...PARTS, 'all'], from: FROM, sort: ['newest'] } });

const shown = computed(() => (list.filters.value.as === 'list' ? 'list' : 'board'));
const ways = computed(() => ['board', 'list'].map((value) => ({ value, label: word(`board.${value}`) })));
const now = computed(() => board.data.value?.data ?? null);
const meta = computed(() => (shown.value === 'list' ? list.meta.value : board.data.value?.meta) ?? null);
const mayGive = computed(() => meta.value?.may.includes('give') === true);
/** What the reader does already is no question to them. */
const ASKS = ['asks_you', 'to_approve', 'to_review'];
const yours = computed(() => (now.value?.yours ?? []).filter(({ total }) => total > 0));
const asks = computed(() => yours.value.filter(({ what }) => ASKS.includes(what)));
const others = computed(() => yours.value.filter(({ what }) => !ASKS.includes(what)));
const toList = (part) => list.address({ as: 'list', part });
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
    <template #actions>
      <SegmentedTabs :options="ways" :model-value="shown" :aria-label="word('board.label')" @update:model-value="list.set({ as: $event === 'list' ? 'list' : null, part: null, from: null, who: null, q: null, sort: null })" />
      <UiButton v-if="mayGive" :variant="shown === 'board' && asks.length > 0 ? 'secondary' : 'primary'" @click="isGiving = true">{{ word('give.open') }}</UiButton>
    </template>

    <WorkforceRegion v-if="shown === 'board'" plain quiet :title="word('pages.work')" :resource="board" :rows="6" :is-empty="(answer) => !isNarrowed && isEmpty(answer)" :empty="`${word('board.nothing')}. ${word('yours.none')} ${word('board.nothingSays')}`">
      <Gripping form="step">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('order.stands')" :period="isolateFigures(word('board.asOf', { when: formatTime(meta.as_of, locale) }))" :grips="grips"><WorkLanes :parts="now.parts" :to-list="toList" /></Tile></template>
        <template #beside="{ grips }"><YoursPart :groups="asks" :grips="grips" /></template>
      </Gripping>
      <WorkBoard class="under" :parts="now.parts" :to-list="toList"><InHand v-for="(group, at) in others" :key="group.what" :group="group" :hue="at === 0 ? 'orchid' : 'graphite'" /></WorkBoard>
      <template #empty><UiButton v-if="mayGive" size="sm" @click="isGiving = true">{{ word('give.open') }}</UiButton></template>
    </WorkforceRegion>
    <WorkList v-else-if="shown === 'list'" :list="list" />

    <GiveWork v-if="isGiving" :to="named" :task="task" @close="close" />
  </WorkforcePage>
</template>

<style scoped>
/* What lies in each lane stands as far under the lead as the pieces of the page stand from each other. */
.under { --gap: var(--frame-gap); margin-block-start: var(--frame-gap); }
</style>
