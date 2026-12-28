<script setup>
/*
 * A strip of figures on one piece: what a register, a record or a form says of itself before it begins. Three to six, each under
 * its name, the first of them the largest; nothing is drawn but, at most, a mark of its hue and how far it moved.
 *
 *     <Strip :label="…" :items="[{ key, label, metric, kind?, text?, note?, hue?, to?, change?, tone? }]" />
 *
 * `hue` sets a short bar of the matter beside the figure; `chosen` with `@choose` makes each a way to filter what stands below.
 */
import { RouterLink } from 'vue-router';
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';
import Piece from './Piece.vue';
import { useOpenable } from '../../composables/useOpenable.js';

defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    hue: { type: String, default: null },
    chosen: { type: [String, Number], default: null },
    choices: Boolean,
});
const emit = defineEmits(['choose']);
const openable = useOpenable();
const asOf = (item, choices) => (choices ? 'button' : openable(item.to) ? RouterLink : 'div');
const askOf = (item, choices, chosen) => (choices ? { type: 'button', 'aria-pressed': String(chosen === item.key) } : openable(item.to) ? { to: openable(item.to) } : {});
</script>

<template>
  <Piece as="section" class="strip" :hue="hue" :aria-label="label">
    <component :is="asOf(item, choices)" v-for="item in items" :key="item.key" v-bind="askOf(item, choices, chosen)" class="strip__one" :class="[item.hue ? `hue-${item.hue}` : null, { 'strip__one--acts': choices || openable(item.to) }]" @click="choices && emit('choose', item.key)">
      <span class="strip__name"><i v-if="item.hue" class="strip__hue" aria-hidden="true" />{{ item.label }}</span>
      <span class="strip__figure big" :class="item.tone ? `strip__figure--${item.tone}` : null"><template v-if="item.text !== undefined">{{ item.text }}</template><FigureText v-else :metric="item.metric" :kind="item.kind ?? 'money'" /></span>
      <span v-if="item.change || item.note" class="strip__under"><ChangeBadge v-if="item.change" v-bind="item.change" /><span v-if="item.note">{{ item.note }}</span></span>
    </component>
  </Piece>
</template>

<style scoped>
.strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); gap: var(--space-1); padding: var(--space-2); }
.strip__one { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; padding: var(--space-3) var(--space-4); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; text-align: start; text-decoration: none; }
.strip__name { display: flex; align-items: center; gap: var(--space-2); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
.strip__hue { flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-mark); background: var(--hue); }
.strip__figure { font-size: var(--figure-middle); }
.strip__figure--danger { color: var(--critical); }
.strip__figure--warning { color: var(--watch); }
.strip__under { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin-block-start: auto; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-head); }
.strip__one--acts { cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.strip__one--acts:hover { background: var(--control); }
.strip__one[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.strip__one[aria-pressed='true'] :is(.strip__name, .strip__under, .fig__after, .fig__code) { color: inherit; }
@media (max-width: 640px) { .strip { grid-template-columns: repeat(2, minmax(0, 1fr)); } .strip__one { padding: var(--space-3); } .strip__figure { font-size: var(--figure-small); } }
</style>
