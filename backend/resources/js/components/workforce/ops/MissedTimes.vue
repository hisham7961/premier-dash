<script setup>
/* The schedules whose last time was missed: how many, why, said once for all that share it, and who they are. Its corner leads to the health of the running. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { asWritten, eachItsWay, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET schedules` that are on and whose last time was missed. */
    missed: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
/** Above this many the names give way to the rows under it, which mark them. */
const MOST = 3;
const reasons = computed(() => [...Map.groupBy(props.missed, ({ last }) => asWritten(saidIn(last.why, locale.value)))].map(([why, some]) => {
    const times = new Set(some.map((one) => one.missed_in_a_row));

    return { why, some, times: times.size === 1 && [...times][0] > 1 ? tn('workforce.ops.schedules.missedInARow', [...times][0]) : null };
}));
</script>

<template>
  <Tile hue="coral" :title="t('workforce.ops.schedules.missedTitle')" :grips="grips" to="/workforce/health">
    <div class="missed">
      <p class="missed__count num">{{ formatNumber(missed.length, { locale }) }}</p>
      <div v-for="{ why, some, times } in reasons" :key="why" class="missed__why">
        <p v-if="why">{{ isolateFigures(why) }}</p>
        <p v-if="times"><b>{{ isolateFigures(times) }}</b></p>
        <ul v-if="some.length <= MOST"><li v-for="one in some" :key="one.id"><OpenableName :to="`/workforce/schedules/${one.id}`"><bdi>{{ eachItsWay(saidIn(one.names, locale)) }}</bdi></OpenableName></li></ul>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.missed { display: grid; gap: var(--space-3); align-content: start; }
.missed p, .missed ul { margin: 0; padding: 0; list-style: none; }
.missed__count { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.missed__why { display: grid; gap: var(--space-1); max-inline-size: 40ch; font-size: var(--type-2); line-height: var(--leading-body); }
</style>
