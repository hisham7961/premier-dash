<script setup>
/* What comes again in an office: each schedule as a sentence with its next and last time, the days ahead, and the events that were heard of. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import ComingPart from '../../../components/workforce/ops/ComingPart.vue';
import FitsPart from '../../../components/workforce/ops/FitsPart.vue';
import HeardPart from '../../../components/workforce/ops/HeardPart.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ScheduleForm from '../../../components/workforce/ops/ScheduleForm.vue';
import ScheduleRow from '../../../components/workforce/ops/ScheduleRow.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { clockOf } from '../../../lib/workforce/ops.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useComing } from '../../../composables/useComing.js';
import { useScheduleActs } from '../../../composables/useScheduleActs.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedules.${key}`, words);
const [route, router] = [useRoute(), useRouter()];
const TABS = ['list', 'coming', 'heard'];
const tab = computed(() => (TABS.includes(route.query.show) ? route.query.show : 'list'));
const tabs = computed(() => TABS.map((value) => ({ value, label: word(`tabs.${value}`) })));
const show = (value) => router.replace({ query: { ...route.query, show: value === 'list' ? undefined : value } });

const list = useWorkforceList(async (ask, { state, page, per_page: size }) => {
    const { data, meta } = await ask('/schedules', { ...(state ? { state } : {}), ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 50) } };
}, ['state']);
const { filters, rows, meta, resource, set } = list;
const isComing = useComing(resource);
const states = computed(() => ['all', 'proposed', 'on', 'stopped', 'ended'].map((state) => ({ value: state === 'all' ? '' : state, label: t(`workforce.ops.schedules.states.${state}`) })));
const may = (what) => meta.value?.may.includes(what) ?? false;

const fits = ref(null);
const acts = useScheduleActs(() => Promise.all([resource.load(), fits.value?.load()]));
const { opening } = acts.dialog;
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.schedules')" :subtitle="word('subtitle')">
    <template v-if="may('add')" #actions><UiButton variant="primary" :loading="opening === 'add'" @click="acts.add()">{{ word('add') }}</UiButton></template>
    <SegmentedTabs :model-value="tab" :options="tabs" :aria-label="word('which')" @update:model-value="show" />
    <div v-if="meta && tab !== 'heard'" class="clock">
      <p>{{ isolateFigures(word('clock', { clock: clockOf(meta.zone, locale) })) }} {{ isolateFigures(meta.quiet_hours ? word('quiet', meta.quiet_hours) : word('noQuiet')) }}<template v-if="meta.off_days === null">{{ ' ' }}{{ word('noWeekend') }}</template></p>
      <UiButton v-if="may('keep_quiet')" size="sm" variant="ghost" @click="acts.keepQuiet(meta.quiet_hours)">{{ word('setQuiet') }}</UiButton>
    </div>
    <div v-else-if="tab !== 'heard' && isComing" class="clock" aria-hidden="true" />

    <ComingPart v-if="tab === 'coming'" />
    <HeardPart v-else-if="tab === 'heard'" />
    <template v-else>
      <NothingYet v-if="list.isFirst.value" leads shape="days" :text="word('none')" :means="word('noneSays')" />
      <WorkforceRegion v-else quiet :title="t('workforce.ops.pages.schedules')" :resource="resource" :rows="6" :is-empty="({ data }) => data.length === 0" :empty="filters.state ? word('noneOfThese') : `${word('none')} ${word('noneSays')}`">
        <template #empty>
          <UiButton v-if="filters.state" size="sm" @click="set({ state: null })">{{ word('showAll') }}</UiButton>
          <UiButton v-else-if="may('add')" size="sm" @click="acts.add()">{{ word('add') }}</UiButton>
        </template>
        <UiField class="state" :label="word('state')" for-id="schedules-state"><UiSelect id="schedules-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event || null })" /></UiField>
        <LineRows><ScheduleRow v-for="one in rows" :key="one.id" :schedule="one" offers :opening="opening" @act="(what) => acts.act(what, one)" /></LineRows>
        <TablePager v-if="meta && meta.total > meta.per_page" :meta="meta" :per-page-options="[25, 50, 100]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
        <p class="note">{{ word('gives') }}</p>
      </WorkforceRegion>
      <FitsPart v-if="may('add') && !filters.state" ref="fits" :opening="opening" @take="acts.take" />
    </template>
    <ScheduleForm :acts="acts" />
  </WorkforcePage>
</template>

<style scoped>
.clock { min-block-size: 34px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.clock p { margin: 0; flex: 1 1 320px; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.state { max-width: 260px; margin-block-end: var(--space-3); }
.rows { list-style: none; margin: 0; padding: 0; }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
