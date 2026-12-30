<script setup>
/*
 * The one step a supply waits for, in the order they have to be taken: say what moved, fill what is missing, check it against a paper, put
 * the rules to it. On lime for whoever may take it; once none is left the piece is gone.
 */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { onSignal } from '../../../lib/signal.js';

defineProps({
    /** `{ title, says, label, do }` */
    step: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
</script>

<template>
  <Tile v-bind="onSignal(mayWrite)" :title="step.title" :grips="grips" :wide="12">
    <p class="says">{{ step.says }}</p>
    <div v-if="mayWrite" class="act"><UiButton variant="primary" @click="step.do()">{{ step.label }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.says { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.act { margin-block-start: auto; padding-block-start: var(--space-3); }
</style>
