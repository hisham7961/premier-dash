<script setup>
/*
 * The ways to the public web, a road each: whole where it is ready, broken off where something is missing, amber where it is held, and only a
 * trace where it is turned off. The free ones come first, as they are asked first; what one costs stands at its end. A press chooses one, and
 * it is read in full under them.
 *
 *     <WebRoads v-model="chosen" :ways="[{ key, name, state: 'ready' | 'not_ready' | 'held' | 'off', says, price, isPaid }]" :label />
 */
defineProps({ ways: { type: Array, required: true }, label: { type: String, required: true } });
const chosen = defineModel({ type: String, default: null });
</script>

<template>
  <ol class="roads" :aria-label="label">
    <li v-for="one in ways" :key="one.key" :class="[`is-${one.state}`, { 'is-chosen': one.key === chosen }]">
      <button type="button" :aria-pressed="one.key === chosen" @click="chosen = one.key"><b>{{ one.name }}</b></button>
      <span class="road" aria-hidden="true"><i /><em /></span>
      <span class="roads__says">{{ one.says }}<small>{{ one.price }}</small></span>
    </li>
  </ol>
</template>

<style scoped>
.roads { display: grid; gap: var(--space-1); margin: auto 0; padding: 0; list-style: none; container-type: inline-size; }
.roads li { position: relative; display: grid; padding: var(--space-2) var(--space-3); margin-inline: calc(-1 * var(--space-3)); border-radius: var(--corner-inner); grid-template-columns: minmax(0, 15rem) minmax(3rem, 1fr) 11rem; align-items: center; gap: var(--space-4); font-size: var(--type-1); line-height: var(--leading-head); }
.roads li.is-chosen { background: var(--up); }
.roads li:hover { background: color-mix(in srgb, var(--up) 60%, transparent); }
.roads button { padding: 0; border: 0; background: none; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
/* The whole road is pressed, and the ring of focus goes round all of it. */
.roads button { position: static; }
.roads button::after { content: ''; position: absolute; inset: 0; border-radius: inherit; }
.roads button:focus-visible { outline: none; }
.roads button:focus-visible::after { outline: 2px solid var(--signal-ink); border-radius: var(--corner-inner); }
.roads b { font-size: var(--type-2); font-weight: var(--weight-word); }
.road { display: flex; align-items: center; }
.road i { flex: 1; block-size: 12px; border-radius: 6px; background: linear-gradient(90deg, var(--sky-deep), var(--sky-lit)); }
.road em { flex: none; inline-size: 26px; block-size: 26px; margin-inline-start: -4px; border-radius: 50%; background: radial-gradient(circle at 35% 30%, var(--sky-lit), var(--sky-deep)); }
.is-not_ready .road i { flex: 0 1 45%; background: repeating-linear-gradient(135deg, var(--coral-hue) 0 3px, transparent 3px 8px); }
.is-not_ready .road em { margin-inline-start: auto; background: none; box-shadow: inset 0 0 0 3px var(--coral-hue); }
.is-held .road i, .is-held .road em { background: var(--amber-hue); }
.is-off .road i { block-size: 3px; background: var(--rest-lit); }
.is-off .road em { background: none; box-shadow: inset 0 0 0 3px var(--rest-lit); }
.is-off b { color: var(--text-2); }
.roads__says { color: var(--text); }
.roads__says small { display: block; font-size: var(--type-1); color: var(--text-3); }
@container (max-width: 34rem) {
    .roads li { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); }
    .road { grid-row: 2; grid-column: 1 / -1; }
    .roads__says { text-align: end; }
}
</style>
