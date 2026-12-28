<script setup>
/* Whether messages and events are worked off, in a line: how it stands as a chip, and what waits for a person beside it. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { HEALTH } from '../../../lib/enterprise/hub.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ state, minutes, turned_away, aside, held_back }`, as the server tells it. */
    health: { type: Object, required: true },
    /** Of whom it is told, where that is more than the company in view. */
    of: { type: String, default: null },
});
const { t, tn } = useI18n();
const label = computed(() => (props.health.state === 'aside' ? tn('enterprise.hub.health.aside', props.health.aside) : t(`enterprise.hub.health.${props.health.state}`, { n: props.health.minutes })));
const rest = computed(() => [props.health.state !== 'turned_away' && props.health.turned_away > 0 ? t('enterprise.hub.health.turned_away') : null, props.health.state === 'behind' && props.health.aside > 0 ? tn('enterprise.hub.health.aside', props.health.aside) : null, props.health.held_back > 0 ? tn('enterprise.hub.health.held', props.health.held_back) : null].filter(Boolean));
</script>

<template>
  <p class="health">
    <span v-if="of" class="health__of">{{ of }}</span>
    <StatusChip :tone="HEALTH[health.state]" :label="isolateFigures(label)" />
    <span v-for="one in rest" :key="one">{{ isolateFigures(one) }}</span>
  </p>
</template>

<style scoped>
.health { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-1); color: var(--text-muted); }
.health__of { font-weight: 500; color: var(--text); }
</style>
