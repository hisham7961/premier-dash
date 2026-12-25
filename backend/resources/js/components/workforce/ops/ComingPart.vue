<script setup>
/* The days ahead of an office, each with the times that come on it by its own clock. What is paused is not in it. */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { byDay, todayIn } from '../../../lib/workforce/ops.js';
import { formatBucket, formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.coming.${key}`);
const days = ref(7);
const coming = useWorkforceResource((ask) => ask('/schedules/coming', { days: days.value }), { also: () => days.value });
const meta = computed(() => coming.data.value?.meta ?? null);
const calendar = computed(() => (meta.value ? byDay(coming.data.value.data, days.value, todayIn(meta.value.zone)) : []));
const lengths = computed(() => [7, 14].map((value) => ({ value, label: word(`days.${value}`) })));
const weekday = (day) => new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${day}T00:00:00Z`));
const hour = (at) => formatDateTime(at, locale.value, meta.value.zone).split(/[,،]\s*/).at(-1);
</script>

<template>
  <WorkforceRegion :title="word('title')" quiet :resource="coming" :rows="7" :is-empty="({ data }) => data.length === 0" :empty="word('nothing')">
    <SegmentedTabs v-model="days" class="far" :options="lengths" :aria-label="word('howLong')" />
    <ol class="days">
      <li v-for="{ day, times } in calendar" :key="day" class="days__one" :class="{ 'days__one--none': times.length === 0 }">
        <h3 class="days__name">{{ weekday(day) }} <small>{{ isolateFigures(formatBucket(day, 'day', locale, { long: true })) }}</small></h3>
        <p v-if="times.length === 0" class="days__none">{{ word('none') }}</p>
        <ul v-else>
          <li v-for="one in times" :key="`${one.schedule} ${one.at}`">
            <span class="days__hour num">{{ hour(one.at) }}</span>
            <span class="days__what"><OpenableName :to="`/workforce/schedules/${one.schedule}`"><bdi>{{ saidIn(one.names, locale) }}</bdi></OpenableName> <small><bdi>{{ one.who ? inLocale(one.who, 'name', locale) : word('summary') }}</bdi></small></span>
          </li>
        </ul>
      </li>
    </ol>
    <p v-if="!meta?.is_all" class="days__none">{{ word('cut') }}</p>
  </WorkforceRegion>
</template>

<style scoped>
.far { margin-block-end: 12px; }
.days, .days ul { margin: 0; padding: 0; list-style: none; }
.days { padding: 4px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.days__one { display: grid; gap: 4px 24px; padding: 12px 0; border-block-end: 1px solid var(--border); }
.days__one:last-child { border-block-end: 0; }
.days__name { margin: 0; font-size: 14.5px; line-height: 1.8; font-weight: 600; color: var(--text); }
.days__name small { font-size: 13px; font-weight: 400; color: var(--text-muted); }
.days__one--none .days__name { font-weight: 400; color: var(--text-muted); }
.days__one ul li { display: flex; align-items: baseline; gap: 14px; min-height: 32px; font-size: 14px; line-height: 1.8; }
.days__hour { flex: none; color: var(--text-muted); }
.days__what { overflow-wrap: anywhere; }
.days__what small { font-size: 13px; color: var(--text-muted); }
.days__none { margin: 0; font-size: 13.5px; line-height: 1.9; color: var(--text-muted); }
@media (min-width: 760px) { .days__one { grid-template-columns: 220px minmax(0, 1fr); } }
</style>
