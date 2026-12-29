<script setup>
/*
 * Every authority as a socket of three pins, by its place: its address is recorded, confirmed, and allowed. A pin that is in is solid,
 * and where all three are in the socket is closed. An authority nobody recorded an address for is an empty one.
 */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, name, place, pins, isConnected, state }]`, `pins` being how many of the three are in. */
    authorities: { type: Array, required: true },
});

const { t } = useI18n();
const places = computed(() => Object.entries(Object.groupBy(props.authorities, ({ place }) => place)));
</script>

<template>
  <div class="board">
    <section v-for="[place, all] in places" :key="place">
      <h3>{{ place }}</h3>
      <ul>
        <li v-for="one in all" :key="one.key" :class="{ 'is-closed': one.isConnected }" :title="`${one.name}: ${one.state}`"><i v-for="n in 3" :key="n" :class="{ in: n <= one.pins }" aria-hidden="true" /><span class="sr-only">{{ one.name }}: {{ one.state }}</span></li>
      </ul>
    </section>
    <p class="key" aria-hidden="true"><span v-for="(step, n) in ['recorded', 'confirmed', 'allowed']" :key="step"><i v-for="at in 3" :key="at" :class="{ in: at <= n + 1 }" />{{ t(`legal.filing.connections.pins.${step}`) }}</span></p>
  </div>
</template>

<style scoped>
.board { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); }
.board h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.board ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.board li { display: flex; align-items: end; justify-content: center; gap: var(--space-1); inline-size: 48px; block-size: 48px; padding-block: var(--space-3); border-radius: var(--corner-inner); box-shadow: inset 0 0 0 1.5px var(--hatch); }
.board li.is-closed { background: var(--sky-fill); box-shadow: none; }
.board i { inline-size: 7px; block-size: 100%; border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1.5px var(--hatch); }
.board i.in { background: var(--sky); box-shadow: none; }
.board .is-closed i.in { background: var(--sky-on); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); inline-size: 100%; margin: 0; font-size: var(--type-0); color: var(--text-2); }
.key span { display: inline-flex; align-items: center; gap: var(--space-1); }
.key i { block-size: 14px; }
.key i:last-of-type { margin-inline-end: var(--space-1); }
</style>
