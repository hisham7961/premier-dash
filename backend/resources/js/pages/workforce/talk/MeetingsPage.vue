<script setup>
/* The meetings of an office: what runs now, what is asked for or planned, and what was held, with its minutes. Strategic ones are held in their own center. */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import CallMeeting from '../../../components/workforce/talk/CallMeeting.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MeetingRow from '../../../components/workforce/talk/MeetingRow.vue';
import MeetingsAhead from '../../../components/workforce/talk/MeetingsAhead.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn } = useI18n();
const word = (key) => t(`workforce.talk.meetings.${key}`);
const router = useRouter();
const opens = useOpenable();
const PARTS = ['coming', 'past'];
const list = useWorkforceList(async (ask, { part, q, page, per_page: size }) => {
    const { data, meta } = await ask('/meetings', { state: part || 'coming', ...(q ? { words: q } : {}), ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, ['part', 'q'], { among: { part: PARTS } });
const { filters, rows, meta, set } = list;
const part = computed(() => filters.value.part || 'coming');
const parts = computed(() => PARTS.map((value) => ({ value, label: word(value) })));
const mayCall = computed(() => meta.value?.may?.includes('call') === true);

/** Which run in this moment, those that are not the reader's with no more than that they run. */
const now = useWorkforceResource((ask) => ask('/meetings/now'));
const closed = computed(() => (now.data.value?.data ?? []).filter((one) => !one.is_yours_to_open).length);
useWhileUnderWay(() => (now.data.value?.data.length ?? 0) > 0, () => { now.again(); list.resource.again(); }, 20000);

const isCalling = ref(false);
const called = (meeting) => { if (opens(meeting.to)) router.push(meeting.to); else list.resource.load(); };
</script>

<template>
  <WorkforcePage :title="t('workforce.talk.pages.meetings')" :subtitle="word('subtitle')">
    <template v-if="mayCall" #actions><UiButton variant="primary" @click="isCalling = true">{{ word('call') }}</UiButton></template>
    <template v-if="part === 'coming' && !filters.q">
      <div class="bar"><SegmentedTabs :model-value="part" :options="parts" :aria-label="t('workforce.talk.pages.meetings')" @update:model-value="set({ part: $event === 'coming' ? '' : $event })" />
        <FilterBar><SearchField id="meetings-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" /></FilterBar></div>
      <ResourceState :resource="list.resource" :rows="5">
        <NothingYet v-if="rows.length === 0" :text="word('none')"><UiButton v-if="mayCall" size="sm" @click="isCalling = true">{{ word('call') }}</UiButton></NothingYet>
        <MeetingsAhead v-else :rows="rows" />
      </ResourceState>
      <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
    </template>
    <Register v-else :label="word(part)" :noun="word(part)" :held="meta?.total ?? null" opening="band">
      <template #bar>
        <div class="bar">
          <SegmentedTabs :model-value="part" :options="parts" :aria-label="t('workforce.talk.pages.meetings')" @update:model-value="set({ part: $event === 'coming' ? '' : $event })" />
          <FilterBar><SearchField id="meetings-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" /></FilterBar>
        </div>
      </template>
      <ResourceState :resource="list.resource" :rows="5">
        <NothingYet v-if="rows.length === 0" class="none" :text="filters.q ? word('noneFits') : word('nonePast')"><UiButton v-if="filters.q" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
        <LineRows v-else class="list" :label="word(part)"><MeetingRow v-for="one in rows" :key="one.id" :meeting="one" /></LineRows>
      </ResourceState>
      <template v-if="meta && meta.total > 25" #foot><TablePager :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
    </Register>
    <p v-if="closed > 0" class="aside">{{ isolateFigures(tn('workforce.talk.meetings.closed', closed)) }}</p>
    <p class="aside"><span>{{ word('strategic') }}</span><OpenableLink to="/strategy/decisions">{{ word('warRoom') }}</OpenableLink><OpenableLink to="/strategy/office">{{ word('morning') }}</OpenableLink></p>
    <CallMeeting v-if="isCalling" @close="isCalling = false" @done="called" />
  </WorkforcePage>
</template>

<style scoped>
.bar { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); }
.list { padding-block: var(--space-2); }
.none { background: none; }
.aside { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.aside a { display: inline-flex; align-items: center; min-height: 32px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
