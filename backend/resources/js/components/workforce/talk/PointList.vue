<script setup>
/* One part of the minutes: its points on the thread of the story, with how many they are. */
import PointItem from './PointItem.vue';
import StoryPart from '../../layout/StoryPart.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    kind: { type: String, required: true },
    points: { type: Array, required: true },
    minutes: { type: Object, required: true },
    note: { type: String, default: null },
});
defineEmits(['act']);

/** Decided and given out is teal, what is still open or disputed amber. */
const HUES = { decision: 'teal', action: 'teal', question: 'amber', disagreement: 'amber', option: 'sky' };
const { t } = useI18n();
</script>

<template>
  <StoryPart :title="t(`workforce.talk.meeting.parts.${kind}`)" :note="note" :count="points.length" :hue="HUES[kind]">
    <ul class="points"><PointItem v-for="(one, i) in points" :key="one.id ?? `found-${i}`" :point="one" :kind="kind" :minutes="minutes" @act="(act, about) => $emit('act', act, about)" /></ul>
  </StoryPart>
</template>

<style scoped>
.points { margin: 0; padding: 0; list-style: none; }
.points > :deep(.point:first-child) { padding-block-start: 0; }
</style>
