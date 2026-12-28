<script setup>
/* The next times of an office: which schedule, when by the clock of the office, and who does it. */
import OpenableLink from '../../legal/OpenableLink.vue';
import LineRows from '../shared/LineRows.vue';
import OneLine from '../shared/OneLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ schedule, names, who, at }]` */
    next: { type: Array, required: true },
    zone: { type: String, required: true },
    /** Under a heading of the page itself: the list alone. */
    bare: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.tower.${key}`);
</script>

<template>
  <component :is="bare ? 'div' : WorkforceRegion" v-bind="bare ? {} : { title: word('next'), isEmpty: () => next.length === 0, empty: word('noNext') }">
    <template v-if="!bare" #actions><OpenableLink class="next__all" to="/workforce/schedules?show=coming">{{ word('allTimes') }}</OpenableLink></template>
    <LineRows :label="word('next')">
      <OneLine v-for="one in next" :key="`${one.schedule} ${one.at}`" :who="one.who" :name="saidIn(one.names, locale)" :to="`/workforce/schedules/${one.schedule}`">
        <template #under><bdi>{{ one.who ? inLocale(one.who, 'name', locale) : t('workforce.ops.coming.summary') }}</bdi></template>
        <template #end><span>{{ isolateFigures(formatDateTime(one.at, locale, zone)) }}</span></template>
      </OneLine>
    </LineRows>
  </component>
</template>

<style scoped>
.next__all { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
</style>
