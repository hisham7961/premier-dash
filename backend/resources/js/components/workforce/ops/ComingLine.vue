<script setup>
/* The next times of an office along their days, from the nearest on: when by the clock of the office, what, and who does it. Times of one day stand under one day. */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ schedule, names, who, at, there }]` */
    next: { type: Array, required: true },
    /** The day it is by the clock of the office, `YYYY-MM-DD`. */
    today: { type: String, required: true },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.tower.${key}`);
const days = computed(() => [...new Set(props.next.map(({ there }) => there.slice(0, 10)))].map((day) => ({ day, isToday: day === props.today, times: props.next.filter(({ there }) => there.startsWith(day)) })));
</script>

<template>
  <Tile :title="word('next')" :wide="12" to="/workforce/schedules?show=coming">
    <NothingYet v-if="next.length === 0" :text="word('noNext')" />
    <ol v-else class="coming" :style="{ '--days': days.length }">
      <li v-for="{ day, isToday, times } in days" :key="day" class="coming__day" :class="{ 'is-today': isToday }" :style="{ '--of': times.length }">
        <h3><bdi>{{ isToday ? t('workforce.ops.day.today') : formatDate(day, locale) }}</bdi></h3>
        <ul>
          <li v-for="one in times" :key="`${one.schedule} ${one.at}`" class="coming__one">
            <time class="num" :datetime="one.at">{{ one.there.slice(11, 16) }}</time>
            <p class="coming__name"><OpenableName :to="`/workforce/schedules/${one.schedule}`"><bdi>{{ saidIn(one.names, locale) }}</bdi></OpenableName></p>
            <p class="coming__who"><WhoFace v-if="one.who" :who="one.who" :size="28" /><bdi>{{ one.who ? inLocale(one.who, 'name', locale) : t('workforce.ops.coming.summary') }}</bdi></p>
          </li>
        </ul>
      </li>
    </ol>
  </Tile>
</template>

<style scoped>
.coming, .coming ul { margin: 0; padding: 0; list-style: none; }
.coming { display: grid; gap: var(--space-5); }
.coming__day { min-width: 0; }
.coming h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-text); color: var(--text-2); }
.coming h3::before { content: ''; flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); border: 2px solid var(--sky-hue); }
.coming h3::after { content: ''; flex: 1 1 auto; block-size: 2px; background: var(--line); }
.is-today h3 { color: var(--text); font-weight: var(--weight-name); }
.is-today h3::before { background: var(--sky-hue); }
.coming ul { display: grid; gap: var(--space-4); }
.coming__one { min-width: 0; }
.coming__one time { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.coming__name { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.coming__who { display: flex; align-items: center; gap: var(--space-3); min-block-size: 36px; margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-2); }
/* Time runs from left to right in both languages; what is written on it reads as it always does. */
@media (min-width: 900px) {
    .coming { display: flex; gap: var(--space-2); direction: ltr; }
    .coming__day { flex: var(--of) 1 0; }
    .coming ul { grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); }
    :dir(rtl) .coming__one { direction: rtl; }
}
</style>
