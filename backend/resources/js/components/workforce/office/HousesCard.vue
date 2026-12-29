<script setup>
/* The houses beside the table: every office the reader may open with how many work there, those the table has no room for among them. Each is counted for itself: somebody can work in two. */
import ResourceState from '../../ResourceState.vue';
import RoomPlate from './RoomPlate.vue';
import SideCard from './SideCard.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** What `useHouses` gave. */
    resource: { type: Object, required: true },
    houses: { type: Array, required: true },
    here: { type: String, default: null },
});
defineEmits(['open']);
const { t, locale } = useI18n();
</script>

<template>
  <SideCard :title="t('workforce.office.houses.title')">
    <ResourceState :resource="resource" :rows="4">
      <ul class="houses"><li v-for="(house, index) in houses" :key="house.id"><span class="houses__nr num" aria-hidden="true">{{ index + 1 }}</span><RoomPlate class="houses__one" size="floor" :name="inLocale(house, 'name', locale)" :count="house" :chosen="house.id === here" @click="$emit('open', house)" /></li></ul>
    </ResourceState>
  </SideCard>
</template>

<style scoped>
.houses { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.houses li { display: flex; align-items: center; gap: var(--space-2); min-width: 0; }
/* On a phone the plates in the picture are numbers, and here is whose they are. */
.houses__nr { flex: none; display: none; place-items: center; width: 26px; height: 26px; font-size: var(--type-1); font-weight: var(--weight-lead); color: var(--hq-on-chosen); background: var(--hq-chosen); border-radius: var(--corner-pill); }
@media (max-width: 699px) { .houses__nr { display: grid; } }
.houses__one { flex: 1; min-width: 0; width: 100%; max-width: none; min-height: 44px; align-items: center; text-align: start; white-space: normal; border-radius: var(--corner-inner); box-shadow: none; }
.houses__one :deep(.plate__name) { overflow: visible; line-height: var(--leading-head); }
</style>
