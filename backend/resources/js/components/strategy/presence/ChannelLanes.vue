<script setup>
/*
 * Our channels, each as a run of its last weeks: as many are lit as had something published in them, the others are bare. Which weeks they were is
 * not sent and is not claimed, so the lit ones stand together. A channel nobody can read is a hatched run with the reason beside it.
 *
 *     <ChannelLanes :channels="[{ key, name, to, about, weeks, lit, figure, says, why }]" :label />
 */
import OpenableLink from '../../legal/OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({ channels: { type: Array, required: true }, label: { type: String, required: true } });
</script>

<template>
  <ul class="runs" :aria-label="label">
    <li v-for="one in channels" :key="one.key" class="run" :class="{ 'run--unread': !one.weeks }">
      <div class="run__who"><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink><span>{{ one.about }}</span></div>
      <div class="run__weeks" aria-hidden="true"><template v-if="one.weeks"><i v-for="n in one.weeks" :key="n" :class="{ 'is-lit': n <= one.lit }" /></template><i v-else class="is-unknown" /></div>
      <div class="run__says"><b v-if="one.figure">{{ isolateFigures(one.figure) }}</b><span v-for="line in one.says" :key="line">{{ isolateFigures(line) }}</span></div>
    </li>
  </ul>
</template>

<style scoped>
.runs { container-type: inline-size; display: grid; gap: var(--space-6); margin: auto 0; padding: 0; list-style: none; }
.run { display: grid; grid-template-columns: minmax(0, 13rem) minmax(0, 1fr) minmax(0, 17rem); align-items: center; gap: var(--space-3) var(--space-5); }
.run__who, .run__says { display: grid; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.run__who a { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.run__who a:hover { text-decoration: underline; }
.run__weeks { display: flex; gap: var(--space-1); block-size: 72px; }
.run__weeks i { flex: 1 1 0; max-inline-size: 56px; border-radius: var(--corner-small); background: var(--ring-rest); }
.run__weeks .is-lit { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.run__weeks .is-unknown { max-inline-size: none; background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 10px); opacity: 0.75; }
.run__says b { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); }
@container (max-width: 760px) { .run { grid-template-columns: minmax(0, 1fr); } .run__weeks { block-size: 48px; } }
</style>
