<script setup>
/* How a matter of the tower stands, as a mark in the colour its thread has: full where something is to be done, half where it is watched, a ring where nothing presses, hatched where nothing is known. Its word is there for whoever cannot see it. */
import { STANDS } from '../../../lib/strategy/office.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    state: { type: String, required: true },
    /** The word stands beside the mark by whoever puts it there. */
    named: { type: Boolean, default: false },
});
const { t } = useI18n();
</script>

<template>
  <span class="stand" :class="[`is-${state}`, `hue-${STANDS[state]}`]"><span v-if="!named" class="sr-only">{{ t(`current.states.${state}`) }}</span></span>
</template>

<style scoped>
.stand { flex: none; display: inline-block; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 2px var(--hue); }
.is-act, .is-good { background: var(--hue); }
.is-watch { background: linear-gradient(0deg, var(--hue) 50%, transparent 50%); }
.is-unknown { box-shadow: inset 0 0 0 1px var(--hatch); background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 4px); }
</style>
