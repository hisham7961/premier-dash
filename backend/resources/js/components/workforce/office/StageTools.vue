<script setup>
/* What one can do with the picture itself: nearer, the whole of it, names, a round through the house, how it is drawn, the full screen. */
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiIcon from '../../UiIcon.vue';
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    drawing: { type: String, required: true },
    names: { type: Boolean, default: false },
    rounds: { type: Boolean, default: false },
    /** Somebody works, so there is something to go round. */
    canRound: { type: Boolean, default: false },
    /** There is more than one house. */
    hasHouses: { type: Boolean, default: false },
    houses: { type: Boolean, default: false },
    full: { type: Boolean, default: false },
});
const emit = defineEmits(['nearer', 'whole', 'update:names', 'update:rounds', 'update:houses', 'update:full', 'draw']);

const { t } = useI18n();
const word = (key) => t(`workforce.office.tools.${key}`);
const drawings = computed(() => ['model', 'plan'].map((value) => ({ value, label: word(value) })));
const acts = computed(() => [
    ...(props.houses ? [] : [
        { key: 'nearer', icon: 'plus', act: () => emit('nearer', 1) },
        { key: 'further', icon: 'minus', act: () => emit('nearer', -1) },
        { key: 'whole', icon: 'plan', act: () => emit('whole') },
        { key: 'names', icon: 'nameTag', on: props.names, act: () => emit('update:names', !props.names) },
        ...(props.canRound ? [{ key: 'round', icon: 'round', on: props.rounds, act: () => emit('update:rounds', !props.rounds) }] : []),
    ]),
    ...(props.hasHouses ? [{ key: 'houses', icon: 'house', on: props.houses, act: () => emit('update:houses', !props.houses) }] : []),
    { key: props.full ? 'leave' : 'full', icon: props.full ? 'shrink' : 'expand', act: () => emit('update:full', !props.full) },
]);
</script>

<template>
  <div class="tools" role="group" :aria-label="word('label')">
    <button v-for="one in acts" :key="one.key" type="button" class="tools__one" :class="{ 'tools__one--on': one.on }" :aria-pressed="one.on" :aria-label="word(one.key)" :title="word(one.key)" @click="one.act"><UiIcon :name="one.icon" :size="19" /></button>
    <SegmentedTabs class="tools__draw" :model-value="drawing" :options="drawings" :aria-label="word('drawing')" @update:model-value="(value) => emit('draw', value)" />
  </div>
</template>

<style scoped>
.tools { display: flex; align-items: center; gap: var(--space-1); width: fit-content; padding: var(--space-1); color: var(--hq-ink); background: var(--hq-glass); border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--hq-glass-rim), var(--hq-glass-shade); }
.tools__one { display: grid; place-items: center; width: 42px; height: 42px; color: inherit; background: none; border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.tools__one:hover { background: var(--hq-tint); }
.tools__one--on, .tools__one--on:hover { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.tools__one:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: -2px; }
.tools__draw { flex: none; margin-inline-start: var(--space-2); }
@media (max-width: 480px) { .tools { max-width: calc(100% - 12px); } .tools__one { flex: 0 1 36px; min-width: 28px; } .tools__draw { margin-inline-start: var(--space-1); } }
@media (min-width: 1000px) {
    .tools { flex-direction: column; }
    .tools__draw { order: -1; flex-direction: column; width: 100%; margin: 0 0 var(--space-1); padding: var(--space-1); border-radius: var(--corner-tile); }
    .tools__draw :deep(button) { min-height: 40px; padding: 0 var(--space-1); font-size: var(--type-0); font-weight: var(--weight-name); }
}
/* In a low window two of them stand beside each other, so that the rail keeps clear of what is above and beneath it. */
@media (min-width: 1000px) and (max-height: 859px) {
    .tools { display: grid; grid-template-columns: repeat(2, 42px); gap: 0; }
    .tools__one { height: 40px; }
    .tools__draw { grid-column: 1 / -1; }
    .tools__draw :deep(button) { min-height: 32px; }
}
</style>
