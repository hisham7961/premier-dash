<script setup>
/*
 * The round button of a cut corner: where the matter goes on. It stands on the page, so it is charcoal
 * or white whatever the piece is, and turns round under the pointer. `on` is the same button within a block of colour: the ink of the block,
 * with the colour in it.
 *
 *     <RoundWay :to="…" :label="…" />        `icon` where it does not open a page but does something (then it is a button)
 */
import { RouterLink } from 'vue-router';
import UiIcon from '../UiIcon.vue';

defineProps({
    to: { type: [String, Object], default: null },
    label: { type: String, default: null },
    labelledby: { type: String, default: null },
    icon: { type: String, default: 'opens' },
    on: { type: Boolean, default: false },
});
</script>

<template>
  <component :is="to ? RouterLink : 'button'" v-bind="to ? { to } : { type: 'button' }" class="way" :class="{ 'way--on': on }" :aria-label="label" :aria-labelledby="label ? null : labelledby"><UiIcon :name="icon" class="mirror" :size="19" /></component>
</template>

<style scoped>
.way { display: grid; place-items: center; inline-size: 100%; block-size: 100%; min-inline-size: 50px; min-block-size: 50px; padding: 0; border: 0; border-radius: var(--corner-pill); background: linear-gradient(var(--way-a), var(--way-b)); color: var(--way-ink); box-shadow: inset 0 1px 0 var(--lit-a), inset 0 0 0 1px var(--lit-b), var(--sheet-shade); cursor: pointer; transition: scale var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring); }
.way--on { --way-a: var(--on); --way-b: var(--on); --way-ink: var(--off); box-shadow: none; }
.way:active { scale: 0.94; }
@media (hover: hover) {
    .way:hover { scale: 1.05; }
    .way:not(.way--on):hover { --way-a: var(--accent); --way-b: var(--accent); --way-ink: var(--on-accent); }
}
</style>
