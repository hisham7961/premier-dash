<script setup>
/* The countries our products are made in, a line each with a dot for every site, so that a maker all of whose sites stand in one place is seen. */
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ code, name, many }`, the most first. */
    places: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
/** More sites than this in one country are their figure alone. */
const DOTS = 12;
</script>

<template>
  <Tile hue="sky" :title="t('legal.products.parties.where')" :grips="grips" :wide="12">
    <ul class="places">
      <li v-for="place in places" :key="place.code">
        <b>{{ place.name }}</b>
        <span v-if="place.many <= DOTS" class="places__dots" aria-hidden="true"><i v-for="n in place.many" :key="n" /></span>
        <span class="places__many num">{{ formatNumber(place.many, { locale }) }}</span>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.places { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.places li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-2); }
.places b { font-weight: var(--weight-name); }
.places__dots { display: flex; flex-wrap: wrap; gap: var(--space-1); margin-inline-start: auto; }
.places__dots i { inline-size: var(--space-4); block-size: var(--space-4); border-radius: var(--corner-pill); background: currentcolor; }
.places__many { min-inline-size: 2ch; margin-inline-start: auto; font-size: var(--type-4); font-weight: var(--weight-figure); text-align: end; }
.places__dots + .places__many { margin-inline-start: 0; }
</style>
