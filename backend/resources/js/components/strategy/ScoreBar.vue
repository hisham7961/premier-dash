<script setup>
/*
 * A score as one bar: a piece for each part, as wide as the part weighs. What it was given is solid, what it was not is empty, and a part
 * nobody knows is hatched. The figures stand in words beside it.
 *
 *     <ScoreBar :parts="score.parts" hue="teal" />
 */
import { computed } from 'vue';

const props = defineProps({
    /** `[{ key, weight, value }]`, as `ScoreDesk` works them out. */
    parts: { type: Array, default: () => [] },
    /** The matter it is about. Without one it is drawn in the measure. */
    hue: { type: String, default: null },
    /** Beside a name in a row, and not by itself. */
    small: { type: Boolean, default: false },
});
const pieces = computed(() => props.parts.map((part) => ({ key: part.key, weight: Math.max(0, Number(part.weight) || 0), given: part.value === null || part.value === undefined ? null : Math.min(100, Math.max(0, Number(part.value))) })).filter(({ weight }) => weight > 0));
</script>

<template>
  <span v-if="pieces.length > 1" class="score-bar" :class="[hue ? `hue-${hue} score-bar--hue` : null, { 'score-bar--small': small }]" aria-hidden="true">
    <span v-for="piece in pieces" :key="piece.key" :class="{ 'is-unknown': piece.given === null }" :style="{ flexGrow: piece.weight }"><i v-if="piece.given" :style="{ inlineSize: `${piece.given}%` }" /></span>
  </span>
</template>

<style scoped>
.score-bar { display: flex; gap: var(--space-1); block-size: 12px; inline-size: 100%; max-inline-size: 28rem; }
.score-bar > span { flex: 1 1 0; min-inline-size: 4px; overflow: hidden; border-radius: var(--corner-mark); background: var(--up); }
.score-bar i { display: block; block-size: 100%; background: var(--text-3); }
.score-bar--hue i { border-radius: var(--corner-mark); background: linear-gradient(var(--hue-lit, var(--hue)), var(--hue)); }
.score-bar > .is-unknown { background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px); }
.score-bar--small { max-inline-size: 15rem; }
</style>
