<script setup>
/*
 * What one day of an office came to: how much was finished leads, with the sentence of the day under it, then each part
 * of the day with its work, and what the day after brings.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DayPart from '../../../components/workforce/ops/DayPart.vue';
import DueDay from '../../../components/workforce/shared/DueDay.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import NextTimes from '../../../components/workforce/ops/NextTimes.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { dayFrom, listOf, todayIn } from '../../../lib/workforce/ops.js';
import { formatBucket } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

/** So far back a day can be told. */
const BACK = 31;

const { t, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.day.${key}`, words);
const [route, router] = [useRoute(), useRouter()];
const here = route.path;
const asked = computed((before) => (route.path === here ? (/^\d{4}-\d{2}-\d{2}$/.test(route.query.on ?? '') ? route.query.on : null) : before));
const read = useWorkforceResource((ask) => ask('/day', asked.value ? { on: asked.value } : {}), { also: () => asked.value });
const day = computed(() => read.data.value?.data ?? null);
const today = computed(() => todayIn(day.value.zone));
const isToday = computed(() => day.value.day === today.value);
/** A day typed by hand is held between the first that can be told and today. */
function go(day) {
    const on = day === null || day >= today.value ? undefined : day < dayFrom(today.value, -BACK) ? dayFrom(today.value, -BACK) : day;
    router.replace({ query: { ...route.query, on } });
}
const many = (n) => ({ metric: { value: n, state: 'ok' }, kind: 'count' });
const facts = computed(() => [['failed', day.value.counts.failed], ['open', day.value.counts.open], ['due', day.value.tomorrow?.due.length > 0 ? day.value.counts.due_tomorrow : 0]].filter(([key, n]) => key === 'open' || n > 0).map(([key, n]) => ({ key, label: word(key), ...many(n) })));
const name = computed(() => `${new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${day.value.day}T00:00:00Z`))}${locale.value === 'ar' ? '' : ','} ${formatBucket(day.value.day, 'day', locale.value, { long: true })}`);
/** Only of today a number of the tower is the number of the day. */
const all = (count) => (isToday.value ? listOf(count) : null);
/** Of a day that is over it is not known what was set for the next one. */
const noTomorrow = computed(() => day.value.tomorrow === null || day.value.tomorrow.schedules.length === 0 && day.value.tomorrow.due.length === 0);
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.day')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="8">
      <div v-if="day" class="parts">
        <div class="which">
          <UiButton size="sm" :disabled="day.day <= dayFrom(today, -BACK)" @click="go(dayFrom(day.day, -1))">{{ word('before') }}</UiButton>
          <UiField :label="word('which')" for-id="day-on"><UiInput id="day-on" type="date" :model-value="day.day" :min="dayFrom(today, -BACK)" :max="today" @update:model-value="(on) => on && go(on)" /></UiField>
          <UiButton size="sm" :disabled="isToday" @click="go(dayFrom(day.day, 1))">{{ word('after') }}</UiButton>
          <UiButton v-if="!isToday" size="sm" variant="ghost" @click="go(null)">{{ word('today') }}</UiButton>
        </div>
        <LeadArea :label="name" :period="word(day.is_over ? 'over' : 'soFar')" :metric="many(day.counts.finished).metric" kind="count" :finding="saidIn(day.sentence, locale)" :facts="facts">
          <template #change><SinceWhen :as-of="day.as_of" /></template>
        </LeadArea>
        <div class="parts parts--two">
          <div class="parts">
        <DayPart :title="word('finished')" :rows="day.finished" :count="day.counts.finished" :empty="word('noFinished')" :all="all('work.done_today')">
          <template #default="{ row }"><OpenableLink v-if="row.result" :to="`/workforce/results/${row.result}`">{{ word('result') }}</OpenableLink><span v-else class="note">{{ word('noResult') }}</span></template>
        </DayPart>
        <DayPart v-if="day.counts.failed > 0" :title="word('failed')" :rows="day.failed" :count="day.counts.failed" :empty="word('noFailed')" :all="all('work.failed_today')">
          <template #default="{ row }"><StateMark of="order" state="failed" :why="saidIn(row.why, locale)" /><span v-if="row.since" class="note"><bdi>{{ saidIn(row.since, locale) }}</bdi> <StateMark of="order" :state="row.since.stage" /></span></template>
        </DayPart>
        <DayPart :title="word('open')" :subtitle="day.is_over ? word('openNote') : null" :rows="day.open" :count="day.counts.open" :empty="word('noOpen')" :all="listOf('work.open')">
          <template #default="{ row }"><span class="note"><DueDay :on="row.due_on" :late="row.is_overdue" /></span> <StateMark of="order" :state="row.stage" /></template>
        </DayPart>
          </div>
          <div class="parts">
          <WorkforceRegion v-if="noTomorrow || day.tomorrow.schedules.length > 0" :title="word(isToday ? 'tomorrow' : 'next')" :subtitle="noTomorrow ? null : word('comes')" :is-empty="() => noTomorrow" :empty="saidIn(day.why_no_tomorrow, locale) ?? word('noTomorrow')">
            <NextTimes bare :next="day.tomorrow.schedules" :zone="day.zone" />
          </WorkforceRegion>
          <DayPart v-if="day.tomorrow?.due.length > 0" :title="word('due')" :rows="day.tomorrow.due" :count="day.counts.due_tomorrow" :empty="word('noTomorrow')" />
          </div>
        </div>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.which { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-2); }
.note { font-size: var(--type-1); color: var(--text-3); }
@media (max-width: 520px) {
    .which { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .which > :nth-child(2) { grid-column: 1 / -1; order: -1; }
}
@media (min-width: 1100px) { .parts--two { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
