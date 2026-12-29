<script setup>
/*
 * How many of a few named things are held: a seal, one field of the ring for each. What is held is solid, what is begun is hatched,
 * what is not there is an empty field. `flat` lays the same fields in a row, for a line of a list. The ring is no share of a whole:
 * it counts the things, so that three of eight is seen as three fields and five places still empty. What stands in the middle is the slot.
 *
 *     <Seal :held="3" :begun="1" :of="8" :label="…">3</Seal>        `--seal` is its size, `--hue` its colour, `--rest-ring` the empty fields
 */
import { computed } from 'vue';

const props = defineProps({
    /** Of `of` things, how many are held and how many are begun. */
    held: { type: Number, required: true },
    begun: { type: Number, default: 0 },
    of: { type: Number, required: true },
    /** For whoever cannot see it. */
    label: { type: String, required: true },
    flat: Boolean,
});

const R = 44;
const GAP = 0.055;
const at = (angle) => `${50 + R * Math.sin(angle)} ${50 - R * Math.cos(angle)}`;
const fields = computed(() => Array.from({ length: props.of }, (_, n) => {
    const step = (2 * Math.PI) / props.of;

    return { n, look: n < props.held ? 'full' : n < props.held + props.begun ? 'open' : 'none', d: `M ${at(n * step + GAP)} A ${R} ${R} 0 0 1 ${at((n + 1) * step - GAP)}` };
}));
</script>

<template>
  <span v-if="flat" class="row" role="img" :aria-label="label"><i v-for="one in fields" :key="one.n" :class="one.look" /></span>
  <span v-else class="seal">
    <svg viewBox="0 0 100 100" role="img" :aria-label="label"><path v-for="one in fields" :key="one.n" :d="one.d" :class="one.look" /></svg>
    <span class="seal__in"><slot /></span>
  </span>
</template>

<style scoped>
.seal { position: relative; display: grid; flex: none; place-items: center; inline-size: var(--seal, 148px); aspect-ratio: 1; }
.seal svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.seal path { fill: none; stroke: var(--hue, var(--sky-hue)); stroke-width: 11; }
.seal path.open { stroke-dasharray: 1.6 1.6; }
.seal path.none { stroke: var(--rest-ring, var(--ring-rest)); }
.seal__in { position: relative; text-align: center; }
.row { display: flex; gap: var(--space-1); }
.row i { flex: 1 1 0; max-inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); background: var(--hue, var(--sky-hue)); }
.row i.open { background: none; box-shadow: inset 0 0 0 1.5px var(--hue, var(--sky-hue)); }
.row i.none { background: var(--rest-ring, var(--ring-rest)); }
</style>
