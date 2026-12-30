<script setup>
/* Whose work did not hold in everything that was measured of it, so many of so many, on the hue of what is to be watched. Said to be none where all of it held. */
import { computed } from 'vue';
import Dots from '../../charts/Dots.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { theMeasure } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ who, measures }]` of `GET performance`, of whom something was counted. */
    staff: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const short = computed(() => props.staff.map(({ who, measures }) => ({ who, one: theMeasure(measures) })).filter(({ one }) => one.numerator < one.denominator));
</script>

<template>
  <Tile class="fell" :title="t('workforce.people.employees.fellShort')" :hue="short.length > 0 ? 'amber' : 'teal'" :grips="grips">
    <ul v-if="short.length > 0" class="short">
      <li v-for="{ who, one } in short" :key="who.id">
        <WhoFace :who="who" :size="60" />
        <div><h3><OpenableName :to="who.to"><bdi>{{ inLocale(who, 'name', locale) }}</bdi></OpenableName></h3><p>{{ inLocale(one, 'name', locale) }}</p></div>
        <Dots bare :label="inLocale(one, 'name', locale)" :done="one.numerator" :all="one.denominator" :most="8" />
      </li>
    </ul>
    <p v-else class="held">{{ t('workforce.people.employees.allHeld') }}</p>
  </Tile>
</template>

<style scoped>
.fell :deep(.tile__body) { display: grid; }
.short { display: grid; grid-auto-rows: minmax(104px, 1fr); margin: 0; padding: 0; list-style: none; }
.short li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); }
.short li + li { border-block-start: 1px solid var(--line); }
.short h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.short p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.held { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
