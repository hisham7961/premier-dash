<script setup>
/*
 * The ground of a tile, drawn as one outline to its own size: lit along the top, dim at the foot, and with the corner cut out for the
 * round button where the tile opens. Behind everything in it, and nothing for a reader without eyes.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';

const props = defineProps({ cut: { type: Boolean, default: false }, round: { type: Number, default: 22 }, hue: { type: String, default: null } });
const host = ref(null);
const size = ref(null);
const id = useId();
let watching = null;
const measure = () => { const el = host.value; if (el?.offsetWidth) size.value = { w: el.offsetWidth, h: el.offsetHeight }; };
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined') return;
    watching = new ResizeObserver(measure);
    watching.observe(host.value);
});
onBeforeUnmount(() => watching?.disconnect());

const CUT = 52;
const outline = computed(() => {
    if (!size.value) return '';
    const o = 0.5, [w, h, r] = [size.value.w - o, size.value.h - o, props.round];
    const corner = props.cut
        ? `H${w - CUT - 16}A16 16 0 0 1 ${w - CUT} ${o + 16}V${CUT - 24}A24 24 0 0 0 ${w - CUT + 24} ${CUT}H${w - 16}A16 16 0 0 1 ${w} ${CUT + 16}`
        : `H${w - r}A${r} ${r} 0 0 1 ${w} ${o + r}`;

    return `M${o + r} ${o}${corner}V${h - r}A${r} ${r} 0 0 1 ${w - r} ${h}H${o + r}A${r} ${r} 0 0 1 ${o} ${h - r}V${o + r}A${r} ${r} 0 0 1 ${o + r} ${o}Z`;
});
</script>

<template>
  <span ref="host" class="ground" :class="{ 'ground--plain': !size }" aria-hidden="true">
    <svg v-if="size" :width="size.w" :height="size.h">
      <defs>
        <linearGradient :id="`${id}f`" x1="0" y1="0" x2="0.35" y2="1"><stop offset="0" class="ground__a" /><stop offset="1" class="ground__b" /></linearGradient>
        <linearGradient :id="`${id}e`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="ground__c" /><stop offset="0.55" class="ground__d" /><stop offset="1" class="ground__d" /></linearGradient>
        <radialGradient v-if="hue" :id="`${id}h`" cx="0.96" cy="0" r="0.9" gradientTransform="scale(1 1)"><stop offset="0" :style="{ stopColor: `var(--${hue}-b)`, stopOpacity: 'var(--tint, 0.2)' }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-b)`, stopOpacity: 0 }" /></radialGradient>
      </defs>
      <path :d="outline" :fill="`url(#${id}f)`" /><path v-if="hue" :d="outline" :fill="`url(#${id}h)`" /><path :d="outline" fill="none" class="ground__rim" /><path :d="outline" fill="none" :stroke="`url(#${id}e)`" />
    </svg>
  </span>
</template>

<style scoped>
.ground { position: absolute; inset: 0; z-index: 0; pointer-events: none; }
.ground svg { display: block; overflow: visible; filter: drop-shadow(var(--tile-shade)); }
html[dir='rtl'] .ground svg { transform: scaleX(-1); }
.ground__a { stop-color: var(--tile-a); }
.ground__b { stop-color: var(--tile-b); }
.ground__c { stop-color: var(--rim-a); }
.ground__d { stop-color: var(--rim-b); }
.ground__rim { stroke: var(--rim-b); }
.ground--plain { background: var(--tile); border-radius: var(--corner-tile); }
</style>
