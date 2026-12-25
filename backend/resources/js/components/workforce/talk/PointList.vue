<script setup>
/* One part of the minutes: its points under one heading, or in a sentence that there is none. */
import PointItem from './PointItem.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    kind: { type: String, required: true },
    points: { type: Array, required: true },
    minutes: { type: Object, required: true },
    /** A sentence for a part that has nothing in it. */
    empty: { type: String, required: true },
    subtitle: { type: String, default: null },
});
defineEmits(['act']);

const { t } = useI18n();
</script>

<template>
  <WorkforceRegion :title="t(`workforce.talk.meeting.parts.${kind}`)" :subtitle="subtitle" :is-empty="() => points.length === 0" :empty="empty">
    <ul class="points"><PointItem v-for="(one, i) in points" :key="one.id ?? `found-${i}`" :point="one" :kind="kind" :minutes="minutes" @act="(act, about) => $emit('act', act, about)" /></ul>
  </WorkforceRegion>
</template>

<style scoped>
.points { margin: 0; padding: 4px 18px; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
@media (max-width: 640px) { .points { padding-inline: 14px; } }
</style>
