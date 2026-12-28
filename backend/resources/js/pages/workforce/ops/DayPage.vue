<script setup>
/* What one day of an office came to: a sentence first, then what was finished, what failed, what is open, and what the day after brings. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DayPart from '../../../components/workforce/ops/DayPart.vue';
import DueDay from '../../../components/workforce/shared/DueDay.vue';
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
        <section class="lead" :aria-label="name">
          <h2>{{ isolateFigures(name) }} <small>{{ word(day.is_over ? 'over' : 'soFar') }}</small></h2>
          <p class="lead__says">{{ isolateFigures(saidIn(day.sentence, locale)) }}</p>
          <SinceWhen :as-of="day.as_of" />
        </section>

        <DayPart :title="word('finished')" :rows="day.finished" :count="day.counts.finished" :empty="word('noFinished')" :all="all('work.done_today')">
          <template #default="{ row }"><OpenableLink v-if="row.result" :to="`/workforce/results/${row.result}`">{{ word('result') }}</OpenableLink><span v-else class="note">{{ word('noResult') }}</span></template>
        </DayPart>
        <DayPart v-if="day.counts.failed > 0" :title="word('failed')" :rows="day.failed" :count="day.counts.failed" :empty="word('noFailed')" :all="all('work.failed_today')">
          <template #default="{ row }"><StateMark of="order" state="failed" :why="saidIn(row.why, locale)" /><span v-if="row.since" class="note"><bdi>{{ saidIn(row.since, locale) }}</bdi> <StateMark of="order" :state="row.since.stage" /></span></template>
        </DayPart>
        <DayPart :title="word('open')" :subtitle="day.is_over ? word('openNote') : null" :rows="day.open" :count="day.counts.open" :empty="word('noOpen')" :all="listOf('work.open')">
          <template #default="{ row }"><span class="note"><DueDay :on="row.due_on" :late="row.is_overdue" /></span> <StateMark of="order" :state="row.stage" /></template>
        </DayPart>
        <WorkforceRegion :title="word(isToday ? 'tomorrow' : 'next')" :is-empty="() => noTomorrow" :empty="saidIn(day.why_no_tomorrow, locale) ?? word('noTomorrow')">
          <div class="tomorrow">
            <div v-if="day.tomorrow.schedules.length > 0"><h3>{{ word('comes') }}</h3><NextTimes bare :next="day.tomorrow.schedules" :zone="day.zone" /></div>
            <DayPart v-if="day.tomorrow.due.length > 0" :title="word('due')" :rows="day.tomorrow.due" :count="day.counts.due_tomorrow" :empty="word('noTomorrow')" />
          </div>
        </WorkforceRegion>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.parts, .tomorrow { display: grid; gap: var(--space-5); }
.parts > *, .tomorrow > * { min-width: 0; }
.which { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-2); }
@media (max-width: 520px) {
    .which { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .which > :nth-child(2) { grid-column: 1 / -1; order: -1; }
}
.lead h2, .lead p { margin: 0; }
.lead h2 { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.lead small { font-weight: 400; font-size: var(--type-1); color: var(--text-muted); }
.lead__says { max-width: 64ch; margin-block: var(--space-1) var(--space-2) !important; font-size: var(--type-4); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.tomorrow h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.note { font-size: var(--type-1); color: var(--text-muted); }
</style>
