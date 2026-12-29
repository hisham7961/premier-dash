<script setup>
/*
 * Tasks along an arc, one part for each, so that how far somebody came is seen and each task can be reached: what was right is full,
 * what was wrong is coral, what nobody could judge is hatched, what was not tried yet is an empty frame. The whole arc is the goal.
 * Tasks with the same `group` stand together. `whole` closes the arc to a ring round whatever stands in the slot.
 *
 *     <TaskArc :label="…" :items="[{ key, name, state: 'right' | 'wrong' | 'not_run' | 'none', stateName, group }]" @pick="open"> 15 </TaskArc>
 */
import { computed } from 'vue';
import { ringPart } from '../../lib/pieces.js';

const props = defineProps({
    items: { type: Array, required: true },
    label: { type: String, required: true },
    size: { type: Number, default: 320 },
    thick: { type: Number, default: 40 },
    whole: { type: Boolean, default: false },
});
const emit = defineEmits(['pick']);

const r = computed(() => props.size / 2 - 3);
/** Between two groups lies as much as this share of a task. */
const APART = 0.45;
const parts = computed(() => {
    const gaps = props.items.map((one, at) => (at > 0 && one.group !== props.items[at - 1].group ? APART : 0));
    const closes = props.whole && props.items.length > 1 && props.items[0].group !== props.items.at(-1).group ? APART : 0;
    const all = props.items.length + gaps.reduce((sum, one) => sum + one, 0) + closes;
    const [start, span] = props.whole ? [0, 0.9999] : [0.75, 0.5];
    let at = 0;

    return props.items.map((one, i) => {
        at += gaps[i];
        const [from, to] = [start + (at / all) * span, start + ((at + 1) / all) * span];
        at += 1;

        return { ...one, i, said: [one.name, one.stateName].filter(Boolean).join(': '), d: ringPart(props.size / 2, props.size / 2, r.value, r.value - props.thick, from, to, 7, 4) };
    });
});
const high = computed(() => (props.whole ? props.size : props.size / 2 + 4));
</script>

<template>
  <div class="arc" :class="{ 'arc--whole': whole }" :style="{ '--arc': `${size}px`, '--rim': `${thick + 10}px` }">
    <svg :viewBox="`0 0 ${size} ${high}`" role="group" :aria-label="label">
      <path
        v-for="one in parts" :key="one.key" :d="one.d" class="arc__part" :class="`arc__part--${one.state}`" role="button" tabindex="0" :aria-label="one.said" :style="{ '--i': one.i }"
        @click="emit('pick', one.key)" @keydown.enter.prevent="emit('pick', one.key)" @keydown.space.prevent="emit('pick', one.key)"
      ><title>{{ one.said }}</title></path>
    </svg>
    <div class="arc__says"><slot /></div>
  </div>
</template>

<style scoped>
.arc { position: relative; inline-size: 100%; max-inline-size: var(--arc); }
svg { display: block; inline-size: 100%; block-size: auto; overflow: visible; }
html[dir='rtl'] svg { transform: scaleX(-1); }
.arc__part { stroke-width: 1.5; cursor: pointer; outline: 0; animation: mark-appear var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 16ms); transition: opacity var(--time-quick) var(--spring); }
.arc__part--right { fill: var(--teal); }
.arc__part--wrong { fill: var(--coral); }
.arc__part--not_run { fill: url(#hatch-plain); stroke: var(--rest-lit); }
.arc__part--none { fill: transparent; stroke: var(--rest-lit); }
.arc__part:hover { opacity: 0.78; }
.arc__part:focus-visible { stroke: var(--text); stroke-width: 3; }
.arc__says { position: absolute; inset-inline: var(--rim); inset-block-end: 0; display: grid; justify-items: center; text-align: center; line-height: var(--leading-tight); pointer-events: none; }
.arc--whole .arc__says { inset-block: var(--rim); place-content: center; }
</style>
