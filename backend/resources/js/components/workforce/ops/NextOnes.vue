<script setup>
/* What begins next where nothing was missed and nothing waits for a hand: the hour as the figure, its day, and the first few that come, each with who does it and its own hour where that is another. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { eachItsWay, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nextOf, partsOf } from '../../../lib/workforce/alongTheDay.js';
import { todayIn } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET schedules`, of which one has a next time. */
    schedules: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
/** More of them than these are a number: all stand under it in rows. */
const MOST = 5;
const first = computed(() => { const { due, next } = nextOf(props.schedules); return due[0] ?? next; });
const isDue = computed(() => nextOf(props.schedules).due.length > 0);
const some = computed(() => props.schedules.filter((one) => one.next_there && one.next_there >= first.value.next_there).sort((one, two) => one.next_there.localeCompare(two.next_there)));
const shown = computed(() => some.value.slice(0, some.value.length > MOST ? MOST - 1 : MOST));
/** The hour of one that comes later than the first; its day too where that is another. */
const whenOf = (one) => { const there = partsOf(one.next_there); return there.day === at.value.day ? there.hour : `${formatBucket(there.day, 'day', locale.value)}, ${there.hour}`; };
const at = computed(() => partsOf(first.value.next_there));
const day = computed(() => (at.value.day === todayIn(first.value.zone) ? t('workforce.ops.day.today') : formatBucket(at.value.day, 'day', locale.value, { long: true })));
</script>

<template>
  <Tile :hue="isDue ? 'amber' : 'sky'" :title="isDue ? t('workforce.ops.health.due') : t('workforce.ops.schedules.next')" :period="isolateFigures(day)" :grips="grips" to="/workforce/schedules?show=coming">
    <p class="ones__hour num">{{ at.hour }}</p>
    <ul class="ones">
      <li v-for="one in shown" :key="one.id">
        <WhoFace v-if="one.who ?? one.for" :who="one.who ?? one.for" :size="32" />
        <p><OpenableName :to="`/workforce/schedules/${one.id}`"><bdi>{{ eachItsWay(saidIn(one.names, locale)) }}</bdi></OpenableName> <small><bdi>{{ inLocale(one.who ?? one.for, 'name', locale) }}</bdi></small></p>
        <time v-if="one.next_there !== first.next_there" class="ones__other" :datetime="one.next_at">{{ isolateFigures(whenOf(one)) }}</time>
      </li>
      <li v-if="some.length > shown.length"><bdi class="num">+{{ formatNumber(some.length - shown.length, { locale }) }}</bdi></li>
    </ul>
  </Tile>
</template>

<style scoped>
.ones__hour { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.ones { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.ones li { display: flex; align-items: center; gap: var(--space-3); min-block-size: 32px; font-weight: var(--weight-name); }
.ones p { margin: 0; min-inline-size: 0; font-size: var(--type-2); line-height: var(--leading-head); overflow-wrap: anywhere; }
.ones__other { margin-inline-start: auto; white-space: nowrap; font-variant-numeric: tabular-nums; }
.ones small { font-size: var(--type-1); font-weight: var(--weight-text); }
</style>
