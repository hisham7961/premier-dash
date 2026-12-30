<script setup>
/*
 * Where one use of capital stands, in a word, why it is wanted, and what may be decided about it now. A draft is asked for, what is asked for goes ahead or is
 * turned down; what is settled says so on the colour of its end. Before a step that sounds like paying, it says that nothing is paid here.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import Tile from '../../layout/Tile.vue';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    option: { type: Object, required: true },
    acts: { type: Array, default: () => [] },
    act: { type: Function, required: true },
    /** Whether one step leads on from here, and this reader may take it. */
    isYours: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['done']);
const { t } = useI18n();
const word = (key) => t(`strategy.group.option.${key}`);
const isOpen = computed(() => ['draft', 'asked'].includes(props.option.state));
const look = computed(() => (props.option.state === 'went_ahead' ? { hue: 'teal' } : isOpen.value ? onSignal(props.isYours) : { hue: 'graphite' }));
</script>

<template>
  <Tile v-bind="look" :title="word('stands')" :wide="12" :grips="grips">
    <div class="option">
      <p class="option__state">{{ t(`strategy.group.states.${option.state}`) }}</p>
      <p v-if="option.state_because" class="option__why"><bdi>{{ option.state_because }}</bdi></p>
      <p v-if="isOpen">{{ word(`next.${option.state}`) }}</p>
      <div class="option__reason"><small>{{ word('because') }}</small><p class="option__why"><bdi>{{ option.because }}</bdi></p></div>
      <DecisionBar v-if="acts.length > 0" class="option__acts" :acts="acts" :act="act" @done="$emit('done')" />
    </div>
  </Tile>
</template>

<style scoped>
.option { display: flex; flex-direction: column; gap: var(--space-3); block-size: 100%; }
.option p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.option .option__state { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.option .option__why { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.option__reason { margin-block-start: var(--space-3); }
.option__reason small { font-size: var(--type-1); line-height: var(--leading-body); }
.option__acts { margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
