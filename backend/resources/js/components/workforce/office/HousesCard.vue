<script setup>
/* The houses beside the table: every office the reader may open with how many work there, those the table has no room for among them. */
import { computed } from 'vue';
import ResourceState from '../../ResourceState.vue';
import RoomPlate from './RoomPlate.vue';
import SideCard from './SideCard.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useHouses` gave. */
    resource: { type: Object, required: true },
    houses: { type: Array, required: true },
    here: { type: String, default: null },
});
defineEmits(['open']);
const { t, locale } = useI18n();
const total = computed(() => props.houses.reduce((sum, { at_work: now, of }) => ({ n: sum.n + now, of: sum.of + of }), { n: 0, of: 0 }));
</script>

<template>
  <SideCard :title="t('workforce.office.houses.title')">
    <ResourceState :resource="resource" :rows="4">
      <p class="houses__sum">{{ isolateFigures(t('workforce.office.atWorkOf', total)) }}</p>
      <ul class="houses"><li v-for="house in houses" :key="house.id"><RoomPlate class="houses__one" size="floor" :name="inLocale(house, 'name', locale)" :count="house" :chosen="house.id === here" @click="$emit('open', house)" /></li></ul>
    </ResourceState>
  </SideCard>
</template>

<style scoped>
.houses { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.houses__sum { margin: 0 0 10px; font-size: 13px; color: var(--hq-muted); }
.houses__one { width: 100%; max-width: none; min-height: 44px; align-items: center; box-shadow: none; }
</style>
