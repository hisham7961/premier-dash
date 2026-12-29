<script setup>
/*
 * What is followed, gathered by how it stands: a column of balls for each standing, from what cannot be seen to what was seen on time, a ball
 * for each thing. A column can be pressed to see only what is in it, and pressed again to see all.
 *
 *     <StandColumns :columns="[{ key, name, count, says }]" :picked="…" :label @pick="(key) => …" />
 */
import { formatNumber } from '../../../lib/format.js';
import { STANDS } from '../../../lib/strategy/look.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ columns: { type: Array, required: true }, label: { type: String, required: true }, picked: { type: String, default: '' } });
const emit = defineEmits(['pick']);
const { locale } = useI18n();
const MOST = 15;
</script>

<template>
  <ul class="columns" :aria-label="label">
    <li v-for="one in columns" :key="one.key" :class="[`hue-${STANDS[one.key]?.hue ?? 'graphite'}`, `is-${STANDS[one.key]?.mark ?? 'rests'}`]">
      <button type="button" :aria-pressed="picked === one.key" :title="one.says" @click="emit('pick', picked === one.key ? '' : one.key)">
        <span class="columns__balls" aria-hidden="true"><i v-for="n in Math.min(MOST, one.count)" :key="n" /></span>
        <b class="num">{{ formatNumber(one.count, { locale }) }}</b><span class="columns__name">{{ one.name }}</span>
      </button>
    </li>
  </ul>
</template>

<style scoped>
.columns { display: grid; grid-template-columns: repeat(auto-fit, minmax(6.5rem, 1fr)); align-items: end; gap: var(--space-3); margin: auto 0 0; padding: 0; list-style: none; }
.columns li { align-self: stretch; }
.columns button { display: flex; flex-direction: column; align-items: flex-start; justify-content: flex-end; gap: 2px; inline-size: 100%; block-size: 100%; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.columns button:hover, .columns button[aria-pressed='true'] { background: var(--ring-rest); }
.columns b { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.columns__name { color: var(--text-2); }
.columns__balls { display: flex; flex-wrap: wrap-reverse; gap: 5px; align-content: flex-start; max-inline-size: 7.5rem; min-block-size: 30px; }
.columns i { display: block; inline-size: 30px; block-size: 30px; border-radius: var(--corner-pill); background: radial-gradient(circle at 35% 30%, var(--hue-lit), var(--hue-deep)); }
.columns .is-late i { background: linear-gradient(90deg, var(--hue) 50%, transparent 50%); box-shadow: inset 0 0 0 3px var(--hue); }
.columns .is-out i { background: repeating-linear-gradient(135deg, var(--hue) 0 3px, transparent 3px 7px); box-shadow: inset 0 0 0 3px var(--hue); }
.columns :is(.is-open, .is-asks, .is-held) i { background: none; box-shadow: inset 0 0 0 3px var(--hue); }
.columns .is-rests i { background: none; box-shadow: inset 0 0 0 3px var(--rest-lit); }
</style>
