<script setup>
/* The countries our products are made in, a line each with a stretch for every site on one measure, so that a maker all of whose sites stand in one place is seen. */
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ code, name, many }`, the most first. */
    places: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
/** More sites than this in one country and all of them are their figures alone. */
const MOST = 12;
</script>

<template>
  <Tile hue="sky" :title="t('legal.products.parties.where')" :grips="grips" :wide="12">
    <ul class="places" :style="{ '--most': places[0]?.many ?? 1 }">
      <li v-for="place in places" :key="place.code">
        <b>{{ place.name }}</b>
        <span v-if="places[0].many <= MOST" class="places__sites" aria-hidden="true"><i v-for="n in place.many" :key="n" /></span>
        <span class="places__many num">{{ formatNumber(place.many, { locale }) }}</span>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.places { display: grid; grid-template-columns: fit-content(45%) minmax(0, 1fr) auto; gap: var(--space-3) var(--space-4); margin: 0; padding: 0; list-style: none; }
.places li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; font-size: var(--type-2); }
.places b { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.places__sites { display: grid; grid-template-columns: repeat(var(--most), minmax(0, 1fr)); gap: var(--space-1); }
.places__sites i { block-size: var(--space-5); border-radius: var(--corner-small); background: currentcolor; }
.places__many { grid-column: 3; min-inline-size: 2ch; font-size: var(--type-4); font-weight: var(--weight-figure); text-align: end; }
</style>
