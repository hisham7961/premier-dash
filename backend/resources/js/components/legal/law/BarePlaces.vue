<script setup>
/* Places nobody has written any law for: names, one beside the other, each opening its page. */
import OpenableName from '../../OpenableName.vue';
import PlaceWord from './PlaceWord.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ places: { type: Array, required: true } });
const { locale } = useI18n();
</script>

<template>
  <ul class="names">
    <li v-for="place in places" :key="place.id">
      <OpenableName :to="{ name: 'legal.jurisdiction', params: { place: place.id } }" class="names__one"><bdi>{{ inLocale(place, 'name', locale) }}</bdi><small v-if="place.level_name">{{ said(place.level_name, locale) }}</small></OpenableName>
      <PlaceWord v-if="place.is_switched_off" :place="place" is-usual />
    </li>
  </ul>
</template>

<style scoped>
.names { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.names li { display: flex; align-items: center; gap: var(--space-1); }
.names__one { display: inline-flex; align-items: baseline; gap: var(--space-2); padding: var(--space-2) var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration: none; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px var(--line); transition: background var(--time-quick) var(--spring); }
.names__one small { font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-2); }
@media (hover: hover) { a.names__one:hover { background: var(--up); } }
@media (max-width: 640px) { .names__one { min-block-size: 44px; align-items: center; } }
</style>
