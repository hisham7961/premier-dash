<script setup>
/*
 * The days ahead of an office as a calendar: a week in a row from today on, and in each day its hours with the faces of those who have something then. A day that is
 * pressed is told beside it, hour by hour, with what comes and who does it. What is paused is not in it.
 */
import { computed, ref } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableName from '../../OpenableName.vue';
import PageComing from '../../layout/PageComing.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { byDay, todayIn } from '../../../lib/workforce/ops.js';
import { eachItsWay, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { partsOf } from '../../../lib/workforce/alongTheDay.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.coming.${key}`);
/** More faces than these at one hour are a number. */
const MOST = 9;
const days = ref(7);
const coming = useWorkforceResource((ask) => ask('/schedules/coming', { days: days.value }), { also: () => days.value });
const meta = computed(() => coming.data.value?.meta ?? null);
const today = computed(() => (meta.value ? todayIn(meta.value.zone) : null));
const byHour = (times) => [...Map.groupBy(times, ({ there }) => partsOf(there).hour)].sort(([a], [b]) => a.localeCompare(b)).map(([hour, some]) => ({ hour, some }));
const calendar = computed(() => (meta.value ? byDay(coming.data.value.data, days.value, today.value).map((one) => ({ ...one, hours: byHour(one.times) })) : []));
const lengths = computed(() => [7, 14].map((value) => ({ value, label: word(`days.${value}`) })));
const weekday = (day, look = 'long') => new Intl.DateTimeFormat(locale.value, { weekday: look, timeZone: 'UTC' }).format(new Date(`${day}T00:00:00Z`));
const dateOf = (day) => formatBucket(day, 'day', locale.value, { long: true });
/** What a day is called for whoever hears it: which day, and how much comes at which hour. */
const called = ({ day, times, hours }) => inOneLine([`${weekday(day)} ${dateOf(day)}`, ...(times.length === 0 ? [word('none')] : hours.map(({ hour, some }) => `${hour} (${formatNumber(some.length, { locale: locale.value })})`))], locale.value);
const isOver = (one) => Date.parse(one.at) < Date.now();

const pressed = ref(null);
/** The first day with something still to come, until another is pressed. */
const chosen = computed(() => calendar.value.find(({ day }) => day === pressed.value) ?? calendar.value.find(({ times }) => times.some((one) => !isOver(one))) ?? calendar.value.find(({ times }) => times.length > 0) ?? null);
/** A day with little to it is told larger, so that its piece is as full as the week beside it. */
const isFew = computed(() => chosen.value.times.length <= 3);
</script>

<template>
  <WorkforceRegion :title="word('title')" plain quiet :resource="coming" :rows="7" :is-empty="({ data }) => data.length === 0" :empty="word('nothing')">
    <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="8" :rows="[220, 220]" @retry="again" /></template>
    <!-- Where nothing comes within a week, what comes once a month is found by looking further. -->
    <template #empty><SegmentedTabs v-model="days" :options="lengths" :aria-label="word('howLong')" /></template>
    <Gripping v-if="chosen" form="step" :wide="8" :rows="[220, 220]">
      <template #lead="{ grips }">
        <Tile rank="lead" class="ahead" :title="word('title')" :grips="grips">
          <SegmentedTabs v-model="days" class="ahead__far" :options="lengths" :aria-label="word('howLong')" />
          <ol class="ahead__days">
            <li v-for="{ day, times, hours } in calendar" :key="day">
              <button type="button" class="ahead__day" :class="{ 'is-none': times.length === 0, 'is-today': day === today }" :aria-pressed="chosen.day === day" :aria-label="called({ day, times, hours })" @click="pressed = day">
                <span class="ahead__name"><span class="ahead__long">{{ day === today ? t('workforce.ops.day.today') : weekday(day) }}</span><span class="ahead__short" aria-hidden="true">{{ weekday(day, 'short') }}</span></span>
                <strong class="num">{{ formatNumber(Number(day.slice(8)), { locale }) }}</strong>
                <span v-for="{ hour, some } in hours" :key="hour" class="ahead__hour">
                  <b class="num">{{ hour }}</b>
                  <span class="ahead__faces" aria-hidden="true"><template v-for="one in some.slice(0, some.length > MOST ? MOST - 1 : MOST)" :key="one.schedule"><WhoFace v-if="one.who" :who="one.who" :size="32" /><i v-else class="ahead__nobody"><UiIcon name="reports" :size="16" /></i></template><i v-if="some.length > MOST" class="ahead__more num">+{{ formatNumber(some.length - MOST + 1, { locale }) }}</i></span>
                  <span class="ahead__count num">{{ formatNumber(some.length, { locale }) }}</span>
                </span>
              </button>
            </li>
          </ol>
          <p v-if="!meta?.is_all" class="ahead__cut">{{ word('cut') }}</p>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile hue="sky" :title="chosen.day === today ? t('workforce.ops.day.today') : weekday(chosen.day)" :period="isolateFigures(dateOf(chosen.day))" :grips="grips">
          <p v-if="chosen.times.length === 0" class="told__none">{{ word('none') }}</p>
          <ol v-else class="told" :class="{ 'told--few': isFew }">
            <li v-for="{ hour, some } in chosen.hours" :key="hour">
              <time class="num">{{ hour }}</time>
              <ul>
                <li v-for="one in some" :key="one.schedule">
                  <WhoFace v-if="one.who" v-bind="{ who: one.who, size: isFew ? 48 : 28 }" /><i v-else class="told__nobody" aria-hidden="true"><UiIcon name="reports" :size="15" /></i>
                  <p><OpenableName :to="`/workforce/schedules/${one.schedule}`"><bdi>{{ eachItsWay(saidIn(one.names, locale)) }}</bdi></OpenableName> <small><bdi>{{ one.who ? inLocale(one.who, 'name', locale) : word('summary') }}</bdi></small></p>
                </li>
              </ul>
            </li>
          </ol>
        </Tile>
      </template>
    </Gripping>
  </WorkforceRegion>
</template>

<style scoped>
.ahead { container: ahead / inline-size; }
.ahead__far { align-self: start; }
.ahead ol, .told, .told ul { margin: 0; padding: 0; list-style: none; }
/* Time runs from left to right in both languages; what is written on it reads as it always does. */
.ahead__days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: var(--space-2); flex: 1 1 auto; margin-block-start: var(--space-4) !important; direction: ltr; }
[dir='rtl'] .ahead__day { direction: rtl; }
.ahead__days > li { display: grid; }
.ahead__day { display: flex; flex-direction: column; align-items: stretch; gap: var(--space-1); min-block-size: 200px; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: var(--up); color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.ahead__day.is-none { background: none; color: var(--text-3); }
.ahead__day[aria-pressed='true'] { background: var(--sky-hue); color: var(--sky-on); }
.ahead__name { font-size: var(--type-1); line-height: var(--leading-body); }
.ahead__short { display: none; }
.ahead__day strong { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.ahead__hour { display: grid; gap: var(--space-1); margin-block-start: var(--space-3); }
.ahead__hour b { font-size: var(--type-1); font-weight: var(--weight-name); }
.ahead__faces { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.ahead__nobody, .ahead__more { display: grid; place-items: center; inline-size: 32px; block-size: 32px; border: 1px solid currentColor; border-radius: var(--corner-pill); font-size: var(--type-0); font-style: normal; }
.ahead__more { border: 0; font-weight: var(--weight-name); }
.ahead__count { display: none; }
.ahead__cut, .told__none { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.told__none { margin: 0; font-size: var(--type-3); color: inherit; }
.told { display: grid; gap: var(--space-4); align-content: start; }
.told time { display: block; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.told ul { display: grid; gap: var(--space-2); margin-block-start: var(--space-2); }
.told ul li { display: flex; align-items: center; gap: var(--space-3); min-block-size: 32px; }
.told p { margin: 0; min-inline-size: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.told small { font-size: var(--type-1); font-weight: var(--weight-text); }
.told__nobody { flex: none; display: grid; place-items: center; inline-size: 28px; block-size: 28px; border: 1px solid currentColor; border-radius: var(--corner-pill); }
.told--few { gap: var(--space-6); }
.told--few time { font-size: var(--type-6); }
.told--few p { font-size: var(--type-3); }
.told--few small { display: block; }
.told--few .told__nobody { inline-size: 48px; block-size: 48px; }
@container ahead (max-width: 619px) {
    .ahead__days { gap: var(--space-1); }
    .ahead__day { align-items: center; min-block-size: 168px; padding: var(--space-2) 0; border-radius: var(--corner-small); text-align: center; }
    .ahead__long, .ahead__faces { display: none; }
    .ahead__short { display: inline; font-size: var(--type-0); }
    .ahead__day strong { font-size: var(--type-4); }
    .ahead__hour { justify-items: center; gap: 0; margin-block-start: var(--space-2); }
    .ahead__hour b { font-size: var(--type-0); font-weight: var(--weight-text); }
    .ahead__count { display: block; font-size: var(--type-2); font-weight: var(--weight-name); }
}
</style>
