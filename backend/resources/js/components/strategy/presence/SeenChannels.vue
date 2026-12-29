<script setup>
/* Our channels, whether each can be seen from outside at all: full where it is read, hatched where it is not, with why. `channels` is `[{ key, name, to, hue, isRead, state, why }]`. */
import OpenableLink from '../../legal/OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({ channels: { type: Array, required: true } });
</script>

<template>
  <ul class="channels">
    <li v-for="one in channels" :key="one.key" :class="[`hue-${one.hue}`, { 'is-read': one.isRead }]"><i aria-hidden="true" /><div><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink><span>{{ one.state }}</span><small v-for="line in one.why" :key="line">{{ isolateFigures(line) }}</small></div></li>
  </ul>
</template>

<style scoped>
.channels { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.channels li { display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.channels i { block-size: 44px; border-radius: 50%; background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 7px); }
.channels .is-read i { background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); }
.channels div { display: grid; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.channels a { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; }
.channels a:hover { text-decoration: underline; }
.channels small { font-size: var(--type-0); color: var(--text-3); }
</style>
