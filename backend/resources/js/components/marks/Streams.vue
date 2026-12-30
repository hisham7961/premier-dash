<script setup>
/*
 * Where each cost goes: what it is known by on one side, whose it is on the other, and a stream between them. What a project owns runs into
 * it whole, several marks into one; what is shared parts into strands, as wide as the shares that were written down where there are any; what
 * belongs to nobody runs out. A rule that waits for a yes is a broken stream. A cost is pressed to be read, or to be given an owner.
 *
 *     <Streams :owners="owners" :label="…" :chosen="key" @press="read" />
 */
import { computed, useId } from 'vue';

const props = defineProps({
    /** `[{ key, look: 'whole' | 'parted' | 'lost', name, says, among: [{ name, weight }], costs: [{ key, name, waits }] }]` */
    owners: { type: Array, required: true },
    label: { type: String, required: true },
    chosen: { type: String, default: null },
    /** Whether a mark without an owner can be given one by this reader. */
    canGive: { type: Boolean, default: false },
});
defineEmits(['press']);
const fades = useId();
/** How wide a stream is, and into how many strands one is parted whose shares are worked out each time. */
const WIDE = 18;
const STRANDS = 5;
const at = (nth, of) => ((nth + 0.5) / of) * 100;
/** Where the strands leave the stream: within its own width, a fifth of the least height of a row. */
const SPREAD = 20;
const strandsOf = ({ among }) => {
    const parts = among.length > 0 ? among.map(({ weight }) => Number(weight)) : Array.from({ length: STRANDS }, () => 1);
    const sum = parts.reduce((all, one) => all + one, 0) || 1;
    let gone = 0;

    return parts.map((part, nth) => {
        const from = 50 - SPREAD / 2 + ((gone + part / 2) / sum) * SPREAD;
        gone += part;

        return { d: `M40 ${from}C70 ${from} 70 ${at(nth, parts.length)} 100 ${at(nth, parts.length)}`, wide: Math.max(1.5, (part / sum) * WIDE) };
    });
};
const drawn = computed(() => props.owners.map((owner) => ({
    ...owner,
    streams: owner.costs.map((cost, nth) => {
        const y = at(nth, owner.costs.length);

        return { key: cost.key, waits: cost.waits, d: { whole: `M0 ${y}C55 ${y} 45 50 100 50`, parted: 'M0 50H41', lost: `M0 ${y}H70` }[owner.look] };
    }),
    strands: owner.look === 'parted' ? strandsOf(owner) : [],
})));
</script>

<template>
  <ul class="streams" :aria-label="label">
    <li v-for="owner in drawn" :key="owner.key" class="streams__one" :class="`streams__one--${owner.look}`">
      <ul class="streams__costs">
        <li v-for="cost in owner.costs" :key="cost.key">
          <button v-if="owner.look !== 'lost' || canGive" type="button" :aria-pressed="owner.look === 'lost' ? null : cost.key === chosen" @click="$emit('press', cost.key)"><bdi>{{ cost.name }}</bdi></button>
          <bdi v-else>{{ cost.name }}</bdi>
        </li>
      </ul>
      <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
        <linearGradient v-if="owner.look === 'lost'" :id="fades" gradientUnits="userSpaceOnUse" x1="0" x2="70" y1="0" y2="0"><stop offset="0" class="from" /><stop offset="1" class="to" /></linearGradient>
        <path v-for="one in owner.streams" :key="one.key" :d="one.d" :stroke-width="WIDE" :class="{ waits: one.waits }" :style="owner.look === 'lost' ? { stroke: `url(#${fades})` } : null" vector-effect="non-scaling-stroke" />
        <path v-for="(one, nth) in owner.strands" :key="nth" :d="one.d" :stroke-width="one.wide" :class="{ waits: owner.costs[0].waits }" vector-effect="non-scaling-stroke" />
      </svg>
      <div class="streams__owner">
        <p class="streams__name"><bdi>{{ owner.name }}</bdi></p>
        <ul v-if="owner.among.length > 0"><li v-for="one in owner.among" :key="one.name"><bdi>{{ one.name }}</bdi>: {{ one.weight }}</li></ul>
        <p v-if="owner.says" class="streams__says">{{ owner.says }}</p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.streams { display: grid; gap: var(--space-4); margin: 0; padding: 0; }
.streams, .streams ul { list-style: none; }
.streams ul { margin: 0; padding: 0; }
.streams__one { --hue-of: var(--teal); display: grid; grid-template-columns: minmax(0, 5fr) minmax(var(--space-7), 5fr) minmax(0, 5fr); align-items: center; gap: var(--space-4); min-block-size: 64px; }
.streams__one--parted { --hue-of: var(--azure); }
.streams__costs { display: grid; align-self: stretch; grid-auto-rows: 1fr; }
.streams__costs li { display: flex; align-items: center; min-block-size: 44px; }
.streams__costs button { inline-size: 100%; min-block-size: 44px; padding: var(--space-1) 0; font: inherit; font-size: var(--type-2); line-height: var(--leading-head); text-align: start; color: inherit; background: none; border: 0; cursor: pointer; overflow-wrap: anywhere; }
.streams__costs button:is(:hover, [aria-pressed='true']) { text-decoration: underline; text-underline-offset: var(--space-1); }
.streams svg { contain: size; align-self: stretch; inline-size: 100%; block-size: 100%; min-block-size: 64px; overflow: visible; }
[dir='rtl'] .streams svg { transform: scaleX(-1); }
.streams path { fill: none; stroke: var(--hue-of); }
.streams .waits { stroke-dasharray: 3 4; }
.streams .from { stop-color: var(--text-3); }
.streams .to { stop-color: var(--text-3); stop-opacity: 0; }
.streams__name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.streams__one--lost .streams__name { font-weight: 400; color: var(--text-2); }
.streams__one--parted .streams__name { font-size: var(--type-2); }
.streams__owner ul { margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.streams__says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) {
    .streams__one { grid-template-columns: minmax(0, 6fr) minmax(var(--space-6), 2fr) minmax(0, 5fr); gap: var(--space-3); }
    .streams__costs button { font-size: var(--type-1); }
    .streams__name { font-size: var(--type-2); }
}
</style>
