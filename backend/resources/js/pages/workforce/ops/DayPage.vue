<script setup>
/*
 * What one day of an office came to: how much was finished leads, with the sentence of the day and the open work by the day it is due.
 * What the day after brings grips into it on the hue of what comes. Then what failed, and what is open by where it stands.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DayAhead from '../../../components/workforce/ops/DayAhead.vue';
import DayRows from '../../../components/workforce/ops/DayRows.vue';
import DueDays from '../../../components/workforce/ops/DueDays.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FinishedPart from '../../../components/workforce/ops/FinishedPart.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import MoreOf from '../../../components/workforce/ops/MoreOf.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenByState from '../../../components/workforce/ops/OpenByState.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiInput from '../../../components/UiInput.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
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
const name = computed(() => `${new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${day.value.day}T00:00:00Z`))}${locale.value === 'ar' ? '' : ','} ${formatBucket(day.value.day, 'day', locale.value, { long: true })}`);
/** Only of today a number of the tower is the number of the day. */
const all = (count) => (isToday.value ? listOf(count) : null);
/** Of a day that is over it is not known what was set for the next one. */
/** A day on which nothing ended, failed, stands open or is planned. */
const isBare = computed(() => !hasTomorrow.value && day.value.counts.finished + day.value.counts.failed + day.value.counts.open === 0);
const hasTomorrow = computed(() => day.value.tomorrow !== null && day.value.tomorrow.schedules.length + day.value.tomorrow.due.length > 0);
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.day')" :subtitle="word('subtitle')">
    <template v-if="day" #actions>
      <div class="which">
        <UiButton size="sm" :disabled="day.day <= dayFrom(today, -BACK)" @click="go(dayFrom(day.day, -1))">{{ word('before') }}</UiButton>
        <UiInput id="day-on" type="date" class="which__day" :aria-label="word('which')" :model-value="day.day" :min="dayFrom(today, -BACK)" :max="today" @update:model-value="(on) => on && go(on)" />
        <UiButton size="sm" :disabled="isToday" @click="go(dayFrom(day.day, 1))">{{ word('after') }}</UiButton>
        <UiButton v-if="!isToday" size="sm" variant="ghost" @click="go(null)">{{ word('today') }}</UiButton>
      </div>
    </template>
    <ResourceState :resource="read" :rows="8">
      <template v-if="day && isBare">
        <NothingYet shape="days" :text="saidIn(day.sentence, locale)"><OpenableLink to="/workforce/work">{{ t('workforce.work.result.toWork') }}</OpenableLink></NothingYet>
        <p v-if="day.why_no_tomorrow" class="note day__none"><strong>{{ word(isToday ? 'tomorrow' : 'next') }}</strong> {{ saidIn(day.why_no_tomorrow, locale) }}</p>
      </template>
      <div v-else-if="day" class="day">
        <LeadArea form="step" :rows="[250, 200]" :label="name" :period="word(day.is_over ? 'over' : 'soFar')" :metric="many(day.counts.finished).metric" kind="count" :finding="isolateFigures(saidIn(day.sentence, locale))">
          <DueDays :open="day.open" :today="today" />
          <template #foot><SinceWhen :as-of="day.as_of" /></template>
          <template v-if="hasTomorrow || day.finished.length > 0" #beside="{ grips }">
            <DayAhead v-if="hasTomorrow" :title="word(isToday ? 'tomorrow' : 'next')" :ahead="day.tomorrow" :due="day.counts.due_tomorrow ?? 0" :grips="grips" />
            <FinishedPart v-else :rows="day.finished" :count="day.counts.finished" :all="all('work.done_today')" :grips="grips" />
          </template>
          <template v-if="hasTomorrow && day.finished.length > 0" #others><FinishedPart :rows="day.finished" :count="day.counts.finished" :all="all('work.done_today')" /></template>
        </LeadArea>

        <Tile v-if="day.counts.failed > 0" :title="word('failed')" icon="alert" tint="coral">
          <template #acts><strong class="many"><FigureText :value="day.counts.failed" kind="count" /></strong></template>
          <DayRows :rows="day.failed" :count="day.counts.failed" :all="all('work.failed_today')">
            <template #default="{ row }"><StateMark of="order" state="failed" :why="saidIn(row.why, locale)" /><span v-if="row.since" class="note"><bdi>{{ saidIn(row.since, locale) }}</bdi> <StateMark of="order" :state="row.since.stage" /></span></template>
          </DayRows>
        </Tile>
        <Tile :title="word('open')" :period="day.is_over ? word('openNote') : null">
          <template v-if="day.counts.open > 0" #acts><strong class="many"><FigureText :value="day.counts.open" kind="count" /></strong></template>
          <p v-if="day.open.length === 0" class="note">{{ word('noOpen') }}</p>
          <template v-else><OpenByState :rows="day.open" /><MoreOf :rows="day.open" :count="day.counts.open" :all="listOf('work.open')" /></template>
        </Tile>
        <p v-if="!hasTomorrow" class="note day__none"><strong>{{ word(isToday ? 'tomorrow' : 'next') }}</strong> {{ saidIn(day.why_no_tomorrow, locale) ?? word('noTomorrow') }}</p>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.day { display: flex; flex-direction: column; gap: var(--space-2); }
.day > * { min-width: 0; }
.which { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
@media (min-width: 1240px) { .which { flex-wrap: nowrap; } .which > button { flex: none; white-space: nowrap; } }
.which__day { flex: 1 1 10rem; max-inline-size: 11rem; white-space: nowrap; }
@media (max-width: 640px) { .which { flex-wrap: nowrap; inline-size: 100%; } .which__day { min-inline-size: 0; } .which:has(> :nth-child(4)) { flex-wrap: wrap; } }
.many { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.day__none { padding-inline: var(--space-3); }
</style>
