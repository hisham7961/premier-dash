<script setup>
/*
 * What comes again in an office. The hours of its day lead, with the faces of those who have something then; beside them what was missed and what waits to be
 * turned on; under them the schedules by how often they come. The days ahead and the events that were heard of are its other two views.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ComingPart from '../../../components/workforce/ops/ComingPart.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FitsPart from '../../../components/workforce/ops/FitsPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HeardPart from '../../../components/workforce/ops/HeardPart.vue';
import HoursOfDay from '../../../components/workforce/ops/HoursOfDay.vue';
import Later from '../../../components/layout/Later.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MissedTimes from '../../../components/workforce/ops/MissedTimes.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import NextOnes from '../../../components/workforce/ops/NextOnes.vue';
import OfficeClock from '../../../components/workforce/ops/OfficeClock.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ScheduleForm from '../../../components/workforce/ops/ScheduleForm.vue';
import ScheduleRow from '../../../components/workforce/ops/ScheduleRow.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import Tile from '../../../components/layout/Tile.vue';
import ToTurnOn from '../../../components/workforce/ops/ToTurnOn.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, comma, saidIn } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { isInAHand } from '../../../composables/useFillsDown.js';
import { useI18n } from '../../../i18n/index.js';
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
const states = computed(() => ['all', 'proposed', 'on', 'stopped', 'ended'].map((state) => ({ value: state === 'all' ? '' : state, label: t(`workforce.ops.schedules.states.${state}`) })));
const may = (what) => meta.value?.may.includes(what) ?? false;

/** What leads is drawn of all that is not over. A list that is narrowed is only its rows. */
const isWhole = computed(() => !filters.value.state);
const missed = computed(() => rows.value.filter((one) => one.state === 'on' && !one.paused && one.last?.came_to === 'missed'));
const proposed = computed(() => rows.value.filter((one) => one.state === 'proposed'));
/** Beside the hours stands what was missed, else what waits to be turned on, else what comes next. */
const beside = computed(() => (missed.value.length > 0 ? 'missed' : proposed.value.length > 0 ? 'proposed' : rows.value.some((one) => one.next_at) ? 'next' : null));
/** In a hand the hours come before what narrows the list, until it is narrowed. */
const isPhone = isInAHand();
/** Why nearly all last times came to what they did. It is told beside the drawing, or under the rows where nothing was missed. */
const usualWhy = computed(() => (isWhole.value && rows.value.length > 1 ? theUsual(rows.value.filter(({ last }) => last?.why).map(({ last }) => asWritten(saidIn(last.why, locale.value)))) : null));
/** The piece beside the drawing gives the reasons of what was missed and no others. */
const isToldBeside = computed(() => missed.value.some(({ last }) => asWritten(saidIn(last.why, locale.value)) === usualWhy.value));
/** How often in a row all of those missed, where it is the same: told beside the drawing too. */
const toldTimes = computed(() => (isWhole.value && missed.value.length > 1 && new Set(missed.value.map((one) => one.missed_in_a_row)).size === 1 ? missed.value[0].missed_in_a_row : null));
/** What came of the last time, and when that was. What went wrong is no usual thing: it stays with each row. */
const lastOf = ({ last }) => (last && toldAs('turn', last.came_to).tone !== 'danger' ? JSON.stringify([last.came_to, last.slot]) : null);
/** Schedules that come as often as each other often had the same last time: it is said once under them, and a row says only another. */
const groups = computed(() => ['day', 'workday', 'week', 'month', 'quarter'].map((every) => {
    const some = rows.value.filter((one) => one.every === every), key = some.length < 4 ? null : theUsual(some.map(lastOf));

    return { every, some, key, last: key === null ? null : some.find((one) => lastOf(one) === key).last, isAll: some.every((one) => lastOf(one) === key) };
}).filter(({ some }) => some.length > 0));
const lit = ref(null);
/** The drawing of the hours has the clock of the office in its foot. Where it is not drawn, the days ahead and a narrowed or empty list say it themselves. */
const isClockAlone = computed(() => tab.value === 'coming' || (tab.value === 'list' && (!isWhole.value || rows.value.length === 0)));

