<script setup>
/* Whose record is open, and the way back to the list it came from. */
import { computed } from 'vue';
import { useLegalEntityStore } from '../../stores/legalEntities.js';

defineProps({
    /** The route name of the list, and what its link says. */
    list: { type: String, required: true },
    label: { type: String, required: true },
});

const directory = useLegalEntityStore();
const entity = computed(() => directory.entity);
</script>

<template>
  <nav class="whose" :aria-label="label">
    <router-link :to="{ name: list, query: entity ? { entity: entity.id } : {} }" class="whose__back">{{ label }}</router-link>
    <p v-if="entity" class="whose__entity"><bdi>{{ entity.display_name || entity.name }}</bdi></p>
  </nav>
</template>

<style scoped>
.whose {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 4px 16px;
    font-size: 13.5px;
    line-height: 1.7;
}
.whose__back { font-weight: 600; color: var(--brand-ink); }
.whose__entity { margin: 0; color: var(--text-muted); }
</style>
