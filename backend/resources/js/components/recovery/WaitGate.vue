<script setup>
/*
 * How long a link waits before it opens: a current for each kind, hatched while it is held, and running once its gate has opened. The
 * longer of them reaches as far as the drawing does, so the two are read against each other.
 *
 *     <WaitGate :waits="[{ key, minutes, length: '30 minutes', name: 'One person opens it' }]" />
 */
import { computed } from 'vue';
import UiIcon from '../UiIcon.vue';

const props = defineProps({ waits: { type: Array, required: true } });
const longest = computed(() => Math.max(1, ...props.waits.map((one) => one.minutes)));
</script>

<template>
  <ul class="gates">
    <li v-for="one in waits" :key="one.key">
      <p class="gates__length"><bdi>{{ one.length }}</bdi></p>
      <p class="gates__name">{{ one.name }}</p>
      <span class="gates__way" :style="{ '--held': one.minutes / longest }" aria-hidden="true"><i class="gates__held" /><b><UiIcon name="recover" :size="20" /></b><i class="gates__runs" /></span>
    </li>
  </ul>
</template>

<style scoped>
.gates { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.gates p { margin: 0; }
.gates__length { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.gates__name { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.gates__way { display: flex; align-items: center; margin-block-start: var(--space-2); }
.gates__held { flex: none; inline-size: calc(var(--held) * 58%); block-size: 26px; border: 1.5px dashed var(--edge); border-inline-end: 0; border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); background: var(--hatched); }
.gates__way b { display: grid; flex: none; place-items: center; inline-size: 52px; block-size: 52px; margin-inline: calc(-1 * var(--space-2)); border-radius: var(--corner-pill); background: linear-gradient(150deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); z-index: 1; }
.gates__runs { flex: 1; block-size: 26px; border-start-end-radius: var(--corner-pill); border-end-end-radius: var(--corner-pill); background: linear-gradient(to right, var(--teal-hue), var(--aqua-hue)); }
html[dir='rtl'] .gates__runs { background: linear-gradient(to left, var(--teal-hue), var(--aqua-hue)); }
</style>