const fits = ref(null);
const acts = useScheduleActs(() => Promise.all([resource.load(), fits.value?.load()]), () => meta.value?.zone ?? null);
const { opening } = acts.dialog;
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.schedules')" :subtitle="word('subtitle')">
    <template v-if="may('add')" #actions><UiButton variant="primary" :loading="opening === 'add'" @click="acts.add()">{{ word('add') }}</UiButton></template>
    <div class="narrow">
      <SegmentedTabs :model-value="tab" :options="tabs" :aria-label="word('which')" @update:model-value="show" />
      <FilterBar v-if="(!isPhone || filters.state) && tab === 'list' && !list.isFirst.value" class="narrow__bar"><UiField :label="word('state')" for-id="schedules-state"><UiSelect id="schedules-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event || null })" /></UiField></FilterBar>
    </div>

    <ComingPart v-if="tab === 'coming'" />
    <HeardPart v-else-if="tab === 'heard'" />
    <template v-else>
      <NothingYet v-if="list.isFirst.value" leads shape="days" :text="word('none')" :means="word('noneSays')" />
      <WorkforceRegion v-else plain quiet :title="t('workforce.ops.pages.schedules')" :resource="resource" :rows="6" :is-empty="({ data }) => data.length === 0" :empty="filters.state ? word('noneOfThese') : `${word('none')} ${word('noneSays')}`">
        <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="8" :rows="[220, 220]" @retry="again" /></template>
        <template #empty>
          <UiButton v-if="filters.state" size="sm" @click="set({ state: null })">{{ word('showAll') }}</UiButton>
          <UiButton v-else-if="may('add')" size="sm" @click="acts.add()">{{ word('add') }}</UiButton>
        </template>
        <Gripping v-if="isWhole" form="step" stacked :wide="8" :rows="[220, 220]">
          <template #lead="{ grips }"><HoursOfDay :schedules="rows" :next-is-told="beside === 'next'" :meta="meta" :lit="lit" :grips="grips" @quiet="acts.keepQuiet(meta.quiet_hours)" /></template>
          <template v-if="beside" #beside="{ grips }">
            <MissedTimes v-if="beside === 'missed'" :missed="missed" :grips="grips" />
            <NextOnes v-else-if="beside === 'next'" :schedules="rows" :grips="grips" />
            <ToTurnOn v-else :proposed="proposed" :off-days="meta.off_days" :opening="opening" :grips="grips" @act="acts.act" />
          </template>
          <ToTurnOn v-if="missed.length > 0 && proposed.length > 0" low :proposed="proposed" :opening="opening" @act="acts.act" />
        </Gripping>
        <FilterBar v-if="isPhone && !filters.state" class="narrow"><UiField :label="word('state')" for-id="schedules-state"><UiSelect id="schedules-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event || null })" /></UiField></FilterBar>
        <div class="groups" :class="{ 'groups--two': groups.length > 1 }">
          <Tile v-for="{ every, some, key, last, isAll } in groups" :key="every" :wide="12" :title="t(`workforce.ops.form.rhythm.${every}`)">
            <LineRows><ScheduleRow v-for="one in some" :key="one.id" :schedule="one" grouped offers :last-is-usual="key !== null && lastOf(one) === key" :told-why="usualWhy" :told-times="toldTimes" :opening="opening" @act="(what) => acts.act(what, one)" @mouseenter="lit = one.id" @mouseleave="lit = null" /></LineRows>
            <p v-if="last" class="usual">{{ word('last') }}{{ comma(locale) }}{{ isolateFigures(formatDate(last.slot, locale)) }}. {{ t(`workforce.ops.list.${isAll ? 'eachIs' : 'mostAre'}`) }} <StateMark of="turn" :state="last.came_to" /></p>
          </Tile>
        </div>
        <TablePager v-if="meta && meta.total > meta.per_page" :meta="meta" :per-page-options="[25, 50, 100]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
        <p class="note"><template v-if="usualWhy && !isToldBeside">{{ usualWhy }}{{ ' ' }}</template>{{ word('gives') }}</p>
      </WorkforceRegion>
      <Later v-if="may('add') && isWhole"><FitsPart ref="fits" :open="rows.length < 4" :opening="opening" @take="acts.take" /></Later>
    </template>
    <OfficeClock v-if="meta && isClockAlone" :meta="meta" @quiet="acts.keepQuiet(meta.quiet_hours)" />
    <ScheduleForm :acts="acts" />
  </WorkforcePage>
</template>

<style scoped>
.narrow { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
.narrow__bar { flex: 1 1 320px; min-inline-size: 0; }
.groups { display: grid; gap: var(--space-3); align-items: start; }
.usual { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 1360px) {
    .groups--two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    /* What comes most often stands on one side, everything rarer under each other on the other. */
    .groups--two > :first-child { grid-area: 1 / 1 / span 5 / auto; }
    .groups--two > :not(:first-child) { grid-column: 2; }
}
</style>
