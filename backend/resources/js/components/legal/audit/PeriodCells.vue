<script setup>
/* Past periods, a cell each: those that were compared, those no rule or no record reaches (hatched), and those still to come. */
defineProps({ compared: { type: Number, required: true }, left: { type: Number, default: 0 }, waits: { type: Number, default: 0 } });
</script>

<template>
  <div class="periods" aria-hidden="true"><i v-for="n in compared" :key="`c${n}`" class="is-compared" /><i v-for="n in left" :key="`l${n}`" class="is-left" /><i v-for="n in waits" :key="`w${n}`" class="is-waiting" /></div>
</template>

<style scoped>
.periods { display: flex; flex-wrap: wrap; gap: 5px; }
.periods i { flex: 1 1 26px; max-inline-size: 120px; block-size: 84px; border-radius: var(--corner-small); }
.is-compared { background: linear-gradient(to top, var(--sky-hue), color-mix(in srgb, var(--sky-hue) 72%, white)); }
.is-left { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 9px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.is-waiting { box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
@media (max-width: 640px) { .periods i { block-size: 48px; } }
</style>
