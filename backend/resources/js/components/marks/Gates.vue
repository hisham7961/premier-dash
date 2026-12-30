<script setup>
/*
 * Gates beside each other, each open as far as was allowed: what may pass shines under the door, what was only asked for is hatched, and a gate for
 * which nobody allowed anything leaves the least slit. The doors of one currency share one measure. On a hand they lie, and slide to the side.
 *
 *     <Gates v-model="chosen" :gates="[{ key, name, says, open: 0.4, asked: 0.6 }]" label="…" />
 *
 * `open` and `asked` are shares of the measure, or null. A gate is pressed to be read on the page; `says` is what may pass there, in words.
 */
defineProps({ gates: { type: Array, required: true }, label: { type: String, required: true } });
const chosen = defineModel({ type: String, default: null });
</script>

<template>
  <ul class="gates" :aria-label="label" :style="{ '--n': gates.length }">
    <li v-for="gate in gates" :key="gate.key">
      <button type="button" :aria-pressed="gate.key === chosen" :class="{ 'is-chosen': gate.key === chosen }" @click="chosen = gate.key">
        <span class="gates__frame" aria-hidden="true"><i v-if="gate.asked" class="gates__asked" :style="{ '--share': gate.asked }" /><i class="gates__open" :class="{ 'is-least': gate.open === null }" :style="{ '--share': gate.open ?? 0 }" /></span>
        <span class="gates__name">{{ gate.name }}</span>
        <span class="gates__says"><slot name="says" :gate="gate">{{ gate.says }}</slot></span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.gates { flex: 1 1 auto; display: grid; grid-template: minmax(190px, 1fr) auto auto / repeat(var(--n), minmax(0, 1fr)); gap: var(--space-2); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.gates li, .gates button { display: grid; grid-row: span 3; grid-template-rows: subgrid; min-inline-size: 0; }
.gates button { padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.gates__frame { position: relative; overflow: hidden; border-radius: var(--corner-small) var(--corner-small) 0 0; border-block-end: 2px solid var(--text-3); background: repeating-linear-gradient(90deg, var(--groove) 0 10px, transparent 10px 14px), var(--up); transition: background var(--time-quick); }
.gates button:hover .gates__frame { background: repeating-linear-gradient(90deg, var(--text-3) 0 10px, transparent 10px 14px), var(--up); }
.is-chosen .gates__frame { box-shadow: inset 0 0 0 2px var(--signal); }
.gates__open, .gates__asked { position: absolute; inset-inline: 0; inset-block-end: 0; block-size: max(5px, calc(var(--share) * 86%)); background: var(--teal); }
.gates__open.is-least { background: var(--text-2); }
.gates__asked { background: repeating-linear-gradient(135deg, var(--amber) 0 3px, var(--page) 3px 7px); }
.gates__name { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.gates__says { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.gates__says:empty { display: none; }
@media (max-width: 640px) {
    .gates { display: grid; grid-template: none / minmax(0, 1fr); gap: var(--space-3); }
    .gates li { grid-row: auto; grid-template-rows: none; }
    .gates button { grid-row: auto; grid-template: 'name says' auto 'frame frame' 26px / minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); min-block-size: 48px; }
    .gates__name { grid-area: name; font-size: var(--type-2); } .gates__says { grid-area: says; } .gates__frame { grid-area: frame; border-radius: var(--corner-mark); border-block-end: 0; border-inline-start: 2px solid var(--text-3); }
    .gates__open, .gates__asked { inset-block: 0; inset-inline: 0 auto; block-size: auto; inline-size: max(5px, calc(var(--share) * 86%)); }
}
</style>
